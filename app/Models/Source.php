<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Source extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'api_token',
        'is_active',
        'slot_interval_minutes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'slot_interval_minutes' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $source): void {
            $source->slot_interval_minutes ??= config('bookings.default_slot_interval_minutes');

            if (! in_array($source->slot_interval_minutes, config('bookings.allowed_slot_intervals'), true)) {
                throw ValidationException::withMessages([
                    'slot_interval_minutes' => 'El intervalo entre reservas no es válido.',
                ]);
            }
        });
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)
            ->withPivot([
                'description',
                'price',
                'pricing_mode',
                'duration_minutes',
                'is_active',
            ])
            ->withTimestamps();
    }

    /**
     * Leads que han entrado a través de esta web.
     */
    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function openingHours(): HasMany
    {
        return $this->hasMany(SourceOpeningHour::class);
    }

    public function availabilityExceptions(): HasMany
    {
        return $this->hasMany(SourceAvailabilityException::class);
    }

    public function pricingTiers(): HasMany
    {
        return $this->hasMany(ServicePricingTier::class);
    }
    public function commercialRules(): BelongsToMany { return $this->belongsToMany(CommercialRule::class); }
}
