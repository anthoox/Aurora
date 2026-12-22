<?php

namespace App\Services;

use App\Enums\CommercialRuleMode;
use App\Enums\CommercialRuleType;
use App\Models\Service;
use App\Models\Source;
use InvalidArgumentException;

final class CommercialRuleCalculator
{
    public function calculate(Service $service, Source $source, int $participants, ?array $rules = null, ?array $manual = null, ?array $context = null): array
    {
        foreach ($rules ?? [] as $rule) {
            if (! $rule->exists || $rule->trashed() || ! $rule->enabled) {
                throw new InvalidArgumentException('Las reglas deben estar persistidas y habilitadas para el cálculo real.');
            }
        }
        return $this->calculateInternal($service, $source, $participants, $rules, $manual, $context);
    }

    public function calculateDraft(Service $service, Source $source, int $participants, ?array $rules = null, ?array $manual = null, ?array $context = null): array
    {
        return $this->calculateInternal($service, $source, $participants, $rules, $manual, array_merge($context ?? [], ['_draft_token' => new \stdClass()]));
    }

    private function calculateInternal(Service $service, Source $source, int $participants, ?array $rules = null, ?array $manual = null, ?array $context = null): array
    {
        if ($participants < 1) throw new InvalidArgumentException('Los participantes deben ser un entero positivo.');
        $selected = $rules ?? [];
        $ids = [];
        foreach ($selected as $rule) {
            if (in_array($rule->id, $ids, true)) {
                throw new InvalidArgumentException('Reglas duplicadas.');
            }
            $ids[] = $rule->id;
            if (($reason = (new CommercialRuleEligibilityService())->reason($rule, array_merge($context ?? [], compact('service', 'source', 'participants')))) !== null) {
                throw new InvalidArgumentException(sprintf('Regla no elegible [%s]: %s', $rule->id ?? 'sin-id', $reason));
            }
        }
        $ordinary = $this->ordinary($service, $source, $participants);
        $tariffs = array_values(array_filter($selected, fn ($r) => $r->type === CommercialRuleType::Tarifa));
        if (count($tariffs) > 1) throw new InvalidArgumentException('Solo puede aplicarse una tarifa sustitutiva.');
        $promos = array_values(array_filter($selected, fn ($r) => $r->type === CommercialRuleType::Promocion));
        if (count($selected) > 1 && collect($selected)->contains(fn ($r) => ! $r->stackable)) {
            throw new InvalidArgumentException('Todas las reglas combinadas deben ser acumulables.');
        }
        $current = $ordinary ?? 0;
        $applied = [];
        $warnings = [];
        if ($tariffs) {
            $before = $current;
            $current = $this->amount($tariffs[0], $participants);
            $applied[] = ['rule' => $tariffs[0], 'before' => $before, 'after' => $current];
            if ($ordinary !== null && $current > $ordinary) $warnings[] = 'La tarifa supera el precio ordinario.';
        }
        $percentage = array_values(array_filter($promos, fn ($r) => $r->mode === CommercialRuleMode::DescuentoPorcentual));
        $fixed = array_values(array_filter($promos, fn ($r) => $r->mode !== CommercialRuleMode::DescuentoPorcentual));
        $sort = fn (&$items) => usort($items, fn ($a, $b) => [$a->priority, $a->id] <=> [$b->priority, $b->id]);
        $sort($percentage);
        $sort($fixed);
        foreach (array_merge($percentage, $fixed) as $rule) {
            if ($ordinary === null && ! $tariffs) throw new InvalidArgumentException('Precio ordinario no configurado.');
            $before = $current;
            $current = $this->discount($rule, $current, $participants);
            $applied[] = ['rule' => $rule, 'before' => $before, 'after' => $current];
        }
        if ($manual) {
            if (! ($manual['authorized'] ?? false)) throw new InvalidArgumentException('Descuento manual no autorizado.');
            if ($selected && collect($selected)->contains(fn ($r) => ! $r->stackable)) {
                throw new InvalidArgumentException('El descuento manual requiere reglas acumulables.');
            }
            if (array_key_exists('custom_price', $manual)) {
                if ($selected || array_key_exists('type', $manual) || array_key_exists('value', $manual)) throw new InvalidArgumentException('El precio personalizado es incompatible con reglas comerciales y descuentos manuales.');
                if (! is_string($manual['custom_price']) || ! preg_match('/^\d+(?:\.\d{1,4})?$/', $manual['custom_price'])) throw new InvalidArgumentException('El precio personalizado no es válido.');
                $before = $current;
                $current = $this->money((string) $manual['custom_price']);
                $applied[] = ['rule' => 'custom_price', 'before' => $before, 'after' => $current];
            }
            if (array_key_exists('type', $manual) || array_key_exists('value', $manual)) {
                if (! array_key_exists('type', $manual) || ! array_key_exists('value', $manual)) throw new InvalidArgumentException('El descuento manual está incompleto.');
                if (! in_array($manual['type'], ['fixed', 'percentage'], true)) throw new InvalidArgumentException('La modalidad del descuento manual no es válida.');
                if (! is_string($manual['value']) || ! preg_match('/^\d+(?:\.\d{1,4})?$/', $manual['value'])) throw new InvalidArgumentException('El valor del descuento manual no es válido.');
                if ($manual['type'] === 'percentage' && $this->percentageBasis($manual['value']) > 10000) throw new InvalidArgumentException('El porcentaje debe estar entre 0 y 100.');
                $before = $current;
                $current = $this->manual($current, $manual);
                $applied[] = ['rule' => 'manual', 'before' => $before, 'after' => $current];
            }
        }
        if ($ordinary === null && ! $tariffs && ! array_key_exists('custom_price', $manual ?? [])) throw new InvalidArgumentException('Precio ordinario no configurado.');
        return ['ordinary' => $ordinary === null ? null : number_format($ordinary / 100, 2, '.', ''), 'final' => number_format($current / 100, 2, '.', ''), 'applied' => $applied, 'warnings' => $warnings];
    }

