<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Hash,Schema};
return new class extends Migration {
  public function up(): void {
    Schema::create('products', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->unsignedInteger('price'); $t->integer('stock')->default(0); $t->unsignedInteger('threshold')->default(10); $t->date('expires_at')->nullable(); $t->timestamps(); });
    Schema::create('alerts', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('text'); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
    Schema::table('doctors', fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable());
    Schema::table('appointments', function (Blueprint $t) { $t->boolean('reminded_24')->default(false); $t->boolean('reminded_2')->default(false); });
    foreach ([['Paracétamol 500 mg',500,120,30],['Amoxicilline 500 mg',1500,60,20],['Artéméther-luméfantrine',2500,15,20],['Sérum physiologique',300,80,25],['Ibuprofène 400 mg',800,200,40]] as [$n,$p,$s,$t])
      DB::table('products')->insert(['name'=>$n,'price'=>$p,'stock'=>$s,'threshold'=>$t]);
    foreach ([['pharmacien','Pharmacien'],['medecin','Koffi']] as [$role,$name]) {
      DB::table('users')->updateOrInsert(['email'=>"$role@hopital.bj"], ['name'=>$name,'password'=>Hash::make('password'),'role'=>$role]);
    }
    DB::table('doctors')->insert(['name'=>'Koffi','service_id'=>DB::table('services')->value('id'),'user_id'=>DB::table('users')->where('email','medecin@hopital.bj')->value('id')]);
  }
};
