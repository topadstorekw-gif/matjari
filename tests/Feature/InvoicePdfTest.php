<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Mail\OrderEmail;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** فاتورة PDF: رابط العميل الخاص، طباعة المدير، ومرفق البريد */
class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    private object $order;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $id = DB::table('orders')->insertGetId([
            'order_number' => '482915', 'status' => 'processing', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 29.9, 'discount' => 5, 'shipping_fee' => 2, 'total' => 26.9, 'coupon_code' => 'SAVE5',
            'customer_name' => 'عبدالله <script>', 'customer_email' => 'c@x.com', 'customer_phone' => '+96551234567', 'shipping_country' => 'KW',
            'shipping_address' => json_encode(['country_name' => 'الكويت', 'area' => 'السالمية', 'block' => '10', 'street' => '5', 'delivery' => ['label' => 'توصيل عادي']], JSON_UNESCAPED_UNICODE),
            'customer_notes' => 'اتصل قبل الوصول', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $id, 'name_ar' => 'سماعة جيمنج', 'variant_ar' => 'أحمر', 'sku' => 'HX-1', 'image_url' => 'uploads/../../.env',
            'unit_price' => 14.95, 'qty' => 2, 'line_total' => 29.9]);
        $this->order = DB::table('orders')->find($id);
    }

    private function present(): array
    {
        return app(OrderController::class)->present($this->order);
    }

    public function test_html_escapes_and_shows_totals(): void
    {
        $html = \App\Services\InvoicePdf::html($this->present());
        $this->assertStringContainsString('عبدالله &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('26.900 د.ك', $html);
        $this->assertStringContainsString('المبلغ المطلوب عند الاستلام', $html);
        $this->assertStringContainsString('SAVE5', $html);
        $this->assertStringContainsString('اتصل قبل الوصول', $html);
        $this->assertStringNotContainsString('.env', $html);   // صورة خارج المجلد العام لا تُضمَّن
    }

    public function test_customer_link_requires_order_key(): void
    {
        $url = app(OrderController::class)->pdfUrl($this->order);
        $this->get('/api/orders/invoice.pdf?n=482915&k=wrong')->assertNotFound();
        $this->get('/api/orders/invoice.pdf?n=999999&k=x')->assertNotFound();
        $r = $this->get($url)->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertStringStartsWith('inline; filename="invoice-482915.pdf"', $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment;', $this->get($url.'&download=1')->headers->get('Content-Disposition'));
    }

    public function test_admin_print_requires_login(): void
    {
        $this->get('/api/admin/orders/'.$this->order->id.'/invoice.pdf')->assertStatus(401);
        $staff = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $r = $this->actingAs($staff, 'admin')->get('/api/admin/orders/'.$this->order->id.'/invoice.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->actingAs($staff, 'admin')->get('/api/admin/orders/999999/invoice.pdf')->assertNotFound();
    }

    public function test_order_emails_attach_pdf(): void
    {
        $d = $this->present();
        foreach (['placed', 'updated', 'admin_new'] as $kind) {
            $a = (new OrderEmail($d, $kind, '/order'))->attachments();
            $this->assertCount(1, $a, $kind);
            $this->assertSame('invoice-482915.pdf', $a[0]->as);
        }
        $this->assertSame([], (new OrderEmail($d, 'status', '/order'))->attachments());
    }

    public function test_failure_shows_reason_to_admin_only(): void
    {
        // صورة تُسقط mPDF ← إعادة المحاولة بدون صور تنجح
        $d = $this->present();
        $this->assertStringStartsWith('%PDF', \App\Services\InvoicePdf::render($d));
        $this->assertSame([], \App\Services\InvoicePdf::problems());
        // فشل كامل: خط غير موجود
        config(['view.paths' => [resource_path('views')]]);
        $fonts = resource_path('fonts/Tajawal-Regular.ttf');
        rename($fonts, $fonts.'.bak');
        try {
            $staff = Admin::create(['name' => 'S', 'email' => 's2@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
            $r = $this->actingAs($staff, 'admin')->get('/api/admin/orders/'.$this->order->id.'/invoice.pdf')->assertStatus(500);
            $this->assertStringContainsString('Tajawal-Regular.ttf', $r->getContent());
            auth('admin')->logout();
            $r = $this->get(app(OrderController::class)->pdfUrl($this->order))->assertStatus(500);
            $this->assertStringContainsString('مشكلة مؤقتة', $r->getContent());
            $this->assertStringNotContainsString('Tajawal', $r->getContent());
        } finally {
            rename($fonts.'.bak', $fonts);
        }
    }

    public function test_whatsapp_sends_invoice_pdf_after_order_confirmation(): void
    {
        app(\App\Services\Settings::class)->set('notifications', [
            'whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080',
            'evo_key' => \Illuminate\Support\Facades\Crypt::encryptString('k-1'), 'evo_instance' => 'topad', 'customer_placed' => true,
        ]);
        $sent = [];
        \Illuminate\Support\Facades\Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/chat/whatsappNumbers/')) {
                return \Illuminate\Support\Facades\Http::response([['exists' => true, 'jid' => '96551234567@s.whatsapp.net']]);
            }
            $sent[] = [$req->url(), $req->data()];

            return \Illuminate\Support\Facades\Http::response(['key' => ['id' => 'x']], 201);
        });
        app(\App\Services\OrderNotifier::class)->send($this->order->id, 'placed');
        $this->assertCount(2, $sent);
        $this->assertStringEndsWith('/message/sendText/topad', $sent[0][0]);
        $this->assertStringEndsWith('/message/sendMedia/topad', $sent[1][0]);
        $doc = $sent[1][1];
        $this->assertSame(['96551234567', 'document', 'application/pdf', 'invoice-482915.pdf'], [$doc['number'], $doc['mediatype'], $doc['mimetype'], $doc['fileName']]);
        $this->assertStringStartsWith('%PDF', base64_decode($doc['media']));
        $this->assertTrue(DB::table('audit_log')->where('action', 'order.whatsapp')->where('details', 'like', '%"kind":%"invoice"%')->where('details', 'like', '%"ok":%true%')->exists());   // MySQL يرتّب مفاتيح JSON

        // إيقاف خيار الفاتورة: رسالة نصية فقط
        app(\App\Services\Settings::class)->set('notifications', ['customer_invoice' => false]);
        $sent = [];
        app(\App\Services\OrderNotifier::class)->send($this->order->id, 'placed');
        $this->assertCount(1, $sent);
        // تحديث الحالة لا يرسل الفاتورة
        app(\App\Services\Settings::class)->set('notifications', ['customer_invoice' => true]);
        $sent = [];
        app(\App\Services\OrderNotifier::class)->send($this->order->id, 'status');
        $this->assertCount(1, $sent);
    }

    public function test_new_order_messages_name_the_chosen_option(): void
    {
        app(\App\Services\Settings::class)->set('notifications', [
            'whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080',
            'evo_key' => \Illuminate\Support\Facades\Crypt::encryptString('k-1'), 'evo_instance' => 'topad',
            'merchant_whatsapp' => true, 'merchant_numbers' => ['96550000000'],
        ]);
        DB::table('order_items')->insert(['order_id' => $this->order->id, 'name_ar' => 'شاحن', 'sku' => 'C-1', 'unit_price' => 1, 'qty' => 1, 'line_total' => 1]);
        $sent = [];
        \Illuminate\Support\Facades\Http::fake(function ($req) use (&$sent) {
            $sent[] = $req->data();

            return \Illuminate\Support\Facades\Http::response(str_contains($req->url(), 'whatsappNumbers') ? [['exists' => true, 'jid' => '96550000000@s.whatsapp.net']] : ['key' => ['id' => 'x']], 201);
        });
        app(\App\Services\OrderNotifier::class)->send($this->order->id, 'admin_new');
        $text = collect($sent)->pluck('text')->filter()->implode("\n");
        $this->assertStringContainsString('• سماعة جيمنج — أحمر × 2', $text);
        $this->assertStringContainsString('• شاحن × 1', $text);   // بدون خيار: كما كان

        foreach (['placed', 'admin_new'] as $view) {
            $mail = new OrderEmail($this->present(), $view, 'https://x/o');
            $c = $mail->content();
            $body = view($c->text, $c->with + get_object_vars($mail))->render();
            $this->assertStringContainsString('- سماعة جيمنج — أحمر ', $body, $view);
            $this->assertStringNotContainsString('شاحن —', $body, $view);
        }
    }

    public function test_webp_product_image_is_embedded(): void
    {
        $dir = public_path('uploads/test-inv');
        @mkdir($dir, 0775, true);
        $im = imagecreatetruecolor(400, 300);
        imagewebp($im, $dir.'/p.webp');
        try {
            $d = $this->present();
            $d['items'] = collect($d['items'])->map(fn ($i) => ['image' => 'uploads/test-inv/p.webp'] + $i)->all();
            $html = \App\Services\InvoicePdf::html($d);
            $this->assertStringContainsString('data:image/png;base64,', $html);
            $d['items'] = collect($d['items'])->map(fn ($i) => array_merge($i, ['image' => url('/uploads/test-inv/p.webp?v=2')]))->all();
            $this->assertStringContainsString('data:image/png;base64,', \App\Services\InvoicePdf::html($d));
        } finally {
            @unlink($dir.'/p.webp');
            @rmdir($dir);
        }
    }

    public function test_customer_account_lists_pdf_link(): void
    {
        $this->assertStringContainsString('/api/orders/invoice.pdf?n=482915&k=', app(OrderController::class)->pdfUrl($this->order));
    }
}
