<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Concerns\HandlesBookingValidation;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Schemas\BookingCalendarOverride;
use App\Filament\Schemas\BookingNoticeOverride;
use App\Services\BookingScheduler;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Filament\Notifications\Notification;

class EditBooking extends EditRecord
{
    use HandlesBookingValidation;

    protected static string $resource = BookingResource::class;

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        if (! $this->record->canBeEdited()) {
            abort(403, 'Esta reserva no se puede editar.');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->using(function (Model $record): bool {
                    $this->runBookingOperation(fn () => app(BookingScheduler::class)->delete($record, actor: auth()->user()));

                    return true;
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $scheduler = app(BookingScheduler::class);
        $raw = $this->form->getRawState();
        $snapshot = $record->currentEconomicSnapshot;
        $economicChanged = (bool) ($raw['economic_changed'] ?? false)
            || ($snapshot && (string) ($raw['economic_discount_type'] ?? '') !== (string) ($snapshot->discount_type ?? ''))
            || ($snapshot && (string) ($raw['economic_discount_value'] ?? '') !== (string) ($snapshot->discount_value ?? ''))
            || ($snapshot && (string) ($raw['economic_custom_amount'] ?? '') !== (string) ($snapshot->custom_amount ?? ''))
            || (($raw['economic_discount_enabled'] ?? false) !== ($snapshot?->discount_type !== null))
            || (($raw['economic_custom_enabled'] ?? false) !== ($snapshot?->custom_amount !== null));
        if (! BookingCalendarOverride::changesSchedule($data, $record)) {
            // A choice left in the form must not authorize a notes-only update.
            unset($data['authorize_calendar_override'], $data['calendar_override_reason']);
        }
        $reason = BookingCalendarOverride::takeReason($data);
        $noticeReason = BookingNoticeOverride::takeReason($data, $record);

        return $this->runBookingOperation(fn () => $scheduler->updateManual(
            $record, $scheduler->formData($data, $record), actor: auth()->user(), calendarOverrideReason: $reason,
            noticeOverrideReason: $noticeReason,
            economic: [
                'changed' => $economicChanged,
                'custom_amount' => ($raw['economic_custom_enabled'] ?? false) ? ($raw['economic_custom_amount'] ?? null) : null,
                'discount_type' => ($raw['economic_discount_enabled'] ?? false) ? ($raw['economic_discount_type'] ?? null) : null,
                'discount_value' => ($raw['economic_discount_enabled'] ?? false) ? ($raw['economic_discount_value'] ?? null) : null,
                'reason' => $raw['economic_reason'] ?? null,
                'recalculate' => (bool) ($raw['economic_recalculate'] ?? false),
            ],
        ));
    }

    protected function afterSave(): void
    {
        $this->record->refresh();
        $this->data['authorize_calendar_override'] = false;
        $this->data['calendar_override_reason'] = null;
        $this->data['authorize_notice_override'] = false;
        $this->data['notice_override_reason'] = null;
    }

    protected function afterFill(): void
    {
        $snapshot = $this->record->currentEconomicSnapshot;
        if (! $snapshot) {
            return;
        }
        $this->data['economic_custom_enabled'] = $snapshot->custom_amount !== null;
        $this->data['economic_custom_amount'] = $snapshot->custom_amount;
        $this->data['economic_discount_enabled'] = $snapshot->discount_type !== null;
        $this->data['economic_discount_type'] = $snapshot->discount_type;
        $this->data['economic_discount_value'] = $snapshot->discount_value;
        $this->data['economic_changed'] = false;
        $this->data['economic_recalculate'] = false;
    }

    protected function onValidationError(ValidationException $exception): void
    {
        Notification::make()->title('No se pudo guardar la reserva')
            ->body(collect($exception->errors())->flatten()->implode(' '))
            ->danger()->send();
    }
}
