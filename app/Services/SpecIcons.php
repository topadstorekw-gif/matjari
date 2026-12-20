<?php

namespace App\Services;

/** أيقونات صفوف المواصفات (products.specs[].icon) — نفس مفاتيح ICONS في public/js/spec-table.js؛ بدون أيقونة = تلقائية من اسم الخاصية */
class SpecIcons
{
    public const KEYS = ['brand', 'tag', 'hash', 'zap', 'charge', 'battery', 'plug', 'cpu', 'memory', 'storage', 'usb', 'cable', 'devs', 'phone', 'laptop', 'watch', 'screen', 'camera', 'sound', 'headphones', 'mic', 'gamepad', 'keyboard', 'mouse', 'wifi', 'bt', 'signal', 'sim', 'gps', 'globe', 'shield', 'lock', 'drop', 'temp', 'wind', 'sun', 'bulb', 'speed', 'clock', 'calendar', 'size', 'ruler', 'feather', 'weight', 'color', 'layers', 'box', 'gift', 'truck', 'gear', 'star', 'heart', 'check'];

    /** صف المواصفة كما يُحفظ: {k, v} و icon فقط إذا كانت من القائمة */
    public static function row(array $s): array
    {
        $row = ['k' => trim((string) ($s['k'] ?? '')), 'v' => trim((string) ($s['v'] ?? ''))];
        $icon = (string) ($s['icon'] ?? '');
        if ($icon !== '' && in_array($icon, self::KEYS, true)) {
            $row['icon'] = $icon;
        }

        return $row;
    }
}
