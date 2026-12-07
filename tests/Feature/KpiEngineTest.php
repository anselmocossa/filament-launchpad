<?php

use Filament\Launchpad\Launchpad\Tile;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Models\Page;
use Filament\Launchpad\Models\Section;
use Filament\Launchpad\Models\Space;
use Filament\Launchpad\Tests\Support\Kpis\BadgeShortcutSource;
use Filament\Launchpad\Tests\Support\Kpis\CachedSource;
use Filament\Launchpad\Tests\Support\Kpis\CountingSource;
use Filament\Launchpad\Tests\Support\Kpis\ProgressSource;
use Filament\Launchpad\Tests\Support\Kpis\RestrictedSource;
use Filament\Launchpad\Tests\Support\Kpis\SparklineSource;
use Filament\Launchpad\Tests\Support\Kpis\ThrowingSource;
use Filament\Launchpad\Tests\Support\Kpis\VendasHoje;
use Illuminate\Support\Facades\Cache;

/**
 * Phase G: class-based KPI/badge/trend engine (KpiSource/KpiResult/KpiResolver
 * + LaunchpadPlugin::kpis()/discoverKpis()/getKpiSourceOptions()). Coverage
 * maps 1:1 to the CA-01..CA-07 acceptance criteria of the phase.
 *
 * tests/Feature/KpiSourceTest.php (untouched, pre-Phase-G baseline) already
 * proves the LEGACY kpiSources() closure path keeps its exact historical
 * behaviour (a live source wins over a fixed value; a throwing closure
 * degrades to "—"). This file exercises the NEW class-based engine, which
 * now shares the SAME precedence as the legacy path: the live source WINS,
 * the card's static value is the fallback (a field the source returns null
 * for falls through to the static value). Both paths only differ in how they
 * degrade — see LaunchpadPlugin::mapCardToDto()'s docblock.
 */
function createEngineSection(): Section
{
    $space = Space::create(['label' => 'Espaço', 'sort' => 1]);
    $page = Page::create(['space_id' => $space->id, 'label' => 'Página', 'sort' => 1]);

    return Section::create(['page_id' => $page->id, 'title' => 'Secção', 'sort' => 1]);
}

beforeEach(function () {
    CountingSource::$calls = 0;
    CachedSource::$calls = 0;
});

// CA-01
it('lists a class-based source registered via kpis() in getKpiSourceOptions() by its label', function () {
    $plugin = LaunchpadPlugin::make()->kpis([VendasHoje::class]);

    expect($plugin->getKpiSourceOptions())->toHaveKey(VendasHoje::key(), 'Vendas de Hoje');
});

it('lists a class-based source registered via discoverKpis() too', function () {
    $plugin = LaunchpadPlugin::make()->discoverKpis(
        in: __DIR__.'/../Support/Kpis',
        for: 'Filament\\Launchpad\\Tests\\Support\\Kpis',
    );

    expect($plugin->getKpiSourceOptions())->toHaveKey(VendasHoje::key(), 'Vendas de Hoje');
});

it('discoverKpis() is idempotent and ignores a non-existent folder instead of throwing', function () {
    $plugin = LaunchpadPlugin::make()
        ->discoverKpis(in: __DIR__.'/../Support/Kpis', for: 'Filament\\Launchpad\\Tests\\Support\\Kpis')
        ->discoverKpis(in: __DIR__.'/../Support/Kpis', for: 'Filament\\Launchpad\\Tests\\Support\\Kpis')
        ->discoverKpis(in: '/path/does/not/exist', for: 'Some\\Missing\\Namespace');

    expect($plugin->getKpiSourceOptions())->toHaveKey(VendasHoje::key(), 'Vendas de Hoje');
});

