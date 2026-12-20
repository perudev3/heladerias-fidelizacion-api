<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Purchase extends Model {
 protected $fillable=['business_id','branch_id','customer_id','program_id','user_id','idempotency_key','amount','eligible_amount','stamps_awarded','status','details'];
 protected function casts(): array {return ['amount'=>'decimal:2','eligible_amount'=>'decimal:2','details'=>'array'];}
 public function customer(){return $this->belongsTo(Customer::class);}
 public function branch(){return $this->belongsTo(Branch::class);}
 public function program(){return $this->belongsTo(LoyaltyProgram::class,'program_id');}
}