<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BookingEconomicSnapshot extends Model
{
    protected $fillable = ['booking_id','is_current','current_booking_key','currency','participants_count','base_amount','pricing_mode','source_id','tier_snapshot','standard_amount','catalog_amount','custom_amount','discount_type','discount_value','discount_amount','final_amount','modified_by','modification_reason','calculated_at'];
    protected $casts = ['is_current'=>'boolean','tier_snapshot'=>'array','calculated_at'=>'datetime'];
    public function booking() { return $this->belongsTo(Booking::class); }
    public function modifiedBy() { return $this->belongsTo(User::class, 'modified_by'); }
    public function commercialRules() { return $this->hasMany(BookingEconomicSnapshotRule::class); }
}
