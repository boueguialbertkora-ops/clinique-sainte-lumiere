<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Auth;
use Laravel\Sanctum\HasApiTokens;
class User extends Auth {
  use HasApiTokens;
  protected $guarded = [];
  protected $hidden = ['password','remember_token'];
  protected $casts = ['password'=>'hashed'];
}
