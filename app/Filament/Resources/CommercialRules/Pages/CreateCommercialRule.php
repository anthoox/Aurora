<?php
namespace App\Filament\Resources\CommercialRules\Pages;
use App\Filament\Resources\CommercialRules\CommercialRuleResource;
use App\Support\CommercialRuleTemplates;
use Filament\Resources\Pages\CreateRecord;
class CreateCommercialRule extends CreateRecord
{
 protected static string $resource=CommercialRuleResource::class;
 public function mount(): void { parent::mount(); if($key=request()->query('template')) { $template=CommercialRuleTemplates::get($key); abort_unless($template,404); $this->form->fill(array_merge($template,['enabled'=>false,'stackable'=>false,'priority'=>0,'all_services'=>true,'all_sources'=>true])); } }
}
