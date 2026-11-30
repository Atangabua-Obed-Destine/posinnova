<?php

// Income that is not a sale (paxhitestbed admin.income.*, admin.income-category.*: Account › Income List,
// Income Category). Required inside the /accounting prefix and the ledger. name group of routes/ledger.php.
// Recording, correcting and removing an income post to the ledger, so they go through the review dialog.

use Illuminate\Support\Facades\Route;

// before the resource, or /income/report would be read as an income's id
Route::get('income/report', 'App\Http\Controllers\Ledger\IncomeController@report')->name('income.report');
Route::resource('income', 'App\Http\Controllers\Ledger\IncomeController')->only(['index', 'create', 'show', 'edit']);
Route::post('income', 'App\Http\Controllers\Ledger\IncomeController@store')->name('income.store')->middleware('ledger.review');
Route::put('income/{income}', 'App\Http\Controllers\Ledger\IncomeController@update')->name('income.update')->middleware('ledger.review');
Route::delete('income/{income}', 'App\Http\Controllers\Ledger\IncomeController@destroy')->name('income.destroy')->middleware('ledger.review');
Route::resource('income-category', 'App\Http\Controllers\Ledger\IncomeCategoryController')->except(['create']);