// CA-02
it('resolves a source used by 3 tiles exactly once per request (memoization)', function () {
    $section = createEngineSection();

    foreach (range(1, 3) as $i) {
        $section->cards()->create([
            'title' => "Tile {$i}",
            'type' => 'kpi',
            'kpi_source' => CountingSource::key(),
            'sort' => $i,
        ]);
    }

    $plugin = LaunchpadPlugin::make()->kpis([CountingSource::class]);
    $tiles = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles();

    expect($tiles)->toHaveCount(3)
        ->and(CountingSource::$calls)->toBe(1)
        ->and($tiles[0]->toArray()['kpi'])->toBe('1')
        ->and($tiles[1]->toArray()['kpi'])->toBe('1')
        ->and($tiles[2]->toArray()['kpi'])->toBe('1');
});

// CA-03
it('respects cacheFor()\'s TTL: a fresh resolver instance within the TTL hits the cache, not the source', function () {
    config()->set('cache.default', 'array');
    Cache::flush();

    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Vendas Cacheadas',
        'type' => 'kpi',
        'kpi_source' => CachedSource::key(),
        'sort' => 1,
    ]);

    // First "request": a brand new LaunchpadPlugin (and thus a brand new,
    // empty-memo KpiResolver) resolves the source for the first time.
    $firstPlugin = LaunchpadPlugin::make()->kpis([CachedSource::class]);
    $firstTile = $firstPlugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    // Second "request": another brand new plugin/resolver — memoization
    // can't be the reason this doesn't re-run; only the Cache::remember()
    // TTL can explain the counter staying put.
    $secondPlugin = LaunchpadPlugin::make()->kpis([CachedSource::class]);
    $secondTile = $secondPlugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($firstTile['kpi'])->toBe('1')
        ->and($secondTile['kpi'])->toBe('1')
        ->and(CachedSource::$calls)->toBe(1);
});

// CA-04
it('lets a shortcut-typed card inherit badge and trend from its live source without becoming a kpi tile', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Encomendas',
        'type' => 'shortcut',
        'kpi_source' => BadgeShortcutSource::key(),
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([BadgeShortcutSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['hasKpi'])->toBeFalse()
        ->and($tile['kpi'])->toBeNull()
        ->and($tile['badge'])->toBe('3 pendentes')
        ->and($tile['badgeBg'])->toBe('#fef3c7')
        ->and($tile['badgeColor'])->toBe('#92400e')
        ->and($tile['trend'])->toBe('+1 hoje')
        ->and($tile['trendColor'])->toBe('#d97706');
});

it('lets the live source\'s badge/trend win over the card\'s static badge/trend', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Encomendas',
        'type' => 'shortcut',
        'kpi_source' => BadgeShortcutSource::key(),
        'badge' => 'Fixo',
        'badge_bg' => '#000000',
        'badge_color' => '#ffffff',
        'trend' => 'Estático',
        'trend_color' => 'success',
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([BadgeShortcutSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['badge'])->toBe('3 pendentes')
        ->and($tile['badgeBg'])->toBe('#fef3c7')
        ->and($tile['badgeColor'])->toBe('#92400e')
        ->and($tile['trend'])->toBe('+1 hoje')
        ->and($tile['trendColor'])->toBe('#d97706');
});

it('lets the live source\'s value win over the card\'s fixed kpi_value/unit', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Vendas',
        'type' => 'kpi',
        'kpi_source' => VendasHoje::key(),
        'kpi_value' => '999',
        'unit' => 'MT',
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([VendasHoje::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['kpi'])->toBe('42')
        ->and($tile['unit'])->toBe('un');
});

