<?php

use Filament\Facades\Filament;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Livewire\LaunchpadBar;
use Livewire\Livewire;

it('draws only the ☰ with every space and its pages', function () {
    Livewire::test(LaunchpadBar::class, ['compact' => true])
        ->assertSet('compact', true)
        ->assertSeeHtml('fi-launchpad-compact-menu')
        ->assertSeeHtml('aria-label="Todos os Spaces"')
        ->assertSee('Início')
        ->assertSee('Visão Geral')
        ->assertDontSeeHtml('fi-launchpad-bar-nav')
        ->assertDontSeeHtml('fi-launchpad-topbar-navigation');
});

it('loads the page afresh when a page is picked, so the bar below follows', function () {
    Livewire::test(LaunchpadBar::class, ['compact' => true])
        ->call('selectPage', 'ponto-de-venda', 'vendas')
        ->assertSet('activePage', 'vendas')
        ->assertRedirect();
});

it('is on by default with the sub-navigation bar, and can be turned off', function () {
    expect(LaunchpadPlugin::get()->hasCompactMenu())->toBeTrue()
        ->and(LaunchpadPlugin::get()->compactMenu(false)->hasCompactMenu())->toBeFalse();
});

it('is on with the topbar navigation too, and off with no navigation of its own', function () {
    expect(LaunchpadPlugin::get()->topbarNavigation()->hasCompactMenu())->toBeTrue()
        ->and(LaunchpadPlugin::get()->topbarNavigation(false)->subNavigation(false)->hasCompactMenu())->toBeFalse();
});

it('hides the logo beside the ☰ of the topbar navigation on small screens', function () {
    Filament::getPanel('test')->navigation(false);
    LaunchpadPlugin::get()->topbarNavigation();

    $this->get('/test')
        ->assertOk()
        ->assertSeeHtml('fi-launchpad-topbar-navigation')
        ->assertSeeHtml('.fi-topbar-start:has(> .fi-launchpad-topbar-navigation) > a:has(.fi-logo)')
        ->assertDontSeeHtml('data-launchpad-compact-menu');
});

it('keeps the logo beside the topbar navigation when turned off', function () {
    Filament::getPanel('test')->navigation(false);
    LaunchpadPlugin::get()->topbarNavigation()->compactMenu(false);

    $this->get('/test')
        ->assertOk()
        ->assertSeeHtml('fi-launchpad-topbar-navigation')
        ->assertDontSeeHtml('.fi-topbar-start:has(> .fi-launchpad-topbar-navigation) > a:has(.fi-logo)');
});

it('puts the ☰ beside the logo in a panel without Filament navigation', function () {
    Filament::getPanel('test')->navigation(false);

    $this->get('/test')
        ->assertOk()
        ->assertSeeHtml('data-launchpad-compact-menu')
        ->assertSeeHtml('.fi-topbar-start:has(> .fi-launchpad-compact-menu) > a:has(.fi-logo)')
        ->assertSeeHtml('fi-launchpad-back');
});

it('leaves the ☰ to Filament in a panel with its own navigation', function () {
    $this->get('/test')
        ->assertOk()
        ->assertDontSeeHtml('data-launchpad-compact-menu');
});
