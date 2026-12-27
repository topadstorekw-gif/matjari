<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * لوحة التحكم ← سجل التحديثات: ما أُضيف للمتجر وتطبيق الجوال، من الملف resources/changelog.json
 * (يُحدَّث مع كل تحديث؛ الأحدث أولاً). اللوحة تعرض آخر 5 فقط من كل خيار (الكل / المتجر / التطبيق)،
 * والسجل الكامل يبقى في الملف نفسه على GitHub (لا تُحذف المداخل: Updater يقارن بها ما هو جديد).
 */
class ChangelogController extends Controller
{
    public const SHOW = 5;

    public function index(): JsonResponse
    {
        $path = resource_path('changelog.json');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $entries = [];
        $shown = ['store' => 0, 'app' => 0];
        foreach ((is_array($data) ? $data['entries'] ?? [] : []) as $e) {
            if (! is_array($e) || empty($e['title'])) {
                continue;
            }
            $type = ($e['type'] ?? '') === 'app' ? 'app' : 'store';
            if (++$shown[$type] > self::SHOW) {
                continue;   // آخر 5 من كل نوع تكفي للخيارات الثلاثة، والصفحة تقص «الكل» على 5
            }
            $entries[] = [
                'id' => (string) ($e['id'] ?? ''),
                'date' => (string) ($e['date'] ?? ''),
                'type' => $type,
                'version' => isset($e['version']) ? (string) $e['version'] : null,
                'title' => (string) $e['title'],
                'items' => array_values(array_map('strval', array_filter((array) ($e['items'] ?? []), 'is_scalar'))),
                'needs' => isset($e['needs']) ? (string) $e['needs'] : null,
                'migration' => (bool) ($e['migration'] ?? false),
                'built' => array_key_exists('built', $e) ? (bool) $e['built'] : null,
                'ask' => isset($e['ask']) ? (string) $e['ask'] : null,
                'commit' => isset($e['commit']) ? (string) $e['commit'] : null,
            ];
        }

        return response()->json(['entries' => $entries, 'show' => self::SHOW]);
    }
}