it('falls through to the card\'s static field when the source returns null for it (per-field control)', function () {
    // VendasHoje sets value + unit but leaves badge/trend null — those two
    // fields must fall through to whatever the card statically defines.
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Vendas',
        'type' => 'kpi',
        'kpi_source' => VendasHoje::key(),
        'badge' => 'Estático',
        'badge_bg' => '#ecfdf5',
        'badge_color' => '#065f46',
        'trend' => '+5% manual',
        'trend_color' => 'success',
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([VendasHoje::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['kpi'])->toBe('42')
        ->and($tile['unit'])->toBe('un')
        ->and($tile['badge'])->toBe('Estático')
        ->and($tile['badgeBg'])->toBe('#ecfdf5')
        ->and($tile['badgeColor'])->toBe('#065f46')
        ->and($tile['trend'])->toBe('+5% manual')
        ->and($tile['trendColor'])->toBe('#16a34a');
});

// CA-05
it('degrades a throwing class-based source to an absent kpi value instead of a 500', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Vendas',
        'type' => 'kpi',
        'kpi_source' => ThrowingSource::key(),
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([ThrowingSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['hasKpi'])->toBeFalse()
        ->and($tile['kpi'])->toBeNull();
});

it('falls back to a fixed kpi_value when the class-based source throws', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Vendas',
        'type' => 'kpi',
        'kpi_source' => ThrowingSource::key(),
        'kpi_value' => '77',
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([ThrowingSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['kpi'])->toBe('77');
});

// CA-06
it('hides the value entirely when authorize() returns false', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Confidencial',
        'type' => 'kpi',
        'kpi_source' => RestrictedSource::key(),
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([RestrictedSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['hasKpi'])->toBeFalse()
        ->and($tile['kpi'])->toBeNull();
});

// CA-07 (new-engine-specific retrocompat: legacy closures and class-based
// sources happily coexist on the SAME plugin instance/request).
it('keeps legacy kpiSources() closures resolving fine alongside the new class-based engine', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Legado',
        'type' => 'kpi',
        'kpi_source' => 'legacy_receita',
        'sort' => 1,
    ]);
    $section->cards()->create([
        'title' => 'Nova Fonte',
        'type' => 'kpi',
        'kpi_source' => VendasHoje::key(),
        'sort' => 2,
    ]);

    $plugin = LaunchpadPlugin::make()
        ->kpiSources(['legacy_receita' => fn (): int => 777])
        ->kpis([VendasHoje::class]);

    $tiles = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles();
    $byTitle = collect($tiles)->keyBy(fn ($tile) => $tile->toArray()['t']);

    expect($byTitle['Legado']->toArray()['kpi'])->toBe('777')
        ->and($byTitle['Nova Fonte']->toArray()['kpi'])->toBe('42')
        ->and($byTitle['Nova Fonte']->toArray()['unit'])->toBe('un');
});

it('a class-based registration overrides a same-keyed legacy closure, regardless of call order', function () {
    $plugin = LaunchpadPlugin::make()
        ->kpiSources([VendasHoje::key() => fn (): int => 111])
        ->kpis([VendasHoje::class]);

    expect($plugin->getKpiSource(VendasHoje::key()))->toBeNull()
        ->and($plugin->getKpiSourceOptions())->toHaveKey(VendasHoje::key(), 'Vendas de Hoje');
});

it('passes the live source\'s sparkline to the tile, keeping the trend text for its tooltip', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Candidatos',
        'type' => 'kpi',
        'kpi_source' => SparklineSource::key(),
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([SparklineSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['sparkline']['type'])->toBe('bar')
        ->and($tile['sparkline']['bars'])->toHaveCount(4)
        ->and($tile['sparkline']['color'])->toBe('#16a34a')
        ->and($tile['trend'])->toBe('+20 este mês');
});

it('leaves the tile without a sparkline when the source returns none', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Vendas',
        'type' => 'kpi',
        'kpi_source' => VendasHoje::key(),
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([VendasHoje::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['sparkline'])->toBeNull();
});

