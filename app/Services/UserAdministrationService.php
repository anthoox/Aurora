<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserAdministrationService
{
    public const ROLES = ['admin', 'manager', 'operator'];

    public function delete(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target): void {
            $this->lockAdministrators();
            $actor->refresh();
            $target->refresh();

            abort_unless($actor->hasRole('admin') && $actor->isNot($target), 403);

            if ($target->hasRole('admin') && User::role('admin')->count() <= 1) {
                throw ValidationException::withMessages(['user' => 'No se puede eliminar el último administrador.']);
            }

            $target->delete();
        });
    }

    public function syncRole(User $actor, User $target, string $role): void
    {
        DB::transaction(function () use ($actor, $target, $role): void {
            $this->lockAdministrators();
            $actor->refresh();
            $target->refresh();

            abort_unless($actor->hasRole('admin'), 403);

            if (! in_array($role, self::ROLES, true)) {
                throw ValidationException::withMessages(['role' => 'El rol seleccionado no es válido.']);
            }

            if ($target->is($actor) && $target->getRoleNames()->first() !== $role) {
                throw ValidationException::withMessages(['role' => 'No puedes modificar tu propio rol.']);
            }

            if ($target->hasRole('admin') && $role !== 'admin' && User::role('admin')->count() <= 1) {
                throw ValidationException::withMessages(['role' => 'No se puede retirar el último administrador.']);
            }

            $target->syncRoles([$role]);
        });
    }

    private function lockAdministrators(): void
    {
        User::role('admin')->lockForUpdate()->get(['users.id']);
    }
}
