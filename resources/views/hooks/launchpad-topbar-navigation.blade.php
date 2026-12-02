@if ($compactMenu ?? false)
    {{-- LaunchpadPlugin::compactMenu(): below 768 px the spaces fold into their ☰,
         which the topbar puts first, and the logo makes room for it ("‹" already
         hides there), so the search and the user menu stay on the same row. --}}
    <style>
        @media (width < 48rem) {
            .fi-topbar-start:has(> .fi-launchpad-topbar-navigation) > a:has(.fi-logo) {
                display: none;
            }
        }
    </style>
@endif

@livewire(\Filament\Launchpad\Livewire\LaunchpadBar::class, ['topbarOnly' => true])
