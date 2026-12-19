<?php
namespace App\Filament\Resources\CommercialRules\Schemas;
use App\Enums\CommercialRuleMode;
use App\Enums\CommercialRuleType;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
class CommercialRuleInfolist
{
 public static function configure(Schema $schema): Schema { return $schema->components([
  Section::make('Información general')->schema([
   TextEntry::make('name')->label('Nombre'), TextEntry::make('description')->label('Descripción')->placeholder('Sin descripción'),
   TextEntry::make('type')->label('Tipo')->formatStateUsing(fn($s)=>$s instanceof CommercialRuleType?($s===CommercialRuleType::Tarifa?'Tarifa':'Promoción'):$s),
   TextEntry::make('mode')->label('Modalidad')->formatStateUsing(fn($s)=>$s instanceof CommercialRuleMode?match($s){CommercialRuleMode::PrecioFijoReserva=>'Precio fijo por reserva',CommercialRuleMode::PrecioParticipante=>'Precio por participante',CommercialRuleMode::DescuentoPorcentual=>'Descuento porcentual',CommercialRuleMode::DescuentoFijoReserva=>'Descuento fijo por reserva',CommercialRuleMode::DescuentoFijoParticipante=>'Descuento fijo por participante'}:$s),
   TextEntry::make('value')->label('Importe o porcentaje')->suffix(' €'),
  ])->columns(2),
  Section::make('Alcance y condiciones')->schema([
   TextEntry::make('services.name')->label('Servicios')->placeholder('Todos los servicios'),
   TextEntry::make('sources.name')->label('Orígenes')->placeholder('Todos los orígenes'),
   TextEntry::make('min_participants')->label('Participantes mínimos')->placeholder('Sin límite'),
   TextEntry::make('max_participants')->label('Participantes máximos')->placeholder('Sin límite'),
  ])->columns(2),
  Section::make('Vigencia y comportamiento')->schema([
   TextEntry::make('contract_starts_at')->label('Contratación desde')->date('d/m/Y')->placeholder('Sin límite'),
   TextEntry::make('contract_ends_at')->label('Contratación hasta')->date('d/m/Y')->placeholder('Sin límite'),
   TextEntry::make('booking_starts_at')->label('Realización desde')->date('d/m/Y')->placeholder('Sin límite'),
   TextEntry::make('booking_ends_at')->label('Realización hasta')->date('d/m/Y')->placeholder('Sin límite'),
   TextEntry::make('stackable')->label('Acumulable')->formatStateUsing(fn($s)=>$s?'Sí':'No'),
   TextEntry::make('priority')->label('Prioridad'),
   TextEntry::make('enabled')->label('Estado')->formatStateUsing(fn($s)=>$s?'Habilitada':'Deshabilitada'),
   TextEntry::make('created_at')->label('Creada')->dateTime('d/m/Y H:i'),
   TextEntry::make('updated_at')->label('Última modificación')->dateTime('d/m/Y H:i'),
  ])->columns(2),
 ]); }
}
