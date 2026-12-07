<?php

namespace Filament\Launchpad\Launchpad;

use Filament\Launchpad\Support\Sparkline;

/**
 * Rich value object returned by KpiSource::resolve(). A single source can
 * feed several tile fields (value/unit/trend/badge/sparkline/progress) from a single query,
 * per the Phase G decision to keep "one class, one query, several fields"
 * instead of separate value()/badge_source()/trend_source() hooks.
 *
 * Every property is a plain scalar (no Closures) so instances are safely
 * cacheable via Illuminate\Support\Facades\Cache (see Support\KpiResolver).
 * The fluent setters mutate $this and return it (mirrors Tile/TileGroup's
 * existing builder style in this codebase) rather than being truly
 * immutable value objects.
 */
class KpiResult
{
    protected string|int $value;

    protected ?string $unit = null;

    protected ?string $trend = null;

    protected string $trendColor = 'gray';

    protected ?string $badge = null;

    protected string $badgeBg = '#f3f4f6';

    protected string $badgeColor = '#374151';

    /** @var array<int|string, int|float>|null */
    protected ?array $sparkline = null;

    protected string $sparklineType = 'area';

    protected ?string $sparklineColor = null;

    protected int|float|null $progressValue = null;

    protected int|float $progressTotal = 100;

    protected ?string $progressColor = null;

    protected function __construct(string|int $value)
    {
        $this->value = $value;
    }

    public static function make(string|int $value): static
    {
        return new static($value);
    }

    public function unit(?string $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    public function trend(?string $text, string $color = 'gray'): static
    {
        $this->trend = $text;
        $this->trendColor = $color;

        return $this;
    }

    public function badge(?string $text, string $bg = '#f3f4f6', string $color = '#374151'): static
    {
        $this->badge = $text;
        $this->badgeBg = $bg;
        $this->badgeColor = $color;

        return $this;
    }

    /**
     * A small chart drawn in the tile in place of the trend line: an 'area'
     * (line with a filled area) or 'bar' series, oldest value first. The last
     * value is the current one, drawn full; key the series by label
     * ('Sep 2026' => 93) and the point under the mouse (or the arrow keys)
     * shows as "Sep 2026: 93" in place of the subtitle. The trend text, if any,
     * becomes the chart's tooltip. The color defaults to the panel's accent
     * color; a theme can set --lp-sparkline to draw every tile in one colour.
     *
     * @param  array<int|string, int|float>|null  $values
     */
    public function sparkline(?array $values, string $type = 'area', ?string $color = null): static
    {
        $this->sparkline = $values;
        $this->sparklineType = in_array($type, Sparkline::TYPES, true) ? $type : 'area';
        $this->sparklineColor = $color;

        return $this;
    }

    /**
     * A thin bar under the value: how much of a whole is done (260 of 312
     * staff with an account, 4 of 9 appraisals closed). The trend line stays
     * under it, so the words that went in a badge ("52 without an account")
     * can go there. The color is a trend color name (success, danger,
     * warning, gray) or any CSS color; without one the bar takes the
     * panel's accent, which a theme can set with --lp-progress. A total of
     * 0 draws an empty bar; a value past the total, a full one. Pass null
     * to clear it.
     */
    public function progress(int|float|null $value, int|float $total = 100, ?string $color = null): static
    {
        $this->progressValue = $value;
        $this->progressTotal = $total;
        $this->progressColor = $color;

        return $this;
    }

    public function getValue(): string|int
    {
        return $this->value;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function getTrend(): ?string
    {
        return $this->trend;
    }

    public function getTrendColor(): string
    {
        return $this->trendColor;
    }

    public function getBadge(): ?string
    {
        return $this->badge;
    }

    public function getBadgeBg(): string
    {
        return $this->badgeBg;
    }

    public function getBadgeColor(): string
    {
        return $this->badgeColor;
    }

    /**
     * @return array<int|string, int|float>|null
     */
    public function getSparkline(): ?array
    {
        return $this->sparkline;
    }

    public function getSparklineType(): string
    {
        return $this->sparklineType;
    }

    public function getSparklineColor(): ?string
    {
        return $this->sparklineColor;
    }

    /**
     * @return array{value: int|float, total: int|float, color: ?string}|null
     */
    public function getProgress(): ?array
    {
        if ($this->progressValue === null) {
            return null;
        }

        return ['value' => $this->progressValue, 'total' => $this->progressTotal, 'color' => $this->progressColor];
    }
}
