@props([
    'openUrl' => null,
    'openLabel' => 'Open',
    'deleteUrl' => null,
    'deleteKind' => null,
    'deleteLabel' => null,
    'deleteHint' => null,
])

<div class="flex items-center justify-end gap-2 whitespace-nowrap">
    @if($openUrl)
        <x-button variant="ghost" :href="$openUrl">{{ $openLabel }}</x-button>
    @endif

    @if($deleteKind)
        @if($deleteUrl)
            <x-button
                type="button"
                variant="danger"
                data-delete-url="{{ $deleteUrl }}"
                data-delete-label="{{ $deleteLabel }}"
                data-delete-kind="{{ $deleteKind }}"
                @click="open"
            >Delete</x-button>
        @else
            <x-button type="button" variant="danger" disabled :title="$deleteHint">Delete</x-button>
        @endif
    @endif
</div>
