<?php
namespace App\Filament\Resources\CommercialRules\Pages;
use App\Filament\Resources\CommercialRules\CommercialRuleResource;
use App\Support\CommercialRuleTemplates;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
class ListCommercialRules extends ListRecords
{
 protected static string $resource=CommercialRuleResource::class;
 protected function getHeaderActions(): array { return [
  CreateAction::make()->label('Nueva tarifa o promoción'),
  Action::make('fromTemplate')->label('Crear desde plantilla')->form([
   Select::make('template')->label('Plantilla')->options(collect(CommercialRuleTemplates::all())->mapWithKeys(fn($t,$k)=>[$k=>$t['name']]))->required(),
  ])->action(fn(array $data)=>$this->redirect(CommercialRuleResource::getUrl('create',['template'=>$data['template']])))
 ]; }
}
