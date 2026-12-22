<?php
namespace App\Http\Controllers;
use App\Models\{User,Ticket,Appointment,Record,Invoice,Service,Doctor,Product,Alert};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Validation\ValidationException;

class HopitalController extends Controller {
  private function only(Request $r, string ...$roles){ abort_unless(in_array($r->user()->role,$roles),403,'Accès refusé'); }
  private function auth(User $u){ return ['token'=>$u->createToken('web')->plainTextToken,'user'=>$u]; }
  private function waiting(){ return Ticket::where('status','attente')->orderByDesc('urgent')->orderBy('queued_at')->orderBy('id'); }

  public function register(Request $r){
    $d=$r->validate(['name'=>'required','email'=>'required|email|unique:users','password'=>'required|min:8','phone'=>'nullable','blood_group'=>'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-']);
    return $this->auth(User::create($d+['role'=>'patient']));
  }
  public function login(Request $r){
    $u=User::where('email',$r->email)->first();
    if(!$u || !Hash::check((string)$r->password,$u->password)) throw ValidationException::withMessages(['email'=>'Email ou mot de passe incorrect']);
    return $this->auth($u);
  }
  public function data(Request $r){
    $me=$r->user(); $patient=$me->role==='patient'; $this->remind(); $pharm=in_array($me->role,['admin','pharmacien']); $cash=in_array($me->role,['admin','caissier']);
    $mine=fn($q)=>$q->with('user')->when($patient,fn($q)=>$q->where('user_id',$me->id))->latest()->get();
    $queue=$this->waiting()->with('user')->get();
    $pos=$queue->search(fn($t)=>$t->user_id===$me->id);
    return [
      'user'=>$me,
      'position'=>$pos===false?null:$pos+1,
      'queue'=>$patient?[]:$queue,
      'marked'=>$patient?[]:Ticket::with('user')->where('status','marqué')->latest()->get(),
      'current'=>Ticket::where('status','appelé')->latest('updated_at')->first()?->only('id','user_id'),
      'appointments'=>$mine(Appointment::with('doctor')->when($me->role==='medecin',fn($q)=>$q->whereIn('doctor_id',Doctor::where('user_id',$me->id)->pluck('id')))),
      'services'=>Service::with('doctors')->orderBy('name')->get(),
      'records'=>$me->role==='caissier'?[]:$mine(Record::with('doctor')),
      'invoices'=>($patient||$cash)?$mine(Invoice::query()):[],
      'patients'=>$patient?[]:User::where('role','patient')->orderBy('name')->get(),
      'alerts'=>Alert::where('user_id',$me->id)->latest()->limit(30)->get(),
      'products'=>Product::orderBy('name')->get()->map(fn($p)=>$patient?['id'=>$p->id,'name'=>$p->name,'price'=>$p->price,'available'=>$p->stock>0]:$p),
      'stockAlerts'=>$pharm?Product::whereColumn('stock','<=','threshold')->orWhere('expires_at','<=',now()->addDays(30))->get():[],
      'report'=>$cash?$this->report():null,
    ];
  }
  public function takeTicket(Request $r){
    $id=$r->user()->role==='patient'?$r->user()->id:$r->validate(['user_id'=>'required|exists:users,id'])['user_id'];
    return DB::transaction(function() use($id){
      abort_if(Ticket::where('user_id',$id)->whereIn('status',['attente','appelé'])->lockForUpdate()->exists(),422,'Ce patient est déjà dans la file ou en consultation');
      return Ticket::create(['user_id'=>$id,'queued_at'=>now()]);
    });
  }
  public function callNext(Request $r){
    $this->only($r,'admin');
    return DB::transaction(function(){
      $t=$this->waiting()->lockForUpdate()->first();
      abort_unless($t,422,'La file est vide');
      Ticket::where('status','appelé')->update(['status'=>'terminé']);
      $t->update(['status'=>'appelé']); return $t->load('user');
    });
  }
  public function ticket(Request $r, Ticket $ticket){
    $this->only($r,'admin');
    $a=$r->validate(['action'=>'required|in:absent,urgent,reintegrer'])['action'];
    if($a==='urgent') $ticket->update(['urgent'=>!$ticket->urgent]);
    elseif($a==='absent'){
      abort_unless($ticket->status==='appelé',422,'Ce patient n’est pas appelé');
      $m=$ticket->missed+1;
      $ticket->update(['missed'=>$m,'status'=>$m>=3?'marqué':'attente','queued_at'=>now()]);
    } else $ticket->update(['status'=>'attente','missed'=>0,'queued_at'=>now()]);
    return $ticket;
  }
  public function appointment(Request $r){
    $d=$r->validate(['date'=>'required|date|after:now','reason'=>'required|max:200','doctor_id'=>'nullable|exists:doctors,id']);
    $this->only($r,'patient','admin','medecin');
    $staff=$r->user()->role!=='patient';
    $uid=$staff?$r->validate(['user_id'=>'required|exists:users,id'])['user_id']:$r->user()->id;
    if($r->user()->role==='medecin') $d['doctor_id']=Doctor::where('user_id',$r->user()->id)->value('id');
    $date=\Carbon\Carbon::parse($d['date']);
    $busy=fn($q)=>$q->where('date',$date)->where('status','!=','annulé')->exists();
    abort_if($busy(Appointment::where('user_id',$uid)),422,'Vous avez déjà un rendez-vous à cette heure');
    abort_if(!empty($d['doctor_id']) && $busy(Appointment::where('doctor_id',$d['doctor_id'])),422,'Ce médecin n’est pas disponible à cette heure');
    $a=Appointment::create(['date'=>$date,'status'=>$staff?'confirmé':'demandé','user_id'=>$uid]+$d)->load('doctor','user');
    $when=$date->format('d/m/Y à H:i');
    if($staff) $this->notify([$uid],"Rendez-vous fixé le $when".($a->doctor?' avec Dr '.$a->doctor->name:''));
    else $this->notify($a->doctor?->user_id?[$a->doctor->user_id]:$this->staffIds('admin'),"Nouveau rendez-vous demandé par {$a->user->name} le $when");
    return $a;
  }
  public function appointmentStatus(Request $r, Appointment $appointment){
    if($r->user()->role==='patient') abort_unless($appointment->user_id===$r->user()->id && $r->status==='annulé',403);
    else $this->only($r,'admin','medecin');
    $appointment->update($r->validate(['status'=>'required|in:confirmé,annulé']));
    if($r->user()->role!=='patient') $this->notify([$appointment->user_id],'Votre rendez-vous du '.$appointment->date->format('d/m/Y H:i').' est '.$appointment->status);
    return $appointment;
  }
  public function record(Request $r){
    $this->only($r,'admin','medecin');
    return Record::create($r->validate(['user_id'=>'required|exists:users,id','note'=>'required','doctor_id'=>'nullable|exists:doctors,id','prescription'=>'nullable']));
  }
  public function invoice(Request $r){
    $this->only($r,'admin','caissier');
    return Invoice::create($r->validate(['user_id'=>'required|exists:users,id','label'=>'required','amount'=>'required|integer|min:1|max:100000000']));
  }
  public function pay(Request $r, Invoice $invoice){
    abort_if($r->user()->role==='patient' && $invoice->user_id!==$r->user()->id,403);
    $d=$r->validate(['method'=>'required|in:Espèces,MTN MoMo,Moov Money']);
    abort_if($r->user()->role==='patient' && $d['method']==='Espèces',403,'Paiement en espèces à la caisse uniquement');
    return DB::transaction(function() use($invoice,$d){
      $i=Invoice::lockForUpdate()->findOrFail($invoice->id);
      abort_if($i->paid_at,422,'Facture déjà payée');
      $i->update($d+['paid_at'=>now()]); return $i;
    });
  }
  public function account(Request $r){
    $this->only($r,'admin');
    $u=User::create($r->validate(['name'=>'required','email'=>'required|email|unique:users','password'=>'required|min:8','phone'=>'nullable','role'=>'required|in:patient,caissier,admin,pharmacien,medecin','blood_group'=>'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-']));
    if($u->role==='medecin') Doctor::create(['name'=>$u->name,'service_id'=>$r->service_id?:Service::value('id'),'user_id'=>$u->id]);
    return $u;
  }
  public function service(Request $r){
    $this->only($r,'admin');
    return Service::create($r->validate(['name'=>'required|unique:services']));
  }
  public function doctor(Request $r){
    $this->only($r,'admin');
    return Doctor::create($r->validate(['name'=>'required','service_id'=>'required|exists:services,id']));
  }
  public function removeDoctor(Request $r, Doctor $doctor){
    $this->only($r,'admin'); $doctor->delete(); return $doctor;
  }
  public function logout(Request $r){ $r->user()->currentAccessToken()->delete(); return ['ok'=>true]; }
  public function leave(Request $r){
    $this->only($r,'patient');
    Ticket::where('user_id',$r->user()->id)->where('status','attente')->update(['status'=>'annulé']); return ['ok'=>true];
  }
  private function notify($ids,$text){ foreach(collect($ids)->filter()->unique() as $i) Alert::create(['user_id'=>$i,'text'=>$text]); }
  private function staffIds(...$roles){ return User::whereIn('role',$roles)->pluck('id'); }
  private function remind(){
    foreach([[2,'reminded_2','dans moins de 2 h'],[24,'reminded_24','dans 24 h']] as [$h,$col,$txt])
      foreach(Appointment::with('doctor','user')->where('status','confirmé')->where($col,false)->where('date','>',now())->where('date','<=',now()->addHours($h))->get() as $a){
        $a->update($h==2?['reminded_2'=>true,'reminded_24'=>true]:[$col=>true]);
        $this->notify([$a->user_id,$a->doctor?->user_id],"Rappel : rendez-vous $txt, le ".$a->date->format('d/m/Y à H:i').' ('.$a->user->name.')');
      }
  }
  private function report(){
    $paid=Invoice::whereNotNull('paid_at')->orderBy('paid_at')->get();
    return ['today'=>$paid->filter(fn($i)=>$i->paid_at->isToday())->sum('amount'),'unpaid'=>Invoice::whereNull('paid_at')->sum('amount'),
      'methods'=>$paid->groupBy('method')->map->sum('amount'),'days'=>$paid->groupBy(fn($i)=>$i->paid_at->format('d/m'))->map->sum('amount')->take(-7)];
  }
  public function product(Request $r){
    $this->only($r,'admin','pharmacien');
    return Product::create($r->validate(['name'=>'required|unique:products','price'=>'required|integer|min:0|max:10000000','stock'=>'required|integer|min:0|max:1000000','threshold'=>'required|integer|min:0','expires_at'=>'nullable|date']));
  }
  public function restock(Request $r, Product $product){
    $this->only($r,'admin','pharmacien');
    $product->increment('stock',$r->validate(['quantity'=>'required|integer|min:1|max:100000'])['quantity']); return $product;
  }
  public function dispense(Request $r){
    $this->only($r,'admin','pharmacien');
    $d=$r->validate(['product_id'=>'required|exists:products,id','user_id'=>'required|exists:users,id','quantity'=>'required|integer|min:1|max:1000']);
    return DB::transaction(function() use($d){
      $p=Product::lockForUpdate()->find($d['product_id']);
      abort_if($p->stock<$d['quantity'],422,'Stock insuffisant : '.$p->stock.' disponible(s)');
      abort_if($p->expires_at?->isPast(),422,'Produit périmé : délivrance impossible');
      $p->decrement('stock',$d['quantity']); $p->refresh();
      if($p->stock<=$p->threshold) $this->notify($this->staffIds('admin','pharmacien'),"Stock bas : {$p->name} ({$p->stock} restant(s))");
      return Invoice::create(['user_id'=>$d['user_id'],'label'=>"Pharmacie : {$p->name} x{$d['quantity']}",'amount'=>$p->price*$d['quantity']]);
    });
  }
  public function readAlerts(Request $r){ Alert::where('user_id',$r->user()->id)->whereNull('read_at')->update(['read_at'=>now()]); return ['ok'=>true]; }
}
