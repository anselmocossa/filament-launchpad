{{--
    Um tile do launchpad. Extraído da página para poder ser usado tanto numa
    fila só de tiles como numa fila mista (tiles + widget lado a lado), sem
    duplicar sessenta linhas de markup em dois sítios.

    Recebe: $item (com 'tile' e 'tileIndex'), $groupIndex, $theme, $tileW,
    $tileWidth. Com $standalone = true (LaunchpadPlugin::renderCardTile(), fora
    da página do launchpad) o clique não passa pelo open() da página: o tile é
    um link simples para o seu destino.
--}}
                        @php $tile = $item['tile']; $tileIndex = $item['tileIndex']; @endphp
                        @php
                            $tileTag = filled($tile['href']) ? 'a' : 'button';

                            // With a sparkline the point under the mouse (or picked with
                            // the arrow keys) takes the subtitle's place: "Sep 2026: 93".
                            $sparkline = $tile['hasKpi'] ? $tile['sparkline'] : null;
                            $sparklineData = $sparkline === null ? null : [
                                'bar' => $sparkline['type'] === 'bar',
                                'values' => $sparkline['values'],
                                'labels' => $sparkline['labels'],
                                'x' => array_map(fn (array $point): float => round($point['x'] / \Filament\Launchpad\Support\Sparkline::WIDTH * 100, 2), $sparkline['points']),
                                'y' => array_map(fn (array $point): float => round($point['y'] / \Filament\Launchpad\Support\Sparkline::HEIGHT * 100, 2), $sparkline['points']),
                                'subtitle' => (string) $tile['s'],
                            ];
                        @endphp
                        {{-- The key changes with the tile and with its sparkline data, so a morph
                             (another space picked in the bar) swaps the element instead of reusing
                             it for a different tile: Livewire then reconciled the old x-data into
                             the new one, deleted `spark` before the `last` getter that reads it,
                             and the console filled with "spark is not defined". --}}
                        <{{ $tileTag }}
                            wire:key="lp-tile-{{ $groupIndex }}-{{ $tileIndex }}-{{ md5(json_encode([$tile['key'] ?? null, $tile['href'] ?? null, $tile['t'], $sparklineData])) }}"
                            @if ($tileTag === 'a') href="{{ $tile['href'] }}" @else type="button" @endif
                            @unless ($standalone ?? false) data-help="{{ (\Filament\Facades\Filament::getCurrentPanel()?->getId() ?? 'app').'.launchpad.'.(filled($tile['key'] ?? null) ? 'card.'.$tile['key'] : 'home.tile') }}" data-help-label="{{ $tile['t'] }}" @endunless
                            @unless ($standalone ?? false) wire:click.prevent="open({{ $groupIndex }}, {{ $tileIndex }})" @endunless
                            @if ($sparklineData)
                                x-data="{
                                    hover: false, active: false, point: null, spark: @js($sparklineData),
                                    get last() { return this.spark ? this.spark.values.length - 1 : 0 },
                                    get at() { return this.point === null ? this.last : this.point },
                                    pick(event, el) {
                                        const box = el.getBoundingClientRect(), count = this.spark.values.length
                                        const share = Math.min(Math.max((event.clientX - box.left) / box.width, 0), 1)
                                        this.point = this.spark.bar ? Math.min(count - 1, Math.floor(share * count)) : Math.round(share * (count - 1))
                                    },
                                    step(by) { this.point = this.point === null ? this.last : Math.min(Math.max(this.point + by, 0), this.last) },
                                    caption() {
                                        if (this.point === null) return this.spark.subtitle
                                        const value = this.spark.values[this.point], big = Math.abs(value) >= 10000
                                        const text = new Intl.NumberFormat(document.documentElement.lang || undefined, { notation: big ? 'compact' : 'standard', maximumFractionDigits: big || ! Number.isInteger(value) ? 1 : 0 }).format(value)
                                        return this.spark.labels ? this.spark.labels[this.point] + ': ' + text : text
                                    },
                                }"
                                x-on:keydown.left.prevent="step(-1)"
                                x-on:keydown.right.prevent="step(1)"
                                x-on:keydown.escape="point = null"
                                x-on:blur="point = null"
                            @else
                                x-data="{ hover: false, active: false, point: null }"
                            @endif
                            x-on:mouseenter="hover = true"
                            x-on:mouseleave="hover = false; active = false; point = null"
                            x-on:mousedown="active = true"
                            x-on:mouseup="active = false"
                            x-bind:style="'position:relative;width:{{ $tileWidth }};box-sizing:border-box;height:{{ $tileW }}px;background:var(--lp-surface);border:0;border-radius:var(--lp-tile-radius, 12px);padding:14px;display:flex;flex-direction:column;align-items:stretch;text-align:left;cursor:pointer;font-family:inherit;text-decoration:none;transition:box-shadow .15s,transform .15s;box-shadow:' + (hover ? 'var(--lp-shadow-hover)' : 'var(--lp-shadow)') + ';transform:' + (active ? 'scale(.97)' : 'scale(1)')"
                        >
                            {{-- Title and badge share one flex row rather than the badge being
                                 absolutely positioned over the corner. It used to be
                                 `position:absolute` with the title reserving a fixed
                                 `padding-right:26px` — enough for a two-character badge and
                                 nothing more, so any worded badge ("3 waiting on HR") printed
                                 straight over the title. The title then took only the room the
                                 badge left (flex:1, basis 0) and a worded badge ("52 sem conta")
                                 cut it mid-word. Now the row wraps: the title asks for its own
                                 width and, when title and badge do not fit side by side, the
                                 badge goes to the line below, as wide as the tile. --}}
                            <div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;column-gap:8px;row-gap:4px">
                                <div style="flex:1 1 auto;min-width:0;font-size:13.5px;font-weight:600;color:var(--lp-text);line-height:1.3;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">{{ $tile['t'] }}</div>
                                @if ($tile['badge'])
                                    @php
                                        // The default gray badge palette (from Tile::$badgeBg/$badgeColor)
                                        // is theme-aware via CSS vars; explicit colored badges (amber,
                                        // green, etc.) set via ->badge($text, $bg, $color) are left as-is.
                                        $isDefaultGrayBadge = $tile['badgeBg'] === '#f3f4f6' && $tile['badgeColor'] === '#374151';
                                        $badgeBg = $isDefaultGrayBadge ? 'var(--lp-badge-bg)' : $tile['badgeBg'];
                                        $badgeColor = $isDefaultGrayBadge ? 'var(--lp-badge-text)' : $tile['badgeColor'];
                                    @endphp
                                    <span style="flex:none;max-width:100%;font-size:10.5px;font-weight:600;padding:2px 7px;border-radius:var(--lp-badge-radius, 999px);background:{{ $badgeBg }};color:{{ $badgeColor }};white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $tile['badge'] }}</span>
                                @endif
                            </div>
                            <div style="font-size:11.5px;color:var(--lp-muted);margin-top:2px{{ $sparklineData ? ';font-variant-numeric:tabular-nums' : '' }}" @if ($sparklineData) x-text="caption()" aria-live="polite" @endif>{{ $tile['s'] }}</div>
                            <div style="flex:1"></div>

                            @if ($tile['hasKpi'])
                                {{-- Variante KPI --}}
                                <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:8px">
                                    @php
                                        // A sparkline takes the progress bar's place: one small chart per tile.
                                        $progress = $sparkline ? null : ($tile['progress'] ?? null);
                                    @endphp
                                    <div style="min-width:0{{ $sparkline || $progress ? ';flex:1' : '' }}">
                                        <div style="display:flex;align-items:baseline;gap:4px">
                                            <span style="font-size:26px;font-weight:700;color:var(--lp-text);letter-spacing:-.02em">{{ $tile['kpi'] }}</span>
                                            @if ($tile['unit'])
                                                <span style="font-size:12px;font-weight:600;color:var(--lp-muted)">{{ $tile['unit'] }}</span>
                                            @endif
                                        </div>
                                        @if ($sparkline)
                                            {{-- Mini-grafico no lugar da linha de tendencia; o texto
                                                 da tendencia passa a ser a dica (title) do grafico.
                                                 A linha de base diz "zero"; o ponto actual (o ultimo,
                                                 ou o que esta sob o rato) vai cheio, os outros mais
                                                 claros. --lp-sparkline (um tema) manda sobre a cor. --}}
                                            @php
                                                $sparklineColor = 'var(--lp-sparkline, '.($sparkline['color'] ?? $theme['accent']).')';
                                                $sparklineBase = 'var(--lp-sparkline-base, var(--lp-hover-border))';
                                                $sparklineLast = count($sparkline['points']) - 1;
                                                $sparklineId = 'lp-spark-'.\Illuminate\Support\Str::random(8);
                                            @endphp
                                            <div style="position:relative;height:28px;margin-top:6px" x-on:pointermove="pick($event, $el)" x-on:pointerleave="point = null">
                                                <svg class="lp-sparkline" viewBox="0 0 {{ \Filament\Launchpad\Support\Sparkline::WIDTH }} {{ \Filament\Launchpad\Support\Sparkline::HEIGHT }}" preserveAspectRatio="none" role="img" aria-label="{{ $tile['trend'] ?? $tile['t'] }}" style="display:block;width:100%;height:28px;overflow:visible">
                                                    @if ($tile['trend'])
                                                        <title>{{ $tile['trend'] }}</title>
                                                    @endif
                                                    <line x1="0" x2="{{ \Filament\Launchpad\Support\Sparkline::WIDTH }}" y1="{{ \Filament\Launchpad\Support\Sparkline::BASE + 0.5 }}" y2="{{ \Filament\Launchpad\Support\Sparkline::BASE + 0.5 }}" stroke-width="1" vector-effect="non-scaling-stroke" style="stroke:{{ $sparklineBase }}"/>
                                                    @if ($sparkline['type'] === 'bar')
                                                        @foreach ($sparkline['bars'] as $barIndex => $bar)
                                                            @php
                                                                // A zero bar is not drawn; the current one keeps a stub so its place shows.
                                                                $barZero = $bar['h'] <= 0;
                                                                $barRest = $barZero ? 0 : 0.4;
                                                                $barHeight = $barZero ? 1.5 : $bar['h'];
                                                            @endphp
                                                            <rect x="{{ $bar['x'] }}" y="{{ \Filament\Launchpad\Support\Sparkline::BASE - $barHeight }}" width="{{ $bar['w'] }}" height="{{ $barHeight }}" rx="0.8" style="fill:{{ $sparklineColor }}" fill-opacity="{{ $barIndex === $sparklineLast ? 1 : $barRest }}" x-bind:fill-opacity="at === {{ $barIndex }} ? 1 : {{ $barRest }}"/>
                                                        @endforeach
                                                    @else
                                                        <defs>
                                                            <linearGradient id="{{ $sparklineId }}" x1="0" y1="0" x2="0" y2="1">
                                                                <stop offset="0" stop-opacity="0.22" style="stop-color:{{ $sparklineColor }}"/>
                                                                <stop offset="1" stop-opacity="0" style="stop-color:{{ $sparklineColor }}"/>
                                                            </linearGradient>
                                                        </defs>
                                                        <path d="{{ $sparkline['area'] }}" fill="url(#{{ $sparklineId }})"/>
                                                        <path d="{{ $sparkline['line'] }}" fill="none" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" style="stroke:{{ $sparklineColor }}"/>
                                                    @endif
                                                </svg>
                                                @if ($sparkline['type'] === 'area')
                                                    {{-- The guide and the ring are HTML: the SVG stretches, a circle in it would not stay round. --}}
                                                    <span aria-hidden="true" x-show="point !== null" x-cloak x-bind:style="{ left: spark.x[at] + '%' }" style="position:absolute;top:0;bottom:0;width:1px;margin-left:-0.5px;pointer-events:none;background:{{ $sparklineBase }};display:none"></span>
                                                    <span aria-hidden="true" x-bind:style="{ left: spark.x[at] + '%', top: spark.y[at] + '%' }" style="position:absolute;left:{{ $sparklineData['x'][$sparklineLast] }}%;top:{{ $sparklineData['y'][$sparklineLast] }}%;width:8px;height:8px;margin:-4px 0 0 -4px;border-radius:50%;pointer-events:none;background:{{ $sparklineColor }};box-shadow:0 0 0 2px var(--lp-surface)"></span>
                                                @endif
                                            </div>
                                        @else
                                            @if ($progress)
                                                {{-- Barra de progresso: feito sobre o total (260 de 312 com conta).
                                                     Fica entre o valor e a linha de tendencia, que continua a
                                                     dizer em palavras o que falta. Uma parte pequena mas nao nula
                                                     guarda 4px, para nao parecer vazia. --lp-progress (um tema)
                                                     so manda quando a fonte nao deu cor. --}}
                                                <div role="progressbar" aria-valuemin="0" aria-valuemax="{{ $progress['total'] }}" aria-valuenow="{{ $progress['value'] }}" aria-label="{{ $tile['t'] }}" title="{{ $progress['value'] }} / {{ $progress['total'] }}" style="height:5px;margin-top:6px;border-radius:999px;background:var(--lp-progress-track, var(--lp-hover-border));overflow:hidden">
                                                    <div style="height:100%;width:{{ $progress['percent'] }}%;{{ $progress['value'] > 0 ? 'min-width:4px;' : '' }}border-radius:999px;background:{{ $progress['color'] ?? 'var(--lp-progress, '.$theme['accent'].')' }}"></div>
                                                </div>
                                            @endif
                                            @if ($tile['trend'])
                                                <div style="font-size:10.5px;font-weight:500;color:{{ $tile['trendColor'] }};margin-top:{{ $progress ? 4 : 2 }}px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $tile['trend'] }}</div>
                                            @endif
                                        @endif
                                    </div>
                                    @if ($tile['icon'])
                                        @include('launchpad::pages.partials.card-icon', ['icon' => $tile['icon'], 'size' => 20, 'style' => 'flex:none;color:var(--lp-tile-icon, var(--lp-icon-muted))'])
                                    @endif
                                </div>
                            @else
                                {{-- Variante só-ícone --}}
                                <div style="display:flex;align-items:flex-end;justify-content:space-between">
                                    @if ($tile['icon'])
                                        @include('launchpad::pages.partials.card-icon', ['icon' => $tile['icon'], 'size' => 28, 'style' => 'color:var(--lp-tile-icon, var(--lp-icon-muted))'])
                                    @endif
                                    @if ($tile['nota'])
                                        <span style="font-size:10.5px;color:var(--lp-icon-muted)">{{ $tile['nota'] }}</span>
                                    @endif
                                </div>
                            @endif
                        </{{ $tileTag }}>
