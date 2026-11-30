<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** إعدادات المتجر في لوحة التحكم */
class SettingsController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET /api/admin/settings */
    public function show(): JsonResponse
    {
        return response()->json([
            'store' => $this->settings->get('store'),
            'customer_accounts' => $this->settings->get('customer_accounts'),
        ]);
    }

    /** PUT /api/admin/settings */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store.name_ar' => ['required', 'string', 'max:100'],
            'store.name_en' => ['nullable', 'string', 'max:100'],
            'store.email' => ['nullable', 'email', 'max:150'],
            'store.phone' => ['nullable', 'regex:/^\+?[0-9 ]{6,20}$/'],
            'customer_accounts.login_enabled' => ['required', 'boolean'],
            'customer_accounts.register_enabled' => ['required', 'boolean'],
        ], [
            'store.name_ar.required' => 'اكتب اسم المتجر بالعربي.',
            'store.name_ar.max' => 'اسم المتجر طويل جداً.',
            'store.email.email' => 'البريد الإلكتروني غير صحيح.',
            'store.phone.regex' => 'رقم التواصل غير صحيح. اكتب أرقاماً فقط مع رمز الدولة، مثل +96551234567',
            '*.boolean' => 'قيمة غير صحيحة.',
        ]);

        $before = ['store' => $this->settings->get('store'), 'customer_accounts' => $this->settings->get('customer_accounts')];

        $store = $this->settings->set('store', array_map(fn ($v) => $v ?? '', $data['store']));
        $accounts = $this->settings->set('customer_accounts', [
            'login_enabled' => (bool) $data['customer_accounts']['login_enabled'],
            'register_enabled' => (bool) $data['customer_accounts']['register_enabled'],
        ]);

        // سجل العمليات: من غيّر الإعدادات ومتى
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id,
            'action' => 'settings.update',
            'entity' => 'settings',
            'details' => json_encode(['before' => $before, 'after' => ['store' => $store, 'customer_accounts' => $accounts]], JSON_UNESCAPED_UNICODE),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json(['store' => $store, 'customer_accounts' => $accounts, 'message' => 'تم حفظ الإعدادات.']);
    }
}
