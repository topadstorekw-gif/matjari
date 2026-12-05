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
