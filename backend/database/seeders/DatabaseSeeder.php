<?php
namespace Database\Seeders;
use App\Models\User;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
  public function run(): void {
    foreach (['admin','caissier','patient'] as $r)
      User::create(['name'=>ucfirst($r),'email'=>"$r@hopital.bj",'password'=>'password','role'=>$r,'blood_group'=>$r==='patient'?'O+':null]);
  }
}
