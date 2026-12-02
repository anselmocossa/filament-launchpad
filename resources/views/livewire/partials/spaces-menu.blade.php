{{-- The ☰ that lists every space and its pages (SAP Fiori "All Spaces"): the
     compact menu of the topbar navigation on small screens, and the ☰ that takes
     the place of the "‹" and the logo there with the sub-navigation bar. --}}
<x-filament::dropdown
    placement="bottom-start"
    teleport
    size
>
    <x-slot name="trigger">
        <button
            type="button"
            class="fi-topbar-item-btn"
            aria-label="{{ __('launchpad::launchpad.nav.todos_os_spaces') }}"
        >
            {{ \Filament\Support\generate_icon_html('heroicon-o-bars-3', alias: 'launchpad::spaces-menu', attributes: (new \Illuminate\View\ComponentAttributeBag)->class(['fi-topbar-item-icon'])) }}
        </button>
    </x-slot>

    @foreach ($spaces as $space)
        @if ($space['hasDropdown'])
            <x-filament::dropdown.header
                :icon="$space['icon'] ?? null"
                :color="$space['active'] ? 'primary' : 'gray'"
            >
                {{ $space['label'] }}
            </x-filament::dropdown.header>

            <x-filament::dropdown.list>
                @foreach ($space['pages'] as $page)
                    <x-filament::dropdown.list.item
                        tag="button"
                        :color="$page['active'] ? 'primary' : 'gray'"
                        :icon="$page['icon'] ?? null"
                        wire:click="selectPage('{{ $space['id'] }}', '{{ $page['id'] }}')"
                        x-on:click="close()"
                    >
                        {{ $page['label'] }}
                    </x-filament::dropdown.list.item>
                @endforeach
            </x-filament::dropdown.list>
        @else
            <x-filament::dropdown.list>
                <x-filament::dropdown.list.item
                    tag="button"
                    :color="$space['active'] ? 'primary' : 'gray'"
                    :icon="$space['icon'] ?? null"
                    wire:click="selectSpace('{{ $space['id'] }}')"
                    x-on:click="close()"
                >
                    {{ $space['label'] }}
                </x-filament::dropdown.list.item>
            </x-filament::dropdown.list>
        @endif
    @endforeach
</x-filament::dropdown>
