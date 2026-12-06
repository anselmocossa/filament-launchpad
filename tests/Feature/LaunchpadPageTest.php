<?php

use Filament\Facades\Filament;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Models\Page;
use Filament\Launchpad\Models\Section;
use Filament\Launchpad\Models\Space;
use Filament\Launchpad\Pages\Launchpad;
use Livewire\Livewire;

beforeEach(function () {
    actingAsLaunchpadAdmin();
});

it('renders inside the default Filament page layout, keeping the native chrome', function () {
    // The launchpad must NOT replace the panel shell: it uses the default
    // Filament page layout (native topbar + sidebar), only adding the sub-nav
    // and tile grid inside the content area.
    $page = new Launchpad;

    expect($page->getLayout())
        ->toBe('filament-panels::components.layout.index')
        ->not->toBe('filament-panels::components.layout.base');

    Livewire::test(Launchpad::class)->assertOk();
});

it('renders the launchpad sub-nav bar full-width, glued under the topbar, outside the padded content area', function () {
    // The sub-nav (space tabs) is NOT part of the page's own Livewire view
    // anymore: it is a standalone `LaunchpadBar` component, injected via
    // PanelsRenderHook::CONTENT_BEFORE (see LaunchpadPlugin::boot()), which
    // only shows up in a real HTTP render of the full panel layout —
    // Livewire::test() only renders the page component's own view, not the
    // surrounding layout hooks.
    $response = $this->get('/test');

    $response->assertOk();
    $response->assertSee('Início', false);
    $response->assertSee('Clientes', false);

    // The bar must render BEFORE the <main> content region (i.e. via
    // CONTENT_BEFORE, outside the max-width/padded column), not inside it.
    $html = $response->getContent();
    $barPosition = strpos($html, 'fi-launchpad-bar');
    $mainPosition = strpos($html, '<main');

    expect($barPosition)->not->toBeFalse()
        ->and($mainPosition)->not->toBeFalse()
        ->and($barPosition)->toBeLessThan($mainPosition);
});

it('mounts with the first space and its first page active, rendering its sections', function () {
    Livewire::test(Launchpad::class)
        ->assertSet('activeSpace', 'inicio')
        ->assertSet('activePage', 'inicio')
        ->assertSee('Vendas Hoje')
        ->assertSee('Produtos')
        ->assertDontSee('Clientes Activos');
});

it('names each tile by the library key of its card, so a help plugin can explain that card', function () {
    $space = Space::query()->create(['label' => 'Vendas', 'sort' => 0]);
    $page = Page::query()->create(['space_id' => $space->id, 'label' => 'Vendas', 'sort' => 0]);
    $section = Section::query()->create(['page_id' => $page->id, 'title' => 'Hoje', 'sort' => 0]);
    $card = $section->cards()->create(['title' => 'Vendas Hoje', 'type' => 'kpi', 'kpi_value' => '12', 'library_key' => 'vendas_hoje', 'target_type' => 'none']);

    $method = new ReflectionMethod(LaunchpadPlugin::class, 'mapCardToDto');
    $tile = $method->invoke(LaunchpadPlugin::make(), $card->refresh());

    expect($tile->getKey())->toBe('vendas_hoje')
        ->and($tile->toArray()['key'])->toBe('vendas_hoje');

    $panel = Filament::getCurrentPanel()?->getId() ?? 'app';
    $html = view('launchpad::pages.partials.tile', [
        'tile' => $tile->toArray(), 'item' => ['tile' => $tile->toArray(), 'tileIndex' => 0], 'groupIndex' => 0, 'tileIndex' => 0,
        'theme' => ['tileW' => 168, 'tileH' => 168], 'tileWidth' => '100%', 'tileW' => 168,
    ])->render();

    expect($html)->toContain('data-help="'.$panel.'.launchpad.card.vendas_hoje"');
});

it('wraps fixed-size tiles onto the next row on narrow screens instead of squeezing six per row', function () {
    // Regression: 'fixed' used repeat(6,1fr), which always crammed six tiles per
    // row — titles broke into several lines and a wide KPI value pushed its tile
    // past the right edge. Now at most six per row on wide screens, but never
    // narrower than the configured tile width.
    Livewire::test(Launchpad::class)
        ->assertOk()
        ->assertSeeHtml('grid-template-columns:repeat(auto-fill,minmax(max(176px,calc((100% - 70px) / 6 - 1px)),1fr))')
        ->assertDontSeeHtml('repeat(6,1fr)');
});

it('actually compiles the heroicon svg for both tile variants without erroring', function () {
    // Regression: @svg() was called with a named `style:` argument, which the
    // blade-icons svg(string $name, $class = '', array $attributes = []) helper
    // does not accept — throwing "Unknown named parameter $style" and 500-ing
    // every tile with an icon. The TestPanelProvider seeds a KPI tile
    // (heroicon-o-banknotes) and an icon-only tile (heroicon-o-cube), so a
    // successful render with inline <svg> markup proves both code paths work.
    Livewire::test(Launchpad::class)
        ->assertOk()
        ->assertSeeHtml('<svg')
        ->assertSeeHtml('width:20px;height:20px;flex:none;color:var(--lp-tile-icon, var(--lp-icon-muted))') // KPI variant icon
        ->assertSeeHtml('width:28px;height:28px;color:var(--lp-tile-icon, var(--lp-icon-muted))');          // icon-only variant icon
});

it('renders the kpi variant for tiles with a kpi and the icon-only variant otherwise', function () {
    Livewire::test(Launchpad::class)
        ->assertSee('128') // resolved kpi value for "Vendas Hoje"
        ->assertSee('un')
        ->assertSee('+12% vs ontem')
        ->assertSee('Produtos') // icon-only tile
        ->assertSee('24') // its badge
        ->assertSee('novo'); // its note
});

