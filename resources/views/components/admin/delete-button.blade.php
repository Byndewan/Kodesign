@props(['action', 'confirm' => 'Yakin ingin menghapus? Tindakan ini tidak bisa dibatalkan.', 'label' => 'Hapus', 'icon' => true])
<form method="POST" action="{{ $action }}" onsubmit="return confirm(@js($confirm))" class="inline-flex">
    @csrf
    @method('DELETE')
    <button type="submit" {{ $attributes->merge(['class' => 'admin-btn admin-btn-danger']) }} title="{{ $label }}">
        @if ($icon)
            <x-icon name="trash" class="size-4" />
        @endif
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @endif
    </button>
</form>