it('draws the sparkline as inline svg in place of the trend line, with the trend as its tooltip', function () {
    $tile = Tile::make('Candidatos')
        ->kpi('120')
        ->trend('+20 este mês', 'success')
        ->sparkline([1, 3, 2])
        ->toArray();

    $html = view('launchpad::pages.partials.tile', [
        'item' => ['tile' => $tile, 'tileIndex' => 0],
        'groupIndex' => 0,
        'theme' => ['accent' => '#0a6ed1', 'tileW' => 176],
        'tileW' => 176,
        'tileWidth' => '100%',
    ])->render();

    expect($html)->toContain('class="lp-sparkline"')
        ->and($html)->toContain('<title>+20 este mês</title>')
        ->and($html)->toContain('stroke:var(--lp-sparkline, #0a6ed1)')
        ->and($html)->not->toContain('text-overflow:ellipsis">+20 este mês</div>');
});

it('keys each tile by its card and its sparkline, so another space swaps the element instead of reusing it', function () {
    $render = fn (array $tile): string => view('launchpad::pages.partials.tile', [
        'item' => ['tile' => $tile, 'tileIndex' => 0],
        'groupIndex' => 0,
        'theme' => ['accent' => '#0a6ed1', 'tileW' => 176],
        'tileW' => 176,
        'tileWidth' => '100%',
    ])->render();
    $key = fn (string $html): ?string => preg_match('/wire:key="(lp-tile-[^"]+)"/', $html, $match) ? $match[1] : null;

    $withSpark = $key($render(Tile::make('Transações')->kpi('120')->sparkline([1, 3, 2])->toArray()));
    $otherSpark = $key($render(Tile::make('Transações')->kpi('120')->sparkline([4, 1, 5])->toArray()));
    $plain = $key($render(Tile::make('Bairros')->toArray()));

    // A morph that turned the sparkline tile into a plain one reconciled the old x-data
    // into the new: `spark` went first and the `last` getter that reads it threw.
    expect($withSpark)->not->toBeNull()
        ->and($plain)->not->toBeNull()
        ->and($withSpark)->not->toBe($plain)
        ->and($withSpark)->not->toBe($otherSpark)
        ->and($withSpark)->toBe($key($render(Tile::make('Transações')->kpi('120')->sparkline([1, 3, 2])->toArray())));
});

it('names the point under the mouse in place of the subtitle when the series is keyed by label', function () {
    $tile = Tile::make('Candidatos')
        ->subtitle('Recrutamento')
        ->kpi('120')
        ->sparkline(['Oct 2026' => 64, 'Nov 2026' => 0, 'Dec 2026' => 12], 'bar')
        ->toArray();

    $html = view('launchpad::pages.partials.tile', [
        'item' => ['tile' => $tile, 'tileIndex' => 0],
        'groupIndex' => 0,
        'theme' => ['accent' => '#0a6ed1', 'tileW' => 176],
        'tileW' => 176,
        'tileWidth' => '100%',
    ])->render();

    expect($html)->toContain('x-text="caption()"')
        ->and($html)->toContain('x-on:keydown.left.prevent="step(-1)"')
        ->and($html)->toContain('Oct 2026')
        ->and(substr_count($html, '<rect '))->toBe(3)
        ->and($html)->toContain('fill-opacity="1" x-bind:fill-opacity="at === 2 ? 1 : 0.4"')
        ->and($html)->toContain('fill-opacity="0" x-bind:fill-opacity="at === 1 ? 1 : 0"');
});

it('keeps a tile without a sparkline free of the point picker', function () {
    $tile = Tile::make('Candidatos')->subtitle('Recrutamento')->kpi('120')->trend('+20')->toArray();

    $html = view('launchpad::pages.partials.tile', [
        'item' => ['tile' => $tile, 'tileIndex' => 0],
        'groupIndex' => 0,
        'theme' => ['accent' => '#0a6ed1', 'tileW' => 176],
        'tileW' => 176,
        'tileWidth' => '100%',
    ])->render();

    expect($html)->not->toContain('caption()')
        ->and($html)->not->toContain('keydown.left');
});

