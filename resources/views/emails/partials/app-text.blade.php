@php $st = app(\App\Services\Settings::class); $apps = \App\Services\Site::footerApps($st->get('footer'), $st); @endphp
@if($apps)

حمّل تطبيق {{ $name }}:
@if($apps['ios'])
App Store: {!! $apps['ios'] !!}
@endif
@if($apps['android'])
Google Play: {!! $apps['android'] !!}
@endif
@endif
