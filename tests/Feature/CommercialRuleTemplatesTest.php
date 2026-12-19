<?php
namespace Tests\Feature;
use App\Support\CommercialRuleTemplates;
use Tests\TestCase;
class CommercialRuleTemplatesTest extends TestCase
{
 public function test_catalog_contains_six_valid_templates(): void { $this->assertCount(6,CommercialRuleTemplates::all()); foreach(CommercialRuleTemplates::all() as $template){$this->assertArrayHasKey('name',$template);$this->assertArrayHasKey('mode',$template);$this->assertFalse($template['mode']==='');} }
 public function test_invalid_template_identifier_is_not_resolved(): void { $this->assertNull(CommercialRuleTemplates::get('invalid-template')); }
 public function test_templates_are_configuration_only(): void { $this->assertSame('promocion',CommercialRuleTemplates::get('seasonal_promotion')['type']); }
}