it('moves a worded badge under the title instead of cutting the title', function () {
    $tile = Tile::make('Colaboradores')->subtitle('Gerir cadastro')->kpi('312')->badge('52 sem conta')->toArray();

    $html = view('launchpad::pages.partials.tile', [
        'item' => ['tile' => $tile, 'tileIndex' => 0],
        'groupIndex' => 0,
        'theme' => ['accent' => '#0a6ed1', 'tileW' => 176],
        'tileW' => 176,
        'tileWidth' => '100%',
    ])->render();

    // The title kept flex:1 (basis 0) beside a badge that never shrank, so a badge
    // like "52 sem conta" took the room and cut "Colaboradores" mid-word. The row now
    // wraps: the title asks for its own width and the badge goes to the next line
    // when both do not fit, as wide as the tile.
    expect($html)->toContain('display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;column-gap:8px;row-gap:4px')
        ->and($html)->toContain('flex:1 1 auto;min-width:0;font-size:13.5px')
        ->and($html)->toContain('flex:none;max-width:100%;font-size:10.5px')
        ->and($html)->not->toContain('max-width:60%');
});

it('passes the live source\'s progress to the tile, with the share done and the color resolved', function () {
    $section = createEngineSection();
    $section->cards()->create([
        'title' => 'Colaboradores',
        'type' => 'kpi',
        'kpi_source' => ProgressSource::key(),
        'sort' => 1,
    ]);

    $plugin = LaunchpadPlugin::make()->kpis([ProgressSource::class]);
    $tile = $plugin->getSpaces()[0]->getPages()[0]->getSections()[0]->getTiles()[0]->toArray();

    expect($tile['progress'])->toBe(['value' => 260, 'total' => 312, 'percent' => 83.3, 'color' => '#d97706'])
        ->and($tile['trend'])->toBe('52 sem conta');
});

it('keeps the progress share between 0 and 100 and passes an unnamed color through', function () {
    $progress = fn (Tile $tile): ?array => $tile->toArray()['progress'];

    expect($progress(Tile::make('A')->kpi('1')))->toBeNull()
        ->and($progress(Tile::make('A')->kpi('0')->progress(0, 0))['percent'])->toBe(0.0)
        ->and($progress(Tile::make('A')->kpi('9')->progress(9, 4))['percent'])->toBe(100.0)
        ->and($progress(Tile::make('A')->kpi('3')->progress(3, 4))['color'])->toBeNull()
        ->and($progress(Tile::make('A')->kpi('3')->progress(3, 4, '#7c3aed'))['color'])->toBe('#7c3aed');
});

it('draws the progress as a bar between the value and the trend line', function () {
    $render = fn (Tile $tile): string => view('launchpad::pages.partials.tile', [
        'item' => ['tile' => $tile->toArray(), 'tileIndex' => 0],
        'groupIndex' => 0,
        'theme' => ['accent' => '#0a6ed1', 'tileW' => 176],
        'tileW' => 176,
        'tileWidth' => '100%',
    ])->render();

    $html = $render(Tile::make('Colaboradores')->kpi('312')->trend('52 sem conta', 'warning')->progress(260, 312, 'warning'));

    expect($html)->toContain('role="progressbar" aria-valuemin="0" aria-valuemax="312" aria-valuenow="260"')
        ->and($html)->toContain('width:83.3%')
        ->and($html)->toContain('background:#d97706')
        ->and(strpos($html, 'role="progressbar"'))->toBeLessThan(strpos($html, '52 sem conta</div>'))
        ->and($render(Tile::make('Cursos')->kpi('6')->progress(1, 6)))->toContain('background:var(--lp-progress, #0a6ed1)')
        ->and($render(Tile::make('Cursos')->kpi('6')->trend('+1')))->not->toContain('role="progressbar"')
        ->and($render(Tile::make('Cursos')->kpi('6')->sparkline([1, 2])->progress(1, 6)))->not->toContain('role="progressbar"');
});
