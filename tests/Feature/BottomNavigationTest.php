<?php

use Filament\Facades\Filament;
use Filament\Launchpad\Enums\BottomNavigationMore;
use Filament\Launchpad\Launchpad\LaunchpadPage;
use Filament\Launchpad\Launchpad\LaunchpadSpace;
use Filament\Launchpad\Launchpad\LaunchpadTab;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Livewire\LaunchpadBar;
use Livewire\Livewire;

function bottomNavigationWithSixSpaces(): void
{
    LaunchpadPlugin::get()->spaces(array_map(
        fn (string $label): LaunchpadTab => LaunchpadTab::make($label)->groups([]),
        ['Um', 'Dois', 'Tres', 'Quatro', 'Cinco', 'Seis'],
    ));
}

it('is off by default and turns on', function () {
    expect(LaunchpadPlugin::get()->hasBottomNavigation())->toBeFalse()
        ->and(LaunchpadPlugin::get()->bottomNavigation()->hasBottomNavigation())->toBeTrue();
});

it('draws a tab per space, and a sheet with the pages of a space that has several', function () {
    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertSet('bottom', true)
        ->assertSeeHtml('data-launchpad-bottom-nav')
        ->assertSee('Início')
        ->assertSee('Clientes')
        ->assertSee('Ponto de Venda')
        ->assertSeeHtml("x-show=\"sheet === 'ponto-de-venda'\"")
        ->assertSee('Visão Geral')
        ->assertSee('Vendas')
        ->assertSeeHtml("wire:click=\"selectSpace('clientes')\"")
        ->assertDontSeeHtml("sheet === '__more'")
        ->assertDontSeeHtml('fi-launchpad-bar-nav')
        ->assertDontSeeHtml('fi-launchpad-topbar-navigation');
});

it('keeps four tabs and a "More" with the rest when there are more than five spaces', function () {
    bottomNavigationWithSixSpaces();

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertViewHas('tabs', fn (array $tabs): bool => array_column($tabs, 'label') === ['Um', 'Dois', 'Tres', 'Quatro'])
        ->assertViewHas('more', fn (array $more): bool => array_column($more, 'label') === ['Cinco', 'Seis'])
        ->assertViewHas('moreActive', false)
        ->assertSeeHtml("sheet === '__more'")
        ->assertSeeHtml('fi-launchpad-bottom-nav-grid')
        ->assertSeeHtml("wire:click=\"selectSpace('cinco')\"")
        ->set('activeSpace', 'seis')
        ->assertViewHas('moreActive', true);
});

it('opens the pages of a space in "More" in the same sheet, with a way back', function () {
    LaunchpadPlugin::get()->spaces([
        ...array_map(
            fn (string $label): LaunchpadTab => LaunchpadTab::make($label)->groups([]),
            ['Um', 'Dois', 'Tres', 'Quatro', 'Cinco'],
        ),
        LaunchpadSpace::make('Seis')->pages([
            LaunchpadPage::make('Primeira')->sections([]),
            LaunchpadPage::make('Segunda')->sections([]),
        ]),
    ]);

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertSeeHtml("x-on:click=\"moreSpace = 'seis'\"")
        ->assertSeeHtml("x-show=\"moreSpace === 'seis'\"")
        ->assertSeeHtml("wire:click=\"selectPage('seis', 'primeira')\"")
        ->assertSeeHtml("wire:click=\"selectPage('seis', 'segunda')\"")
        ->assertSeeHtml('aria-label="'.e(__('launchpad::launchpad.buttons.voltar')).'"');
});

it('holds as many tabs as it is told, "More" included', function () {
    bottomNavigationWithSixSpaces();
    LaunchpadPlugin::get()->bottomNavigation(tabs: 3);

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertViewHas('tabs', fn (array $tabs): bool => array_column($tabs, 'label') === ['Um', 'Dois'])
        ->assertViewHas('more', fn (array $more): bool => array_column($more, 'label') === ['Tres', 'Quatro', 'Cinco', 'Seis']);
});

it('keeps every space as a tab when they fit in the tabs it is told', function () {
    LaunchpadPlugin::get()->bottomNavigation(tabs: 3);

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertViewHas('tabs', fn (array $tabs): bool => count($tabs) === 3)
        ->assertViewHas('more', []);
});

it('keeps the tabs between two and six', function () {
    expect(LaunchpadPlugin::get()->getBottomNavigationTabs())->toBe(5)
        ->and(LaunchpadPlugin::get()->bottomNavigation(tabs: 1)->getBottomNavigationTabs())->toBe(2)
        ->and(LaunchpadPlugin::get()->bottomNavigation(tabs: 9)->getBottomNavigationTabs())->toBe(6)
        ->and(LaunchpadPlugin::get()->bottomNavigation(tabs: fn (): int => 4)->getBottomNavigationTabs())->toBe(4);
});

