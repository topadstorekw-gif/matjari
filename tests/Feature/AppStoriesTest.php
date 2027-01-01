<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «ستوري المنتجات» في رئيسية التطبيق: لوحة التحكم ← /api/home stories */
class AppStoriesTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, int $stock = 4, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => 23, 'compare_at_price' => 28, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function login(string $role = 'owner'): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    public function test_owner_picks_ordered_products_and_app_gets_only_sellable_ones(): void
    {
        [$a, $out, $hid, $b] = [$this->product('a'), $this->product('out', 0), $this->product('hid', 4, false), $this->product('b')];
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->assertOk()->json());

        $this->login();
        $s = $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'product_ids' => [$b, $out, $hid, $a], 'seconds' => 8])->assertOk()->json('stories');
        $this->assertSame([$b, $out, $hid, $a], array_column($s['products'], 'id'));
        $this->assertSame([null, 'stock', 'hidden', null], array_column($s['products'], 'off'));
        $this->assertTrue($s['live']);
        $this->assertSame($s, $this->getJson('/api/admin/app-manage')->json('stories'));

        $home = $this->getJson('/api/home')->assertOk()->json('stories');
        $this->assertSame(8, $home['seconds']);
        $this->assertSame(['b', 'a'], array_column($home['products'], 'slug'));
        $this->assertEquals(23, $home['products'][0]['price']);
        $this->assertEquals(28, $home['products'][0]['old']);
        // تصل صفحة المتجر من الخادم (html) وليس داخل بيانات home.js
        $this->assertStringNotContainsString('"stories":', $this->get('/')->assertOk()->getContent());

        // توفّر مرة ثانية ← يرجع في مكانه
        DB::table('product_variants')->where('product_id', $out)->update(['stock_qty' => 1]);
        $this->assertSame(['b', 'out', 'a'], array_column($this->getJson('/api/home')->json('stories.products'), 'slug'));

        // إيقاف: تختفي والقائمة تبقى محفوظة
        $this->putJson('/api/admin/app-manage/stories', ['enabled' => false, 'product_ids' => [$b, $a], 'seconds' => 8])->assertOk();
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
        $this->assertCount(2, $this->getJson('/api/admin/app-manage')->json('stories.products'));
    }

    public function test_all_sold_out_sends_nothing(): void
    {
        $id = $this->product('x', 0);
        $this->login();
        $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'product_ids' => [$id], 'seconds' => 6])->assertOk()->assertJsonPath('stories.live', false);
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
    }

    public function test_validation_and_access(): void
    {
        $id = $this->product('x');
        $ok = ['enabled' => true, 'product_ids' => [$id], 'seconds' => 6];
        $this->putJson('/api/admin/app-manage/stories', $ok)->assertUnauthorized();
        $this->login();
        foreach ([['product_ids' => []], ['product_ids' => [999999]], ['product_ids' => [$id, $id]], ['seconds' => 2], ['seconds' => 16], ['product_ids' => range(1, 21)]] as $bad) {
            $this->putJson('/api/admin/app-manage/stories', $bad + $ok)->assertStatus(422);
        }
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
    }

    public function test_images_open_a_category_or_link_and_old_apps_keep_products(): void
    {
        $p = $this->product('a');
        [$cat, $hid] = [DB::table('categories')->insertGetId(['slug' => 'audio', 'name_ar' => 'سماعات', 'is_active' => true]), DB::table('categories')->insertGetId(['slug' => 'old', 'name_ar' => 'قديم', 'is_active' => false])];
        $img = fn (array $x = []) => $x + ['type' => 'image', 'image' => 'images/pw/classic.webp', 'title' => 'عروض', 'link_type' => 'category', 'link_id' => $cat];
        $this->assertFileExists(public_path('images/pw/classic.webp'));
        $this->login();
        $save = fn (array $items) => $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'seconds' => 6, 'items' => $items]);

        $s = $save([$img(), ['type' => 'product', 'id' => $p], $img(['title' => 'مخفي', 'link_id' => $hid]), $img(['title' => 'انستا', 'link_type' => 'url', 'link_url' => 'instagram.com/x'])])->assertOk()->json('stories');
        $this->assertSame([null, null, 'link', null], array_column($s['items'], 'off'));
        $this->assertSame($s, $this->getJson('/api/admin/app-manage')->json('stories'));

        $home = $this->getJson('/api/home')->json('stories');
        $this->assertSame(['image', 'product', 'image'], array_column($home['items'], 'type'));
        $this->assertSame(['/c/audio', 'https://instagram.com/x'], array_column($home['items'], 'link'));
        $this->assertGreaterThan(0, $home['items'][0]['w'] * $home['items'][0]['h']);
        $this->assertSame(['a'], array_column($home['products'], 'slug'));   // النسخ قبل 1.0.15

        // نفس الرقم يبقى بعد التعديل حتى لا ترجع الدائرة «جديدة» عند العميل
        $id = $s['items'][0]['id'];
        $this->assertSame($id, $save([$img(['id' => $id, 'title' => 'اسم ثاني'])])->json('stories.items.0.id'));
        $this->assertSame([], $this->getJson('/api/home')->json('stories.products'));

        foreach ([['title' => ''], ['image' => 'images/none.png'], ['image' => '../.env'], ['link_id' => 999], ['link_type' => 'url', 'link_url' => 'javascript:alert(1)'], ['link_type' => 'url', 'link_url' => '//evil.com'], ['link_type' => 'url', 'link_url' => '/\\evil.com'], ['link_type' => 'url', 'link_url' => '']] as $bad) {
            $save([$img($bad)])->assertStatus(422);
        }

        // منتجات فقط: نفس شكل الرد القديم، ولوحة مفتوحة من قبل التحديث ما زالت تحفظ
        $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'product_ids' => [$p], 'seconds' => 6])->assertOk();
        $this->assertArrayNotHasKey('items', $this->getJson('/api/home')->json('stories'));
    }

    public function test_short_name_goes_to_the_app_and_stays_with_its_product(): void
    {
        [$a, $b] = [$this->product('a'), $this->product('b')];
        $this->login();
        $put = fn (array $items) => $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'items' => $items, 'seconds' => 6]);

        $s = $put([['type' => 'product', 'id' => $b, 'short' => ' 12 برو أسود '], ['type' => 'product', 'id' => $a, 'short' => '']])->assertOk()->json('stories.items');
        $this->assertSame(['12 برو أسود', ''], array_column($s, 'short'));

        $home = $this->getJson('/api/home')->json('stories');
        $this->assertSame('12 برو أسود', $home['items'][0]['short']);
        $this->assertSame('منتج b', $home['items'][0]['name']);
        $this->assertArrayNotHasKey('short', $home['items'][1]);
        $this->assertSame(['b', 'a'], array_column($home['products'], 'slug'));

        // بدون أي اسم قصير ولا صورة: الرد مثل قبل
        $put([['type' => 'product', 'id' => $a]])->assertOk();
        $this->assertArrayNotHasKey('items', $this->getJson('/api/home')->json('stories'));
        $put([['type' => 'product', 'id' => $a, 'short' => str_repeat('ا', 21)]])->assertStatus(422);
    }

    public function test_store_home_shows_the_same_stories_with_its_own_switch(): void
    {
        [$a, $out, $b] = [$this->product('a'), $this->product('out', 0), $this->product('b')];
        $cat = DB::table('categories')->insertGetId(['slug' => 'audio', 'name_ar' => 'سماعات', 'is_active' => true]);
        $this->login();
        $items = [
            ['type' => 'product', 'id' => $b, 'short' => 'قصير'], ['type' => 'product', 'id' => $out],
            ['type' => 'image', 'image' => 'images/pw/classic.webp', 'title' => '<b>"عروض"</b>', 'link_type' => 'category', 'link_id' => $cat], ['type' => 'product', 'id' => $a],
        ];
        $put = fn (array $x) => $this->putJson('/api/admin/app-manage/stories', $x + ['items' => $items, 'seconds' => 8]);
        $data = function (): ?array {
            $html = $this->get('/')->assertOk()->getContent();

            return preg_match('#<script type="application/json" id="storiesData">(.*?)</script>#s', $html, $m) ? json_decode($m[1], true) : null;
        };
        $this->assertNull($data());
        $this->assertStringNotContainsString('stories.js', $this->get('/')->getContent());

        // لوحة قديمة بدون web: المتجر مثل التطبيق
        $put(['enabled' => true])->assertOk()->assertJsonPath('stories.web', true);
        $this->assertCount(3, $data()['items']);

        // التطبيق والمتجر مستقلان
        $put(['enabled' => false, 'web' => true])->assertOk()->assertJsonPath('stories.live', true);
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
        $d = $data();
        $this->assertSame(8, $d['seconds']);
        $this->assertSame(['product', 'image', 'product'], array_column($d['items'], 'type'));   // النافد لا يظهر، ونفس الترتيب
        $this->assertSame('/images/pw/classic.webp', $d['items'][1]['image']);
        $this->assertSame('/c/audio', $d['items'][1]['link']);
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('<span class="stq-n">قصير</span>', $html);
        $this->assertStringNotContainsString('<b>"عروض"</b>', $html);
        $this->assertMatchesRegularExpression('#js/stories\.js\?v=\d{5,}#', $html);
        $this->assertMatchesRegularExpression('#css/stories\.css\?v=\d{5,}#', $html);

        $put(['enabled' => true, 'web' => false])->assertOk()->assertJsonPath('stories.web', false);
        $this->assertNull($data());
        $this->assertCount(2, $this->getJson('/api/home')->json('stories.products'));
        // لوحة قديمة لا تغيّر مفتاح المتجر المحفوظ
        $put(['enabled' => true])->assertOk()->assertJsonPath('stories.web', false);

        $put(['enabled' => false, 'web' => true, 'items' => []])->assertStatus(422);
        $put(['enabled' => true, 'web' => 'x'])->assertStatus(422);
    }

    public function test_category_shows_its_products_with_count_and_order(): void
    {
        $cat = fn (string $slug, ?int $parent = null, bool $on = true) => DB::table('categories')->insertGetId(['slug' => $slug, 'name_ar' => 'قسم '.$slug, 'parent_id' => $parent, 'is_active' => $on]);
        [$audio, $other, $hid] = [$cat('audio'), $cat('other'), $cat('hid', null, false)];
        $sub = $cat('sub', $audio);
        $put = fn (string $slug, int $c, int $day, int $stock = 4) => tap($this->product($slug, $stock), fn ($id) => DB::table('products')->where('id', $id)->update(['category_id' => $c, 'created_at' => now()->subDays($day)]));
        [$a, $b, $c, $d] = [$put('a', $audio, 9), $put('b', $sub, 1), $put('c', $audio, 5), $put('d', $other, 2)];
        $put('sold', $audio, 0, 0);
        DB::table('category_product')->insert(['category_id' => $audio, 'product_id' => $d]);   // d في القسمين
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^\\d+$', 'currency_code' => 'KWD']);
        $order = DB::table('orders')->insertGetId(['order_number' => uniqid('N-'), 'status' => 'completed', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 1, 'total' => 1, 'customer_name' => 'محمد العلي', 'customer_email' => 'name@example.com', 'customer_phone' => '50000000', 'shipping_country' => 'KW', 'shipping_address' => '{}',
            'created_at' => now()->subDay(), 'updated_at' => now()]);
        DB::table('order_items')->insert(['order_id' => $order, 'product_id' => $c, 'name_ar' => 'c', 'sku' => 'c', 'unit_price' => 1, 'qty' => 3, 'line_total' => 3]);
        $this->login();
        $row = fn (int $id, int $count = 3, string $sort = 'new') => ['type' => 'category', 'category_id' => $id, 'count' => $count, 'sort' => $sort];
        $save = fn (array $items) => $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'web' => true, 'seconds' => 6, 'items' => $items]);
        $slugs = fn (string $k = 'products') => array_column($this->getJson('/api/home')->assertOk()->json('stories.'.$k) ?? [], 'slug');

        // القسم وفروعه، النافد لا يأخذ مكان متوفر، وبنفس الترتيب المختار
        foreach (['new' => ['b', 'd', 'c'], 'old' => ['a', 'c', 'd'], 'best' => ['c', 'b', 'd']] as $sort => $want) {
            $s = $save([$row($audio, 3, $sort)])->assertOk()->json('stories');
            $this->assertSame($want, $slugs(), $sort);
            $this->assertSame([3, null, 'قسم audio', $sort], [$s['items'][0]['now'], $s['items'][0]['off'], $s['items'][0]['name'], $s['items'][0]['sort']]);
            $this->assertTrue($s['live']);
        }
        $this->assertSame($s, $this->getJson('/api/admin/app-manage')->json('stories'));
        // دائرة واحدة باسم القسم فيها منتجاته، والنسخ الأقدم من 1.0.37 تقرأ products
        $home = $this->getJson('/api/home')->json('stories');
        $this->assertArrayNotHasKey('items', $home);
        $this->assertSame([['category', 'قسم audio', ['c', 'b', 'd']]], array_map(fn ($x) => [$x['type'], $x['name'], array_column($x['products'], 'slug')], $home['circles']));

        // اسم يختاره المالك، والقسم كامل في دائرته حتى لو منتجه مضاف بنفسه أو في قسم ثاني؛ والنسخ الأقدم بدون تكرار
        $s = $save([$row($audio, 2) + ['title' => ' سماعات مختارة '], ['type' => 'product', 'id' => $b, 'short' => 'قصير'], $row($other, 5)])->assertOk()->json('stories');
        $this->assertSame([2, 1], [$s['items'][0]['now'], $s['items'][2]['now']]);
        $this->assertSame(['قسم audio', 'سماعات مختارة', ''], [$s['items'][0]['name'], $s['items'][0]['title'], $s['items'][2]['title']]);
        $home = $this->getJson('/api/home')->json('stories');
        $this->assertSame(['سماعات مختارة', 'منتج b', 'قسم other'], array_column($home['circles'], 'name'));
        $this->assertSame([['b', 'd'], ['d']], [array_column($home['circles'][0]['products'], 'slug'), array_column($home['circles'][2]['products'], 'slug')]);
        $this->assertSame(['d', 'b'], array_column($home['items'], 'slug'));
        $this->assertSame(['d', 'b'], array_column($home['products'], 'slug'));
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'class="stq-i"'));
        $this->assertStringContainsString('<span class="stq-n">سماعات مختارة</span>', $html);
        $this->assertStringContainsString('data-id="'.$b.' '.$d.'"', $html);
        $this->assertStringContainsString('"options":false', $html);
        preg_match('#id="storiesData">(.*?)</script>#s', $html, $m);
        $this->assertSame([[0, $b], [0, $d], [1, $b], [2, $d]], array_map(fn ($i) => [$i['c'], $i['id']], json_decode($m[1], true)['items']));

        // عشوائي: ثابت داخل الساعة ويتبدل بعدها، وكل الأقسام المخفية لا تظهر
        $save([$row($audio, 4, 'random')])->assertOk();
        $this->travelTo(now()->startOfHour()->addMinute());
        $first = $slugs();
        $this->assertEqualsCanonicalizing(['a', 'b', 'c', 'd'], $first);
        $this->travel(50)->minutes();
        $this->assertSame($first, $slugs());
        $seen = [];
        for ($i = 0; $i < 8; $i++) {
            $this->travel(1)->hours();
            $seen[] = implode($slugs());
        }
        $this->assertGreaterThan(1, count(array_unique($seen)));
        $save([$row($hid, 3)])->assertOk()->assertJsonPath('stories.items.0.off', 'link')->assertJsonPath('stories.live', false);
        $this->assertSame([], $slugs());

        foreach ([[$row(999, 3)], [$row($audio, 0)], [$row($audio, 21)], [$row($audio, 3, 'price')], [$row($audio, 2), $row($audio, 3)], [$row($audio) + ['title' => str_repeat('ا', 41)]], [['type' => 'category', 'category_id' => $audio]]] as $bad) {
            $save($bad)->assertStatus(422);
        }
        $save([$row($audio, 20), $row($other, 20), $row($sub, 20)])->assertOk();
        $many = array_map(fn ($n) => $row($cat('m'.$n), 20), range(1, 6));
        $save(array_slice($many, 0, 5))->assertOk();
        $save($many)->assertStatus(422);   // المجموع حتى 100
    }
}
