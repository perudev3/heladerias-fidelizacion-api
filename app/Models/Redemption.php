<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Redemption extends Model {
 protected $fillable=['business_id','customer_id','reward_id','cycle_id','user_id','code','stamps_spent','status','redeemed_at'];
 protected function casts(): array {return ['redeemed_at'=>'datetime'];}
 public function customer(){return $this->belongsTo(Customer::class);}
 public function reward(){return $this->belongsTo(Reward::class);}
 public function cycle(){return $this->belongsTo(LoyaltyCycle::class,'cycle_id');}
}