{{-- The ☰ beside the logo for small screens (LaunchpadPlugin::compactMenu()).
     Below 768 px the topbar shows it instead of the "‹" and the logo (Filament
     hides the whole start zone below 1024 px; this keeps it, for the ☰), and the
     ☰ of the sub-navigation bar hides, so the menu is there once. --}}
<style>
    .fi-launchpad-compact-menu {
        display: none;
    }

    @media (width < 48rem) {
        .fi-topbar > .fi-topbar-start:has(> .fi-launchpad-compact-menu) {
            display: flex;
            margin-inline-end: 0.5rem;
        }

        .fi-topbar-start > .fi-launchpad-compact-menu {
            display: flex;
            order: -1;
        }

        .fi-topbar-start:has(> .fi-launchpad-compact-menu) > .fi-launchpad-back,
        .fi-topbar-start:has(> .fi-launchpad-compact-menu) > a:has(.fi-logo) {
            display: none;
        }

        .fi-launchpad-bar-menu {
            display: none !important;
        }
    }
</style>

@livewire(\Filament\Launchpad\Livewire\LaunchpadBar::class, ['compact' => true])
