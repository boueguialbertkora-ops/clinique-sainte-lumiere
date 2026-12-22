<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
  public function up(): void {
    Schema::create('services', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->timestamps(); });
    Schema::create('doctors', function (Blueprint $t) { $t->id(); $t->foreignId('service_id')->constrained()->cascadeOnDelete(); $t->string('name'); $t->timestamps(); });
    Schema::table('appointments', fn (Blueprint $t) => $t->unsignedBigInteger('doctor_id')->nullable());
    Schema::table('records', function (Blueprint $t) { $t->unsignedBigInteger('doctor_id')->nullable(); $t->text('prescription')->nullable(); });
    foreach (['Médecine générale','Pédiatrie','Maternité','Urgences'] as $n) DB::table('services')->insert(['name'=>$n]);
  }
};
