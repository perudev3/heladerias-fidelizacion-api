<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Reward extends Model {
 protected $fillable=['business_id','program_id','name','description','stamp_cost','stock','is_active'];
 protected function casts(): array {return ['is_active'=>'boolean'];}
 public function program(){return $this->belongsTo(LoyaltyProgram::class,'program_id');}
}