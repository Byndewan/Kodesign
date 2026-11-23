<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;">
    <tr>
        <td style="background:#f6f6f3;border-radius:12px;padding:16px 18px;font-size:15px;line-height:1.6;color:#111113;">
            @if ($chatMessage->body)
                {!! nl2br(e($chatMessage->body)) !!}
            @endif
            @if ($chatMessage->hasAttachment())
                <div style="margin-top:{{ $chatMessage->body ? '10px' : '0' }};font-size:13px;color:#55555e;">📎 {{ $chatMessage->attachment_name }}</div>
            @endif
        </td>
    </tr>
</table>
