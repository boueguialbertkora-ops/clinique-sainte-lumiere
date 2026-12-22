<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Appointment extends Model {
  protected $guarded = []; protected $casts = ['date'=>'datetime'];
  public function doctor(){ return $this->belongsTo(Doctor::class); }
  public function user(){ return $this->belongsTo(User::class); }
}
