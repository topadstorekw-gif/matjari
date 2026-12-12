<?php

namespace App\Http\Controllers\Systempos;

use App\Http\Controllers\Controller;

/**
 * GET /systempos — صفحة نقطة البيع (منفصلة عن المتجر ولوحة التحكم، ملفاتها في public/SYSTEMPOS/)
 * المدير المسجّل يرى التطبيق، وغيره يرى رسالة «سجّل دخولك من لوحة التحكم» (لا نكشف رابط الدخول السري)
 */
class PageController extends Controller
{
    public function page()
    {
        $file = auth('admin')->check() ? 'systempos' : 'systempos-login';

        return response(file_get_contents(resource_path("pages/{$file}.html")), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
