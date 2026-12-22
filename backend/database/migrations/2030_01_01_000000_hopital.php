<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
  public function up(): void {
    Schema::table('users', function (Blueprint $t) {
      $t->string('role')->default('patient');
      $t->string('phone')->nullable();
      $t->string('blood_group',3)->nullable();
    });
    $make = fn($name,$cols) => Schema::create($name, function (Blueprint $t) use ($cols) {
      $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $cols($t); $t->timestamps();
    });
    $make('tickets', function($t){ $t->boolean('urgent')->default(false); $t->string('status')->default('attente'); $t->unsignedTinyInteger('missed')->default(0); $t->timestamp('queued_at'); });
    $make('appointments', function($t){ $t->dateTime('date'); $t->string('reason'); $t->string('status')->default('demandé'); });
    $make('records', function($t){ $t->text('note'); });
    $make('invoices', function($t){ $t->string('label'); $t->unsignedInteger('amount'); $t->timestamp('paid_at')->nullable(); $t->string('method')->nullable(); });
  }
  public function down(): void {
    foreach (['invoices','records','appointments','tickets'] as $n) Schema::dropIfExists($n);
  }
};
