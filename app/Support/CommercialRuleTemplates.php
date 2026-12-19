<?php
namespace App\Support;
final class CommercialRuleTemplates
{
 public static function all(): array { return [
  'percentage_discount'=>['name'=>'Descuento porcentual','description'=>'Reduce el precio mediante un porcentaje configurable.','type'=>'promocion','mode'=>'percentage_discount','value'=>'10.00'],
  'fixed_discount_booking'=>['name'=>'Descuento fijo por reserva','description'=>'Aplica una reducción fija al total de la reserva.','type'=>'promocion','mode'=>'fixed_discount_booking','value'=>'10.00'],
  'fixed_discount_participant'=>['name'=>'Descuento fijo por participante','description'=>'Aplica una reducción fija por cada participante.','type'=>'promocion','mode'=>'fixed_discount_participant','value'=>'5.00'],
  'group_tariff'=>['name'=>'Tarifa especial para grupos','description'=>'Define un precio fijo para grupos de participantes.','type'=>'tarifa','mode'=>'fixed_booking','value'=>'150.00'],
  'participant_price'=>['name'=>'Precio especial por participante','description'=>'Define un precio especial por participante.','type'=>'tarifa','mode'=>'per_participant','value'=>'15.00'],
  'seasonal_promotion'=>['name'=>'Promoción de temporada','description'=>'Promoción con fechas configurables.','type'=>'promocion','mode'=>'percentage_discount','value'=>'15.00'],
 ]; }
 public static function get(string $key): ?array { return self::all()[$key] ?? null; }
}
