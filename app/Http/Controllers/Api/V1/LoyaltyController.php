<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{Business,Branch,Customer,LoyaltyProgram,LoyaltyCycle,LoyaltyMovement,Purchase,Reward,Redemption,User,Product};
use Illuminate\Http\{JsonResponse,Request};
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LoyaltyController extends Controller
{
    private function businessId(): int { return (int) app('currentBusinessId'); }
    private function audit(Request $request, string $action, $subject=null, array $before=[], array $after=[]): void {
        DB::table('audit_logs')->insert(['business_id'=>$this->businessId(),'user_id'=>$request->user()->id,'action'=>$action,'subject_type'=>$subject ? get_class($subject) : null,'subject_id'=>$subject?->id,'before'=>json_encode($before),'after'=>json_encode($after),'ip'=>$request->ip(),'created_at'=>now(),'updated_at'=>now()]);
    }
    public function dashboard(): JsonResponse {
        $id=$this->businessId();
        return response()->json([
            'customers'=>Customer::where('business_id',$id)->count(),
            'active_programs'=>LoyaltyProgram::where('business_id',$id)->where('is_active',true)->count(),
            'purchases_today'=>Purchase::where('business_id',$id)->whereDate('created_at',today())->count(),
            'sales_today'=>(float)Purchase::where('business_id',$id)->whereDate('created_at',today())->sum('amount'),
            'recent_purchases'=>Purchase::with(['customer:id,name,phone','branch:id,name'])->where('business_id',$id)->latest()->limit(8)->get(),
        ]);
    }
    public function programs(): JsonResponse {return response()->json(LoyaltyProgram::where('business_id',$this->businessId())->withCount('rewards')->latest()->get());}
    public function saveProgram(Request $r, ?int $id=null): JsonResponse {
        $data=$r->validate(['name'=>'required|string|max:150','description'=>'nullable|string','earning_type'=>['required',Rule::in(['amount','purchase','quantity','product'])],'amount_per_stamp'=>'required|numeric|min:0.01','stamps_per_reward'=>'required|integer|min:1|max:1000','rules'=>'nullable|array','rules.product_ids'=>'sometimes|array','rules.product_ids.*'=>'integer','is_active'=>'sometimes|boolean']);
        $productIds=array_values(array_unique(array_map('intval',$data['rules']['product_ids']??[])));
        if(($data['earning_type']??'')==='product'){
            abort_if(!$productIds,422,'Selecciona al menos un producto para este programa.');
            $valid=Product::where('business_id',$this->businessId())->where('is_active',true)->whereIn('id',$productIds)->count();
            abort_unless($valid===count($productIds),422,'Uno o más productos no pertenecen a esta heladería o están inactivos.');
        }
        if(isset($data['rules']))$data['rules']['product_ids']=$productIds;
        $program=$id ? LoyaltyProgram::where('business_id',$this->businessId())->findOrFail($id) : new LoyaltyProgram(['business_id'=>$this->businessId()]);
        $program->fill($data);$program->save();$this->audit($r,$id?'program.updated':'program.created',$program,[], $data);
        return response()->json($program->loadCount('rewards'), $id?200:201);
    }
    public function products(Request $r): JsonResponse
    {
        $query=Product::where('business_id',$this->businessId())->orderBy('name');
        if(!$r->boolean('all'))$query->where('is_active',true);
        return response()->json($query->get());
    }

    public function saveProduct(Request $r, ?int $id=null): JsonResponse
    {
        $data=$r->validate([
            'name'=>'required|string|max:150',
            'sku'=>['nullable','string','max:60',Rule::unique('products','sku')->where(fn($q)=>$q->where('business_id',$this->businessId()))->ignore($id)],
            'price'=>'required|numeric|min:0',
            'is_active'=>'sometimes|boolean',
        ]);
        $product=$id
            ? Product::where('business_id',$this->businessId())->findOrFail($id)
            : new Product(['business_id'=>$this->businessId()]);
        $before=$id?$product->only(['name','sku','price','is_active']):[];
        $product->fill($data)->save();
        $this->audit($r,$id?'product.updated':'product.created',$product,$before,$data);
        return response()->json($product,$id?200:201);
    }

    public function branches(): JsonResponse {return response()->json(Branch::where('business_id',$this->businessId())->orderBy('name')->get());}
    public function saveBranch(Request $r, ?int $id=null): JsonResponse {
        $data=$r->validate(['name'=>'required|string|max:150','code'=>'required|string|max:30','address'=>'nullable|string|max:255','phone'=>'nullable|string|max:30','status'=>['sometimes',Rule::in(['active','inactive'])]]);
        $q=Branch::where('business_id',$this->businessId());$branch=$id?$q->findOrFail($id):new Branch(['business_id'=>$this->businessId()]);
        $branch->fill($data);$branch->save();$this->audit($r,$id?'branch.updated':'branch.created',$branch,[],$data);return response()->json($branch,$id?200:201);
    }
    public function customers(Request $r): JsonResponse {
        $q=Customer::where('business_id',$this->businessId())->withCount('cycles')->when($r->query('search'),fn($x,$s)=>$x->where(fn($w)=>$w->where('name','like',"%$s%")->orWhere('phone','like',"%$s%")))->latest();
        return response()->json($q->paginate(min(max((int)$r->query('per_page',20),1),100)));
    }
    public function createCustomer(Request $r): JsonResponse {
        $data=$r->validate(['name'=>'required|string|max:150','phone'=>['required','string','max:30',Rule::unique('customers','phone')->where('business_id',$this->businessId())],'email'=>'nullable|email|max:190','birth_date'=>'nullable|date']);
        $customer=Customer::create(['business_id'=>$this->businessId(),...$data]);
        $plain=Str::random(48);DB::table('customer_qr_tokens')->insert(['business_id'=>$this->businessId(),'customer_id'=>$customer->id,'token_hash'=>hash('sha256',$plain),'created_at'=>now(),'updated_at'=>now()]);
        $this->audit($r,'customer.created',$customer,[],$data);
        return response()->json(['customer'=>$customer,'qr_token'=>$plain,'qr_payload'=>'HC1:'.$plain],201);
    }
    public function updateCustomer(Request $r,int $id): JsonResponse {
        $customer=Customer::where('business_id',$this->businessId())->findOrFail($id);
        $data=$r->validate(['name'=>'sometimes|required|string|max:150','phone'=>['sometimes','required','string','max:30',Rule::unique('customers','phone')->where('business_id',$this->businessId())->ignore($id)],'email'=>'nullable|email|max:190','birth_date'=>'nullable|date','status'=>['sometimes',Rule::in(['active','inactive'])]]);
        $before=$customer->only(array_keys($data));$customer->fill($data)->save();$this->audit($r,'customer.updated',$customer,$before,$data);return response()->json($customer);
    }
    public function customerDetail(int $id): JsonResponse {
        $c=Customer::where('business_id',$this->businessId())->with(['cycles.program','movements'=>fn($q)=>$q->latest()->limit(50)])->findOrFail($id);
        return response()->json($c);
    }
    public function issueQr(Request $r,int $id): JsonResponse {
        $c=Customer::where('business_id',$this->businessId())->findOrFail($id);
        DB::table('customer_qr_tokens')->where('customer_id',$id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
        $plain=Str::random(48);DB::table('customer_qr_tokens')->insert(['business_id'=>$this->businessId(),'customer_id'=>$c->id,'token_hash'=>hash('sha256',$plain),'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['qr_token'=>$plain,'qr_payload'=>'HC1:'.$plain]);
    }
    public function scanQr(Request $r): JsonResponse {
        $data=$r->validate(['qr_token'=>'required|string|max:100']);
        $row=DB::table('customer_qr_tokens')->where('business_id',$this->businessId())->where('token_hash',hash('sha256',$data['qr_token']))->whereNull('revoked_at')->first();
        abort_unless($row,404,'QR inválido o revocado.');
        DB::table('customer_qr_tokens')->where('id',$row->id)->update(['last_used_at'=>now()]);
        return response()->json(['customer'=>Customer::where('business_id',$this->businessId())->findOrFail($row->customer_id)]);
    }
    public function customerCycles(int $id): JsonResponse {
        Customer::where('business_id',$this->businessId())->findOrFail($id);
        return response()->json(LoyaltyCycle::with('program')->where('business_id',$this->businessId())->where('customer_id',$id)->latest()->get());
    }
    public function activateCycle(Request $r,int $id): JsonResponse {
        $data=$r->validate(['program_id'=>'required|integer']);
        return DB::transaction(function()use($r,$id,$data){
            $c=Customer::where('business_id',$this->businessId())->lockForUpdate()->findOrFail($id);
            $p=LoyaltyProgram::where('business_id',$this->businessId())->where('is_active',true)->findOrFail($data['program_id']);
            $last=LoyaltyCycle::where('business_id',$this->businessId())->where('customer_id',$id)->where('program_id',$p->id)->lockForUpdate()->orderByDesc('cycle_number')->first();
            if($last && $last->status==='active') abort(409,'El cliente ya tiene un ciclo activo.');
            $remainder=0;
            if($last && $last->remainder_transferred_at===null){
                $remainder=(float)$last->remainder_amount;
            }
            $cycle=LoyaltyCycle::create(['business_id'=>$this->businessId(),'customer_id'=>$id,'program_id'=>$p->id,'cycle_number'=>($last?->cycle_number??0)+1,'stamps'=>0,'remainder_amount'=>$remainder,'status'=>'active','activated_at'=>now()]);
            if($last && $remainder>0){
                $last->update(['remainder_transferred_at'=>now()]);
                LoyaltyMovement::create(['business_id'=>$this->businessId(),'customer_id'=>$id,'cycle_id'=>$cycle->id,'type'=>'remainder_transfer','amount_delta'=>$remainder,'description'=>'Transferencia de saldo sobrante del ciclo anterior','metadata'=>['from_cycle_id'=>$last->id]]);
            }
            $this->audit($r,'cycle.activated',$cycle,[],['remainder_amount'=>$remainder]);
            return response()->json($cycle->load('program'),201);
        });
    }
    public function purchases(Request $r): JsonResponse {
        return response()->json(Purchase::with(['customer:id,name,phone','branch:id,name'])->where('business_id',$this->businessId())->latest()->paginate(30));
    }
    public function createPurchase(Request $r): JsonResponse {
        $d=$r->validate(['qr_token'=>'required|string|max:100','branch_id'=>'required|integer','program_id'=>'required|integer','amount'=>'required|numeric|min:0.01','eligible_amount'=>'nullable|numeric|min:0','idempotency_key'=>'required|string|max:100','details'=>'nullable|array']);
        return DB::transaction(function()use($r,$d){
            $existing=Purchase::where('business_id',$this->businessId())->where('idempotency_key',$d['idempotency_key'])->first();
            if($existing)return response()->json(['purchase'=>$existing,'duplicate'=>true],200);
            $branch=Branch::where('business_id',$this->businessId())->where('status','active')->findOrFail($d['branch_id']);
            $program=LoyaltyProgram::where('business_id',$this->businessId())->where('is_active',true)->findOrFail($d['program_id']);
            $token=DB::table('customer_qr_tokens')->where('business_id',$this->businessId())->where('token_hash',hash('sha256',$d['qr_token']))->whereNull('revoked_at')->lockForUpdate()->first();
            abort_unless($token,404,'QR inválido o revocado.');
            $customer=Customer::where('business_id',$this->businessId())->where('status','active')->lockForUpdate()->findOrFail($token->customer_id);
            $cycle=LoyaltyCycle::where('business_id',$this->businessId())->where('customer_id',$customer->id)->where('program_id',$program->id)->where('status','active')->lockForUpdate()->first();
            abort_unless($cycle,409,'El cliente no tiene un ciclo activo para este programa.');
            $eligible=(float)($d['eligible_amount']??$d['amount']);
            $details=$d['details']??[];
            $items=$details['items']??[];
            $quantities=[];
            if(in_array($program->earning_type,['product','quantity'],true)){
                abort_if(!$items,422,'Agrega al menos un producto a la compra.');
                $allowed=array_map('intval',$program->rules['product_ids']??[]);
                foreach($items as $item){
                    $productId=(int)($item['product_id']??0);$quantity=(int)($item['quantity']??0);
                    abort_if(!$productId||$quantity<1,422,'Revisa los productos y sus cantidades.');
                    if($program->earning_type==='product')abort_unless(in_array($productId,$allowed,true),422,'El programa no acumula sellos por uno de los productos seleccionados.');
                    $quantities[$productId]=($quantities[$productId]??0)+$quantity;
                }
                $catalog=Product::where('business_id',$this->businessId())->where('is_active',true)->whereIn('id',array_keys($quantities))->get()->keyBy('id');
                abort_unless($catalog->count()===count($quantities),422,'Uno o más productos ya no están disponibles.');
                $details['items']=array_map(fn($item)=>['product_id'=>(int)$item['product_id'],'quantity'=>(int)$item['quantity'],'name'=>$catalog[(int)$item['product_id']]->name,'unit_price'=>(float)$catalog[(int)$item['product_id']]->price],$items);
                if($program->earning_type==='product'){
                    $eligible=0;
                    foreach($quantities as $productId=>$quantity)$eligible+=(float)$catalog[$productId]->price*$quantity;
                }
            }
            $remainderBefore=(float)$cycle->remainder_amount;
            $unit=(float)$program->amount_per_stamp;
            $total=round((float)$cycle->remainder_amount+$eligible,2);
            $stamps=(int)floor(($total+0.00001)/$unit);
            $remainder=round($total-($stamps*$unit),2);
            if($program->earning_type==='purchase'){$stamps=1;$remainder=$remainderBefore;}
            if($program->earning_type==='quantity'){$stamps=array_sum($quantities);$remainder=$remainderBefore;}
            $purchase=Purchase::create(['business_id'=>$this->businessId(),'branch_id'=>$branch->id,'customer_id'=>$customer->id,'program_id'=>$program->id,'user_id'=>$r->user()->id,'idempotency_key'=>$d['idempotency_key'],'amount'=>$d['amount'],'eligible_amount'=>$eligible,'stamps_awarded'=>$stamps,'details'=>array_merge($details,['calculation'=>['remainder_before'=>$remainderBefore,'remainder_after'=>$remainder]])]);
            $cycle->remainder_amount=$remainder;$cycle->stamps+=$stamps;
            if($cycle->stamps >= $program->stamps_per_reward){$cycle->status='completed';$cycle->completed_at=now();}
            $cycle->save();
            LoyaltyMovement::create(['business_id'=>$this->businessId(),'customer_id'=>$customer->id,'cycle_id'=>$cycle->id,'purchase_id'=>$purchase->id,'user_id'=>$r->user()->id,'type'=>'purchase_earned','stamps_delta'=>$stamps,'amount_delta'=>$eligible,'description'=>'Sellos generados por compra','metadata'=>['remainder_after'=>$remainder]]);
            $this->audit($r,'purchase.confirmed',$purchase,[],['amount'=>$d['amount'],'stamps_awarded'=>$stamps]);
            return response()->json(['purchase'=>$purchase,'cycle'=>$cycle,'stamps_awarded'=>$stamps,'remainder_amount'=>$remainder,'cycle_completed'=>$cycle->status==='completed'],201);
        },3);
    }
    public function rewards(): JsonResponse {return response()->json(Reward::where('business_id',$this->businessId())->with('program:id,name')->latest()->get());}
    public function saveReward(Request $r,?int $id=null): JsonResponse {
        $d=$r->validate(['program_id'=>'required|integer','name'=>'required|string|max:150','description'=>'nullable|string','stamp_cost'=>'required|integer|min:1','stock'=>'nullable|integer|min:0','is_active'=>'sometimes|boolean']);
        LoyaltyProgram::where('business_id',$this->businessId())->findOrFail($d['program_id']);
        $reward=$id?Reward::where('business_id',$this->businessId())->findOrFail($id):new Reward(['business_id'=>$this->businessId()]);
        $reward->fill($d)->save();$this->audit($r,$id?'reward.updated':'reward.created',$reward,[],$d);return response()->json($reward,$id?200:201);
    }
    public function redeem(Request $r): JsonResponse {
        $d=$r->validate(['customer_id'=>'required|integer','reward_id'=>'required|integer']);
        return DB::transaction(function()use($r,$d){
            $customer=Customer::where('business_id',$this->businessId())->lockForUpdate()->findOrFail($d['customer_id']);
            $reward=Reward::where('business_id',$this->businessId())->where('is_active',true)->lockForUpdate()->findOrFail($d['reward_id']);
            $cycle=LoyaltyCycle::where('business_id',$this->businessId())->where('customer_id',$customer->id)->where('program_id',$reward->program_id)->whereIn('status',['active','completed'])->latest('id')->lockForUpdate()->firstOrFail();
            abort_if(Redemption::where('business_id',$this->businessId())->where('customer_id',$customer->id)->where('reward_id',$reward->id)->where('cycle_id',$cycle->id)->exists(),409,'Esta recompensa ya fue canjeada en el ciclo actual.');
            abort_if($cycle->stamps<$reward->stamp_cost,422,'El cliente no tiene sellos suficientes.');
            abort_if($reward->stock!==null && $reward->stock<1,409,'Recompensa sin stock.');
            $cycle->decrement('stamps',$reward->stamp_cost);
            if($reward->stock!==null)$reward->decrement('stock');
            $redemption=Redemption::create(['business_id'=>$this->businessId(),'customer_id'=>$customer->id,'reward_id'=>$reward->id,'cycle_id'=>$cycle->id,'user_id'=>$r->user()->id,'code'=>Str::upper(Str::random(12)),'stamps_spent'=>$reward->stamp_cost,'redeemed_at'=>now()]);
            LoyaltyMovement::create(['business_id'=>$this->businessId(),'customer_id'=>$customer->id,'cycle_id'=>$cycle->id,'user_id'=>$r->user()->id,'type'=>'reward_redeemed','stamps_delta'=>-$reward->stamp_cost,'description'=>'Canje de recompensa: '.$reward->name,'metadata'=>['redemption_id'=>$redemption->id]]);
            $this->audit($r,'reward.redeemed',$redemption,[],['reward_id'=>$reward->id,'stamps_spent'=>$reward->stamp_cost]);
            return response()->json(['redemption'=>$redemption,'cycle'=>$cycle],201);
        },3);
    }
    public function redemptions(): JsonResponse {return response()->json(Redemption::with(['customer:id,name,phone','reward:id,name'])->where('business_id',$this->businessId())->latest()->paginate(30));}
    public function staff(): JsonResponse {return response()->json(User::whereHas('businesses',fn($q)=>$q->where('businesses.id',$this->businessId())->where('business_user.status','active'))->select('id','name','email','phone','role','status')->orderBy('name')->get());}
    public function createStaff(Request $r): JsonResponse {
        $d=$r->validate(['name'=>'required|string|max:150','email'=>'nullable|email|unique:users,email','phone'=>'nullable|string|max:30|unique:users,phone','password'=>'required|string|min:8','role'=>['required',Rule::in(['business_admin','manager','staff'])]]);
        abort_unless(!empty($d['email'])||!empty($d['phone']),422,'Se requiere correo o teléfono.');
        $u=User::create(['name'=>$d['name'],'email'=>$d['email']??null,'phone'=>$d['phone']??null,'password'=>Hash::make($d['password']),'role'=>$d['role'],'status'=>'active']);
        $u->businesses()->attach($this->businessId(),['role'=>$d['role'],'status'=>'active']);
        $this->audit($r,'staff.created',$u,[],['name'=>$u->name,'role'=>$u->role]);return response()->json($u->only('id','name','email','phone','role','status'),201);
    }

    public function updateStaff(Request $r,int $id): JsonResponse
    {
        $actorMembership=$r->user()->businesses()->where('businesses.id',$this->businessId())->first();
        $actorRole=$actorMembership?->pivot?->role;
        $user=User::whereHas('businesses',fn($q)=>$q->where('businesses.id',$this->businessId())->where('business_user.status','active'))
            ->where('is_superadmin',false)->findOrFail($id);
        abort_if($actorRole==='manager' && $user->role!=='staff',403,'Un encargado solo puede modificar cuentas de empleados.');
        $d=$r->validate([
            'name'=>'sometimes|required|string|max:150',
            'email'=>['sometimes','nullable','email',Rule::unique('users','email')->ignore($user->id)],
            'phone'=>['sometimes','nullable','string','max:30',Rule::unique('users','phone')->ignore($user->id)],
            'password'=>'sometimes|required|string|min:8',
            'role'=>['sometimes',Rule::in(['business_admin','manager','staff'])],
            'status'=>['sometimes',Rule::in(['active','inactive'])],
        ]);
        abort_if($actorRole==='manager' && ($d['role']??'staff')==='business_admin',403,'Solo el administrador de la heladería puede asignar ese rol.');
        return DB::transaction(function()use($r,$user,$d){
            $before=$user->only(array_keys($d));
            $data=collect($d)->except('password')->all();
            if(isset($d['password']))$data['password']=Hash::make($d['password']);
            $user->update($data);
            $user->businesses()->updateExistingPivot($this->businessId(),[
                'role'=>$d['role']??$user->role,
                'status'=>$d['status']??'active',
            ]);
            $this->audit($r,'staff.updated',$user,$before,$user->only(['name','email','phone','role','status']));
            return response()->json($user->only(['id','name','email','phone','role','status']));
        });
    }

    public function businessProfile(): JsonResponse
    {
        return response()->json(Business::with('branches')->findOrFail($this->businessId()));
    }

    public function updateBusinessProfile(Request $r): JsonResponse
    {
        $business=Business::findOrFail($this->businessId());
        $data=$r->validate(['name'=>'sometimes|required|string|max:150','legal_name'=>'nullable|string|max:190','tax_id'=>'nullable|string|max:30','email'=>'nullable|email|max:190','phone'=>'nullable|string|max:30']);
        $before=$business->only(array_keys($data));$business->fill($data)->save();
        $this->audit($r,'business.profile_updated',$business,$before,$data);
        return response()->json($business);
    }

    public function adjustCycle(Request $r,int $id): JsonResponse
    {
        $d=$r->validate(['stamps_delta'=>'required|integer|not_in:0','reason'=>'required|string|max:255']);
        return DB::transaction(function()use($r,$id,$d){
            $cycle=LoyaltyCycle::where('business_id',$this->businessId())->lockForUpdate()->findOrFail($id);
            abort_if($cycle->stamps+$d['stamps_delta']<0,422,'El ajuste dejaría el saldo de sellos en negativo.');
            $cycle->increment('stamps',$d['stamps_delta']);
            LoyaltyMovement::create(['business_id'=>$this->businessId(),'customer_id'=>$cycle->customer_id,'cycle_id'=>$cycle->id,'user_id'=>$r->user()->id,'type'=>'manual_adjustment','stamps_delta'=>$d['stamps_delta'],'description'=>$d['reason']]);
            $this->audit($r,'cycle.adjusted',$cycle,[],['stamps_delta'=>$d['stamps_delta'],'reason'=>$d['reason']]);
            return response()->json($cycle->fresh());
        },3);
    }

    public function reversePurchase(Request $r,int $id): JsonResponse
    {
        $d=$r->validate(['reason'=>'required|string|max:255']);
        return DB::transaction(function()use($r,$id,$d){
            $purchase=Purchase::where('business_id',$this->businessId())->lockForUpdate()->findOrFail($id);
            abort_unless($purchase->status==='confirmed',409,'La compra ya fue anulada o no se puede revertir.');
            $cycle=LoyaltyCycle::where('business_id',$this->businessId())->where('customer_id',$purchase->customer_id)->where('program_id',$purchase->program_id)->where('cycle_number',function($q)use($purchase){$q->selectRaw('MAX(cycle_number)')->from('loyalty_cycles')->where('customer_id',$purchase->customer_id)->where('program_id',$purchase->program_id);})->lockForUpdate()->first();
            abort_unless($cycle,409,'No se encontró el ciclo original.');
            $last=LoyaltyMovement::where('cycle_id',$cycle->id)->latest('id')->first();
            abort_unless($last && $last->type==='purchase_earned' && $last->purchase_id===$purchase->id,409,'Solo se puede revertir la última operación del ciclo si no existen movimientos posteriores.');
            $calculation=$purchase->details['calculation']??[];
            $before=(float)($calculation['remainder_before']??0);
            abort_if($cycle->stamps<$purchase->stamps_awarded,409,'Los sellos de esta compra ya fueron utilizados; no se puede revertir automáticamente.');
            $cycle->stamps-=$purchase->stamps_awarded;$cycle->remainder_amount=$before;
            if($cycle->status==='completed' && $cycle->stamps < $cycle->program()->value('stamps_per_reward')){$cycle->status='active';$cycle->completed_at=null;}
            $cycle->save();$purchase->update(['status'=>'reversed']);
            LoyaltyMovement::create(['business_id'=>$this->businessId(),'customer_id'=>$purchase->customer_id,'cycle_id'=>$cycle->id,'purchase_id'=>$purchase->id,'user_id'=>$r->user()->id,'type'=>'purchase_reversed','stamps_delta'=>-$purchase->stamps_awarded,'amount_delta'=>-$purchase->eligible_amount,'description'=>$d['reason'],'metadata'=>['reverses_purchase_id'=>$purchase->id]]);
            $this->audit($r,'purchase.reversed',$purchase,[],['reason'=>$d['reason']]);
            return response()->json(['purchase'=>$purchase->fresh(),'cycle'=>$cycle]);
        },3);
    }

    public function auditLogs(): JsonResponse {return response()->json(DB::table('audit_logs')->where('business_id',$this->businessId())->latest()->paginate(50));}
}
