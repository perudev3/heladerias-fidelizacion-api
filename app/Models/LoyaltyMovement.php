<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LoyaltyMovement extends Model {
 protected $fillable=['business_id','customer_id','cycle_id','purchase_id','user_id','type','stamps_delta','amount_delta','description','metadata'];
 protected function casts(): array {return ['metadata'=>'array','amount_delta'=>'decimal:2'];}
}
