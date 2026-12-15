<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use App\Services\UserAdministrationService;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $selectedRole = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->record->getRoleNames()->first();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->selectedRole = $this->form->getRawState()['role']
            ?? $this->record->getRoleNames()->first()
            ?? 'operator';

        if (! in_array($this->selectedRole, ['admin', 'manager', 'operator'], true)) {
            throw ValidationException::withMessages(['role' => 'El rol seleccionado no es válido.']);
        }

        if ($this->record->is(auth()->user())
            && $this->selectedRole !== $this->record->getRoleNames()->first()) {
            throw ValidationException::withMessages(['role' => 'No puedes modificar tu propio rol.']);
        }

        if ($this->record->hasRole('admin') && $this->selectedRole !== 'admin'
            && User::role('admin')->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'No se puede retirar el último administrador.']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        app(UserAdministrationService::class)->syncRole(
            auth()->user(), $this->record, $this->selectedRole ?? 'operator',
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn(): bool => UserResource::canDelete($this->record))
                ->process(fn (User $record) => app(UserAdministrationService::class)->delete(
                    auth()->user(), $record,
                )),
        ];
    }
}
