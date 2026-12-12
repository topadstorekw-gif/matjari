<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Export;
use App\Services\Systempos\Money;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Reports;
use App\Services\WhatsApp;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * تقارير الأرباح والفلوس (المرحلة 2) + تقارير الرقابة (المرحلة 6). كلها تقبل ?format=csv|pdf للتصدير (128).
 * للمالك والمدير فقط.
 */
class ReportController extends Base
{
    private const METHODS = ['cash' => 'كاش', 'knet' => 'كي نت', 'card' => 'بطاقة', 'credit' => 'آجل', 'bank' => 'تحويل بنكي', 'link' => 'رابط دفع', 'balance' => 'رصيد العميل', 'courier' => 'كاش مع المندوب'];

    private function range(Request $request, int $defDays = 0): array
    {
        $to = $this->date($request->query('to')) ?? self::today();
        $from = $this->date($request->query('from')) ?? Carbon::parse($to)->subDays($defDays)->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 1100) {
            $from = Carbon::parse($to)->subDays(1100)->toDateString();
        }

        return [$from, $to];
    }

    private function date($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private static function m($v): string
    {
        return number_format((float) $v, 3, '.', '');
    }

    /** GET systempos/reports/profit?from=&to= (111، 159، 160، 161، 177 قائمة الدخل) */
    public function profit(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $p = $r->profit($from, $to);
        if ($f = $request->query('format')) {
            $rows = [
                ['مبيعات المحل', self::m($p['pos']['revenue'])], ['مبيعات الموقع والتطبيق', self::m($p['online']['revenue'])], ['إجمالي المبيعات', self::m($p['revenue'])],
                ['تكلفة البضاعة المباعة', self::m(-$p['cogs'])], ['الربح الإجمالي', self::m($p['gross_profit'])],
                ['رسوم الشحن من العملاء', self::m($p['shipping_income'])], ['تكلفة التوصيل الفعلية', self::m(-$p['delivery_cost'])], ['عمولات كي نت والبطاقات', self::m(-$p['fees'])],
            ];
            foreach ($p['expenses_by_category'] as $c) {
                $rows[] = ['مصروف: '.$c['name'], self::m(-$c['amount'])];
            }
            $rows[] = ['صافي الربح', self::m($p['net_profit'])];

            return Export::as($f, "profit-{$from}-{$to}", 'قائمة الدخل (الأرباح)', ['البند', 'المبلغ د.ك'], $rows,
                ['عدد الفواتير والطلبات' => $p['orders'], 'هامش الربح الإجمالي' => ($p['margin'] ?? 0).'%', 'هامش الصافي' => ($p['net_margin'] ?? 0).'%'], "من {$from} إلى {$to}");
        }

        return response()->json($p + ['margin_colors' => PosConfig::get()['margin']]);
    }

    /** GET systempos/reports/today (181، 143) */
    public function todayReport(Reports $r): Response
    {
        return response()->json($r->today());
    }

    /** GET systempos/reports/breakdown?by=product|category|brand|source&source=all|pos|online (113، 114) */
    public function breakdown(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $by = in_array($request->query('by'), ['product', 'category', 'brand', 'source'], true) ? $request->query('by') : 'product';
        $src = in_array($request->query('source'), ['pos', 'online'], true) ? $request->query('source') : 'all';
        $rows = $r->breakdown($from, $to, $by, $src);
        if ($f = $request->query('format')) {
            $t = ['product' => 'المنتج', 'category' => 'القسم', 'brand' => 'العلامة', 'source' => 'المصدر'][$by];

            return Export::as($f, "profit-{$by}-{$from}-{$to}", 'الربح حسب '.$t, [$t, 'الكمية', 'المبيعات', 'التكلفة', 'الربح', 'الهامش %', 'النسبة من المبيعات %'],
                array_map(fn ($x) => [$x['name'], $x['qty'], self::m($x['revenue']), self::m($x['cost']), self::m($x['profit']), $x['margin'], $x['share']], $rows), [], "من {$from} إلى {$to}");
        }

        return response()->json(['from' => $from, 'to' => $to, 'by' => $by, 'rows' => $rows, 'margin_colors' => PosConfig::get()['margin']]);
    }

    /** GET systempos/reports/invoices?source=&page= (115) */
    public function invoices(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 6);
        $src = in_array($request->query('source'), ['pos', 'online'], true) ? $request->query('source') : 'all';
        if ($f = $request->query('format')) {
            $d = $r->invoices($from, $to, $src, 1, 5000);

            return Export::as($f, "invoices-{$from}-{$to}", 'ربح كل فاتورة', ['المصدر', 'الرقم', 'التاريخ', 'العميل', 'المبيعات', 'التكلفة', 'الشحن', 'التوصيل', 'الربح', 'الهامش %'],
                $d['invoices']->map(fn ($x) => [$x['src'] === 'pos' ? 'المحل' : 'أونلاين', $x['number'], Carbon::parse($x['at'])->tz('Asia/Kuwait')->format('Y-m-d H:i'), $x['customer'],
                    self::m($x['revenue']), self::m($x['cost']), self::m($x['shipping']), self::m($x['delivery']), self::m($x['profit']), $x['margin']])->all(), [], "من {$from} إلى {$to}");
        }

        return response()->json(['from' => $from, 'to' => $to] + $r->invoices($from, $to, $src, max(1, $request->integer('page', 1))));
    }

    /** GET systempos/reports/control?from=&to=&tab=cashiers|voids|below|discounts (المرحلة 6: 120، 121، 122) */
    public function control(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $d = $r->control($from, $to);
        if ($f = $request->query('format')) {
            $dt = fn ($v) => $v ? Carbon::parse($v)->tz('Asia/Kuwait')->format('Y-m-d H:i') : '';
            $sub = "من {$from} إلى {$to}";

            return match ($request->query('tab')) {
                'voids' => Export::as($f, "voids-{$from}-{$to}", 'الفواتير الملغاة', ['الرقم', 'التاريخ', 'الكاشير', 'ألغاها', 'المبلغ', 'السبب'],
                    $d['voids']->map(fn ($x) => [$x['number'], $dt($x['voided_at']), $x['cashier'], $x['voided_by'], self::m($x['total']), $x['void_reason']])->all(), [], $sub),
                'below' => Export::as($f, "below-cost-{$from}-{$to}", 'البيع بأقل من التكلفة', ['الرقم', 'التاريخ', 'الكاشير', 'المنتجات', 'الخسارة'],
                    array_map(fn ($x) => [$x['number'], $dt($x['at']), $x['cashier'], implode('، ', array_column($x['items'], 'name')), self::m($x['loss'])], $d['below']), [], $sub),
                'discounts' => Export::as($f, "discounts-{$from}-{$to}", 'البيع بأقل من السعر (الخصومات)', ['الرقم', 'التاريخ', 'الكاشير', 'السعر الأصلي', 'المدفوع', 'الخصم', '%', 'السبب'],
                    array_map(fn ($x) => [$x['number'], $dt($x['at']), $x['cashier'], self::m($x['list_total']), self::m($x['total']), self::m($x['off']), $x['pct'], $x['reason']], $d['discounts']), [], $sub),
                default => Export::as($f, "cashiers-{$from}-{$to}", 'مبيعات كل كاشير', ['الكاشير', 'الفواتير', 'المبيعات', 'متوسط الفاتورة', 'الخصومات', 'المرتجع', 'الملغاة', 'الربح'],
                    $d['cashiers']->map(fn ($x) => [$x['name'], $x['count'], self::m($x['total']), self::m($x['average']), self::m($x['off_total']), self::m($x['refunded']), $x['voids'].' ('.self::m($x['voids_total']).')', self::m($x['profit'])])->all(), [], $sub),
            };
        }

        return response()->json(['from' => $from, 'to' => $to] + $d);
    }

    /** GET systempos/reports/day?date=&shift_id= (117 تقرير نهاية اليوم Z) */
    public function day(Request $request, Reports $r): Response
    {
        $date = $this->date($request->query('date')) ?? self::today();
        $shift = $request->integer('shift_id') ?: null;
        $d = $r->day($date, $shift);
        if ($f = $request->query('format')) {
            $rows = [['عدد الفواتير', $d['sales']['count']], ['عدد القطع', $d['sales']['items']], ['إجمالي المبيعات', self::m($d['sales']['total'])],
                ['الخصومات', self::m($d['sales']['discount'])], ['التقريب', self::m($d['sales']['rounding'])], ['المرتجع', self::m($d['sales']['refunded'])], ['آجل غير مدفوع', self::m($d['sales']['credit'])]];
            foreach ($d['methods'] as $m) {
                $rows[] = ['الدفع: '.(self::METHODS[$m['method']] ?? $m['method']), self::m($m['amount'])];
            }
            foreach ($d['cash_moves'] as $m) {
                $rows[] = ['الدرج: '.$m['label'], self::m($m['amount'])];
            }
            $rows[] = ['فواتير ملغاة', $d['voids']['count'].' ('.self::m($d['voids']['total']).')'];
            if ($d['profit']) {
                $rows[] = ['الطلبات الأونلاين', $d['online']['count'].' ('.self::m($d['online']['total']).')'];
                $rows[] = ['الربح الإجمالي', self::m($d['profit']['gross_profit'])];
                $rows[] = ['صافي الربح', self::m($d['profit']['net_profit'])];
            }

            return Export::as($f, "z-report-{$date}", 'تقرير نهاية اليوم (Z)', ['البند', 'القيمة'], $rows, [], $shift ? 'وردية #'.$shift : $date);
        }

        return response()->json($d + ['method_names' => self::METHODS]);
    }

    /** GET systempos/reports/cashflow?from=&to=&account_id= (176) */
    public function cashflow(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $d = $r->cashflow($from, $to, $request->integer('account_id') ?: null);
        if ($f = $request->query('format')) {
            $rows = $d['by_type']->map(fn ($x) => [$x['label'], self::m($x['in']), self::m($x['out'])])->all();
            $rows[] = ['الإجمالي', self::m($d['in']), self::m($d['out'])];
            foreach ($d['accounts'] as $a) {
                $rows[] = ['حساب '.$a['name'].' (افتتاحي '.self::m($a['opening']).' ← ختامي '.self::m($a['closing']).')', self::m($a['in']), self::m($a['out'])];
            }

            return Export::as($f, "cashflow-{$from}-{$to}", 'التدفق النقدي', ['البند', 'داخل', 'خارج'], $rows, ['الصافي' => self::m($d['net'])], "من {$from} إلى {$to}");
        }

        return response()->json($d);
    }

    /** GET systempos/reports/capital?as_of= (112 رأس المال الحالي، 177 الميزانية) */
    public function capital(Request $request, Reports $r): Response
    {
        $d = $r->capital($this->date($request->query('as_of')));
        if ($f = $request->query('format')) {
            $rows = [['الأصول', ''], ...array_map(fn ($a) => ['  '.$a['name'], self::m($a['balance'])], $d['assets']['accounts']),
                ['  المخزون (بالتكلفة)', self::m($d['assets']['inventory'])], ['  ديون على العملاء (آجل)', self::m($d['assets']['receivables'])], ['إجمالي الأصول', self::m($d['assets']['total'])],
                ['الالتزامات', ''], ['  ديون الموردين', self::m($d['liabilities']['suppliers'])], ['  مصاريف مستحقة', self::m($d['liabilities']['expenses_due'])],
                ['  عرابين وحجوزات العملاء', self::m($d['liabilities']['deposits'])], ['إجمالي الالتزامات', self::m($d['liabilities']['total'])],
                ['حقوق المالك', ''], ['  رأس المال المدفوع', self::m($d['equity']['paid_in'])], ['  الأرباح المحتجزة', self::m($d['equity']['retained'])],
                ['صافي قيمة المحل (رأس المال الحالي)', self::m($d['equity']['net_worth'])]];

            return Export::as($f, 'balance-'.$d['as_of'], 'الميزانية ورأس المال', ['البند', 'د.ك'], $rows, [], 'حتى '.$d['as_of']);
        }

        return response()->json($d);
    }

    /** POST systempos/reports/daily/send {date?} — إرسال التقرير اليومي على واتساب الآن (118) */
    public function sendDaily(Request $request, Reports $r, WhatsApp $wa): Response
    {
        $date = $this->date($request->input('date')) ?? self::today();
        $nums = PosConfig::get()['daily_report']['numbers'] ?: app(\App\Services\Settings::class)->get('notifications')['merchant_numbers'];
        $nums || abort(422, 'أضف رقم واتساب للتقرير في الإعدادات.');
        $text = $r->dailyText($date);
        $errors = [];
        foreach ($nums as $n) {
            ($e = $wa->sendText($n, $text)) && $errors[] = $e;
        }
        if ($errors && count($errors) === count($nums)) {
            return response()->json(['error' => ['message' => $errors[0]], 'text' => $text], 422);
        }

        return response()->json(['message' => 'تم إرسال التقرير.', 'text' => $text]);
    }

    /** يُستدعى كل دقيقة (systempos:daily) أو عند فتح نقطة البيع: يرسل التقرير اليومي مرة واحدة بعد الوقت المحدد */
    public static function runDaily(): bool
    {
        try {
            $cfg = PosConfig::get();
            $dr = $cfg['daily_report'];
            $now = now('Asia/Kuwait');
            $today = $now->toDateString();
            if (! $dr['enabled'] || $cfg['daily_sent'] === $today || $now->format('H:i') < $dr['time']) {
                return false;
            }
            if (! \Illuminate\Support\Facades\Cache::add('pos.daily.'.$today, 1, 600)) {
                return false;
            }
            PosConfig::set(['daily_sent' => $today]);
            $nums = $dr['numbers'] ?: app(\App\Services\Settings::class)->get('notifications')['merchant_numbers'];
            $text = (new Reports)->dailyText($today);
            $wa = app(WhatsApp::class);
            foreach ($nums as $n) {
                $wa->sendText($n, $text);
            }

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** POST systempos/orders/{id}/delivery-cost {delivery_cost} — تكلفة التوصيل الفعلية لطلب أونلاين (160) */
    public function deliveryCost(Request $request, int $id): Response
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        $d = $request->validate(['delivery_cost' => ['nullable', 'numeric', 'min:0', 'max:9999']]);
        PosConfig::locked(substr((string) $o->created_at, 0, 10)) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
        DB::table('orders')->where('id', $id)->update(['delivery_cost' => isset($d['delivery_cost']) ? round((float) $d['delivery_cost'], 3) : null]);
        $this->audit($request, 'order.delivery_cost', 'order', $id, $d);

        return response()->json(['message' => 'تم حفظ تكلفة التوصيل.']);
    }

    /** GET systempos/reports/accounts-export — حركة الفلوس (128) */
    public function ledgerExport(Request $request): Response
    {
        [$from, $to] = $this->range($request, 29);
        $rows = DB::table('pos_ledger as l')->join('pos_accounts as a', 'a.id', '=', 'l.account_id')->whereBetween('l.entry_date', [$from, $to])
            ->when($request->integer('account_id'), fn ($w, $v) => $w->where('l.account_id', $v))
            ->orderBy('l.entry_date')->orderBy('l.id')->limit(20000)->get(['l.*', 'a.name as account'])
            ->map(fn ($r) => [$r->entry_date, $r->account, Money::TYPES[$r->type] ?? $r->type, $r->note, self::m($r->amount)])->all();

        return Export::as($request->query('format', 'csv'), "ledger-{$from}-{$to}", 'حركة الفلوس', ['التاريخ', 'الحساب', 'النوع', 'البيان', 'المبلغ'], $rows, [], "من {$from} إلى {$to}");
    }

    /** GET systempos/reports/expenses-export (128) */
    public function expensesExport(Request $request): Response
    {
        [$from, $to] = $this->range($request, 29);
        $rows = DB::table('pos_expenses as e')->leftJoin('pos_expense_categories as c', 'c.id', '=', 'e.category_id')->whereBetween('e.spent_on', [$from, $to])
            ->orderBy('e.spent_on')->get(['e.*', 'c.name as category'])
            ->map(fn ($e) => [$e->number, $e->spent_on, $e->title, $e->category, $e->status === 'due' ? 'مستحق' : 'مدفوع', self::m($e->amount)])->all();

        return Export::as($request->query('format', 'csv'), "expenses-{$from}-{$to}", 'المصاريف', ['الرقم', 'التاريخ', 'الوصف', 'التصنيف', 'الحالة', 'المبلغ'], $rows,
            ['الإجمالي' => self::m(collect($rows)->sum(fn ($r) => (float) $r[5]))], "من {$from} إلى {$to}");
    }
}
