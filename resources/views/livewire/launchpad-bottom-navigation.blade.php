{{-- The tab bar at the bottom of small screens (LaunchpadPlugin::bottomNavigation()),
     styled by hooks/launchpad-bottom-navigation. A tab is a space; a space with
     several pages opens a sheet with them instead of going straight in. With more
     spaces than tabs (bottomNavigation(tabs:)) the last tab is "More": a sheet with
     the rest as a grid of tiles or a list (bottomNavigation(more:)), where a space
     with several pages opens its pages in the same sheet, with a way back. Picking
     loads the page afresh (LaunchpadBar::redirectToLaunchpadWhenNeeded()). --}}
@php
    $icon = fn (?string $name, string $fallback, array $classes = []): ?\Illuminate\Contracts\Support\Htmlable => \Filament\Support\generate_icon_html(
        $name ?? $fallback,
        attributes: (new \Illuminate\View\ComponentAttributeBag)->class($classes),
    );
@endphp

<nav
    class="fi-launchpad-bottom-nav"
    data-launchpad-bottom-nav
    aria-label="{{ __('launchpad::launchpad.nav.spaces') }}"
    x-data="{ sheet: null, moreSpace: null }"
    x-init="new ResizeObserver(() => document.documentElement.style.setProperty('--lp-bottom-height', $refs.items.offsetHeight + 'px')).observe($refs.items)"
    x-on:keydown.escape.window="sheet = null; moreSpace = null"