it('degrades a throwing kpi to an em dash without crashing the page', function () {
    Livewire::test(Launchpad::class)
        ->assertOk()
        ->assertSee('Erro KPI')
        ->assertSee('—');
});

it('switches space, showing its first page', function () {
    Livewire::test(Launchpad::class)
        ->call('selectSpace', 'clientes')
        ->assertSet('activeSpace', 'clientes')
        ->assertSet('activePage', 'clientes')
        ->assertSee('Clientes Activos')
        ->assertDontSee('Vendas Hoje');
});

it('switches page within the same multi-page space', function () {
    Livewire::test(Launchpad::class)
        ->call('selectSpace', 'ponto-de-venda')
        ->assertSet('activePage', 'visao-geral')
        ->assertSee('Abrir Caixa')
        ->assertDontSee('Vendas do Dia')
        ->call('selectPage', 'ponto-de-venda', 'vendas')
        ->assertSet('activeSpace', 'ponto-de-venda')
        ->assertSet('activePage', 'vendas')
        ->assertSee('Vendas do Dia')
        ->assertDontSee('Abrir Caixa');
});

it('navigates to a tile target when opened', function () {
    Livewire::test(Launchpad::class)
        ->call('open', 0, 0)
        ->assertRedirect('/vendas');
});

it('does not crash when opening a tile without a resolvable index', function () {
    Livewire::test(Launchpad::class)
        ->call('open', 99, 99)
        ->assertOk();
});

it('lays the badge out beside the title instead of over it', function () {
    // The badge used to be `position:absolute` in the tile corner while the
    // title reserved a fixed `padding-right:26px` — room for a two-character
    // badge and nothing else. A worded badge ("3 waiting on HR") printed
    // straight over the title. Title and badge now share a flex row, so the
    // title gives way instead of being covered.
    $html = $this->get('/test')->assertOk()->getContent();

    $badgePosition = strpos($html, '>24<');
    expect($badgePosition)->not->toBeFalse();

    // The badge's own span must not be absolutely positioned. Look at the tag
    // it sits in, not at the whole document: other tile chrome legitimately is.
    $badgeTagStart = strrpos(substr($html, 0, $badgePosition), '<span');
    $badgeTag = substr($html, $badgeTagStart, $badgePosition - $badgeTagStart);

    expect($badgeTag)
        ->not->toContain('position:absolute')
        ->toContain('text-overflow:ellipsis');
});

it('stays silent when opening a tile that has no target, instead of raising a placeholder notification', function () {
    // "Vendas do Dia" is a pure KPI tile: no ->url(), no ->action(). Clicking
    // it used to send a "Abrir «Vendas do Dia»" notification, which told the
    // user the click had registered while doing nothing — indistinguishable
    // from a broken link. A tile with nowhere to go must simply do nothing.
    Livewire::test(Launchpad::class)
        ->call('selectPage', 'ponto-de-venda', 'vendas')
        ->call('open', 0, 0)
        ->assertOk()
        ->assertNoRedirect()
        ->assertNotNotified();
});

it('reacts to the launchpad-page-selected event dispatched by the LaunchpadBar component', function () {
    // The page no longer owns the sub-nav UI: the standalone LaunchpadBar
    // component dispatches this event when a space/page is clicked, and the
    // page mirrors it into its own state so the tile grid re-filters.
    Livewire::test(Launchpad::class)
        ->dispatch('launchpad-page-selected', space: 'clientes', page: 'clientes')
        ->assertSet('activeSpace', 'clientes')
        ->assertSet('activePage', 'clientes')
        ->assertSee('Clientes Activos')
        ->assertDontSee('Vendas Hoje');
});

it('falls back to the first page of a space when an unknown page id is selected, without crashing', function () {
    Livewire::test(Launchpad::class)
        ->dispatch('launchpad-page-selected', space: 'ponto-de-venda', page: 'pagina-inexistente')
        ->assertOk()
        ->assertSee('Abrir Caixa')      // falls back to "Visão Geral", the first page
        ->assertDontSee('Vendas do Dia');
});

it('polls on an explicit interval, so refreshes cannot pile up on each other', function () {
    // Sem intervalo o Livewire assume ~2s e cada ciclo reconsulta todos os KPIs:
    // um refresh mais lento do que o intervalo faz os pedidos empilharem-se até
    // um estourar o max_execution_time, e o utilizador recebe o ecrã de erro do
    // Livewire sem ter tocado em nada.
    Livewire::test(Launchpad::class)
        ->assertOk()
        ->assertSeeHtml('wire:poll.60s.keep-alive')
        ->assertDontSeeHtml('wire:poll.keep-alive="$refresh"');
});

it('paints the tile icons pale by default and dark when the plugin asks for a strong tone', function () {
    Livewire::test(Launchpad::class)
        ->assertSeeHtml('--lp-tile-icon:var(--lp-icon-muted)')
        ->assertSeeHtml('color:var(--lp-tile-icon, var(--lp-icon-muted))');

    LaunchpadPlugin::get()->tileIconTone('strong');

    Livewire::test(Launchpad::class)
        ->assertSeeHtml('--lp-tile-icon:var(--lp-icon-strong)')
        ->assertDontSeeHtml('--lp-tile-icon:var(--lp-icon-muted)');
});

it('lays fluid tiles out in even rows through a container query grid', function () {
    Livewire::test(Launchpad::class)
        ->assertDontSeeHtml('container-type:inline-size');

    LaunchpadPlugin::get()->tileSizing('fluid');

    Livewire::test(Launchpad::class)
        ->assertSeeHtml('container-type:inline-size')
        ->assertSeeHtml('class="lp-fluid-')
        ->assertSeeHtml('@container (min-width:');
});
