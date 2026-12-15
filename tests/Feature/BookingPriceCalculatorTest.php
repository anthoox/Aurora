<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\ServicePricingTier;
use App\Models\Source;
use App\Services\BookingPriceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingPriceCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_per_participant_and_fixed_booking_modes(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => 20, 'pricing_mode' => 'per_participant']);
        $calculator = app(BookingPriceCalculator::class);
        $this->assertSame('60.00', $calculator->calculate($service, null, 3)['total_amount']);
        $service->update(['pricing_mode' => 'fixed_booking']);
        $this->assertSame('20.00', $calculator->calculate($service, null, 3)['total_amount']);
    }

    public function test_tiers_and_source_override_are_precise(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => 20, 'pricing_mode' => 'tiered']);
        $source = Source::create(['name' => 'Web', 'slug' => 'web', 'api_token' => 'token', 'is_active' => true]);
        $service->sources()->attach($source, ['price' => 18, 'pricing_mode' => 'tiered']);
        ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 10, 'max_participants' => 15, 'type' => 'fixed_group', 'amount' => 150]);
        ServicePricingTier::create(['service_id' => $service->id, 'source_id' => $source->id, 'min_participants' => 16, 'type' => 'percentage_discount', 'amount' => 30]);
        $result = app(BookingPriceCalculator::class)->calculate($service, $source, 16);
        $this->assertSame('201.60', $result['total_amount']);
        $this->assertSame('percentage_discount', $result['tier']->type);
    }

    public function test_overlapping_tiers_are_rejected(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => 20, 'pricing_mode' => 'tiered']);
        ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 10, 'max_participants' => 15, 'type' => 'fixed_group', 'amount' => 150]);
        $this->expectException(ValidationException::class);
        ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 15, 'max_participants' => 20, 'type' => 'fixed_group', 'amount' => 200]);
    }

    public function test_tier_boundaries_and_no_applicable_tier_fall_back_to_base(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => '12.35', 'pricing_mode' => 'tiered']);
        ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 2, 'max_participants' => 4, 'type' => 'fixed_group', 'amount' => '40.00']);
        $calculator = app(BookingPriceCalculator::class);
        $this->assertSame('40.00', $calculator->calculate($service, null, 2)['total_amount']);
        $this->assertSame('40.00', $calculator->calculate($service, null, 4)['total_amount']);
        $this->assertSame('61.75', $calculator->calculate($service, null, 5)['total_amount']);
    }

    public function test_invalid_participants_and_unconfigured_price_are_rejected_but_zero_is_valid(): void
    {
        $zero = Service::create(['name' => 'Gratis', 'price' => '0.00', 'pricing_mode' => 'fixed_booking']);
        $this->assertSame('0.00', app(BookingPriceCalculator::class)->calculate($zero, null, 1)['total_amount']);
        $missing = Service::create(['name' => 'Sin precio', 'price' => null, 'pricing_mode' => 'fixed_booking']);
        $this->expectException(\InvalidArgumentException::class);
        app(BookingPriceCalculator::class)->calculate($missing, null, 1);
    }

    public function test_invalid_participants_are_rejected(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => 10, 'pricing_mode' => 'fixed_booking']);
        $this->expectException(\InvalidArgumentException::class);
        app(BookingPriceCalculator::class)->calculate($service, null, 0);
    }

    public function test_negative_prices_and_invalid_percentages_are_rejected(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => 10, 'pricing_mode' => 'tiered']);
        try {
            ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 2, 'type' => 'percentage_discount', 'amount' => 101]);
            $this->fail('Se esperaba rechazar el porcentaje.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 2, 'type' => 'fixed_group', 'amount' => -1]);
    }

    public function test_general_configuration_is_inherited_when_origin_has_no_override(): void
    {
        $service = Service::create(['name' => 'Servicio', 'price' => '19.99', 'pricing_mode' => 'per_participant']);
        $source = Source::create(['name' => 'Web', 'slug' => 'web-inherit', 'api_token' => 'token-inherit', 'is_active' => true]);
        $service->sources()->attach($source, ['price' => null, 'pricing_mode' => null]);
        $result = app(BookingPriceCalculator::class)->calculate($service, $source, 3);
        $this->assertSame('59.97', $result['total_amount']);
        $this->assertSame('per_participant', $result['mode']);
    }

    public function test_decimal_discount_uses_deterministic_cents_rounding(): void
    {
        $service = Service::create(['name' => 'Preciso', 'price' => '19.99', 'pricing_mode' => 'tiered']);
        ServicePricingTier::create(['service_id' => $service->id, 'min_participants' => 1, 'type' => 'percentage_discount', 'amount' => '12.50']);
        $this->assertSame('17.49', app(BookingPriceCalculator::class)->calculate($service, null, 1)['total_amount']);
    }

    public function test_draft_configuration_calculates_without_persisting_a_service(): void
    {
        $before = Service::count();
        $result = app(BookingPriceCalculator::class)->calculateDraft([
            'price' => '20.00', 'pricing_mode' => 'tiered', 'pricingTiers' => [[
                'min_participants' => 10, 'max_participants' => null,
                'type' => 'percentage_discount', 'amount' => '25',
            ]],
        ], 10);
        $this->assertSame('150.00', $result['total_amount']);
        $this->assertSame($before, Service::count());
    }
}
