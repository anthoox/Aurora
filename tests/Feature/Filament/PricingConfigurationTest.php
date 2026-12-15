<?php

namespace Tests\Feature\Filament;

use App\Models\Service;
use App\Models\Source;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_create_and_edit_pages_render_the_pricing_form(): void
    {
        $this->seed(RolesSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('manager'));
        $service = Service::create(['name' => 'Servicio visual', 'price' => '20.00', 'pricing_mode' => 'per_participant']);

        $this->get('/admin/services/create')->assertOk();
        $this->get('/admin/services/'.$service->getKey().'/edit')->assertOk();
    }

    public function test_source_edit_page_renders_service_pricing_configuration(): void
    {
        $this->seed(RolesSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $source = Source::create(['name' => 'Web visual', 'slug' => 'web-visual', 'api_token' => 'visual-token', 'is_active' => true]);

        $this->get('/admin/sources/'.$source->getKey().'/edit')->assertOk();
    }
}
