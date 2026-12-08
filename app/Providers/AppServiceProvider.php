<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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
        $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
        $cfVisitor = $_SERVER['HTTP_CF_VISITOR'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';

        if (
            $proto === 'https'
            || str_contains($cfVisitor, 'https')
            || str_ends_with($host, '.trycloudflare.com')
            || str_ends_with($host, '.vercel.app')
        ) {
            URL::forceScheme('https');
        }
    }
}
