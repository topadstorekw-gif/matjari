<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // محاولات الدخول من نفس الجهاز: 30 محاولة كل 15 دقيقة
        RateLimiter::for('admin-auth', fn (Request $request) => Limit::perMinutes(15, 30)
            ->by($request->ip())
            ->response(fn () => response()->json(
                ['error' => ['message' => 'محاولات كثيرة من هذا الجهاز. حاول بعد 15 دقيقة.']], 429
            )));
    }
}
