{{ $heading }}

@foreach($lines as $line)
{{ $line }}

@endforeach
@if($code)
{{ $code }}

@endif
@if($buttonText && $buttonUrl)
{{ $buttonText }}: {{ $buttonUrl }}

@endif
@foreach($after as $line)
{{ $line }}
@endforeach

— {{ $storeName }}
@if($app)
@include('emails.partials.app-text', ['name' => $storeName])
@endif
