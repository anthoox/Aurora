<?php
namespace Tests\Feature;

use App\Enums\CommercialRuleMode;
use App\Enums\CommercialRuleType;
use App\Models\CommercialRule;
use App\Models\Service;
use App\Models\Source;
use App\Services\CommercialRuleCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CommercialRuleCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private function pair(array $service = [], array $source = []): array
    {
        $s = Service::create(array_merge(['name' => 'Servicio', 'price' => '20', 'pricing_mode' => 'per_participant'], $service));
        $o = Source::create(array_merge(['name' => 'Origen', 'slug' => 'calc-'.uniqid(), 'api_token' => 'token-'.uniqid(), 'is_active' => true], $source));
        return [$s, $o];
    }
    private function rule(CommercialRuleType $type, CommercialRuleMode $mode, string $value, array $extra = []): CommercialRule
    {
        return CommercialRule::create(array_merge(['name' => uniqid('r'), 'type' => $type, 'mode' => $mode, 'value' => $value, 'enabled' => true, 'all_services' => true, 'all_sources' => true, 'stackable' => true], $extra));
    }
    public function test_ordinary_modes_and_source_price(): void
    {
        [$s, $o] = $this->pair(); $c = new CommercialRuleCalculator();
        $this->assertSame('300.00', $c->calculate($s, $o, 15)['final']);
        [$fixed, $source] = $this->pair(['pricing_mode' => 'fixed_booking', 'price' => '125']);
        $this->assertSame('125.00', $c->calculate($fixed, $source, 15)['final']);
        $source->services()->attach($fixed, ['price' => '12.50', 'pricing_mode' => 'per_participant', 'is_active' => true]);
        $this->assertSame('187.50', $c->calculate($fixed, $source, 15)['final']);
    }
    public function test_reference_breakdown_and_deterministic_order(): void
    {
        [$s, $o] = $this->pair(); $tariff = $this->rule(CommercialRuleType::Tarifa, CommercialRuleMode::PrecioFijoReserva, '150');
        $p20 = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '20', ['priority' => 1]);
        $p10 = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '10', ['priority' => 2]);
        $fixed = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoFijoReserva, '10', ['priority' => 3]);
        $result = (new CommercialRuleCalculator)->calculate($s, $o, 15, [$fixed, $p10, $tariff, $p20]);
        $this->assertSame('98.00', $result['final']); $this->assertSame([30000,15000,12000,10800], array_column($result['applied'], 'before')); $this->assertSame([15000,12000,10800,9800], array_column($result['applied'], 'after'));
    }
    public function test_duplicate_tariff_and_non_stackable_are_rejected(): void
    {
        [$s, $o] = $this->pair(); $a = $this->rule(CommercialRuleType::Tarifa, CommercialRuleMode::PrecioFijoReserva, '10'); $b = $this->rule(CommercialRuleType::Tarifa, CommercialRuleMode::PrecioFijoReserva, '11');
        $this->expectException(InvalidArgumentException::class); (new CommercialRuleCalculator)->calculate($s, $o, 1, [$a, $b]);
    }
    public function test_discounts_clamp_and_manual_authorization(): void
    {
        [$s, $o] = $this->pair(); $r = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoFijoParticipante, '30');
        $this->assertSame('0.00', (new CommercialRuleCalculator)->calculate($s, $o, 1, [$r])['final']);
        $this->expectException(InvalidArgumentException::class); (new CommercialRuleCalculator)->calculate($s, $o, 1, null, ['type' => 'fixed', 'value' => '1', 'authorized' => false]);
    }

    public function test_manual_discount_rejects_non_stackable_selected_rule(): void
    {
        [$s, $o] = $this->pair();
        $rule = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '10', ['stackable' => false]);
        $this->expectException(InvalidArgumentException::class);
        (new CommercialRuleCalculator)->calculate($s, $o, 1, [$rule], ['type' => 'fixed', 'value' => '1', 'authorized' => true]);
    }
    public function test_custom_price_zero_and_incompatible_rules(): void
    {
        [$s, $o] = $this->pair(); $c = new CommercialRuleCalculator();
        $this->assertSame('0.00', $c->calculate($s, $o, 15, null, ['custom_price' => '0', 'authorized' => true])['final']);
        $r = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '10');
        $this->expectException(InvalidArgumentException::class); $c->calculate($s, $o, 15, [$r], ['custom_price' => '100', 'authorized' => true]);
    }
    public function test_missing_ordinary_price_requires_tariff_or_custom_price(): void
    {
        [$s, $o] = $this->pair(['price' => null]); $c = new CommercialRuleCalculator();
        $tariff = $this->rule(CommercialRuleType::Tarifa, CommercialRuleMode::PrecioFijoReserva, '50');
        $this->assertSame('50.00', $c->calculate($s, $o, 2, [$tariff])['final']);
        $this->assertNull($c->calculate($s, $o, 2, null, ['custom_price' => '25', 'authorized' => true])['ordinary']);
        $discount = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '10');
        $this->expectException(InvalidArgumentException::class); $c->calculate($s, $o, 2, [$discount]);
    }
    public function test_tariff_warning_rounding_and_no_persistence(): void
    {
        [$s, $o] = $this->pair(['price' => '0.01']); $tariff = $this->rule(CommercialRuleType::Tarifa, CommercialRuleMode::PrecioFijoReserva, '2');
        $before = CommercialRule::count(); $result = (new CommercialRuleCalculator)->calculate($s, $o, 1, [$tariff]);
        $this->assertContains('La tarifa supera el precio ordinario.', $result['warnings']); $this->assertSame($before, CommercialRule::count());
        $promo = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '33.33'); $this->assertSame('0.01', (new CommercialRuleCalculator)->calculate($s, $o, 1, [$promo])['final']);
    }

    public function test_fixed_discounts_follow_percentage_group_even_with_higher_priority(): void
    {
        [$s, $o] = $this->pair();
        $fixed = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoFijoReserva, '10', ['priority' => 1]);
        $percent = $this->rule(CommercialRuleType::Promocion, CommercialRuleMode::DescuentoPorcentual, '50', ['priority' => 99]);
        $result = (new CommercialRuleCalculator)->calculate($s, $o, 1, [$fixed, $percent]);
        $this->assertSame([2000, 1000], array_column($result['applied'], 'before'));
        $this->assertSame([1000, 0], array_column($result['applied'], 'after'));
    }

    public function test_custom_price_cannot_be_combined_with_manual_discount_payload(): void
    {
        [$s, $o] = $this->pair();
        $this->expectException(InvalidArgumentException::class);
        (new CommercialRuleCalculator)->calculate($s, $o, 1, null, ['custom_price'=>'10', 'type'=>'fixed', 'value'=>'1', 'authorized'=>true]);
    }

    public function test_invalid_manual_payloads_and_participants_are_rejected(): void
    {
        [$s, $o] = $this->pair();
        $calculator = new CommercialRuleCalculator();
        foreach ([[0, null], [1, ['authorized'=>true, 'type'=>'fixed']], [1, ['authorized'=>true, 'type'=>'percentage', 'value'=>'101']]] as [$participants, $manual]) {
            try { $calculator->calculate($s, $o, $participants, null, $manual); $this->fail('Se esperaba una excepción de validación.'); } catch (InvalidArgumentException) { $this->assertTrue(true); }
        }
    }
}
