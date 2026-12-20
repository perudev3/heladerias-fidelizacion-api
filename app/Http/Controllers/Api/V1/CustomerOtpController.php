<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Customer;
use Illuminate\Http\{JsonResponse,Request};
use Illuminate\Support\Facades\{DB,Hash,Http};
use Illuminate\Support\Str;
class CustomerOtpController extends Controller {
 public function requestCode(Request $request,string $slug): JsonResponse {
  $d=$request->validate(['phone'=>'required|string|max:30']);
  $business=Business::where('slug',$slug)->where('status','active')->firstOrFail();
  $sid=config('services.twilio.sid');$secret=config('services.twilio.token');$from=config('services.twilio.from');
  abort_unless($sid&&$secret&&$from,503,'El envío de SMS no está configurado. Contacta al administrador.');
  $code=(string)random_int(100000,999999);
  $id=DB::table('otp_codes')->insertGetId(['business_id'=>$business->id,'phone'=>$d['phone'],'code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(5),'attempts'=>0,'created_at'=>now(),'updated_at'=>now()]);
  $response=Http::asForm()->withBasicAuth($sid,$secret)->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json",['From'=>$from,'To'=>$d['phone'],'Body'=>"Tu código de verificación de {$business->name} es {$code}. Vence en 5 minutos."]);
  if(!$response->successful()){DB::table('otp_codes')->where('id',$id)->update(['consumed_at'=>now(),'updated_at'=>now()]);abort(502,'No se pudo enviar el SMS. Verifica el número e inténtalo nuevamente.');}
  return response()->json(['message'=>'Código enviado. Tiene una vigencia de 5 minutos.']);
 }
 public function verifyCode(Request $request,string $slug): JsonResponse {
  $d=$request->validate(['phone'=>'required|string|max:30','code'=>'required|string|size:6','name'=>'nullable|string|max:150','email'=>'nullable|email|max:190']);
  $business=Business::where('slug',$slug)->where('status','active')->firstOrFail();
  return DB::transaction(function()use($d,$business){
   $otp=DB::table('otp_codes')->where('business_id',$business->id)->where('phone',$d['phone'])->whereNull('consumed_at')->where('expires_at','>',now())->orderByDesc('id')->lockForUpdate()->first();
   if(!$otp||$otp->attempts>=5)return response()->json(['message'=>'Código inválido o vencido.'],422);
   if(!Hash::check($d['code'],$otp->code_hash)){DB::table('otp_codes')->where('id',$otp->id)->increment('attempts');return response()->json(['message'=>'Código inválido o vencido.'],422);}
   DB::table('otp_codes')->where('id',$otp->id)->update(['consumed_at'=>now(),'updated_at'=>now()]);
   $customer=Customer::firstOrCreate(['business_id'=>$business->id,'phone'=>$d['phone']],['name'=>$d['name']??'Cliente','email'=>$d['email']??null,'status'=>'active','phone_verified_at'=>now()]);
   abort_unless($customer->status==='active',403,'La cuenta del cliente está inactiva.');
   $customer->forceFill(['phone_verified_at'=>now()])->save();
   DB::table('customer_qr_tokens')->where('business_id',$business->id)->where('customer_id',$customer->id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
   $plain=Str::random(48);
   DB::table('customer_qr_tokens')->insert(['business_id'=>$business->id,'customer_id'=>$customer->id,'token_hash'=>hash('sha256',$plain),'created_at'=>now(),'updated_at'=>now()]);
   return response()->json(['customer'=>$customer,'qr_token'=>$plain,'qr_payload'=>'HC1:'.$plain]);
  });
 }
}
