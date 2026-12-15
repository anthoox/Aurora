<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool { return $user->hasRole('admin'); }
    public function create(User $user): bool { return $user->hasRole('admin'); }
    public function update(User $user, User $target): bool { return $user->hasRole('admin'); }
    public function delete(User $user, User $target): bool
    {
        return $user->hasRole('admin') && $user->isNot($target)
            && ! ($target->hasRole('admin') && User::role('admin')->count() <= 1);
    }
    public function deleteAny(User $user): bool { return false; }
}
