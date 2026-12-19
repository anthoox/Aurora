<?php
namespace App\Services;
use App\Models\CommercialRule; use App\Models\Service; use App\Models\Source; use Carbon\Carbon;
class CommercialRuleEligibilityService {
 public function compatible(array $context): array{return CommercialRule::withTrashed()->where('enabled',true)->get()->filter(fn(CommercialRule $r)=>$this->reason($r,$context)===null)->values()->all();}
 public function reason(CommercialRule $r,array $c): ?string{
  if($r->trashed()||(!$r->enabled&&!($c['simulation']??false)))return 'Regla no habilitada.';
  $p=(int)($c['participants']??0); if($p<1||($r->min_participants!==null&&$p<$r->min_participants)||($r->max_participants!==null&&$p>$r->max_participants))return 'Participantes fuera del límite.';
  $service=$c['service'] instanceof Service?$c['service']->id:$c['service'];$source=$c['source'] instanceof Source?$c['source']->id:$c['source'];
  $serviceIds=$c['service_ids']??null;$sourceIds=$c['source_ids']??null;
  if(!$r->all_services&&!($serviceIds?in_array($service,$serviceIds):$r->services()->whereKey($service)->exists()))return 'Servicio no aplicable.';
  if(!$r->all_sources&&!($sourceIds?in_array($source,$sourceIds):$r->sources()->whereKey($source)->exists()))return 'Origen no aplicable.';
  foreach([['contract_starts_at','contract_ends_at','contract_date'],['booking_starts_at','booking_ends_at','booking_date']] as[$a,$b,$d]){if(($r->$a||$r->$b)&&empty($c[$d]))return 'Falta fecha requerida.';if($r->$a&&Carbon::parse($c[$d])->lt($r->$a)||$r->$b&&Carbon::parse($c[$d])->gt($r->$b))return 'Fecha fuera del intervalo.';}return null;
 }
}
