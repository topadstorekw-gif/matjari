<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * فحص وجود جدول/عمود مع حفظ النتيجة في الذاكرة: Schema::hasTable يسأل قاعدة البيانات في كل مرة،
 * وبعض الصفحات كانت تسأل نفس السؤال عدة مرات. الذاكرة تُمسح بعد كل طلب وبعد الـ migrations.
 * والنتائج تُحفظ أيضاً بين الطلبات في كاش المتجر 10 دقائق (تُمسح بعد أي migration، ولا تُحفظ في الاختبارات).
 * كاش المتجر الافتراضي (قاعدة البيانات) وليس كاش الملفات: cron يعمل بمستخدم root فتصير ملفات الكاش غير قابلة للكتابة من الموقع.
 */
class Has
{
    public const TTL = 600;

    private static array $memo = [];

    /** النتائج المحفوظة بين الطلبات (null = لم تُقرأ بعد في هذا الطلب) */
    private static ?array $stored = null;

    public static function table(string $table): bool
    {
        return self::$memo["t:$table"] ??= self::remember("t:$table", fn () => Schema::hasTable($table));
    }

    public static function column(string $table, string $column): bool
    {
        return self::$memo["c:$table.$column"] ??= self::remember("c:$table.$column", fn () => Schema::hasColumn($table, $column));
    }

    /** ذاكرة الطلب فقط (بعد كل طلب) */
    public static function flush(): void
    {
        self::$memo = [];
        self::$stored = null;
    }

    /** بعد الـ migrations: الذاكرة والنتائج المحفوظة بين الطلبات */
    public static function forget(): void
    {
        self::flush();
        if (self::persists()) {
            try {
                Cache::forget(self::key());
            } catch (\Throwable) {
                // الكاش غير متاح
            }
        }
    }

    private static function remember(string $k, callable $check): bool
    {
        if (! self::persists()) {
            return (bool) $check();
        }
        try {
            self::$stored ??= (array) Cache::get(self::key(), []);
            if (array_key_exists($k, self::$stored)) {
                return (bool) self::$stored[$k];
            }
            $v = (bool) $check();
            self::$stored[$k] = $v;
            // دمج مع المحفوظ الآن (لا نعيد كتابة نتائج قديمة قرأناها قبل migration)
            Cache::put(self::key(), [$k => $v] + (array) Cache::get(self::key(), []), self::TTL);

            return $v;
        } catch (\Throwable) {
            return (bool) $check();
        }
    }

    private static function persists(): bool
    {
        return ! app()->runningUnitTests();
    }

    /** المفتاح يتغير مع قاعدة البيانات ومجلد الـ migrations (ملف جديد بعد التحديث = نتائج جديدة) */
    private static function key(): string
    {
        $c = config('database.default');

        return 'has.schema.'.md5($c.'|'.config("database.connections.$c.database").'|'.config("database.connections.$c.prefix").'|'.@filemtime(database_path('migrations')));
    }
}
