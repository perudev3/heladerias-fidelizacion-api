<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Customer extends Model {
 protected $fillable=['business_id','name','phone','email','birth_date','status','phone_verified_at'];
 protected function casts(): array { return ['birth_date'=>'date','phone_verified_at'=>'datetime']; }
 public function cycles(){return $this->hasMany(LoyaltyCycle::class);}
 public function movements(){return $this->hasMany(LoyaltyMovement::class);}
}
