<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BookingEconomicSnapshotRule extends Model { protected $fillable=['booking_economic_snapshot_id','commercial_rule_id','rule_name','rule_type','mode','value','conditions','application_order','amount_before','amount_after']; protected $casts=['value'=>'decimal:4','conditions'=>'array','amount_before'=>'decimal:2','amount_after'=>'decimal:2']; public function snapshot(){return $this->belongsTo(BookingEconomicSnapshot::class,'booking_economic_snapshot_id');} public function rule(){return $this->belongsTo(CommercialRule::class,'commercial_rule_id');} }
