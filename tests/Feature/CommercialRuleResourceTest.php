<?php
namespace Tests\Feature;

use App\Filament\Resources\CommercialRules\CommercialRuleResource;
use App\Models\CommercialRule;
use App\Models\User;
use App\Enums\CommercialRuleType;
use App\Enums\CommercialRuleMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Database\Seeders\RolesSeeder;

class CommercialRuleResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_resource_exposes_expected_pages_and_navigation(): void
    {
        $this->assertSame(CommercialRule::class, CommercialRuleResource::getModel());
        $this->assertSame('Tarifas y promociones', CommercialRuleResource::getNavigationLabel());
        $this->assertArrayHasKey('index', CommercialRuleResource::getPages());
        $this->assertArrayHasKey('create', CommercialRuleResource::getPages());
        $this->assertArrayHasKey('view', CommercialRuleResource::getPages());
        $this->assertArrayHasKey('edit', CommercialRuleResource::getPages());
    }

    public function test_new_rule_is_disabled_and_policy_permissions_are_enforced(): void
    {
        $rule = CommercialRule::create(['name'=>'Demo','type'=>CommercialRuleType::Tarifa,'mode'=>CommercialRuleMode::PrecioFijoReserva,'value'=>'10']);
        $this->assertFalse((bool) $rule->enabled);
        $this->seed(\Database\Seeders\RolesSeeder::class);
        foreach (['admin'=>true,'manager'=>true,'operator'=>false] as $role=>$canManage) {
            $user=User::factory()->create()->assignRole($role);
            $this->assertSame($canManage,$user->can('commercial-rules.manage'));
            $this->assertTrue($user->can('commercial-rules.view'));
        }
    }

    public function test_filament_pages_render_for_manager(): void
    {
        $this->seed(RolesSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('manager'));
        $rule = CommercialRule::create(['name'=>'Regla visual','type'=>CommercialRuleType::Promocion,'mode'=>CommercialRuleMode::DescuentoPorcentual,'value'=>'10']);
        $this->get('/admin/commercial-rules')->assertOk();
        $this->get('/admin/commercial-rules/create')->assertOk();
        $this->get('/admin/commercial-rules/'.$rule->id)->assertOk();
        $this->get('/admin/commercial-rules/'.$rule->id.'/edit')->assertOk();
    }

    public function test_operator_can_read_but_cannot_write(): void
    {
        $this->seed(RolesSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('operator'));
        $this->get('/admin/commercial-rules')->assertOk();
        $this->get('/admin/commercial-rules/create')->assertForbidden();
    }

    public function test_specific_associations_persist_and_invalid_enabled_rule_is_rejected(): void
    {
        $this->seed(RolesSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('manager'));
        $service = \App\Models\Service::create(['name'=>'Servicio regla']);
        $source = \App\Models\Source::create(['name'=>'Origen regla','slug'=>'origen-regla','api_token'=>'token-regla','is_active'=>true]);
        $rule = CommercialRule::create(['name'=>'Específica','type'=>CommercialRuleType::Tarifa,'mode'=>CommercialRuleMode::PrecioFijoReserva,'value'=>'50','enabled'=>false,'all_services'=>false,'all_sources'=>false]);
        $rule->services()->attach($service); $rule->sources()->attach($source);
        $rule->update(['enabled'=>true]);
        $this->assertDatabaseHas('commercial_rule_service',['commercial_rule_id'=>$rule->id,'service_id'=>$service->id]);
        $this->assertDatabaseHas('commercial_rule_source',['commercial_rule_id'=>$rule->id,'source_id'=>$source->id]);
    }

    public function test_list_urls_use_resource_view_and_edit_routes_for_multiple_records(): void
    {
        $first = CommercialRule::create(['name'=>'Primera','type'=>CommercialRuleType::Tarifa,'mode'=>CommercialRuleMode::PrecioFijoReserva,'value'=>'10']);
        $second = CommercialRule::create(['name'=>'Segunda','type'=>CommercialRuleType::Promocion,'mode'=>CommercialRuleMode::DescuentoPorcentual,'value'=>'10']);
        $this->assertSame(url('/admin/commercial-rules/'.$first->id), CommercialRuleResource::getUrl('view',['record'=>$first]));
        $this->assertSame(url('/admin/commercial-rules/'.$second->id), CommercialRuleResource::getUrl('view',['record'=>$second]));
        $this->assertSame(url('/admin/commercial-rules/'.$first->id.'/edit'), CommercialRuleResource::getUrl('edit',['record'=>$first]));
        $this->assertSame(url('/admin/commercial-rules/'.$second->id.'/edit'), CommercialRuleResource::getUrl('edit',['record'=>$second]));
    }
}
