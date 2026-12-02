<?php

namespace Filament\Launchpad\Support;

/**
 * Geometry for the small chart a KPI tile can draw in place of its trend line
 * (KpiResult::sparkline()). Drawn as inline SVG on a fixed 100x28 viewBox that
 * the tile stretches to its width: no chart library.
 *
 * The baseline is zero (or the lowest value, if any is negative), so a flat
 * series of zeros lies on the floor instead of floating mid-tile. A zero bar is
 * not drawn: the baseline under the bars already says "nothing".
 *
 * A series keyed by label ('Sep 2026' => 93) names its points; the tile shows
 * the point under the mouse (or the arrow keys) in place of its subtitle.
 */
final class Sparkline
{
    public const WIDTH = 100;

    public const HEIGHT = 28;

    /** The baseline: 1 unit above the bottom, so its 1px line is never clipped. */
    public const BASE = 27;

    public const TYPES = ['area', 'bar'];

    /** Bars take this share of their slot, up to MAX_BAR units wide. */
    private const BAR_SHARE = 0.62;

    private const MAX_BAR = 8;

    /**
     * @param  array<int|float|string>  $values
     * @return array{type: 'area', line: string, area: string, points: list<array{x: float, y: float}>, values: list<float>, labels: list<string>|null}|array{type: 'bar', bars: list<array{x: float, y: float, w: float, h: float}>, points: list<array{x: float, y: float}>, values: list<float>, labels: list<string>|null}|null
     */
    public static function geometry(array $values, string $type = 'area'): ?array
    {
        $series = array_map(
            fn (int|float|string $value): float => (float) $value,
            array_filter($values, 'is_numeric'),
        );

        if ($series === []) {
            return null;
        }

        $labels = self::labels(array_keys($series));
        $series = array_values($series);

        $floor = min(0.0, min($series));
        $range = (max($series) - $floor) ?: 1.0;

        // 1 unit of padding top and bottom so the stroke is never clipped.
        $y = fn (float $value): float => round(self::BASE - (($value - $floor) / $range) * (self::HEIGHT - 2), 2);

        if ($type === 'bar') {
            $slot = self::WIDTH / count($series);
            $width = round(min($slot * self::BAR_SHARE, self::MAX_BAR), 2);
            $bars = [];
            $points = [];

            foreach ($series as $i => $value) {
                $height = max(round(self::BASE - $y($value), 2), 0.0);
                $x = round($i * $slot + ($slot - $width) / 2, 2);

                $bars[] = ['x' => $x, 'y' => round(self::BASE - $height, 2), 'w' => $width, 'h' => $height];
                $points[] = ['x' => round($x + $width / 2, 2), 'y' => round(self::BASE - $height, 2)];
            }

            return ['type' => 'bar', 'bars' => $bars, 'points' => $points, 'values' => $series, 'labels' => $labels];
        }

        // A single value draws as a flat line instead of a lone point.
        $drawn = count($series) === 1 ? [$series[0], $series[0]] : $series;
        $last = count($drawn) - 1;
        $vertices = [];

        foreach ($drawn as $i => $value) {
            $vertices[] = ['x' => round($i / $last * self::WIDTH, 2), 'y' => $y($value)];
        }

        $line = 'M'.implode(' L', array_map(fn (array $point): string => $point['x'].' '.$point['y'], $vertices));

        return [
            'type' => 'area',
            'line' => $line,
            'area' => $line.' L'.self::WIDTH.' '.self::HEIGHT.' L0 '.self::HEIGHT.' Z',
            'points' => count($series) === 1 ? [end($vertices)] : $vertices,
            'values' => $series,
            'labels' => $labels,
        ];
    }

    /**
     * The keys of the series as labels, when it is keyed by something other than
     * its positions.
     *
     * @param  list<int|string>  $keys
     * @return list<string>|null
     */
    private static function labels(array $keys): ?array
    {
        foreach ($keys as $key) {
            if (is_string($key)) {
                return array_map('strval', $keys);
            }
        }

        return null;
    }
}
