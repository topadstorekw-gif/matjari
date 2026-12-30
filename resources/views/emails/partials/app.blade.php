{{-- «حمّل تطبيق المتجر» فوق تذييل بريد العميل فقط: نفس روابط الفوتر (Site::footerApps)، والمتجر بدون رابط لا يظهر زره. الأزرار صور حتى لا يقلب الوضع الليلي في برامج البريد ألوانها --}}
@php
  $st = app(\App\Services\Settings::class);
  $apps = \App\Services\Site::footerApps($st->get('footer'), $st);
  $appLogo = $apps ? $st->logoUrl() : null;
  $badges = $apps ? array_filter(['appstore' => [$apps['ios'], 'حمّله من App Store'], 'googleplay' => [$apps['android'], 'متوفر على Google Play']], fn ($b) => $b[0]) : [];
@endphp
@if($badges)
  <tr><td style="background:#f3f5f7;border-top:1px solid #e3e6e8;padding:18px 8px;text-align:center;font-family:Tahoma,'Segoe UI',Arial,sans-serif;">
    <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto 14px;"><tr>
      @if($appLogo)<td style="padding-left:10px;vertical-align:middle;"><img src="{{ $appLogo }}" alt="" width="42" height="42" style="display:block;width:42px;height:42px;border-radius:10px;background:#ffffff;border:0;"></td>@endif
      <td style="text-align:right;vertical-align:middle;">
        <div style="font-size:15px;line-height:1.5;font-weight:bold;color:#0f1111;">حمّل تطبيق {{ $name }}</div>
        <div style="font-size:12.5px;line-height:1.6;color:#565959;">تابع طلبك وتسوّق أسرع من جوالك</div>
      </td>
    </tr></table>
    <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto;"><tr>
      @foreach($badges as $file => [$link, $label])
      <td style="padding:0 2px;"><a href="{{ $link }}" style="display:block;text-decoration:none;color:#0f1111;font-size:13px;font-weight:bold;"><img src="{{ \App\Services\SiteUrl::to('/images/ml/'.$file.'.png') }}" alt="{{ $label }}" width="136" height="46" style="display:block;width:136px;height:46px;border:0;"></a></td>
      @endforeach
    </tr></table>
  </td></tr>
@endif
