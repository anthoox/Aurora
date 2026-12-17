<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingEconomicSnapshot;
use App\Models\Service;
use App\Models\Source;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingEconomicService
{
    public function modify(Booking $booking, User $actor, ?string $customAmount, ?string $discountType, ?string $discountValue, ?string $reason, bool $recalculate = false): BookingEconomicSnapshot
    {
        return DB::transaction(function () use ($booking, $actor, $customAmount, $discountType, $discountValue, $reason, $recalculate): BookingEconomicSnapshot {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->getKey());
            Gate::forUser($actor->fresh())->authorize('manageBookingEconomics');
            if (! $locked->canBeEdited()) throw ValidationException::withMessages(['booking' => 'La reserva no admite modificaciones económicas.']);
            if (! filled($reason)) throw ValidationException::withMessages(['reason' => 'El motivo es obligatorio.']);
            $current = $locked->economicSnapshots()->where('is_current', true)->first();
            if (! $current) throw ValidationException::withMessages(['booking' => 'La reserva no tiene una instantánea económica calculada.']);
            $catalog = $recalculate ? $this->catalogConditions($locked) : ['base_amount' => $current->base_amount, 'pricing_mode' => $current->pricing_mode, 'tier_snapshot' => $current->tier_snapshot, 'catalog_amount' => $current->catalog_amount ?? $current->final_amount];
            $catalogAmount = (string) $catalog['catalog_amount'];
            if ($recalculate && $customAmount === null && $discountType === null && $discountValue === null
                && (string) $current->catalog_amount === $catalogAmount
                && (string) $current->base_amount === (string) $catalog['base_amount']
                && $current->pricing_mode === $catalog['pricing_mode']) {
                return $current;
            }
            if ($customAmount !== null && ! preg_match('/^\d+(?:\.\d{1,2})?$/', $customAmount)) throw ValidationException::withMessages(['custom_amount' => 'El precio personalizado no es válido.']);
            if ($discountType !== null && ! in_array($discountType, ['fixed', 'percentage'], true)) throw ValidationException::withMessages(['discount_type' => 'El tipo de descuento no es válido.']);
            if ($discountValue !== null && (! preg_match('/^\d+(?:\.\d{1,4})?$/', $discountValue) || ($discountType === 'percentage' && (float) $discountValue > 100))) throw ValidationException::withMessages(['discount_value' => 'El descuento no es válido.']);
            $base = $customAmount ?? $catalogAmount; $baseCents = $this->cents($base);
            $discountCents = match ($discountType) { 'fixed' => $this->cents((string) $discountValue), 'percentage' => (int) floor($baseCents * (100 - (float) $discountValue) / 100 + .5), default => $baseCents };
            if ($discountType === 'fixed' && $discountCents > $baseCents) throw ValidationException::withMessages(['discount_value' => 'El descuento supera el importe.']);
            $finalCents = $discountType === 'fixed' ? $baseCents - $discountCents : $discountCents;
            $discountAmount = $discountType ? ($discountType === 'fixed' ? $discountCents : $baseCents - $finalCents) : 0;
            $values = ['currency'=>$current->currency,'participants_count'=>$current->participants_count,'base_amount'=>$catalog['base_amount'],'pricing_mode'=>$catalog['pricing_mode'],'source_id'=>$current->source_id,'tier_snapshot'=>$catalog['tier_snapshot'],'standard_amount'=>$current->standard_amount,'catalog_amount'=>$catalogAmount,'custom_amount'=>$customAmount,'discount_type'=>$discountType,'discount_value'=>$discountValue,'discount_amount'=>number_format($discountAmount/100,2,'.',''),'final_amount'=>number_format($finalCents/100,2,'.',''),'modified_by'=>$actor->getKey(),'modification_reason'=>$reason,'calculated_at'=>Carbon::now()];
            $compare = ['currency','participants_count','base_amount','pricing_mode','source_id','tier_snapshot','catalog_amount','custom_amount','discount_type','discount_value','discount_amount','final_amount'];
            if ($current->only($compare) == collect($values)->only($compare)->all()) return $current;
            $locked->economicSnapshots()->where('is_current', true)->update(['is_current' => false, 'current_booking_key' => null]);
            return $locked->economicSnapshots()->create(['is_current' => true, 'current_booking_key' => $locked->getKey()] + $values);
        });
    }

    private function catalogConditions(Booking $booking): array
    {
        $result = app(BookingPriceCalculator::class)->calculate(Service::findOrFail($booking->service_id), Source::findOrFail($booking->source_id), (int) $booking->participants_count);
        return ['base_amount'=>$result['base_amount'],'pricing_mode'=>$result['mode'],'tier_snapshot'=>$result['tier']?->toArray(),'catalog_amount'=>$result['total_amount']];
    }

    private function cents(string $value): int { [$whole,$fraction]=array_pad(explode('.',$value,2),2,''); return ((int)$whole*100)+(int)str_pad(substr($fraction,0,2),2,'0'); }

    public function snapshot(Booking $booking, ?User $actor = null, ?string $reason = null): ?BookingEconomicSnapshot
    {
        if (! $booking->service_id || ! $booking->source_id || ! $booking->participants_count) return null;
        return DB::transaction(function () use ($booking, $actor, $reason): ?BookingEconomicSnapshot {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->getKey());
            $service = Service::findOrFail($locked->service_id);
            $source = Source::findOrFail($locked->source_id);
            $pivot = $source->services()->whereKey($service)->first()?->pivot;
            if ($service->price === null && $pivot?->price === null) return null;
            $catalog = $this->catalogConditions($locked); $current = $locked->economicSnapshots()->where('is_current', true)->first();
            $signature = [$locked->participants_count,$locked->service_id,$locked->source_id,$catalog['pricing_mode'],$catalog['base_amount'],$catalog['catalog_amount'],$catalog['tier_snapshot']];
            $currentSignature = $current ? [$current->participants_count,$locked->service_id,$current->source_id,$current->pricing_mode,$current->base_amount,$current->catalog_amount ?? $current->final_amount,$current->tier_snapshot] : null;
            if ($current && $signature === $currentSignature) return $current;
            $locked->economicSnapshots()->where('is_current', true)->update(['is_current' => false, 'current_booking_key' => null]);
            return $locked->economicSnapshots()->create(['is_current'=>true,'current_booking_key'=>$locked->getKey(),'currency'=>'EUR','participants_count'=>$locked->participants_count,'base_amount'=>$catalog['base_amount'],'pricing_mode'=>$catalog['pricing_mode'],'source_id'=>$locked->source_id,'tier_snapshot'=>$catalog['tier_snapshot'],'standard_amount'=>$catalog['catalog_amount'],'catalog_amount'=>$catalog['catalog_amount'],'final_amount'=>$catalog['catalog_amount'],'modified_by'=>$actor?->getKey(),'modification_reason'=>$reason,'calculated_at'=>Carbon::now()]);
        });
    }
}
