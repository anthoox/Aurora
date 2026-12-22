<?php
namespace App\Services;
use App\Models\CommercialRule; use App\Models\Service; use App\Models\Source; use Carbon\Carbon;
class CommercialRuleEligibilityService {
 public function compatible(array $context): array { return CommercialRule::withTrashed()->where('enabled',true)->get()->filter(fn(CommercialRule $r)=>$this->reason($r,$context)===null)->values()->all(); }
 public function reason(CommercialRule $r,array $c): ?string {
  $draft=is_object($c['_draft_token']??null); if($r->trashed()||(!$r->enabled&&!$draft))return 'Regla no habilitada.';
  $p=(int)($c['participants']??0); if($p<1||($r->min_participants!==null&&$p<$r->min_participants)||($r->max_participants!==null&&$p>$r->max_participants))return 'Participantes fuera del límite.';
  $service=$c['service'] instanceof Service?$c['service']->id:(int)$c['service']; $source=$c['source'] instanceof Source?$c['source']->id:(int)$c['source'];
  $serviceIds=array_map('intval',(array)($c['service_ids']??[])); $sourceIds=array_map('intval',(array)($c['source_ids']??[]));
  if(!$r->all_services&&!($draft&&array_key_exists('service_ids',$c)?in_array($service,$serviceIds,true):$r->services()->whereKey($service)->exists()))return 'Servicio no aplicable.';
  if(!$r->all_sources&&!($draft&&array_key_exists('source_ids',$c)?in_array($source,$sourceIds,true):$r->sources()->whereKey($source)->exists()))return 'Origen no aplicable.';
  if(!$draft) foreach([['contract_starts_at','contract_ends_at','contract_date'],['booking_starts_at','booking_ends_at','booking_date']] as [$a,$b,$d]) { if(($r->$a||$r->$b)&&empty($c[$d]))return 'Falta fecha requerida.'; if(($r->$a&&Carbon::parse($c[$d])->lt($r->$a))||($r->$b&&Carbon::parse($c[$d])->gt($r->$b)))return 'Fecha fuera del intervalo.'; }
  return null;
 }
}
