{{-- Email plain text: tidak di-escape HTML karena tidak dirender sebagai HTML. --}}
Pesan baru dari form kontak {!! $settings->siteName() !!}

Nama   : {!! $contactMessage->name !!}
Email  : {!! $contactMessage->email !!}
Telepon: {!! $contactMessage->phone ?: '-' !!}
Subjek : {!! $contactMessage->subject ?: '-' !!}
Bahasa : {!! strtoupper((string) $contactMessage->locale) !!}

{!! $contactMessage->message !!}

---
Lihat di admin: {!! route('admin.messages.show', $contactMessage) !!}
