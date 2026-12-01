<?php

namespace App\Providers;

use App\Models\Product;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function ($view) {
            try {
                $sidebarProducts = Product::query()->orderBy('code')->get(['id', 'code', 'name']);
            } catch (Throwable) {
                $sidebarProducts = collect();
            }

            $view->with('sidebarProducts', $sidebarProducts);
        });
    }
}
