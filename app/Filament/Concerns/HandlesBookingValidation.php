<?php

namespace App\Filament\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;

trait HandlesBookingValidation
{
    protected function runBookingOperation(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (ValidationException|AuthorizationException $exception) {
            Notification::make()->title('No se pudo guardar la reserva')
                ->body($exception instanceof ValidationException
                    ? collect($exception->errors())->flatten()->implode(' ')
                    : $exception->getMessage())
                ->danger()->send();
            throw $exception;
        }
    }
}
