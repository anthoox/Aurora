<?php
namespace App\Services;
use App\Models\CommercialRule;
use App\Models\Service;
use App\Models\Source;
final class CommercialRuleSimulationService
{
 public function simulate(CommercialRule $rule, Service $service, Source $source, int $participants, array $dates=[]): array
 {
  $rule->validateStructure();
  return app(CommercialRuleCalculator::class)->calculateDraft($service,$source,$participants,[$rule],null,array_merge($dates,['_preview'=>true]));
 }
}
