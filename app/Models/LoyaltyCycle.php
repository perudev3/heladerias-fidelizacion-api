<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LoyaltyCycle extends Model {
 protected $fillable=['business_id','customer_id','program_id','cycle_number','stamps','remainder_amount','status','completed_at','activated_at','remainder_transferred_at'];
 protected function casts(): array {return ['remainder_amount'=>'decimal:2','completed_at'=>'datetime','activated_at'=>'datetime','remainder_transferred_at'=>'datetime'];}
 public function customer(){return $this->belongsTo(Customer::class);}
 public function program(){return $this->belongsTo(LoyaltyProgram::class,'program_id');}
}