>
    <div class="fi-launchpad-bottom-nav-backdrop" x-show="sheet !== null" x-cloak x-on:click="sheet = null; moreSpace = null"></div>

    @foreach ($tabs as $space)
        @if ($space['hasDropdown'])
            <div
                class="fi-launchpad-bottom-nav-sheet"
                role="dialog"
                aria-label="{{ $space['label'] }}"
                x-show="sheet === '{{ $space['id'] }}'"
                x-cloak
            >
                <div class="fi-launchpad-bottom-nav-grip"></div>
                <p class="fi-launchpad-bottom-nav-heading">{{ $space['label'] }}</p>

                @foreach ($space['pages'] as $page)
                    <button
                        type="button"
                        @class(['fi-launchpad-bottom-nav-row', 'fi-active' => $page['active']])
                        wire:click="selectPage('{{ $space['id'] }}', '{{ $page['id'] }}')"
                        x-on:click="sheet = null"
                    >
                        {{ $icon($page['icon'] ?? null, 'heroicon-o-document') }}
                        <span>{{ $page['label'] }}</span>
                        @if ($page['active'])
                            {{ $icon('heroicon-o-check', 'heroicon-o-check', ['fi-launchpad-bottom-nav-check']) }}
                        @endif
                    </button>
                @endforeach
            </div>
        @endif
    @endforeach

    @if (count($more))
        <div
            class="fi-launchpad-bottom-nav-sheet"
            role="dialog"
            aria-label="{{ __('launchpad::launchpad.nav.mais') }}"
            x-show="sheet === '__more'"
            x-cloak
        >
            <div class="fi-launchpad-bottom-nav-grip"></div>

            <div
                @class([
                    'fi-launchpad-bottom-nav-grid' => $moreLayout === 'grid',
                    'fi-launchpad-bottom-nav-list' => $moreLayout === 'list',
                ])
                x-show="moreSpace === null"
            >
                @foreach ($more as $space)
                    <button
                        type="button"
                        @class([
                            'fi-launchpad-bottom-nav-tile' => $moreLayout === 'grid',
                            'fi-launchpad-bottom-nav-row' => $moreLayout === 'list',
                            'fi-active' => $space['active'],
                        ])
                        @if ($space['active']) aria-current="page" @endif
                        @if ($space['hasDropdown'])
                            x-on:click="moreSpace = '{{ $space['id'] }}'"
                        @else
                            wire:click="selectSpace('{{ $space['id'] }}')"
                            x-on:click="sheet = null"
                        @endif
                    >
                        @if ($moreLayout === 'grid')
                            <span class="fi-launchpad-bottom-nav-tile-icon">
                                {{ $icon($space['icon'] ?? null, 'heroicon-o-squares-2x2') }}
                            </span>
                            <span class="fi-launchpad-bottom-nav-tile-label">{{ $space['label'] }}</span>
                        @else
                            {{ $icon($space['icon'] ?? null, 'heroicon-o-squares-2x2') }}
                            <span>{{ $space['label'] }}</span>
                            @if ($space['hasDropdown'])
                                <span class="fi-launchpad-bottom-nav-count">
                                    {{ count($space['pages']) }}
                                    {{ $icon('heroicon-o-chevron-right', 'heroicon-o-chevron-right') }}
                                </span>
                            @elseif ($space['active'])
                                {{ $icon('heroicon-o-check', 'heroicon-o-check', ['fi-launchpad-bottom-nav-check']) }}
                            @endif
                        @endif
                    </button>
                @endforeach
            </div>

            @foreach ($more as $space)
                @if ($space['hasDropdown'])
                    <div x-show="moreSpace === '{{ $space['id'] }}'" x-cloak>
                        <div class="fi-launchpad-bottom-nav-back">
                            <button
                                type="button"
                                aria-label="{{ __('launchpad::launchpad.buttons.voltar') }}"
                                x-on:click="moreSpace = null"
                            >
                                {{ $icon('heroicon-o-chevron-left', 'heroicon-o-chevron-left') }}
                            </button>
                            <span>{{ $space['label'] }}</span>
                        </div>

                        @foreach ($space['pages'] as $page)
                            <button
                                type="button"
                                @class(['fi-launchpad-bottom-nav-row', 'fi-active' => $page['active']])
                                wire:click="selectPage('{{ $space['id'] }}', '{{ $page['id'] }}')"
                                x-on:click="sheet = null"
                            >
                                {{ $icon($page['icon'] ?? null, 'heroicon-o-document') }}
                                <span>{{ $page['label'] }}</span>
                                @if ($page['active'])
                                    {{ $icon('heroicon-o-check', 'heroicon-o-check', ['fi-launchpad-bottom-nav-check']) }}
                                @endif
                            </button>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <ul class="fi-launchpad-bottom-nav-items" x-ref="items">
        @foreach ($tabs as $space)
            <li>
                <button
                    type="button"
                    @class(['fi-launchpad-bottom-nav-tab', 'fi-active' => $space['active']])
                    @if ($space['active']) aria-current="page" @endif
                    @if ($space['hasDropdown'])
                        aria-haspopup="dialog"
                        x-bind:aria-expanded="sheet === '{{ $space['id'] }}'"
                        x-on:click="sheet = sheet === '{{ $space['id'] }}' ? null : '{{ $space['id'] }}'"
                    @else
                        wire:click="selectSpace('{{ $space['id'] }}')"
                    @endif
                >
                    <span class="fi-launchpad-bottom-nav-tab-icon">
                        {{ $icon($space['icon'] ?? null, 'heroicon-o-squares-2x2') }}
                    </span>
                    <span class="fi-launchpad-bottom-nav-tab-label">{{ $space['label'] }}</span>
                </button>
            </li>
        @endforeach

        @if (count($more))
            <li>
                <button
                    type="button"
                    @class(['fi-launchpad-bottom-nav-tab', 'fi-active' => $moreActive])
                    aria-haspopup="dialog"
                    x-bind:aria-expanded="sheet === '__more'"
                    x-on:click="sheet = sheet === '__more' ? null : '__more'; moreSpace = null"
                >
                    <span class="fi-launchpad-bottom-nav-tab-icon">
                        {{ $icon('heroicon-o-ellipsis-horizontal', 'heroicon-o-ellipsis-horizontal') }}
                    </span>
                    <span class="fi-launchpad-bottom-nav-tab-label">{{ __('launchpad::launchpad.nav.mais') }}</span>
                </button>
            </li>
        @endif
    </ul>
</nav>
