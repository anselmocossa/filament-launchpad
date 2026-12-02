<?php

use Filament\Launchpad\Support\Sparkline;

it('returns null for an empty or non-numeric series', function () {
    expect(Sparkline::geometry([]))->toBeNull()
        ->and(Sparkline::geometry(['a', null]))->toBeNull();
});

it('draws an area series from the first to the last value across the full width', function () {
    $geometry = Sparkline::geometry([0, 10, 5]);

    expect($geometry['type'])->toBe('area')
        ->and($geometry['line'])->toBe('M0 27 L50 1 L100 14')
        ->and($geometry['area'])->toBe('M0 27 L50 1 L100 14 L100 28 L0 28 Z');
});

it('draws a single value as a flat line instead of a lone point', function () {
    expect(Sparkline::geometry([7])['line'])->toBe('M0 1 L100 1');
});

it('keeps a series of zeros on the floor', function () {
    expect(Sparkline::geometry([0, 0, 0])['line'])->toBe('M0 27 L50 27 L100 27');
});

it('draws one bar per value, the tallest reaching the top and a zero not at all', function () {
    $bars = Sparkline::geometry([0, 4, 8], 'bar')['bars'];

    expect($bars)->toHaveCount(3)
        ->and($bars[2]['y'])->toEqual(1)
        ->and($bars[2]['h'])->toEqual(26)
        ->and($bars[1]['h'])->toEqual(13)
        ->and($bars[0]['h'])->toEqual(0)
        ->and($bars[0]['x'])->toBeLessThan($bars[1]['x']);
});

it('keeps the bars thin: 62% of their slot, 8 units at most', function () {
    expect(Sparkline::geometry(range(1, 12), 'bar')['bars'][0]['w'])->toEqual(5.17)
        ->and(Sparkline::geometry([1, 2, 3, 4], 'bar')['bars'][0]['w'])->toEqual(8);
});

it('gives each value a point to show under the mouse: the vertex, or the top of the bar', function () {
    expect(Sparkline::geometry([0, 10, 5])['points'])->toBe([
        ['x' => 0.0, 'y' => 27.0],
        ['x' => 50.0, 'y' => 1.0],
        ['x' => 100.0, 'y' => 14.0],
    ])
        ->and(Sparkline::geometry([7])['points'])->toBe([['x' => 100.0, 'y' => 1.0]])
        ->and(Sparkline::geometry([0, 8], 'bar')['points'][1])->toBe(['x' => 75.0, 'y' => 1.0]);
});

it('names the points after the keys of a series keyed by label', function () {
    $geometry = Sparkline::geometry(['Oct 2026' => 64, 'Nov 2026' => 0, 'Dec 2026' => '12']);

    expect($geometry['labels'])->toBe(['Oct 2026', 'Nov 2026', 'Dec 2026'])
        ->and($geometry['values'])->toBe([64.0, 0.0, 12.0]);
});

it('leaves the points unnamed for a plain list', function () {
    expect(Sparkline::geometry([1, 2, 3])['labels'])->toBeNull();
});
