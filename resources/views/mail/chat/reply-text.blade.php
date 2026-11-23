{!! __('chat.mail.greeting', ['name' => $conversation->name]) !!}

{!! __('chat.mail.intro', ['site' => $settings->siteName()]) !!}

{!! $chatMessage->body ?: '[📎 '.$chatMessage->attachment_name.']' !!}

{!! __('chat.mail.cta') !!}: {!! $url !!}

{!! __('chat.mail.footer') !!}
