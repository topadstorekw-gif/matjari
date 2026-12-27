<?php

use App\Http\Middleware\AdminRole;
use App\Http\Middleware\CustomerActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // تطبيق إدارة المتجر على الآيفون: توكن Bearer بدون جلسة أو CSRF
            \Illuminate\Support\Facades\Route::middleware(['api', \App\Http\Middleware\BlockIps::class])
                ->prefix('api/mobile')->group(base_path('routes/mobile.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\RealIp::class);   // IP الزائر الحقيقي خلف Cloudflare قبل أي throttle
        $middleware->append(SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\StoreSeo::class);
        // حظر عناوين IP المحظورة + تتبع نشاط العملاء (بعد بدء الجلسة لمعرفة العميل والمدير)
        $middleware->web(append: [\App\Http\Middleware\PosRemember::class, \App\Http\Middleware\SessionFresh::class, \App\Http\Middleware\BlockIps::class, \App\Http\Middleware\TrackActivity::class, \App\Http\Middleware\CaptureSource::class]);
        // فحص الجلسة (كلمة المرور تغيّرت / المدير موقوف) قبل auth:admin و auth:customer
        $middleware->prependToPriorityList(before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, prepend: \App\Http\Middleware\SessionFresh::class);
        // وقبله: جهاز الكاشير الذي انتهت جلسته يرجع داخلاً في وضع الكاشير
        $middleware->prependToPriorityList(before: \App\Http\Middleware\SessionFresh::class, prepend: \App\Http\Middleware\PosRemember::class);
        // من يفتح صفحة محمية بدون دخول يُحوَّل لصفحة دخول المدير
        $middleware->redirectGuestsTo('/');
        // كوكي نوع الجهاز يكتبه المتصفح نفسه (Site::DEVICE_COOKIE) فلا يُشفَّر
        $middleware->encryptCookies(except: ['mj_dv']);
        $middleware->alias(['admin.role' => AdminRole::class, 'customer.active' => CustomerActive::class, 'mobile.auth' => \App\Http\Middleware\MobileAuth::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // رسائل عربية واضحة لأخطاء الـ API
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['error' => ['message' => 'يجب تسجيل الدخول.']], 401);
            }
        });
        // أخطاء التحقق من البيانات: أول رسالة + رسائل كل حقل
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['error' => [
                    'message' => collect($e->errors())->flatten()->first(),
                    'fields' => $e->errors(),
                ]], 422);
            }
        });
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            return response()->json(['error' => ['message' => 'انتهت صلاحية الصفحة. حدّثها وحاول مرة أخرى.', 'code' => 'csrf']], 419);
        });
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getStatusCode() === 419) {
                return response()->json(['error' => ['message' => 'انتهت صلاحية الصفحة. حدّثها وحاول مرة أخرى.', 'code' => 'csrf']], 419);
            }
        });
    })->create();
