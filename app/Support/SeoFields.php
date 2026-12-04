<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** حقول SEO في نماذج لوحة التحكم (الأقسام والعلامات التجارية): عنوان جوجل ووصفه، ونص القسم */
class SeoFields
{
    /** يرجع الحقول للحفظ (القيمة الفارغة = null)، أو [] قبل تحديث قاعدة البيانات */
    public static function from(Request $request, string $table, bool $withAbout = false): array
    {
        if (! Schema::hasColumn($table, 'meta_title')) {
            return [];
        }
        $rules = [
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
        ];
        if ($withAbout) {
            $rules['description'] = ['nullable', 'string', 'max:3000'];
        }
        $d = $request->validate($rules, [
            'meta_title.max' => 'عنوان جوجل طويل (70 حرفاً كحد أقصى).',
            'meta_description.max' => 'وصف جوجل طويل (170 حرفاً كحد أقصى).',
            'description.max' => 'النص التعريفي طويل جداً (3000 حرف كحد أقصى).',
        ]);
        $out = [];
        foreach (array_keys($rules) as $k) {
            if ($request->has($k)) {
                $out[$k] = trim((string) ($d[$k] ?? '')) ?: null;
            }
        }

        return $out;
    }
}
