<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * تقارير أعطال تطبيق الجوال: نفس الخطأ (المنصة + الرسالة + أول أسطر المكان) يُجمع في سطر واحد بعدّاد،
 * ويُحذف ما مر عليه 60 يوماً بدون تكرار. الحد 1000 خطأ مختلف حتى لا يمتلئ الجدول.
 */
class AppErrors
{
    public const MAX_ROWS = 1000;

    public const KEEP_DAYS = 60;

    public static function ready(): bool
    {
        return Has::table('app_errors');
    }

    /** يحذف الأرقام والعناوين المتغيرة حتى يتجمع نفس الخطأ */
    public static function signature(string $platform, string $message, ?string $stack): string
    {
        $norm = fn (string $s) => preg_replace(['/0x[0-9a-f]+/i', '/\d+/', '/\s+/'], ['#', '#', ' '], $s);
        $lines = array_slice(array_values(array_filter(array_map('trim', explode("\n", (string) $stack)))), 0, 3);

        return sha1($platform.'|'.$norm(mb_substr($message, 0, 300)).'|'.$norm(implode('|', $lines)));
    }

    public static function record(array $d): void
    {
        if (! self::ready()) {
            return;
        }
        $now = now();
        $hash = self::signature($d['platform'], $d['message'], $d['stack'] ?? null);
        $row = [
            'app_version' => $d['version'] ?? null, 'model' => $d['model'] ?? null, 'os' => $d['os'] ?? null, 'last_at' => $now,
        ];
        $n = DB::table('app_errors')->where('hash', $hash)->update($row + [
            'count' => DB::raw('count + 1'),
            'fatal' => DB::raw(! empty($d['fatal']) ? '1' : 'fatal'),
        ]);
        if ($n === 0) {
            if (DB::table('app_errors')->count() >= self::MAX_ROWS) {
                return;
            }
            DB::table('app_errors')->insertOrIgnore($row + [
                'hash' => $hash, 'platform' => $d['platform'], 'message' => mb_substr($d['message'], 0, 500),
                'stack' => isset($d['stack']) ? mb_substr((string) $d['stack'], 0, 8000) : null,
                'fatal' => ! empty($d['fatal']), 'count' => 1, 'first_at' => $now,
            ]);
        }
        if (random_int(1, 50) === 1) {
            DB::table('app_errors')->where('last_at', '<', $now->copy()->subDays(self::KEEP_DAYS))->delete();
        }
    }

    public static function list(int $limit = 50): array
    {
        if (! self::ready()) {
            return ['errors' => [], 'total' => 0, 'last_7' => 0];
        }

        return [
            'errors' => DB::table('app_errors')->orderByDesc('last_at')->limit($limit)->get()->map(fn ($e) => [
                'id' => $e->id, 'platform' => $e->platform, 'version' => $e->app_version, 'model' => $e->model, 'os' => $e->os,
                'message' => $e->message, 'stack' => $e->stack, 'fatal' => (bool) $e->fatal, 'count' => (int) $e->count,
                'first_at' => $e->first_at, 'last_at' => $e->last_at,
            ])->all(),
            'total' => (int) DB::table('app_errors')->count(),
            'last_7' => (int) DB::table('app_errors')->where('last_at', '>=', now()->subDays(7))->sum('count'),
        ];
    }
}
