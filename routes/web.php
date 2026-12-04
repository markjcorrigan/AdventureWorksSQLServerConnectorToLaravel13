<?php

use App\Livewire\Auth;
use App\Livewire\Categories;
use App\Livewire\Customers;
use App\Livewire\Docs;
use App\Livewire\Full;
use App\Livewire\Lab;
use App\Livewire\Orders;
use App\Livewire\Users;
use App\Livewire\Products;
use Illuminate\Support\Facades\Auth as AuthFacade;
use Illuminate\Support\Facades\Route;

Route::get('/login', Auth\Login::class)->name('login')->middleware('guest');

Route::post('/logout', function () {
    AuthFacade::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/login');
})->name('logout')->middleware('auth');

// Every page needs a signed-in user holding the matching "view" permission (Super Admin passes all).
Route::middleware('auth')->group(function () {
    Route::redirect('/', '/products');
    Route::get('/products', Products\Index::class)->middleware('can:products.view');
    Route::get('/categories', Categories\Index::class)->middleware('can:categories.view');
    Route::get('/customers', Customers\Index::class)->middleware('can:customers.view');
    Route::get('/orders', Orders\Index::class)->middleware('can:orders.view');
    Route::get('/users', Users\Index::class)->middleware('can:users.view');
    Route::get('/about', Docs::class)->middleware('can:docs.view');
    Route::get('/lab', Lab\Playground::class)->middleware('can:lab.view');
    Route::get('/full/orders', Full\Orders::class)->middleware('can:fullorders.view');
});
