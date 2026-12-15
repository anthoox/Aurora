<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Source;
use App\Models\ServicePricingTier;
use InvalidArgumentException;

final class BookingPriceCalculator
{
    public function calculateDraft(array $configuration, int $participants): array
    {
        $base = $configuration['price'] ?? null;
        $mode = $configuration['pricing_mode'] ?? null;
        if ($base === null || $base === '' || $mode === null) {
            throw new InvalidArgumentException('La configuración económica está incompleta.');
        }
        $baseCents = $this->toCents((string) $base);
        if ($baseCents < 0 || $participants < 1) throw new InvalidArgumentException('La configuración económica no es válida.');
        $totalCents = $mode === 'fixed_booking' ? $baseCents : $baseCents * $participants;
        $tier = collect($configuration['pricingTiers'] ?? [])->first(function (array $tier) use ($participants): bool {
            return (int) ($tier['min_participants'] ?? 0) <= $participants
                && (($tier['max_participants'] ?? null) === null || (int) $tier['max_participants'] >= $participants);
        });
        if ($mode === 'tiered' && $tier) {
            $totalCents = ($tier['type'] ?? null) === 'fixed_group'
                ? $this->toCents((string) ($tier['amount'] ?? 0))
                : intdiv($totalCents * (10000 - $this->toScale((string) ($tier['amount'] ?? 0), 2)), 10000);
        }
        return ['base_amount' => number_format($baseCents / 100, 2, '.', ''), 'mode' => $mode,
            'tier' => $tier ? (object) $tier : null, 'total_amount' => number_format($totalCents / 100, 2, '.', '')];
    }

    public function calculate(Service $service, ?Source $source, int $participants): array
    {
        if ($participants < 1) {
            throw new InvalidArgumentException('El número de participantes debe ser positivo.');
        }

        $pivot = $source?->services()->whereKey($service)->first()?->pivot;
        $mode = $pivot?->pricing_mode ?: ($service->pricing_mode ?: 'fixed_booking');
        $base = $pivot?->price ?? $service->price;
        if ($base === null || (float) $base < 0) {
            throw new InvalidArgumentException('El precio base no es válido.');
        }

        $baseCents = $this->toCents((string) $base);
        $totalCents = match ($mode) {
            'fixed_booking' => $baseCents,
            'per_participant', 'tiered' => $baseCents * $participants,
            default => throw new InvalidArgumentException('La modalidad de tarificación no es válida.'),
        };
        $tier = null;
        if ($mode === 'tiered') {
            $tier = ServicePricingTier::query()->where('service_id', $service->getKey())
                ->where(fn ($q) => $q->whereNull('source_id')->orWhere('source_id', $source?->getKey()))
                ->where('min_participants', '<=', $participants)
                ->where(fn ($q) => $q->whereNull('max_participants')->orWhere('max_participants', '>=', $participants))
                ->orderByDesc('source_id')->orderByDesc('min_participants')->first();
            if ($tier) {
                $totalCents = $tier->type === 'fixed_group'
                    ? $this->toCents((string) $tier->amount)
                    : intdiv($totalCents * (10000 - $this->toScale((string) $tier->amount, 2)), 10000);
            }
        }

        return ['base_amount' => number_format($baseCents / 100, 2, '.', ''), 'mode' => $mode,
            'tier' => $tier, 'total_amount' => number_format($totalCents / 100, 2, '.', '')];
    }

    private function toCents(string $value): int
    {
        return $this->toScale($value, 2);
    }

    private function toScale(string $value, int $scale): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');
        return ((int) $whole * (10 ** $scale)) + (int) $fraction;
    }
}
