<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CommercialRule;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Source;
use App\Models\User;
use App\Services\BookingEconomicService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingCommercialPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed(RolesSeeder::class);
        $service = Service::create(['name' => 'Servicio comercial', 'price' => '20.00', 'pricing_mode' => 'per_participant']);
        $source = Source::create(['name' => 'Origen comercial', 'slug' => 'commercial', 'api_token' => 'commercial-token', 'is_active' => true]);
        $service->sources()->attach($source, ['price' => null, 'pricing_mode' => null, 'is_active' => true]);
        $customer = Customer::create(['first_name' => 'Cliente', 'last_name' => 'Comercial', 'email' => 'commercial-persistence@example.test']);
        $booking = Booking::create([
            'customer_id' => $customer->id, 'service_id' => $service->id, 'source_id' => $source->id,
            'booking_mode' => 'date_only', 'requested_date' => now()->addDays(3)->toDateString(),
            'status' => 'pendiente', 'participants_count' => 5,
        ]);
        $actor = User::create(['name' => 'Gestor comercial', 'email' => 'commercial-manager@example.test', 'password' => 'secret'])->assignRole('manager');

        return compact('service', 'source', 'booking', 'actor');
    }

    private function rule(array $attributes = []): CommercialRule
    {
        return CommercialRule::create(array_merge([
            'name' => 'Descuento grupo', 'type' => 'promocion', 'mode' => 'percentage_discount', 'value' => '10.00',
            'all_services' => true, 'all_sources' => true, 'enabled' => true, 'stackable' => true,
        ], $attributes));
    }

    public function test_persists_one_snapshot_and_each_applied_rule_with_original_conditions(): void
    {
        $fixture = $this->fixture();
        $rule = $this->rule();
        $snapshot = app(BookingEconomicService::class)->snapshotWithCommercialRules($fixture['booking'], [$rule->id], $fixture['actor']);

        $this->assertSame('100.00', $snapshot->standard_amount);
        $this->assertSame('90.00', $snapshot->final_amount);
        $this->assertSame(1, $snapshot->commercialRules()->count());
        $this->assertSame('Descuento grupo', $snapshot->commercialRules()->first()->rule_name);
        $this->assertTrue($snapshot->commercialRules()->first()->conditions['all_services']);
        $this->assertSame(1, $fixture['booking']->economicSnapshots()->where('is_current', true)->count());
    }

    public function test_rejects_duplicate_or_manipulated_rule_ids_without_writing(): void
    {
        $fixture = $this->fixture();
        $rule = $this->rule();
        $service = app(BookingEconomicService::class);
        $this->expectException(ValidationException::class);
        try {
            $service->snapshotWithCommercialRules($fixture['booking'], [$rule->id, $rule->id], $fixture['actor']);
        } finally {
            $this->assertDatabaseCount('booking_economic_snapshots', 0);
        }
    }

    public function test_rejects_actor_without_permission_and_disabled_rule(): void
    {
        $fixture = $this->fixture();
        $operator = User::create(['name' => 'Sin permiso', 'email' => 'commercial-no-permission@example.test', 'password' => 'secret']);
        $rule = $this->rule(['enabled' => false]);
        $this->expectException(ValidationException::class);
        app(BookingEconomicService::class)->snapshotWithCommercialRules($fixture['booking'], [$rule->id], $operator);
    }

    public function test_snapshot_keeps_rule_copy_after_rule_changes(): void
    {
        $fixture = $this->fixture();
        $rule = $this->rule(['value' => '5.00']);
        $snapshot = app(BookingEconomicService::class)->snapshotWithCommercialRules($fixture['booking'], [$rule->id], $fixture['actor']);
        $rule->update(['name' => 'Regla modificada', 'value' => '20.00']);
        $copy = $snapshot->commercialRules()->first();
        $this->assertSame('Descuento grupo', $copy->rule_name);
        $this->assertSame('5.0000', $copy->value);
    }

    public function test_fixed_participant_discount_and_special_tariff_use_real_calculation_order(): void
    {
        $fixture = $this->fixture();
        $discount = $this->rule(['name' => 'Cinco por persona', 'mode' => 'fixed_discount_participant', 'value' => '5.00']);
        $snapshot = app(BookingEconomicService::class)->snapshotWithCommercialRules($fixture['booking'], [$discount->id], $fixture['actor']);
        $this->assertSame('75.00', $snapshot->final_amount);
        $this->assertSame('100.00', $snapshot->commercialRules->first()->amount_before);
        $this->assertSame('75.00', $snapshot->commercialRules->first()->amount_after);
    }

    public function test_incompatible_rules_are_rejected_before_snapshot_write(): void
    {
        $fixture = $this->fixture();
        $tariff = $this->rule(['name' => 'Tarifa', 'type' => 'tarifa', 'mode' => 'fixed_booking', 'value' => '120.00', 'stackable' => false]);
        $promo = $this->rule(['name' => 'Promo', 'stackable' => false]);
        $this->expectException(\InvalidArgumentException::class);
        try {
            app(BookingEconomicService::class)->snapshotWithCommercialRules($fixture['booking'], [$tariff->id, $promo->id], $fixture['actor']);
        } finally {
            $this->assertDatabaseCount('booking_economic_snapshots', 0);
        }
    }
}
