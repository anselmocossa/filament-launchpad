<?php

use Filament\Facades\Filament;
use Filament\Launchpad\Filament\Resources\CardResource;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Models\Card;
use Filament\Launchpad\Models\Page;
use Filament\Launchpad\Models\Section;
use Filament\Launchpad\Models\Space;

beforeEach(function () {
    actingAsLaunchpadAdmin();
    Filament::setCurrentPanel(Filament::getPanel('test'));
});

function placeCard(Card $card, string $space, string $page, ?string $panelId = null): void
{
    $spaceModel = Space::query()->firstOrCreate(['label' => $space], ['sort' => 0, 'panel_id' => $panelId]);
    $pageModel = Page::query()->firstOrCreate(['space_id' => $spaceModel->id, 'label' => $page], ['sort' => 0]);
    $section = Section::query()->create(['page_id' => $pageModel->id, 'title' => 'Indicadores', 'sort' => 0]);

    $section->cards()->attach($card->id);
}

function searchCard(array $overrides = []): Card
{
    return Card::query()->create(array_merge([
        'title' => 'Encomendas',
        'subtitle' => 'Loja online',
        'type' => 'kpi',
        'kpi_value' => '1,084',
        'badge' => '153',
        'icon' => 'heroicon-o-shopping-cart',
        'target_type' => 'url',
        'target_value' => '/shop/orders',
    ], $overrides));
}

it('leaves out of the search the cards that only sit in another panel', function () {
    placeCard(searchCard(['title' => 'Encomendas aqui']), 'Loja', 'Vendas', 'test');
    placeCard(searchCard(['title' => 'Encomendas noutro painel']), 'Mapa', 'Países', 'outro');
    placeCard(searchCard(['title' => 'Encomendas em todos']), 'Início', 'Indicadores');

    $titles = CardResource::getGlobalSearchResults('Encomendas')->pluck('title')->all();

    expect($titles)->toContain('Encomendas aqui', 'Encomendas em todos')
        ->not->toContain('Encomendas noutro painel');
});

it('names only the places of the current panel in the result details', function () {
    $card = searchCard();
    placeCard($card, 'Loja', 'Vendas', 'test');
    placeCard($card, 'Mapa', 'Países', 'outro');

    $details = CardResource::getGlobalSearchResultDetails($card->fresh());

    expect(implode(' ', $details))->toContain('Loja › Vendas')
        ->not->toContain('Mapa');
});

it('hands the matching cards as models, as the search finds them', function () {
    placeCard(searchCard(['title' => 'Encomendas']), 'Loja', 'Vendas', 'test');
    placeCard(searchCard(['title' => 'Receita', 'subtitle' => 'Encomendas pagas']), 'Loja', 'Vendas', 'test');
    placeCard(searchCard(['title' => 'Clientes', 'subtitle' => 'Novos']), 'Loja', 'Vendas', 'test');

    $cards = CardResource::getGlobalSearchCards('encomendas');

    expect($cards)->toHaveCount(2)
        ->and($cards->every(fn ($card): bool => $card instanceof Card))->toBeTrue()
        ->and($cards->pluck('title')->all())->toEqualCanonicalizing(['Encomendas', 'Receita']);
});

it('lists where a card sits as space and page, once per page', function () {
    $card = searchCard();
    placeCard($card, 'Início', 'Indicadores', 'test');
    placeCard($card, 'Loja', 'Vendas', 'test');
    placeCard($card, 'Loja', 'Vendas', 'test');
    placeCard($card, 'Mapa', 'Países', 'outro');

    expect(CardResource::getCardPlaces($card))->toBe(['Início › Indicadores', 'Loja › Vendas']);
});

it('names a page once when it is named like its space', function () {
    $card = searchCard();
    placeCard($card, 'Início', 'Início', 'test');

    expect(CardResource::getCardPlaces($card))->toBe(['Início']);
});

it('puts the cards first in the global search', function () {
    expect(CardResource::getGlobalSearchSort())->toBeLessThan(0);
});

it('names the cards in a search as applications', function () {
    app()->setLocale('en');

    expect(CardResource::getGlobalSearchGroupLabel())->toBe('Applications');

    app()->setLocale('pt_PT');

    expect(CardResource::getGlobalSearchGroupLabel())->toBe('Aplicações');
});

it('draws a card as its launchpad tile, as a plain link', function () {
    $html = LaunchpadPlugin::get()->renderCardTile(searchCard())->toHtml();

    expect($html)->toContain('Encomendas')
        ->toContain('Loja online')
        ->toContain('1,084')
        ->toContain('153')
        ->toContain('href="/shop/orders"')
        ->not->toContain('wire:click');
});

it('sends a tile without a destination to the url it is given', function () {
    $card = searchCard(['target_type' => 'none', 'target_value' => null]);

    expect(LaunchpadPlugin::get()->renderCardTile($card, '/painel')->toHtml())->toContain('href="/painel"');
});

it('draws a widget card as a plain tile with its title', function () {
    $card = searchCard(['type' => 'widget', 'title' => 'Mapa de encomendas', 'kpi_value' => null, 'badge' => null]);

    $html = LaunchpadPlugin::get()->renderCardTile($card)->toHtml();

    expect($html)->toContain('Mapa de encomendas')->not->toContain('wire:click');
});

it('prints the tile colours for a page outside the launchpad', function () {
    expect(LaunchpadPlugin::get()->renderTileStyles()->toHtml())
        ->toStartWith('<style>')
        ->toContain('--lp-surface')
        ->toContain('html.dark')
        ->toContain('--lp-tile-icon');
});
