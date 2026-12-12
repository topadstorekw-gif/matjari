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

// إشعارات التطبيق المجدولة (تُرسل أيضاً تلقائياً عند فتح التطبيق أو لوحة التحكم إن لم يوجد cron)
Artisan::command('app-push:due', function () {
    $this->info('sent: '.app(\App\Services\AppPush::class)->runDue());
})->purpose('Send scheduled mobile app notifications that are due');
\Illuminate\Support\Facades\Schedule::command('app-push:due')->everyMinute();

// نقطة البيع: التقرير اليومي على واتساب في الوقت المحدد (يعمل أيضاً عند فتح /systempos إن لم يوجد cron)
Artisan::command('systempos:daily', function () {
    $this->info(\App\Http\Controllers\Systempos\ReportController::runDaily() ? 'sent' : 'not due');
})->purpose('Send the SYSTEMPOS daily WhatsApp report when due');
\Illuminate\Support\Facades\Schedule::command('systempos:daily')->everyMinute();
