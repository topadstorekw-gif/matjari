<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * فحص وجود جدول/عمود مع حفظ النتيجة في الذاكرة: Schema::hasTable يسأل قاعدة البيانات في كل مرة،
 * وبعض الصفحات كانت تسأل نفس السؤال عدة مرات. الذاكرة تُمسح بعد كل طلب وبعد الـ migrations.
 */
class Has
{
    private static array $memo = [];

    public static function table(string $table): bool
    {
        return self::$memo["t:$table"] ??= Schema::hasTable($table);
    }

    public static function column(string $table, string $column): bool
    {
        return self::$memo["c:$table.$column"] ??= Schema::hasColumn($table, $column);
    }

    public static function flush(): void
    {
        self::$memo = [];
    }
}
