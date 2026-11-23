@props(['status'])
@php
    $status = $status instanceof \App\Enums\ProjectStatus ? $status : \App\Enums\ProjectStatus::tryFrom((string) $status);
    $dot = match ($status) {
        \App\Enums\ProjectStatus::Ongoing => 'bg-warning text-warning dot-pulse',
        \App\Enums\ProjectStatus::Testing => 'bg-info text-info',
        \App\Enums\ProjectStatus::Done => 'bg-success text-success',
        default => 'bg-fg-subtle text-fg-subtle',
    };
@endphp
@if ($status)
    <span {{ $attributes->class(['chip backdrop-blur-sm']) }} title="{{ __('site.status_long.'.$status->value) }}">
        <span class="size-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span>
        {{ $status->label() }}
    </span>
@endif
