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
        // ذاكرة الإعدادات تبدأ فارغة مع كل تشغيل وتُمسح بعد كل طلب
        $flush = function () {
            \App\Services\Settings::flushMemo();
            \App\Support\Has::flush();
            \App\Services\ProductBlocks::flushMemo();
            \App\Services\Catalog::flushMemo();
        };
        $flush();
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, $flush);
        // بعد الـ migrations: تُمسح أيضاً نتائج فحص الجداول المحفوظة بين الطلبات (Has)
        $migrated = function () use ($flush) {
            $flush();
            \App\Support\Has::forget();
        };
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationEnded::class, $migrated);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationsEnded::class, $migrated);

        // النسخ الاحتياطي التلقائي: فحص سريع بعد إرسال الرد، ويعمل فقط إذا حان موعده (للسيرفر بدون cron)
        $this->app->terminating(fn () => \App\Services\BackupAuto::tick());

        // محاولات الدخول من نفس الجهاز: 30 محاولة كل 15 دقيقة
        RateLimiter::for('admin-auth', fn (Request $request) => Limit::perMinutes(15, 30)
            ->by($request->ip())
            ->response(fn () => response()->json(
                ['error' => ['message' => 'محاولات كثيرة من هذا الجهاز. حاول بعد 15 دقيقة.']], 429
            )));
    }
}
