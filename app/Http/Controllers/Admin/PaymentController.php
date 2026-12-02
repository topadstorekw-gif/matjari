<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** بوابات الدفع في لوحة التحكم */
class PaymentController extends Controller
{
    /** الحالات التي يمكن أن يبدأ بها طلب الدفع عند الاستلام */
    public const COD_STATUSES = ['new', 'processing', 'on_hold', 'cancelled', 'completed'];

    public function __construct(private Settings $settings) {}

    /** GET /api/admin/payments */
    public function show(): JsonResponse
    {
        $ship = $this->settings->get('shipping');

        return response()->json([
            'payments' => ['cod' => ($this->settings->get('payments')['cod'] ?? []) + Settings::DEFAULTS['payments']['cod']],
            'country_names' => Settings::COUNTRY_NAMES,
            // الدول المفعّل لها الشحن (للتنبيه إن اختار دولة شحنها متوقف)
            'shipping_countries' => array_values(array_filter(array_keys(Settings::COUNTRY_NAMES), fn ($c) => $c === 'KW'
                ? ! empty($ship['kw']['enabled']) : ! empty($ship['countries'][$c]['enabled']))),
        ]);
    }

    /** PUT /api/admin/payments */
    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'cod.enabled' => ['required', 'boolean'],
            'cod.all_countries' => ['required', 'boolean'],
            'cod.countries' => ['present', 'array'],
            'cod.countries.*' => [Rule::in(array_keys(Settings::COUNTRY_NAMES))],
            'cod.title' => ['required', 'string', 'max:60'],
            'cod.description' => ['nullable', 'string', 'max:150'],
            'cod.order_status' => ['required', Rule::in(self::COD_STATUSES)],
        ], [
            'cod.order_status.*' => 'اختر حالة الطلب.',
            'cod.title.required' => 'اكتب اسم طريقة الدفع كما تظهر للعميل.',
            'cod.title.max' => 'الاسم طويل جداً (60 حرف كحد أقصى).',
            'cod.description.max' => 'الوصف طويل جداً (150 حرف كحد أقصى).',
            'cod.countries.*.in' => 'دولة غير صحيحة.',
        ]);
        $cod = $d['cod'];
        if ($cod['enabled'] && ! $cod['all_countries'] && empty($cod['countries'])) {
            throw ValidationException::withMessages(['cod.countries' => 'اختر دولة واحدة على الأقل، أو اختر «كل الدول».']);
        }
        $before = $this->settings->get('payments');
        $saved = $this->settings->set('payments', ['cod' => [
            'enabled' => (bool) $cod['enabled'],
            'all_countries' => (bool) $cod['all_countries'],
            'countries' => array_values(array_intersect(array_keys(Settings::COUNTRY_NAMES), $cod['countries'])),
            'title' => trim($cod['title']),
            'description' => trim((string) ($cod['description'] ?? '')),
            'order_status' => $cod['order_status'],
        ]]);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => 'payments.update', 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode(['before' => $before, 'after' => $saved], JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);

        \App\Services\Site::flush();
        return response()->json(['payments' => $saved, 'message' => 'تم حفظ إعدادات الدفع.']);
    }
}
