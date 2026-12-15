<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ServicePricingTier extends Model
{
    protected $fillable = ['service_id', 'source_id', 'min_participants', 'max_participants', 'type', 'amount'];
    protected $casts = ['min_participants' => 'integer', 'max_participants' => 'integer', 'amount' => 'decimal:4'];
    protected static function booted(): void
    {
        static::saving(function (self $tier): void {
            if ($tier->min_participants < 1 || ($tier->max_participants !== null && $tier->max_participants < $tier->min_participants)
                || ! in_array($tier->type, ['fixed_group', 'percentage_discount'], true)
                || (float) $tier->amount < 0 || ($tier->type === 'percentage_discount' && (float) $tier->amount > 100)) {
                throw ValidationException::withMessages(['amount' => 'El tramo de tarificación no es válido.']);
            }
            $overlapQuery = static::query()->where('service_id', $tier->service_id)
                ->when($tier->source_id === null, fn ($q) => $q->whereNull('source_id'), fn ($q) => $q->where('source_id', $tier->source_id))
                ->when($tier->exists, fn ($q) => $q->where($tier->getKeyName(), '<>', $tier->getKey()));
            $overlap = $overlapQuery->get()->contains(fn (self $other): bool =>
                $tier->min_participants <= ($other->max_participants ?? PHP_INT_MAX)
                    && ($tier->max_participants ?? PHP_INT_MAX) >= $other->min_participants);
            if ($overlap) throw ValidationException::withMessages(['min_participants' => 'Los tramos no pueden solaparse.']);
        });
    }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function source(): BelongsTo { return $this->belongsTo(Source::class); }
}
