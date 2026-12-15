<?php

namespace App\Http\Controllers;

use App\Services\BioPage;
use App\Services\Seo;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** GET /links — صفحة Bio (روابط إنستغرام)، بياناتها من لوحة التحكم ← الإعدادات ← صفحة Bio */
class BioController extends Controller
{
    public function page(Request $request, Settings $settings, BioPage $bio)
    {
        $b = $settings->get('bio');
        // ?preview=1 من لوحة التحكم: تُعرض للمدير حتى لو كانت الصفحة متوقفة
        $preview = $request->boolean('preview') && auth('admin')->check();
        if (empty($b['enabled']) && ! $preview) {
            return redirect('/');
        }
        $config = $bio->config($b);
        $name = $config['store']['name']['ar'];
        $desc = Str::limit($config['store']['tagline']['ar'] ?: Seo::siteDescription(), 160, '…');
        $head = Seo::head("{$name} | روابطنا", $desc, url('/links'), ! $preview, [
            '<meta property="og:image" content="'.e(url($config['store']['logo'])).'">',
            '<meta name="twitter:card" content="summary">',
        ]);
        $data = '<script>window.LINKS_CONFIG='.Seo::json($config).';</script>';

        $html = Seo::template('links');
        if ($config['style'] !== 'classic') {
            // شكل الصفحة من الخادم (بدون وميض)
            $html = str_replace('<body class="bl">', '<body class="bl bs-'.$config['style'].'">', $html);
        }

        return response(Seo::inject($html, $head, $data), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
