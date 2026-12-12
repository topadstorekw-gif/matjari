<?php

namespace App\Http\Controllers\Systempos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** أدوات مشتركة لواجهات نقطة البيع (SYSTEMPOS) */
abstract class Base extends Controller
{
    /** المالك والمدير يرون التكلفة والأرباح؛ الموظف لا */
    protected function seesCost(Request $request): bool
    {
        $u = $request->attributes->get('pos_user');
        if ($u && $u->role === 'cashier') {
            return false;   // الكاشير بالـ PIN لا يرى التكلفة حتى لو كان الجهاز مسجلاً بحساب المالك
        }

        return in_array($request->user('admin')?->role, ['owner', 'manager'], true);
    }

    /** الكاشير الحالي (رمز PIN) إن وُجد */
    protected function posUser(Request $request): ?object
    {
        return $request->attributes->get('pos_user');
    }

    /** يستطيع الإلغاء وتجاوز الخصم/البيع بخسارة: مشرف/مدير بالـ PIN، أو حساب المالك/المدير بدون PIN */
    protected function supervisor(Request $request): bool
    {
        $u = $this->posUser($request);

        return $u ? in_array($u->role, ['supervisor', 'manager'], true) : $this->seesCost($request);
    }

    /** سياق العملية لخدمة البيع */
    protected function ctx(Request $request): array
    {
        $reg = preg_replace('/[^\w\- ]/u', '', (string) ($request->header('X-POS-Register') ?: $request->input('register', 'main')));

        return ['admin_id' => $this->adminId($request), 'pos_user_id' => $this->posUser($request)?->id, 'supervisor' => $this->supervisor($request),
            'register' => mb_substr($reg ?: 'main', 0, 60), 'ip' => $request->ip()];
    }

    protected function adminId(Request $request): ?int
    {
        return $request->user('admin')?->id;
    }

    protected function audit(Request $request, string $action, string $entity, ?int $id, array $details = []): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $this->adminId($request), 'action' => 'pos.'.$action, 'entity' => $entity, 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }

    protected static function money($v): float
    {
        return round((float) $v, 3);
    }

    /** تاريخ اليوم بتوقيت الكويت */
    protected static function today(): string
    {
        return now('Asia/Kuwait')->toDateString();
    }
}
