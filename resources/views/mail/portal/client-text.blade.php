{!! __('portal.mail.greeting', $params) !!}

{!! __("portal.mail.{$type}.intro", $params) !!}
@if ($body)

{!! $body !!}
@endif

{!! __("portal.mail.{$type}.cta", $params) !!}: {!! $actionUrl !!}
@if (\Illuminate\Support\Facades\Lang::has("portal.mail.{$type}.note"))

{!! __("portal.mail.{$type}.note", $params) !!}
@endif

{!! __('portal.mail.footer', ['site' => $settings->siteName()]) !!}
