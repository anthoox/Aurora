<?php
namespace App\Services;
use App\Models\Service;
use App\Models\ServicePricingTier;
use App\Models\Source;
use InvalidArgumentException;

final class BookingPriceCalculator
{
    public function calculate(Service $service, ?Source $source, int $participants): array
    {
        $pivot = $source?->services()->whereKey($service)->first()?->pivot;
        $mode = $pivot?->pricing_mode ?: ($service->pricing_mode ?: 'fixed_booking');
        $tiers = [];
        if ($mode === 'tiered') {
            $query = ServicePricingTier::query()->where('service_id', $service->getKey());
            $tiers = $query->where('source_id', $pivot?->pricing_mode === 'tiered' ? $source?->getKey() : null)->orderBy('min_participants')->get()->all();
        }
        return $this->calculateValues($pivot?->price ?? $service->price, $mode, $participants, $tiers);
    }

    public function calculateDraft(array $configuration, int $participants): array
    {
        return $this->calculateValues($configuration['price'] ?? null, $configuration['pricing_mode'] ?? null, $participants, $configuration['pricingTiers'] ?? []);
    }

    private function calculateValues(mixed $base, mixed $mode, int $participants, array $tiers): array
    {
        $this->validate($base, $mode, $participants, $tiers);
        $baseCents = $this->toCents((string) $base);
        $total = $mode === 'fixed_booking' ? $baseCents : $baseCents * $participants;
        $tier = collect($tiers)->first(fn ($tier): bool => $this->tierMatches($tier, $participants));
        if ($mode === 'tiered' && $tier) {
            $type = $this->value($tier, 'type'); $amount = (string) $this->value($tier, 'amount');
            $total = $type === 'fixed_group' ? $this->toCents($amount) : $this->roundCents($total * (10000 - $this->toScale($amount, 2)) / 10000);
        }
        return ['base_amount'=>number_format($baseCents/100,2,'.',''),'mode'=>$mode,'tier'=>$tier,'total_amount'=>number_format($total/100,2,'.','')];
    }

    private function validate(mixed $base, mixed $mode, int $participants, array $tiers): void
    {
        if (! in_array($mode, ['per_participant','fixed_booking','tiered'], true) || $base === null || ! preg_match('/^\d+(?:\.\d{1,4})?$/', (string) $base) || $participants < 1) throw new InvalidArgumentException('La configuración económica es inválida.');
        $ranges = [];
        foreach ($tiers as $tier) {
            $min=(int)$this->value($tier,'min_participants'); $max=$this->value($tier,'max_participants'); $type=$this->value($tier,'type'); $amount=(string)$this->value($tier,'amount');
            if ($min<1 || ($max!==null && (int)$max<$min) || !in_array($type,['fixed_group','percentage_discount'],true) || !preg_match('/^\d+(?:\.\d{1,4})?$/',$amount) || ($type==='percentage_discount' && $this->toScale($amount,2)>10000)) throw new InvalidArgumentException('La configuración de tramos es inválida.');
            foreach($ranges as [$oldMin,$oldMax]) if($min <= ($oldMax ?? PHP_INT_MAX) && ($max ?? PHP_INT_MAX) >= $oldMin) throw new InvalidArgumentException('Los tramos no pueden solaparse.');
            $ranges[] = [$min,$max];
        }
    }
    private function tierMatches(mixed $tier,int $participants): bool { $min=(int)$this->value($tier,'min_participants'); $max=$this->value($tier,'max_participants'); return $min <= $participants && ($max===null || (int)$max >= $participants); }
    private function value(mixed $item,string $key): mixed { return is_array($item) ? ($item[$key] ?? null) : $item->{$key}; }
    private function toCents(string $value): int { return $this->toScale($value,2); }
    private function toScale(string $value,int $scale): int { [$whole,$fraction]=array_pad(explode('.', $value,2),2,''); return ((int)$whole*(10**$scale))+(int)str_pad(substr($fraction,0,$scale),$scale,'0'); }
    private function roundCents(float $value): int { return (int)floor($value+0.5); }
}
