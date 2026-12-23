<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Concerns\HandlesBookingValidation;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Schemas\BookingCalendarOverride;
use App\Services\BookingScheduler;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Filament\Notifications\Notification;

class CreateBooking extends CreateRecord
{
    use HandlesBookingValidation;

    protected static ?string $title = 'Crear reserva';

    protected static string $resource = BookingResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $scheduler = app(BookingScheduler::class);
        $reason = BookingCalendarOverride::takeReason($data);

        $raw = $this->form->getRawState();
        $commercialRuleIds = array_values(array_filter(array_map('intval', (array) ($raw['commercial_rule_ids'] ?? []))));
        if ($commercialRuleIds !== []) {
            throw ValidationException::withMessages(['commercial_rule_ids' => 'La aplicación de tarifas y promociones en reservas todavía no está disponible. Guarda la reserva sin condiciones comerciales.']);
        }
        foreach (['economic_custom_enabled', 'economic_custom_amount', 'economic_discount_enabled', 'economic_discount_type', 'economic_discount_value', 'economic_reason', 'economic_changed', 'economic_recalculate'] as $field) {
            unset($data[$field]);
        }
        return $this->runBookingOperation(fn () => $scheduler->createManual(
            $scheduler->formData($data), actor: auth()->user(), calendarOverrideReason: $reason,
            economic: [
                'custom_enabled' => $raw['economic_custom_enabled'] ?? false,
                'custom_amount' => $raw['economic_custom_amount'] ?? null,
                'discount_enabled' => $raw['economic_discount_enabled'] ?? false,
                'discount_type' => $raw['economic_discount_type'] ?? null,
                'discount_value' => $raw['economic_discount_value'] ?? null,
                'reason' => $raw['economic_reason'] ?? null,
            ],
        ));
    }

    protected function onValidationError(ValidationException $exception): void
    {
        Notification::make()->title('No se pudo guardar la reserva')
            ->body(collect($exception->errors())->flatten()->implode(' '))
            ->danger()->send();
    }
}
