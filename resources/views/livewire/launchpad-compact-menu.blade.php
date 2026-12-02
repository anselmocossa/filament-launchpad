{{-- Small screens (< 768 px) with the sub-navigation bar: the ☰ in the topbar, in
     the place of the "‹" and the logo (LaunchpadPlugin::compactMenu()). From
     768 px it hides; the styles are in hooks/launchpad-compact-menu. --}}
<div class="fi-launchpad-compact-menu" data-launchpad-compact-menu>
    @include('launchpad::livewire.partials.spaces-menu')
</div>
