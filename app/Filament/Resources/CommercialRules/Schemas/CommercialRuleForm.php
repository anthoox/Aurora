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
use Filament\Forms\Components\Placeholder;
use App\Models\Service;
use App\Models\Source;
use App\Models\CommercialRule;
use App\Services\CommercialRuleSimulationService;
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
  Section::make('Simulador comercial')->schema([
   Select::make('simulation_service_id')->label('Servicio')->options(fn()=>Service::orderBy('name')->pluck('name','id'))->searchable()->live(),
   Select::make('simulation_source_id')->label('Origen')->options(fn()=>Source::orderBy('name')->pluck('name','id'))->searchable()->live(),
   TextInput::make('simulation_participants')->label('Participantes')->numeric()->integer()->minValue(1)->default(1)->live(),
   DatePicker::make('simulation_contract_date')->label('Fecha de contratación')->default(now()->toDateString())->live(),
   DatePicker::make('simulation_booking_date')->label('Fecha de realización')->default(now()->toDateString())->live(),
   Placeholder::make('simulation_result')->label('Resultado')->content(fn(Get $get)=>self::simulationResult($get))->columnSpanFull(),
  ])->columns(2)->columnSpanFull()->collapsible(),
 ]); }
 private static function simulationResult(Get $get): string
 {
  $service=Service::find($get('simulation_service_id')); $source=Source::find($get('simulation_source_id')); $participants=(int)$get('simulation_participants');
  if(!$service||!$source||$participants<1)return 'Selecciona un servicio, un origen y un número de participantes válido.';
  try {
   $rule=new CommercialRule(['type'=>$get('type'),'mode'=>$get('mode'),'value'=>$get('value'),'all_services'=>(bool)$get('all_services'),'all_sources'=>(bool)$get('all_sources'),'enabled'=>false]);
   $result=app(CommercialRuleSimulationService::class)->simulate($rule,$service,$source,$participants,['contract_date'=>$get('simulation_contract_date'),'booking_date'=>$get('simulation_booking_date'),'service_ids'=>(array)($get('services')??[]),'source_ids'=>(array)($get('sources')??[])]);
   $ordinary=$result['ordinary']===null?'Sin precio configurado':self::formatMoney($result['ordinary']); $final=self::formatMoney($result['final']);
   [$whole,$fraction]=array_pad(explode('.',$result['final'],2),2,'0'); $cents=((int)$whole*100)+(int)str_pad(substr($fraction,0,2),2,'0'); $per=self::formatMoney(number_format(intdiv($cents+intdiv($participants,2),$participants)/100,2,'.',''));
   $saving=$result['ordinary']!==null&&$cents<=(((int)explode('.',$result['ordinary'])[0])*100+(int)str_pad(substr(explode('.',$result['ordinary'])[1]??'0',0,2),2,'0'))?number_format((1-($cents/((((int)explode('.',$result['ordinary'])[0])*100)+(int)str_pad(substr(explode('.',$result['ordinary'])[1]??'0',0,2),2,'0'))))*100,2,',','').' %':'No disponible';
   return "Precio ordinario: {$ordinary}\nImporte final: {$final}\nEquivalente por participante: {$per}\nAhorro: {$saving}";
  } catch(\Throwable $e) { return 'No se puede simular con la configuración actual: '.$e->getMessage(); }
 }
 private static function formatMoney(string $value): string { return number_format((float)$value,2,',','.').' €'; }
 private static function modes(?string $type): array { return $type==='tarifa'?['fixed_booking'=>'Precio fijo por reserva','per_participant'=>'Precio por participante']:['percentage_discount'=>'Descuento porcentual','fixed_discount_booking'=>'Descuento fijo por reserva','fixed_discount_participant'=>'Descuento fijo por participante']; }
}
