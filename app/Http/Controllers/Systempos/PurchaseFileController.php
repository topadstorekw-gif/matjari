<?php

namespace App\Http\Controllers\Systempos;

use App\Support\Has;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * مرفقات فاتورة الشراء (صورة أو PDF لفاتورة المورد) — للرجوع لها لاحقاً.
 * الملفات خاصة في storage/app/purchase-files (لا تُخدم من public)، وتُعرض فقط للمدير عبر GET purchases/files/{file}.
 * القائمة محفوظة في pos_purchases.attachments (json: [{file, name, type}]).
 */
class PurchaseFileController extends Base
{
    public const MAX = 10;

    public const PATTERN = '/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|heic|pdf)$/';

    public static function dir(): string
    {
        return storage_path('app/purchase-files');
    }

    /** مسارات كل المرفقات المحفوظة (للنسخ الاحتياطي) */
    public static function files(): array
    {
        return array_values(array_filter(glob(self::dir().'/*') ?: [], fn ($f) => is_file($f) && preg_match(self::PATTERN, basename($f))));
    }

    /** POST systempos/purchases/files {file} — رفع ملف (يُربط بالفاتورة بعدها عبر purchases/{id}/files) */
    public function upload(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240']], [
            'file.required' => 'اختر ملف الفاتورة.', 'file.mimes' => 'الملف لازم يكون صورة أو PDF.', 'file.max' => 'حجم الملف أكبر من 10 ميغا.',
        ]);
        $f = $request->file('file');
        $ext = strtolower($f->getClientOriginalExtension() ?: $f->extension() ?: 'jpg');
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        in_array($ext, ['jpg', 'png', 'webp', 'heic', 'pdf'], true) || abort(422, 'الملف لازم يكون صورة أو PDF.');
        is_dir(self::dir()) || mkdir(self::dir(), 0755, true);
        $name = bin2hex(random_bytes(16)).'.'.$ext;
        $f->move(self::dir(), $name);

        return response()->json(['file' => self::item(['file' => $name, 'name' => mb_substr($f->getClientOriginalName() ?: $name, 0, 150)])], 201);
    }

    /** GET systempos/purchases/files/{file} — عرض الملف للمدير */
    public function show(string $file)
    {
        preg_match(self::PATTERN, $file) || abort(404);
        $path = self::dir().'/'.$file;
        is_file($path) || abort(404, 'الملف غير موجود.');

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** POST systempos/purchases/{id}/files {attachments: [{file, name}]} — قائمة مرفقات الفاتورة كاملة (الملف المحذوف من القائمة يُحذف) */
    public function attach(Request $request, int $id): JsonResponse
    {
        Has::column('pos_purchases', 'attachments') || abort(422, 'اضغط «تحديث الآن» من لوحة التحكم أولاً.');
        $p = DB::table('pos_purchases')->find($id) ?? abort(404, 'الفاتورة غير موجودة.');
        $d = $request->validate([
            'attachments' => ['present', 'array', 'max:'.self::MAX],
            'attachments.*.file' => ['required', 'string', 'regex:'.self::PATTERN],
            'attachments.*.name' => ['nullable', 'string', 'max:150'],
        ], ['attachments.max' => 'الحد '.self::MAX.' ملفات لكل فاتورة.']);
        $new = collect($d['attachments'])->unique('file')->filter(fn ($a) => is_file(self::dir().'/'.$a['file']))
            ->map(fn ($a) => ['file' => $a['file'], 'name' => $a['name'] ?? $a['file']])->values()->all();
        $keep = array_column($new, 'file');
        foreach (self::list($p) as $old) {
            in_array($old['file'], $keep, true) || @unlink(self::dir().'/'.$old['file']);
        }
        DB::table('pos_purchases')->where('id', $id)->update(['attachments' => $new ? json_encode($new, JSON_UNESCAPED_UNICODE) : null, 'updated_at' => now()]);

        return response()->json(['message' => 'تم حفظ مرفقات الفاتورة.', 'attachments' => array_map([self::class, 'item'], $new)]);
    }

    public static function list(object $p): array
    {
        $a = json_decode((string) ($p->attachments ?? ''), true);

        return is_array($a) ? array_values(array_filter($a, fn ($x) => is_array($x) && preg_match(self::PATTERN, (string) ($x['file'] ?? '')))) : [];
    }

    public static function present(object $p): array
    {
        return array_map([self::class, 'item'], self::list($p));
    }

    public static function item(array $a): array
    {
        return ['file' => $a['file'], 'name' => $a['name'] ?? $a['file'], 'type' => str_ends_with($a['file'], '.pdf') ? 'pdf' : 'image'];
    }

    /** يحذف ملفات الفاتورة من التخزين (عند حذفها) */
    public static function removeAll(object $p): void
    {
        foreach (self::list($p) as $a) {
            @unlink(self::dir().'/'.$a['file']);
        }
    }
}
