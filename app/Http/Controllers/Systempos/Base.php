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
        return in_array($request->user('admin')?->role, ['owner', 'manager'], true);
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