    private function ordinary(Service $service, Source $source, int $participants): ?int
    {
        $pivot = $source->services()->whereKey($service)->first()?->pivot;
        $value = $pivot?->price ?? $service->price;
        if ($value === null) return null;
        $cents = $this->money((string) $value);
        $mode = $pivot?->pricing_mode ?? $service->pricing_mode ?? 'fixed_booking';
        return $mode === 'fixed_booking' ? $cents : $cents * $participants;
    }
    private function amount($rule, int $participants): int { $cents = $this->money((string) $rule->value); return $rule->mode === CommercialRuleMode::PrecioParticipante ? $cents * $participants : $cents; }
    private function discount($rule, int $current, int $participants): int { return match ($rule->mode) { CommercialRuleMode::DescuentoPorcentual => $this->percent($current, (string) $rule->value), CommercialRuleMode::DescuentoFijoParticipante => max(0, $current - $this->money((string) $rule->value) * $participants), default => max(0, $current - $this->money((string) $rule->value)), }; }
    private function manual(int $current, array $manual): int { return ($manual['type'] ?? 'fixed') === 'percentage' ? $this->percent($current, (string) $manual['value']) : max(0, $current - $this->money((string) $manual['value'])); }
    private function percent(int $cents, string $value): int { $basis = $this->percentageBasis($value); if ($basis > 10000) throw new InvalidArgumentException('El porcentaje debe estar entre 0 y 100.'); return intdiv($cents * (10000 - $basis) + 5000, 10000); }
    private function percentageBasis(string $value): int { if (! preg_match('/^\d+(?:\.(?:\d{1,2}0*))?$/', $value)) throw new InvalidArgumentException('El porcentaje debe tener como máximo dos decimales significativos.'); [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, ''); return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0'); }
    private function money(string $value): int { if (! preg_match('/^\d+(?:\.(?:\d{1,2}0*))?$/', $value)) throw new InvalidArgumentException('El importe debe tener como máximo dos decimales significativos.'); [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, ''); return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0'); }
}
