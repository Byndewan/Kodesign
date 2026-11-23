Chat baru dari {!! $conversation->name !!} ({!! $conversation->email !!})

{!! $chatMessage->body ?: '[lampiran: '.$chatMessage->attachment_name.']' !!}

Balas di admin: {!! $url !!}
