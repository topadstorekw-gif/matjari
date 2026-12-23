<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// تتبع نشاط العملاء: إنهاء الزيارات الخاملة وحذف السجلات الأقدم من مدة الاحتفاظ
// (يعمل تلقائياً أيضاً من لوحة التحكم، وهذا للسيرفرات التي فيها cron لـ schedule:run)
Artisan::command('activity:prune', function () {
    $closed = \App\Services\Activity::closeIdle(null, 5000);
    $n = \App\Services\Activity::prune(100);
    $this->info("visits closed: {$closed}, old logs deleted: {$n}");
})->purpose('Close idle visits and delete activity logs older than the retention period');
\Illuminate\Support\Facades\Schedule::command('activity:prune')->hourly();

// حذف صفوف الكاش المنتهية من قاعدة البيانات (جدول cache لا يحذفها وحده؛ وبدون cron مرة يومياً عند فتح اللوحة)
Artisan::command('cache:prune-expired', function () {
    $this->info('expired cache rows deleted: '.\App\Services\Activity::pruneCache());
})->purpose('Delete expired rows from the database cache table');
\Illuminate\Support\Facades\Schedule::command('cache:prune-expired')->hourly();

// إشعارات التطبيق المجدولة (تُرسل أيضاً تلقائياً عند فتح التطبيق أو لوحة التحكم إن لم يوجد cron)
Artisan::command('app-push:due', function () {
    $this->info('sent: '.app(\App\Services\AppPush::class)->runDue());
})->purpose('Send scheduled mobile app notifications that are due');
\Illuminate\Support\Facades\Schedule::command('app-push:due')->everyMinute();

// النسخ الاحتياطي التلقائي اليومي (يعمل أيضاً تلقائياً بعد أي زيارة للموقع إذا حان موعده ولم يوجد cron)
Artisan::command('backup:auto {--force}', function () {
    // يوجد cron: tick() بعد طلبات الزوار لا يشغّل النسخ
    \App\Services\BackupAuto::heartbeat();
    $auto = app(\App\Services\BackupAuto::class);
    $auto->cloudStuck();
    if (! $this->option('force') && ! $auto->due()) {
        return $this->info('not due');
    }
    if (! \Illuminate\Support\Facades\Cache::add('backup_auto.lock', 1, 3600)) {
        return $this->info('already running');
    }
    try {
        $r = $auto->run();
    } finally {
        \Illuminate\Support\Facades\Cache::forget('backup_auto.lock');
    }
    $this->info('status: '.$r['last_status'].' '.($r['last_error'] ?? '').' email: '.($r['last_email'] ?? '-').' '.($r['last_email_error'] ?? '').' r2: '.(app(\App\Services\BackupR2::class)->status()['last_status'] ?? '-'));
})->purpose('Daily automatic backup (server copy + encrypted data copy by email)');
\Illuminate\Support\Facades\Schedule::command('backup:auto')->hourly();

// الوضع الليلي للمتجر: يولّد css/dark.css و css/links-dark.css من style.css و links.css (بعد أي تعديل عليهما)
Artisan::command('store:dark-css', function () {
    foreach (\App\Support\DarkCss::all() as $file => $css) {
        file_put_contents(public_path($file), $css);
        $this->info($file.': '.strlen($css).' bytes');
    }
})->purpose('Build the store dark mode CSS from style.css and links.css');
