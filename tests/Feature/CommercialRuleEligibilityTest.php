<?php

namespace Tests\Feature;

use App\Enums\CommercialRuleMode;
use App\Enums\CommercialRuleType;
use App\Models\CommercialRule;
use App\Models\Service;
use App\Models\Source;
use App\Services\CommercialRuleCalculator;
use App\Services\CommercialRuleEligibilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class CommercialRuleEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private function context(Service $service, Source $source, int $participants = 10, array $dates = []): array
    {
        return array_merge(['service' => $service, 'source' => $source, 'participants' => $participants], $dates);
    }

    private function rule(array $attributes = []): CommercialRule
    {
        return CommercialRule::create(array_merge([
            'name' => 'Regla de prueba', 'type' => CommercialRuleType::Promocion,
            'mode' => CommercialRuleMode::DescuentoPorcentual, 'value' => '10',
            'enabled' => true, 'all_services' => true, 'all_sources' => true,
        ], $attributes));
    }

    public function test_enabled_disabled_and_deleted_rules_are_distinguished(): void
    {
        $service = Service::create(['name' => 'Servicio']); $source = Source::create(['name' => 'Origen', 'slug' => 'elig-1', 'api_token' => 'elig-1', 'is_active' => true]);
        $active = $this->rule(); $disabled = $this->rule(['enabled' => false]); $deleted = $this->rule(); $deleted->delete();
        $eligibility = new CommercialRuleEligibilityService(); $context = $this->context($service, $source);
        $this->assertContains($active->id, collect($eligibility->compatible($context))->pluck('id'));
        $this->assertSame('Regla no habilitada.', $eligibility->reason($disabled, $context));
        $this->assertSame('Regla no habilitada.', $eligibility->reason($deleted, $context));
    }

    public function test_service_source_scope_and_empty_specific_scope(): void
    {
        $service = Service::create(['name' => 'Servicio']); $other = Service::create(['name' => 'Otro']);
        $source = Source::create(['name' => 'Origen', 'slug' => 'elig-2', 'api_token' => 'elig-2', 'is_active' => true]); $otherSource = Source::create(['name' => 'Otro', 'slug' => 'elig-3', 'api_token' => 'elig-3', 'is_active' => true]);
        $rule = $this->rule(['all_services' => false, 'all_sources' => false]);
        $this->assertSame('Servicio no aplicable.', (new CommercialRuleEligibilityService())->reason($rule, $this->context($service, $source)));
        $rule->services()->attach($service); $rule->sources()->attach($source);
        $this->assertNull((new CommercialRuleEligibilityService())->reason($rule, $this->context($service, $source)));
        $this->assertSame('Servicio no aplicable.', (new CommercialRuleEligibilityService())->reason($rule, $this->context($other, $source)));
        $this->assertSame('Origen no aplicable.', (new CommercialRuleEligibilityService())->reason($rule, $this->context($service, $otherSource)));
    }

    public function test_participant_limits_are_inclusive(): void
    {
        $s = Service::create(['name' => 'Servicio']); $o = Source::create(['name' => 'Origen', 'slug' => 'elig-4', 'api_token' => 'elig-4', 'is_active' => true]);
        $r = $this->rule(['min_participants' => 5, 'max_participants' => 10]); $e = new CommercialRuleEligibilityService();
        $this->assertNull($e->reason($r, $this->context($s, $o, 5))); $this->assertNull($e->reason($r, $this->context($s, $o, 10)));
        $this->assertSame('Participantes fuera del límite.', $e->reason($r, $this->context($s, $o, 4)));
    }

    public function test_contract_and_booking_intervals_are_independent_and_required(): void
    {
        $s = Service::create(['name' => 'Servicio']); $o = Source::create(['name' => 'Origen', 'slug' => 'elig-5', 'api_token' => 'elig-5', 'is_active' => true]);
        $r = $this->rule(['contract_starts_at' => '2026-01-01', 'contract_ends_at' => '2026-12-31', 'booking_starts_at' => '2027-01-01', 'booking_ends_at' => '2027-12-31']); $e = new CommercialRuleEligibilityService();
        $valid = $this->context($s, $o, 1, ['contract_date' => Carbon::parse('2026-06-01', 'Europe/Madrid'), 'booking_date' => Carbon::parse('2027-06-01', 'Europe/Madrid')]);
        $this->assertNull($e->reason($r, $valid)); $this->assertSame('Falta fecha requerida.', $e->reason($r, $this->context($s, $o, 1, ['contract_date' => '2026-06-01'])));
        $this->assertSame('Fecha fuera del intervalo.', $e->reason($r, $this->context($s, $o, 1, ['contract_date' => '2025-06-01', 'booking_date' => '2027-06-01'])));
    }

    public function test_calculator_rejects_selected_rule_that_is_not_eligible(): void
    {
        $s = Service::create(['name' => 'Servicio', 'price' => '20', 'pricing_mode' => 'per_participant']); $o = Source::create(['name' => 'Origen', 'slug' => 'elig-6', 'api_token' => 'elig-6', 'is_active' => true]);
        $r = $this->rule(['min_participants' => 20]);
        $this->expectException(InvalidArgumentException::class); $this->expectExceptionMessage('Regla no elegible');
        (new CommercialRuleCalculator())->calculate($s, $o, 10, [$r]);
    }
}
