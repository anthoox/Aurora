<?php
namespace App\Filament\Resources\CommercialRules\Schemas;
use App\Enums\CommercialRuleMode;
use App\Enums\CommercialRuleType;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
class CommercialRuleForm
{
 public static function configure(Schema $schema): Schema { return $schema->components([
  Section::make('Información general')->schema([
   TextInput::make('name')->label('Nombre')->required(),
   Textarea::make('description')->label('Descripción'),
   Select::make('type')->label('Tipo')->options(['tarifa'=>'Tarifa','promocion'=>'Promoción'])->required()->live(),
   Select::make('mode')->label('Modalidad')->options(fn(Get $get)=>self::modes($get('type')))->required()->live(),
   TextInput::make('value')->label(fn(Get $get)=>$get('mode')==='percentage_discount'?'Porcentaje':'Valor')->numeric()->minValue(0)->required(),
  ]),
  Section::make('Condiciones')->schema([
   Toggle::make('all_services')->label('Todos los servicios')->default(true)->live(),
   Select::make('services')->label('Servicios seleccionados')->relationship('services','name')->multiple()->searchable()->preload()->visible(fn(Get $get)=>!$get('all_services'))->required(fn(Get $get)=>!$get('all_services')),
   Toggle::make('all_sources')->label('Todos los orígenes')->default(true)->live(),
   Select::make('sources')->label('Orígenes seleccionados')->relationship('sources','name')->multiple()->searchable()->preload()->visible(fn(Get $get)=>!$get('all_sources'))->required(fn(Get $get)=>!$get('all_sources')),
   TextInput::make('min_participants')->label('Participantes mínimos')->numeric()->integer()->minValue(1),
   TextInput::make('max_participants')->label('Participantes máximos')->numeric()->integer()->minValue(1),
  ])->columns(2),
  Section::make('Vigencia')->schema([
   DatePicker::make('contract_starts_at')->label('Contratación desde'), DatePicker::make('contract_ends_at')->label('Contratación hasta'),
   DatePicker::make('booking_starts_at')->label('Realización desde'), DatePicker::make('booking_ends_at')->label('Realización hasta'),
  ])->columns(2),
  Section::make('Comportamiento')->schema([
   Toggle::make('stackable')->label('Acumulable')->default(false),
   TextInput::make('priority')->label('Prioridad')->numeric()->integer()->default(0)->required(),
   Toggle::make('enabled')->label('Habilitada')->default(false),
  ])->columns(3),
 ]); }
 private static function modes(?string $type): array { return $type==='tarifa'?['fixed_booking'=>'Precio fijo por reserva','per_participant'=>'Precio por participante']:['percentage_discount'=>'Descuento porcentual','fixed_discount_booking'=>'Descuento fijo por reserva','fixed_discount_participant'=>'Descuento fijo por participante']; }
}
