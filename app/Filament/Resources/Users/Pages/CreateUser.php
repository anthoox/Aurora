<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;
use App\Services\UserAdministrationService;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $selectedRole = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->selectedRole = $this->form->getRawState()['role'] ?? 'operator';

        if (! in_array($this->selectedRole, UserAdministrationService::ROLES, true)) {
            throw ValidationException::withMessages(['role' => 'El rol seleccionado no es válido.']);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->syncRoles([
            $this->selectedRole ?? 'operator',
        ]);
    }
}
