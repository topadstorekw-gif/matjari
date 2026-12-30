<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** العميل المسجّل: أول حرف من اسمه مكان أيقونة الحساب في الهيدر والشريط السفلي، من أول لحظة وفي كل صفحة */
class AccountLetterTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_with_the_bar_sets_the_letter_before_the_bar(): void
    {
        $n = 0;
        foreach (glob(resource_path('pages/*.html')) as $f) {
            $h = file_get_contents($f);
            if (! str_contains($h, '<nav class="nbar"')) {
                continue;
            }
            $n++;
            $at = strpos($h, "h.dataset.ac='1'");
            $this->assertNotFalse($at, basename($f));
            $this->assertGreaterThan(strpos($h, '</header>'), $at, basename($f));
            $this->assertLessThan(strpos($h, '<nav class="nbar"'), $at, basename($f));
        }
        $this->assertGreaterThanOrEqual(11, $n);
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('html[data-ac] .site-header .account-mobile::after', $css);
        // الزائر أو الجلسة المنتهية: main.js يرجّع الأيقونة
        $this->assertStringContainsString('accountLetter(c && c.name)', file_get_contents(public_path('js/main.js')));
        $this->get('/')->assertOk()->assertSee("h.dataset.ac='1'", false);
    }
}
