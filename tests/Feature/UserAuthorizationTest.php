<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\UserAdministrationService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class UserAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_manage_users(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');
        $manager = User::factory()->create()->assignRole('manager');
        $target = User::factory()->create()->assignRole('operator');

        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($admin)->allows('create', User::class));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $target));
        $this->assertFalse(Gate::forUser($manager)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($manager)->allows('create', User::class));
        $this->actingAs($admin);
        $this->assertTrue(UserResource::canAccess());
        $this->actingAs($manager);
        $this->assertFalse(UserResource::canAccess());
    }

    public function test_last_admin_cannot_be_deleted_or_demoted_and_self_delete_is_denied(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');
        $operator = User::factory()->create()->assignRole('operator');

        $this->assertFalse(Gate::forUser($admin)->allows('delete', $admin));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $admin->fresh()));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $operator));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $admin));
    }

    public function test_manager_and_operator_cannot_access_user_management(): void
    {
        $this->seed(RolesSeeder::class);
        foreach (['manager', 'operator'] as $role) {
            $user = User::factory()->create()->assignRole($role);
            $this->assertFalse(Gate::forUser($user)->allows('viewAny', User::class));
            $this->assertFalse(Gate::forUser($user)->allows('create', User::class));
        }
    }

    public function test_an_admin_can_delete_another_admin_when_one_remains(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');
        $other = User::factory()->create()->assignRole('admin');

        $this->assertTrue(Gate::forUser($admin)->allows('delete', $other));
    }

    public function test_transactional_service_rechecks_last_admin_before_role_change(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UserAdministrationService::class)->syncRole($admin, $admin, 'manager');
    }
}
