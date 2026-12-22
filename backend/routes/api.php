<?php
use App\Http\Controllers\HopitalController as H;
use Illuminate\Support\Facades\Route;
date_default_timezone_set('Africa/Porto-Novo');
Route::post('register',[H::class,'register'])->middleware('throttle:10,1');
Route::post('login',[H::class,'login'])->middleware('throttle:10,1');
Route::middleware('auth:sanctum')->group(function(){
  Route::get('data',[H::class,'data']);
  Route::post('products',[H::class,'product']);
  Route::post('products/{product}/restock',[H::class,'restock']);
  Route::post('dispense',[H::class,'dispense']);
  Route::post('alerts/read',[H::class,'readAlerts']);
  Route::post('logout',[H::class,'logout']);
  Route::delete('tickets/mine',[H::class,'leave']);
  Route::post('accounts',[H::class,'account']);
  Route::post('services',[H::class,'service']);
  Route::post('doctors',[H::class,'doctor']);
  Route::delete('doctors/{doctor}',[H::class,'removeDoctor']);
  Route::post('tickets',[H::class,'takeTicket']);
  Route::post('tickets/next',[H::class,'callNext']);
  Route::patch('tickets/{ticket}',[H::class,'ticket']);
  Route::post('appointments',[H::class,'appointment']);
  Route::patch('appointments/{appointment}',[H::class,'appointmentStatus']);
  Route::post('records',[H::class,'record']);
  Route::post('invoices',[H::class,'invoice']);
  Route::patch('invoices/{invoice}/pay',[H::class,'pay']);
});
