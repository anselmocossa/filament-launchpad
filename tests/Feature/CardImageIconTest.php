<?php

use Filament\Launchpad\Filament\Resources\PageResource\Pages\BuildLayout;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Models\Page;
use Filament\Launchpad\Models\Section;
use Filament\Launchpad\Models\Space;
use Filament\Launchpad\Pages\Launchpad;
use Livewire\Livewire;

beforeEach(function () {
    actingAsLaunchpadAdmin();
    LaunchpadPlugin::get()->spaces([]); // force the DB-driven path
});

function cardImageIconSection(): Section
{
    $space = Space::query()->create(['label' => 'Início', 'sort' => 0]);
    $page = Page::query()->create(['space_id' => $space->id, 'label' => 'Início', 'sort' => 0]);
    $section = Section::query()->create(['page_id' => $page->id, 'title' => 'Sistemas', 'sort' => 0]);

    // A logo for the product the card opens, and an ordinary Blade icon next to it.
    $section->cards()->create(['title' => 'Abrir ZKBio', 'type' => 'kpi', 'icon' => 'img:images/logo/zkbio.png', 'target_type' => 'none']);
    $section->cards()->create(['title' => 'Picagens', 'type' => 'kpi', 'kpi_value' => '12', 'icon' => 'img:https://cdn.example.com/logo.svg', 'target_type' => 'none']);
    $section->cards()->create(['title' => 'Relatórios', 'type' => 'kpi', 'icon' => 'heroicon-o-chart-bar', 'target_type' => 'none']);

    return $section;
}

it('draws an img: icon as a picture on the launchpad, local path or URL', function () {
    cardImageIconSection();

    Livewire::test(Launchpad::class)
        ->assertOk()
        ->assertSeeHtml('src="'.asset('images/logo/zkbio.png').'"')
        ->assertSeeHtml('src="https://cdn.example.com/logo.svg"')
        ->assertSee('Relatórios');
});

it('does not break the layout builder when a card has an img: icon', function () {
    $section = cardImageIconSection();

    Livewire::test(BuildLayout::class, ['record' => $section->page_id])
        ->assertOk()
        ->assertSeeHtml('src="'.asset('images/logo/zkbio.png').'"')
        ->assertSee('Abrir ZKBio');
});
