<?php
namespace App\Policies;
use App\Models\CommercialRule; use App\Models\User; use App\Support\CrmPermissions;
class CommercialRulePolicy { public function viewAny(User $user): bool { return $user->can(CrmPermissions::VIEW_COMMERCIAL_RULES); } public function view(User $user, CommercialRule $rule): bool { return $this->viewAny($user); } public function create(User $user): bool { return $user->can(CrmPermissions::MANAGE_COMMERCIAL_RULES); } public function update(User $user, CommercialRule $rule): bool { return $this->create($user); } public function delete(User $user, CommercialRule $rule): bool { return $this->create($user); } }