it('shows "More" as a grid by default, or as a list', function () {
    bottomNavigationWithSixSpaces();

    expect(LaunchpadPlugin::get()->getBottomNavigationMore())->toBe(BottomNavigationMore::Grid);

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertViewHas('moreLayout', 'grid')
        ->assertSeeHtml('fi-launchpad-bottom-nav-tile')
        ->assertDontSeeHtml('fi-launchpad-bottom-nav-list');

    LaunchpadPlugin::get()->bottomNavigation(more: BottomNavigationMore::List);

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertViewHas('moreLayout', 'list')
        ->assertSeeHtml('fi-launchpad-bottom-nav-list')
        ->assertDontSeeHtml('fi-launchpad-bottom-nav-tile')
        ->assertSeeHtml("wire:click=\"selectSpace('cinco')\"");

    expect(LaunchpadPlugin::get()->bottomNavigation(more: 'grid')->getBottomNavigationMore())->toBe(BottomNavigationMore::Grid);
});

it('lists the pages count of a space in the "More" list, and opens them in the same sheet', function () {
    LaunchpadPlugin::get()
        ->bottomNavigation(tabs: 3, more: 'list')
        ->spaces([
            LaunchpadTab::make('Um')->groups([]),
            LaunchpadTab::make('Dois')->groups([]),
            LaunchpadTab::make('Tres')->groups([]),
            LaunchpadSpace::make('Quatro')->pages([
                LaunchpadPage::make('Primeira')->sections([]),
                LaunchpadPage::make('Segunda')->sections([]),
            ]),
        ]);

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertSeeHtml('fi-launchpad-bottom-nav-count')
        ->assertSeeHtml("x-on:click=\"moreSpace = 'quatro'\"")
        ->assertSeeHtml("wire:click=\"selectPage('quatro', 'segunda')\"");
});

it('keeps every space as a tab up to five', function () {
    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->assertViewHas('tabs', fn (array $tabs): bool => count($tabs) === 3)
        ->assertViewHas('more', []);
});

it('loads the page afresh when a space or a page is picked', function () {
    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->call('selectSpace', 'inicio')
        ->assertRedirect();

    Livewire::test(LaunchpadBar::class, ['bottom' => true])
        ->call('selectPage', 'ponto-de-venda', 'vendas')
        ->assertSet('activePage', 'vendas')
        ->assertRedirect();
});

it('puts the tab bar at the end of the page when on', function () {
    Filament::getPanel('test')->navigation(false);
    LaunchpadPlugin::get()->bottomNavigation();

    $this->get('/test')
        ->assertOk()
        ->assertSeeHtml('data-launchpad-bottom-nav')
        ->assertSeeHtml('.fi-launchpad-bar-ctn,')
        ->assertSeeHtml('.fi-topbar > .fi-topbar-start:has(> .fi-launchpad-compact-menu),');
});

it('leaves the logo when the compact menu is off', function () {
    Filament::getPanel('test')->navigation(false);
    LaunchpadPlugin::get()->bottomNavigation()->compactMenu(false);

    $this->get('/test')
        ->assertOk()
        ->assertSeeHtml('data-launchpad-bottom-nav')
        ->assertDontSeeHtml('.fi-topbar > .fi-topbar-start:has(> .fi-launchpad-compact-menu),');
});

it('floats off the edges of the screen when told, and sits on the edge by default', function () {
    Filament::getPanel('test')->navigation(false);
    LaunchpadPlugin::get()->bottomNavigation();

    expect(LaunchpadPlugin::get()->isBottomNavigationFloating())->toBeFalse();

    $this->get('/test')
        ->assertOk()
        ->assertDontSeeHtml('var(--lp-bottom-radius, 1rem)');

    LaunchpadPlugin::get()->bottomNavigation(floating: true);

    expect(LaunchpadPlugin::get()->isBottomNavigationFloating())->toBeTrue();

    $this->get('/test')
        ->assertOk()
        ->assertSeeHtml('border-radius: var(--lp-bottom-radius, 1rem)')
        ->assertSeeHtml('inset-inline: var(--lp-bottom-inset, 0.5rem)');
});

it('draws nothing at the bottom when off', function () {
    $this->get('/test')
        ->assertOk()
        ->assertDontSeeHtml('data-launchpad-bottom-nav');
});
