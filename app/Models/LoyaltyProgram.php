<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LoyaltyProgram extends Model {
 protected $fillable=['business_id','name','description','earning_type','amount_per_stamp','stamps_per_reward','rules','is_active'];
 protected function casts(): array {return ['rules'=>'array','is_active'=>'boolean','amount_per_stamp'=>'decimal:2'];}
 public function rewards(){return $this->hasMany(Reward::class,'program_id');}
}
