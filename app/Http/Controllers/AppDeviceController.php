<?php

namespace App\Http\Controllers;

use App\Services\AppPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تطبيق الجوال:
 * GET  /api/app/config    إعدادات Firebase للتطبيق (يقرأها عند كل فتح)
 * POST /api/app/devices   تسجيل جهاز للإشعارات (ويربطه بالعميل إن كان مسجّلاً دخوله)
 */
class AppDeviceController extends Controller
{
    public function config(AppPush $push): JsonResponse
    {
        $push->runDueLater();

        return response()->json(['push' => $push->clientConfig()])->header('Cache-Control', 'no-store');
    }

    public function register(Request $request, AppPush $push): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255', 'regex:/^[A-Za-z0-9_:\-.]+$/'],
            'platform' => ['required', 'in:android,ios'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);
        if (! Schema::hasTable('app_devices')) {
            return response()->json(['ok' => false]);
        }
        $c = Auth::guard('customer')->user();
        DB::table('app_devices')->upsert([[
            'token' => $d['token'], 'platform' => $d['platform'],
            'customer_id' => $c && $c->status === 'active' ? $c->id : null,
            'app_version' => $d['app_version'] ?? null, 'last_seen_at' => now(), 'created_at' => now(),
        ]], ['token'], ['platform', 'customer_id', 'app_version', 'last_seen_at']);
        $push->runDueLater();

        return response()->json(['ok' => true]);
    }
}
