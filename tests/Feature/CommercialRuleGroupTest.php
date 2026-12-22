<?php
namespace Tests\Feature;
use App\Models\CommercialRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class CommercialRuleGroupTest extends TestCase {
 use RefreshDatabase;
 private function data(array $extra=[]): array { return array_merge(['name'=>'Oferta','type'=>'tarifa','mode'=>'fixed_booking','value'=>'100','all_services'=>true,'all_sources'=>true,'priority'=>0,'enabled'=>false],$extra); }
 public function test_general_bounds_are_optional_and_independent(): void { $this->assertDatabaseCount('commercial_rules',0); CommercialRule::create($this->data()); CommercialRule::create($this->data(['name'=>'Con minimo','min_participants'=>3])); CommercialRule::create($this->data(['name'=>'Con maximo','max_participants'=>8])); $this->assertDatabaseCount('commercial_rules',3); }
 public function test_valid_group_is_persisted(): void { $r=CommercialRule::create($this->data(['is_group'=>true,'min_participants'=>10,'max_participants'=>20])); $this->assertTrue($r->is_group); $this->assertDatabaseHas('commercial_rules',['id'=>$r->id,'is_group'=>1]); }
 public function test_group_requires_valid_limits(): void { $this->expectException(ValidationException::class); CommercialRule::create($this->data(['is_group'=>true,'min_participants'=>9,'max_participants'=>20])); }
 public function test_group_requires_maximum_and_ordered_bounds(): void { try { CommercialRule::create($this->data(['is_group'=>true,'min_participants'=>10])); $this->fail('Missing maximum accepted'); } catch(ValidationException) {} $this->expectException(ValidationException::class); CommercialRule::create($this->data(['is_group'=>true,'min_participants'=>12,'max_participants'=>10])); }
 public function test_previous_non_group_validation_is_preserved(): void { $this->expectException(ValidationException::class); CommercialRule::create($this->data(['min_participants'=>5,'max_participants'=>4])); }
}
