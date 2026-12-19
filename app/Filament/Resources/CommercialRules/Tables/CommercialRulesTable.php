<?php
namespace App\Filament\Resources\CommercialRules\Tables;
use App\Enums\CommercialRuleMode;
use App\Enums\CommercialRuleType;
use App\Filament\Resources\CommercialRules\CommercialRuleResource;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
class CommercialRulesTable
{
 public static function configure(Table $table): Table
 {
  return $table->modifyQueryUsing(fn($query)=>$query->with(['services','sources'])->latest('created_at'))
   ->recordUrl(fn($record)=>CommercialRuleResource::getUrl('view',['record'=>$record]))
   ->columns([
    TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
    TextColumn::make('type')->label('Tipo')->formatStateUsing(fn($s)=>$s instanceof CommercialRuleType?($s===CommercialRuleType::Tarifa?'Tarifa':'Promoción'):$s),
    TextColumn::make('mode')->label('Modalidad'),
    TextColumn::make('value')->label('Valor')->suffix(fn($record)=>$record?->mode === CommercialRuleMode::DescuentoPorcentual ? ' %' : ' €'),
    TextColumn::make('services.name')->label('Servicios')->listWithLineBreaks()->limitList(2),
    TextColumn::make('enabled')->label('Estado')->badge()->formatStateUsing(fn($s)=>$s?'Habilitada':'Deshabilitada'),
    TextColumn::make('created_at')->label('Creada')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault:true),
   ])
   ->filters([
    SelectFilter::make('type')->label('Tipo')->options(['tarifa'=>'Tarifa','promocion'=>'Promoción']),
    SelectFilter::make('mode')->label('Modalidad')->options(CommercialRuleMode::class),
    TernaryFilter::make('enabled')->label('Habilitada'),
    TernaryFilter::make('deleted')->label('Eliminadas')->queries(
      true: fn($query)=>$query->withTrashed()->whereNotNull('deleted_at'),
      false: fn($query)=>$query->withoutTrashed(),
      blank: fn($query)=>$query->withoutTrashed()
    ),
   ])
   ->recordActions([ViewAction::make()->label('Consultar'),EditAction::make(),DeleteAction::make()->label('Eliminar'),RestoreAction::make()->label('Restaurar')])
   ->toolbarActions([BulkActionGroup::make([])]);
 }
}
