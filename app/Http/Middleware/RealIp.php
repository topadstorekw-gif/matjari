<?php

namespace App\Http\Middleware;

use App\Services\ClientIp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * خلف Cloudflare (أو بروكسي في TRUSTED_PROXIES) يصير $request->ip() هو IP الزائر الحقيقي،
 * حتى تعمل حدود المحاولات (throttle) لكل زائر وليس لكل سيرفر من Cloudflare.
 * ClientIp يقرأ الرأس فقط إذا كان الاتصال فعلاً من شبكة موثوقة، فلا يمكن للزائر تزويره.
 */
class RealIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $remote = (string) $request->server('REMOTE_ADDR', '');
        $ip = ClientIp::get($request);
        if ($remote !== '' && $ip !== $remote && $ip !== '0.0.0.0') {
            $request->attributes->set('_remote_addr', $remote);
            $request->server->set('REMOTE_ADDR', $ip);
        }

        return $next($request);
    }
}
