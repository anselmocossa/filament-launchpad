<?php

namespace Filament\Launchpad;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Launchpad\Enums\BottomNavigationMore;
use Filament\Launchpad\Filament\Resources\CardResource;
use Filament\Launchpad\Filament\Resources\PageResource;
use Filament\Launchpad\Filament\Resources\SectionResource;
use Filament\Launchpad\Filament\Resources\SpaceResource;
use Filament\Launchpad\Launchpad\CardPreset;
use Filament\Launchpad\Launchpad\KpiResult;
use Filament\Launchpad\Launchpad\KpiSource;
use Filament\Launchpad\Launchpad\LaunchpadPage;
use Filament\Launchpad\Launchpad\LaunchpadSpace;
use Filament\Launchpad\Launchpad\Tile;
use Filament\Launchpad\Launchpad\TileGroup;
use Filament\Launchpad\Models\Card as CardModel;
use Filament\Launchpad\Models\Page as PageModel;
use Filament\Launchpad\Models\Section as SectionModel;
use Filament\Launchpad\Models\Space as SpaceModel;
use Filament\Launchpad\Pages\EditHome;
use Filament\Launchpad\Pages\Launchpad;
use Filament\Launchpad\Support\KpiResolver;
use Filament\Launchpad\Support\LaunchpadPanel;
use Filament\Launchpad\Support\LaunchpadSchema;
use Filament\Launchpad\Support\LaunchpadTenant;
use Filament\Launchpad\Support\LaunchpadUrl;
use Filament\Launchpad\Support\LaunchpadVisibility;
use Filament\Navigation\MenuItem;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\WidgetConfiguration;
use FilesystemIterator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Throwable;

class LaunchpadPlugin implements Plugin
{
    protected bool $enabled = true;

    protected string $brandName = 'Launchpad';

    /** Ver title() / resolveTitle(). Null = escrever onde a pessoa esta'. */
    protected Closure|string|null $title = null;

    /** Ver getSpacesFromDatabase(): trava contra reentrancia. */
    protected bool $aConstruirSpaces = false;

    /**
     * Spaces ja' construidos neste pedido, por utilizador/tenant/painel.
     *
     * @var array<string, array<LaunchpadSpace>>
     */
    protected array $spacesEmMemoria = [];

    /** Sobe a cada alteracao aos modelos do launchpad; invalida a memoria. */
    protected static int $geracao = 0;

    protected ?string $brandLogo = null;

    protected ?string $brandInitials = null;

    protected string $accentColor = '#16a34a';

    protected bool $darkHeader = false;

    protected string $tileSize = 'normal';

    /**
     * KPI/shortcut tile grid layout: 'fixed' keeps each tile at the
     * configured square size; 'fluid' stretches tiles equally to fill
     * the row width via auto-fit minmax.
     */
    protected string $tileSizing = 'fixed';

    /**
     * Color of the icons drawn on the tiles: 'muted' (pale gray) or 'strong'
     * (dark, close to the tile text). Null falls back to
     * config('launchpad.tile_icon_tone'), then to 'muted'.
     */
    protected ?string $tileIconTone = null;

    /** Whether the full-width spaces/pages bar is rendered below the topbar. */
    protected bool|Closure $subNavigation = true;

    /** Whether spaces/pages are rendered as native items beside the panel logo. */
    protected bool|Closure $topbarNavigation = false;

    protected bool|Closure $compactMenu = true;

    /** Whether the spaces move to a tab bar at the bottom of the screen below 768px. */
    protected bool|Closure $bottomNavigation = false;

    /** How many tabs the bottom bar holds, "More" included when the spaces do not fit. */
    protected int|Closure $bottomNavigationTabs = 5;

    protected string|BottomNavigationMore|Closure $bottomNavigationMore = BottomNavigationMore::Grid;

    /** Whether the bottom bar floats over the page, inset from the edges, with round corners. */
    protected bool|Closure $bottomNavigationFloating = false;

    /**
     * "Save to Home" (Fiori's bookmark tile) in every page header of the panel.
     * Off by default.
     */
    protected bool|Closure $bookmarks = false;

    /**
     * @var array<LaunchpadSpace>
     */
    protected array $spaces = [];

    /**
     * Phase H. Null keeps the plugin single-tenant: no tenant is ever resolved,
     * every `tenant_id` stays null, and the queries collapse to their pre-Phase
     * H shape. The host app opts in by handing over a closure that returns its
     * own current tenant id — the plugin never learns what a tenant *is*.
     */
    protected ?Closure $tenantResolver = null;

    /**
     * Optional companion to $tenantResolver: the list of tenants the parent may
     * author on behalf of, as `id => label`. Only ever consumed by the tenant
     * selector in the parent panel.
     */
    protected ?Closure $tenantOptionsResolver = null;

    /**
     * Optional host predicate deciding whether the current user is "the main"
     * (may author the shared template). Falls back to the soft-Shield ability
     * when unset.
     */
    protected ?Closure $primaryManagerResolver = null;

    /**
     * Optional host query customisation for the roles offered by Launchpad's
     * visibility field. This deliberately knows nothing about tenancy: a host
     * may scope by tenant, guard, organisation, status, or any other role
     * attribute its permission model exposes.
     */
    protected ?Closure $visibilityRolesQueryResolver = null;

    /**
     * Whether the visibility field must be filled in before an item can be
     * saved. False by default: an empty field means "everyone can see", which
     * is the right default for a panel where the launchpad is a convenience.
     */
    protected bool|Closure $visibilityRolesRequired = false;

    /**
     * Optional host predicate deciding whether Launchpad's own management
     * resources (Space/Page/Section/Card) are reachable at all. Unset, they
     * behave exactly as before — reachable, subject only to their policies.
     */
    protected ?Closure $resourceAccessResolver = null;

    /**
     * How an inherited (template) record behaves when edited inside a tenant
     * panel. Configurable so the host stays in control:
     *   'fork'     copy-on-write — the edit forks a private copy for that
     *              tenant and never touches the template or other tenants
     *              (the "Windows profile" model). Default.
     *   'readonly' the template is read-only in tenant panels; a tenant
     *              customises only by creating its own records.
     *   'shared'   editing changes the shared template for everyone (pre-H.3).
     */
    protected string $tenantInheritance = 'fork';

    /** @var array<string, bool> Memoiza a acessibilidade por path de URL (por request). */
    protected array $targetAccessCache = [];

    protected int $notificationCount = 0;

    /**
     * Card presets offered by the drag&drop Builder's "Biblioteca de Cards"
     * (legacy path, kept for backwards-compat — the array-based counterpart
     * to $cardPresetRegistry below, Phase H's class-based mechanism). Each
     * entry is an array with keys: key,title,icon,type,subtitle,
     * kpi_value,unit,trend,badge,target_type,target_value. Dragging a preset
     * onto a Section creates a Card seeded with these values (no live data —
     * developers wire kpi_source or edit the value afterwards).
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $cardLibrary = [];

    /**
     * Class-based card preset registry (Phase H): key => class-string<CardPreset>
     * for cards()/discoverCards() registrations. Class-strings are resolved
     * lazily (only instantiated by getCardLibrary(), never on the hot render
     * path) — mirrors $kpiSourceRegistry's laziness for KPIs.
     *
     * @var array<string, class-string<CardPreset>>
     */
    protected array $cardPresetRegistry = [];

    /**
     * Named, developer-registered KPI sources (legacy path). Each entry is a
     * callable (usually a Closure) invoked with no eval and no
     * user-controlled code — only whatever the developer registered via
     * kpiSources(). Cards in the admin merely reference a source by name.
     *
     * Kept as its own array (rather than folded entirely into
     * $kpiSourceRegistry) so getKpiSource()/getKpiSources() keep returning
     * exactly what was registered via kpiSources(), byte-for-byte, and so
     * mapCardToDto() can tell "this key is a legacy closure" apart from "this
     * key is a Phase G class-based source" without inspecting the registry's
     * entry type. A key registered afterwards via kpis()/discoverKpis() is
     * removed from here (see registerKpiClass()), keeping "last registered
     * wins" true across both mechanisms.
     *
     * @var array<string, callable>
     */
    protected array $kpiSources = [];

    /**
     * Unified KPI source registry (Phase G): key => class-string<KpiSource>
     * for kpis()/discoverKpis() registrations, or an already-wrapped
     * anonymous KpiSource instance for kpiSources() legacy registrations.
     * Class-strings are resolved lazily (only instantiated when a rendered
     * card actually references that key) via getRegisteredKpiSource().
     *
     * @var array<string, class-string<KpiSource>|KpiSource>
     */
    protected array $kpiSourceRegistry = [];

    /**
     * KPI sources and card presets handed over by other packages through
     * provide(). Static: a package registers once, from its service provider,
     * before (or after) the panels are built.
     *
     * @var array{kpis: array<int, class-string<KpiSource>>, cards: array<int, class-string<CardPreset>|array<string, mixed>|Closure>}
     */
    protected static array $provided = ['kpis' => [], 'cards' => []];

    protected ?KpiResolver $kpiResolver = null;

    /**
     * Extra native Filament widgets (StatsOverviewWidget, ChartWidget,
     * custom...) exposed in the drag&drop Builder's "Widgets" library group.
     * The plugin also auto-reads widgets already registered on the current
     * Filament panel via Filament::getWidgets(); this array is only for
     * overrides/additions. Each entry: key,class,label,icon,columnSpan. The DB
     * only ever tenants the `key` on a Card (see Models/Card::widget_key) —
     * never the class — so rendering only ever resolves registered classes,
     * never an arbitrary string coming from the database.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $widgets = [];

    protected bool $registerResources = true;

    /**
     * Registers the search-only CardResource so the panel's global search can
     * find launchpad cards, even when autoRegisterResources(false) hides the
     * management resources. On by default; independent of registerResources.
     */
    protected bool $cardGlobalSearch = true;

    /**
     * When true (the default), register() scans
     * config('launchpad.generators.path') for concrete KpiSource classes and
     * registers each one automatically — no discoverKpis() call needed in
     * the host app. Turned off automatically the moment the developer
     * registers KPIs manually via kpis() or discoverKpis(), so the manual
     * registration always wins and nothing is ever registered twice; can
     * also be toggled explicitly.
     */
    protected bool $autoDiscoverKpis = true;

    /**
     * Same mechanism as $autoDiscoverKpis, for CardPreset classes (Phase H).
     * When true (the default), register() scans
     * config('launchpad.generators.path') for concrete CardPreset classes
     * and registers each one automatically. Turned off automatically the
     * moment the developer registers card presets manually via cards() or
     * discoverCards(); can also be toggled explicitly.
     */
    protected bool $autoDiscoverCards = true;

    public function autoRegisterResources(bool $condition = true): static
    {
        $this->registerResources = $condition;

        return $this;
    }

    /**
     * Toggles registration of the search-only CardResource, which powers the
     * panel's global search over launchpad cards. On by default and kept
     * independent of autoRegisterResources() so hiding the management CRUD
     * never silently kills card search.
     */
    public function cardGlobalSearch(bool $condition = true): static
    {
        $this->cardGlobalSearch = $condition;

        return $this;
    }

    /**
     * Toggles the automatic scan of config('launchpad.generators.path') for
     * KpiSource classes performed in register(). Calling kpis() or
     * discoverKpis() already turns this off implicitly; call this
     * explicitly to force it back on/off regardless of that.
     */
    public function autoDiscoverKpis(bool $enabled = true): static
    {
        $this->autoDiscoverKpis = $enabled;

        return $this;
    }

    /**
     * Toggles the automatic scan of config('launchpad.generators.path') for
     * CardPreset classes performed in register(). Calling cards() or
     * discoverCards() already turns this off implicitly; call this
     * explicitly to force it back on/off regardless of that.
     */
    public function autoDiscoverCards(bool $enabled = true): static
    {
        $this->autoDiscoverCards = $enabled;

        return $this;
    }

    /**
     * Lets another package bring its own KPI sources and card presets, e.g. an
     * assistant that offers a "pending approvals" tile. Unlike kpis()/cards(),
     * this never turns the app's own auto-discovery off. Cards may be
     * CardPreset class-strings, preset arrays, or a closure returning preset
     * arrays (called when the library is shown, so it can depend on the
     * current panel or user).
     *
     * @param  array<int, class-string<KpiSource>>  $kpis
     * @param  array<int, class-string<CardPreset>|array<string, mixed>|Closure>  $cards
     */
    public static function provide(array $kpis = [], array $cards = []): void
    {
        static::$provided['kpis'] = array_values(array_unique([...static::$provided['kpis'], ...$kpis]));
        static::$provided['cards'] = [...static::$provided['cards'], ...$cards];
    }

    /**
     * Forgets everything provide() received (tests).
     */
    public static function forgetProvided(): void
    {
        static::$provided = ['kpis' => [], 'cards' => []];
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function getId(): string
    {
        return 'launchpad';
    }

    public function register(Panel $panel): void
    {
        if ($this->autoDiscoverKpis) {
            $this->scanForKpiClasses(
                (string) (config('launchpad.generators.path') ?? app_path('Filament/Launchpad')),
                (string) (config('launchpad.generators.namespace') ?? 'App\\Filament\\Launchpad'),
            );
        }

        if ($this->autoDiscoverCards) {
            $this->scanForCardClasses(
                (string) (config('launchpad.generators.path') ?? app_path('Filament/Launchpad')),
                (string) (config('launchpad.generators.namespace') ?? 'App\\Filament\\Launchpad'),
            );
        }

        $panel->pages([
            Launchpad::class,
            EditHome::class,
        ]);

        if ($this->registerResources) {
            $panel->resources([
                SpaceResource::class,
                PageResource::class,
                SectionResource::class,
                CardResource::class,
            ]);
        } elseif ($this->cardGlobalSearch) {
            // CardResource is search-only (no navigation, no pages) — registering
            // it alone powers global "search by card" even when the management
            // resources are turned off via autoRegisterResources(false).
            $panel->resources([
                CardResource::class,
            ]);
        }

        // An "Edit Home" entry in the account/user menu: a one-click shortcut
        // to customize just the home page (the first space's first page) in the
        // drag&drop builder, without hunting through the Spaces resource tree.
        $panel->userMenuItems([
            'launchpad-edit-home' => MenuItem::make()
                ->label(__('launchpad::launchpad.nav.editar_inicio'))
                ->icon('heroicon-o-pencil-square')
                ->url(fn (): string => $this->getHomeBuilderUrl()),
        ]);
    }

    /**
     * URL of the standalone "Edit Home" builder page, which itself
     * resolves and guards against the home page (the first space's first
     * page) not existing yet — this just needs the tables to exist so the
     * route/URL can be generated at all.
     */
    protected function getHomeBuilderUrl(): string
    {
        if (LaunchpadSchema::hasTable('launchpad_pages') && LaunchpadSchema::hasTable('launchpad_spaces')) {
            return EditHome::getUrl();
        }

        return LaunchpadUrl::panelHome();
    }

    /**
     * Registers the launchpad sub-nav as a SECOND navbar glued directly under
     * the native Filament topbar: PanelsRenderHook::CONTENT_BEFORE renders
     * outside the padded/max-width <main> region (full width of the content
     * column, right of the sidebar), so it reads as a continuation of the
     * topbar instead of an indented block inside the tile grid. It is global
     * inside the panel so the launchpad navigation stays available after a
     * user drills into resources or custom pages.
     */
    public function boot(Panel $panel): void
    {
        // Restores the parent's tenant selection for this request. A no-op in a
        // panel that resolves a tenant of its own, which is what stops the
        // session key from ever being a way into another tenant's launchpad.
        LaunchpadTenant::applySelectorOverride();

        // Render hooks are global to the installation, not to the panel that
        // booted the plugin. In an app with more than one panel they would also
        // fire on panels where the launchpad was never registered, and the views
        // call LaunchpadPlugin::get(), which throws "Plugin [launchpad] is not
        // registered for panel [...]" and takes that panel down. Both hooks
        // therefore render only while the request is inside this panel.
        $panelId = $panel->getId();
        $inThisPanel = fn (): bool => Filament::getCurrentPanel()?->getId() === $panelId;

        FilamentView::registerRenderHook(
            PanelsRenderHook::CONTENT_BEFORE,
            fn () => $inThisPanel() && $this->hasSubNavigation()
                ? view('launchpad::hooks.launchpad-bar')
                : null,
        );

        // The tab bar at the bottom of small screens (bottomNavigation()). It
        // hides the other ways to the spaces there, and the logo with them when
        // the compact menu would have hidden it.
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn () => $inThisPanel() && $this->hasBottomNavigation()
                ? view('launchpad::hooks.launchpad-bottom-navigation', [
                    'compactMenu' => $this->hasCompactMenu() && ! $panel->hasNavigation(),
                    'floating' => $this->isBottomNavigationFloating(),
                ])
                : null,
        );

        // Beside the logo: the spaces as topbar navigation, or, with the
        // sub-navigation bar, the ☰ that takes the place of the "‹" and the logo
        // on small screens. Not in a panel with Filament's own navigation, which
        // already has a ☰ there for its sidebar.
        FilamentView::registerRenderHook(
            PanelsRenderHook::TOPBAR_LOGO_AFTER,
            fn () => match (true) {
                ! $inThisPanel() => null,
                $this->hasTopbarNavigation() => view('launchpad::hooks.launchpad-topbar-navigation', [
                    'compactMenu' => $this->hasCompactMenu() && ! $panel->hasNavigation(),
                ]),
                $this->hasCompactMenu() && ! $panel->hasNavigation() => view('launchpad::hooks.launchpad-compact-menu'),
                default => null,
            },
        );

        // A "‹" back control placed right before the brand in the native
        // Filament topbar (TOPBAR_LOGO_BEFORE). Returns to the previous page via
        // the browser history — handy after drilling into a resource/page from a
        // launchpad tile. Shows on every page of this panel, next to the brand.
        FilamentView::registerRenderHook(
            PanelsRenderHook::TOPBAR_LOGO_BEFORE,
            fn () => $inThisPanel() ? view('launchpad::hooks.back-button') : null,
        );

        // "Save to Home" beside the page's own header actions. Not on the
        // launchpad home itself (bookmarking home makes no sense), and only for a
        // signed-in user. The header re-renders on every Livewire update of the
        // page, so the button must render then too: the path comes from the
        // Referer there (the request goes to /livewire/update), and Livewire keeps
        // the already-mounted button by its key anyway.
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE,
            function () use ($inThisPanel, $panel): ?\Illuminate\Contracts\Support\Htmlable {
                if (! $inThisPanel() || ! $this->hasBookmarks() || ! auth()->check()) {
                    return null;
                }

                if (Livewire::isLivewireRequest()) {
                    $referer = (string) request()->header('Referer');
                    $query = parse_url($referer, PHP_URL_QUERY);
                    $path = (parse_url($referer, PHP_URL_PATH) ?: '/').($query ? '?'.$query : '');
                } else {
                    $path = request()->getRequestUri();
                }

                if (rtrim(parse_url($path, PHP_URL_PATH) ?? '', '/') === '/'.trim($panel->getPath(), '/')) {
                    return null;
                }

                return new HtmlString(Blade::render(
                    '@livewire(\\Filament\\Launchpad\\Livewire\\BookmarkButton::class, [\'path\' => $path], key(\'lp-bookmark-\'.md5($path)))',
                    ['path' => $path],
                ));
            },
        );
    }

    public function enabled(bool $enabled = true): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Shows or hides the complete Launchpad sub-navigation bar.
     */
    public function subNavigation(bool|Closure $condition = true): static
    {
        $this->subNavigation = $condition;

        return $this;
    }

    public function hasSubNavigation(): bool
    {
        return (bool) value($this->subNavigation);
    }

    /**
     * Places spaces and pages beside the logo using Filament's native topbar
     * item and dropdown components.
     */
    public function topbarNavigation(bool|Closure $condition = true): static
    {
        $this->topbarNavigation = $condition;

        return $this;
    }

    public function hasTopbarNavigation(): bool
    {
        return (bool) value($this->topbarNavigation);
    }

    /**
     * On small screens (below 768px), the "‹" and the logo in the topbar give
     * way to a ☰ with every space and its pages. With the sub-navigation bar the
     * ☰ comes up to the topbar and the ☰ of the bar hides; with topbarNavigation()
     * the spaces already fold into a ☰ of their own, which then sits alone at the
     * start of the topbar. On by default; only in a panel without Filament's own
     * navigation.
     */
    public function compactMenu(bool|Closure $condition = true): static
    {
        $this->compactMenu = $condition;

        return $this;
    }

    public function hasCompactMenu(): bool
    {
        return (bool) value($this->compactMenu) && ($this->hasSubNavigation() || $this->hasTopbarNavigation());
    }

    /**
     * On small screens (below 768px), the spaces sit in a tab bar at the bottom
     * of the screen, as in a phone app: each space with its icon and name. The
     * bar holds `$tabs` tabs (5 by default, from 2 to 6): when the spaces do not
     * fit, the last tab is "More", a sheet with the rest, shown as `$more`
     * (a grid of tiles by default, or a list). A space with several pages opens
     * a sheet with them. With `$floating` the bar (and its sheets) float over
     * the page, inset from the edges, with round corners and a line all round.
     * The sub-navigation bar, the topbar navigation and the compact ☰ give way
     * to it there; from 768px nothing changes. Off by default.
     *
     * LaunchpadPlugin::make()->bottomNavigation(tabs: 3, more: BottomNavigationMore::List, floating: true)
     */
    public function bottomNavigation(
        bool|Closure $condition = true,
        int|Closure|null $tabs = null,
        string|BottomNavigationMore|Closure|null $more = null,
        bool|Closure|null $floating = null,
    ): static {
        $this->bottomNavigation = $condition;

        if ($floating !== null) {
            $this->bottomNavigationFloating = $floating;
        }

        if ($tabs !== null) {
            $this->bottomNavigationTabs = $tabs;
        }

        if ($more !== null) {
            $this->bottomNavigationMore = $more;
        }

        return $this;
    }

    public function hasBottomNavigation(): bool
    {
        return (bool) value($this->bottomNavigation);
    }

    public function isBottomNavigationFloating(): bool
    {
        return (bool) value($this->bottomNavigationFloating);
    }

    public function getBottomNavigationTabs(): int
    {
        return max(2, min(6, (int) value($this->bottomNavigationTabs)));
    }

    public function getBottomNavigationMore(): BottomNavigationMore
    {
        $more = value($this->bottomNavigationMore);

        return $more instanceof BottomNavigationMore ? $more : BottomNavigationMore::from($more);
    }

    /**
     * Adds a "Save to Home" button to every page header of the panel: the user
     * pins the page they are on to their own home, in a personal "My shortcuts"
     * section only they see (see Support\LaunchpadBookmarks).
     */
    public function bookmarks(bool|Closure $condition = true): static
    {
        $this->bookmarks = $condition;

        return $this;
    }

    public function hasBookmarks(): bool
    {
        return (bool) value($this->bookmarks);
    }

    /**
     * Sets the brand name/logo/initials. Still used for the page <title>
     * (see Launchpad::getTitle()), but NO LONGER rendered in the sub-nav —
     * the launchpad bar now holds only the app tabs, and branding is left to
     * the native Filament topbar. Accepted for backwards-compat so existing
     * configs calling ->brand(...) keep working without changes.
     *
     * @deprecated The sub-nav brand block was removed; this setter has no
     *             visual effect on the launchpad bar anymore.
     */
    public function brand(string $name, ?string $logo = null, ?string $initials = null): static
    {
        $this->brandName = $name;
        $this->brandLogo = $logo;
        $this->brandInitials = $initials;

        return $this;
    }

    /**
     * O que o separador do browser escreve quando se esta' no launchpad.
     *
     * Por omissao escreve ONDE a pessoa esta' — o nome da pagina activa, ou o
     * do space quando a pagina nao acrescenta nada. Antes escrevia sempre o
     * nome da marca, o que dava separadores todos iguais ("Launchpad") e
     * impossiveis de distinguir com varios abertos.
     *
     * Aceita:
     *   - `null`   volta ao comportamento por omissao (onde a pessoa esta')
     *   - `string` um titulo fixo
     *   - `Closure` recebe (?LaunchpadSpace $space, ?LaunchpadPage $page) e
     *               devolve a string; util para prefixos ou traducoes proprias
     *
     * Exemplo:
     *   ->title(fn (?LaunchpadSpace $s, ?LaunchpadPage $p) => $p?->getLabel() ?? 'Portal')
     */
    public function title(Closure|string|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Resolve o titulo da pagina do launchpad.
     *
     * Ordem: o que foi configurado > nome da pagina activa > nome do space >
     * nome da marca. O nome do painel e' acrescentado pelo proprio Filament,
     * por isso aqui devolve-se so' a parte especifica.
     */
    public function resolveTitle(?LaunchpadSpace $space, ?LaunchpadPage $page): string
    {
        if ($this->title instanceof Closure) {
            return (string) ($this->title)($space, $page);
        }

        if (filled($this->title)) {
            return (string) $this->title;
        }

        $rotuloPagina = $page?->getLabel();
        $rotuloSpace = $space?->getLabel();

        // Quando os dois dizem o mesmo (space com uma unica pagina homonima),
        // repetir seria ruido: "Cursos — Cursos".
        if (filled($rotuloPagina) && $rotuloPagina !== $rotuloSpace) {
            return $rotuloPagina;
        }

        return $rotuloSpace ?: $this->brandName;
    }

    public function accentColor(string $hex): static
    {
        $this->accentColor = $hex;

        return $this;
    }

    /**
     * @deprecated No-op since the launchpad no longer owns a custom header;
     *             light/dark theming is handled natively by Filament. Accepted
     *             for backwards-compat only.
     */
    public function darkHeader(bool $condition = true): static
    {
        $this->darkHeader = $condition;

        return $this;
    }

    public function tileSize(string $size): static
    {
        $this->tileSize = $size;

        return $this;
    }

    /**
     * Controls tile grid layout: 'fixed' keeps tiles at their configured
     * square size; 'fluid' stretches them equally to fill the row width.
     *
     * Prefer: LaunchpadPlugin::make()->tileSizing('fixed')
     */
    public function tileSizing(string $sizing): static
    {
        $this->tileSizing = in_array($sizing, ['fixed', 'fluid'], true) ? $sizing : 'fixed';

        return $this;
    }

    public function getTileSizing(): string
    {
        return $this->tileSizing;
    }

    /**
     * Color of the tile icons: 'muted' keeps them pale gray (the default),
     * 'strong' draws them dark, close to the tile text. Unknown values fall
     * back to 'muted'.
     *
     * Prefer: LaunchpadPlugin::make()->tileIconTone('strong')
     */
    public function tileIconTone(string $tone): static
    {
        $this->tileIconTone = in_array($tone, ['muted', 'strong'], true) ? $tone : 'muted';

        return $this;
    }

    public function getTileIconTone(): string
    {
        $tone = $this->tileIconTone ?? config('launchpad.tile_icon_tone');

        return in_array($tone, ['muted', 'strong'], true) ? $tone : 'muted';
    }

    /**
     * @param  array<LaunchpadSpace>  $spaces
     */
    public function spaces(array $spaces): static
    {
        $this->spaces = $spaces;

        return $this;
    }

    /**
     * Opt this panel into Phase H multi-tenancy.
     *
     * The closure returns the host's current tenant id (any scalar; cast to
     * string) or null. Records with a null `tenant_id` are the parent's shared
     * template and stay visible to every tenant — the same "null means
     * everyone" rule `panel_id` already follows in Space::scopeForPanel().
     *
     * ->tenantResolver(fn () => tenancy()->tenant()?->id)
     */
    public function tenantResolver(?Closure $resolver): static
    {
        $this->tenantResolver = $resolver;

        return $this;
    }

    public function getTenantResolver(): ?Closure
    {
        return $this->tenantResolver;
    }

    /**
     * The tenants the parent panel may author on behalf of, as `id => label`.
     *
     * ->tenants(fn () => Tenant::pluck('business_name', 'id')->all())
     */
    public function tenants(?Closure $resolver): static
    {
        $this->tenantOptionsResolver = $resolver;

        return $this;
    }

    public function getTenantOptionsResolver(): ?Closure
    {
        return $this->tenantOptionsResolver;
    }

    /**
     * Who is "the main" — the user allowed to author the shared template that
     * every tenant inherits, editing it in place even from inside a tenant
     * panel. The plugin cannot know this on its own: a host's super-admin may
     * be team-scoped, so a role check in a tenant context can wrongly say no.
     * The host answers with a closure returning bool.
     *
     * ->primaryManager(fn () => auth()->user()?->isPlatformOwner() ?? false)
     *
     * Unset, the plugin falls back to its soft-Shield ability
     * `Manage:LaunchpadPrimary` (super_admin included) — see
     * ScopesToLaunchpadTenant::canManageLaunchpadPrimary().
     */
    public function primaryManager(?Closure $resolver): static
    {
        $this->primaryManagerResolver = $resolver;

        return $this;
    }

    public function getPrimaryManagerResolver(): ?Closure
    {
        return $this->primaryManagerResolver;
    }

    /**
     * Restrict the roles selectable in Space/Page/Section/Card visibility.
     *
     * The callback receives the role model's Eloquent query and may mutate it
     * or return a replacement query. It is intentionally opt-in so existing
     * single-tenant installations retain their current behaviour.
     *
     * ->visibilityRolesQuery(fn (Builder $query) => $query
     *     ->where('tenant_id', tenancy()->tenant()?->id))
     */
    public function visibilityRolesQuery(?Closure $resolver): static
    {
        $this->visibilityRolesQueryResolver = $resolver;

        return $this;
    }

    public function getVisibilityRolesQueryResolver(): ?Closure
    {
        return $this->visibilityRolesQueryResolver;
    }

    /**
     * Decide whether the visibility field is mandatory.
     *
     * Unset, an empty field means "everyone can see" — fine where the launchpad
     * is a convenience layer over a panel people already reached. It is the
     * wrong default where the launchpad IS the way in and every item is meant
     * to belong to somebody: there, saving a space with the field blank quietly
     * publishes it to the whole installation, and nothing on screen says so.
     *
     * ->visibilityRolesRequired()
     * ->visibilityRolesRequired(fn (): bool => tenancy()->tenant() !== null)
     *
     * A closure is handed to Filament untouched, so it may take the usual
     * injected arguments (`Get $get`, `?Model $record`, …) and decide per form.
     */
    public function visibilityRolesRequired(bool|Closure $condition = true): static
    {
        $this->visibilityRolesRequired = $condition;

        return $this;
    }

    public function getVisibilityRolesRequired(): bool|Closure
    {
        return $this->visibilityRolesRequired;
    }

    /**
     * Gate Launchpad's own management resources behind a host predicate.
     *
     * The plugin's policies already answer "may this person manage spaces?".
     * They cannot answer "does this installation include Launchpad at all?" —
     * that is a host question: a licence tier, a feature flag, an activated
     * module. A host that sells its panel in parts needs the Space/Page/
     * Section/Card resources to disappear along with the rest of the bundle
     * they belong to, and it cannot express that by editing files in vendor/.
     *
     * The callback receives the resource's fully-qualified class name, so one
     * predicate can answer for all four, and returns a boolean.
     *
     * ->resourceAccess(fn (string $resource): bool => tenant()->hasModule('core'))
     *
     * Unset (the default), nothing changes: the resources stay reachable and
     * their policies remain the only gate. When set, the predicate is an
     * ADDITIONAL gate — it can hide a resource, never expose one the policy
     * would have refused.
     */
    public function resourceAccess(?Closure $resolver): static
    {
        $this->resourceAccessResolver = $resolver;

        return $this;
    }

    public function getResourceAccessResolver(): ?Closure
    {
        return $this->resourceAccessResolver;
    }

    /**
     * Set how inherited records behave when a tenant edits them.
     *
     * ->tenantInheritance('fork') // copy-on-write (default)
     * ->tenantInheritance('readonly')
     * ->tenantInheritance('shared')
     */
    public function tenantInheritance(string $mode): static
    {
        $this->tenantInheritance = in_array($mode, ['fork', 'readonly', 'shared'], true)
            ? $mode
            : 'fork';

        return $this;
    }

    public function getTenantInheritance(): string
    {
        return $this->tenantInheritance;
    }

    /**
     * @deprecated Use spaces() instead. Every LaunchpadTab IS a LaunchpadSpace
     *             (its ->groups() sugar wraps the given sections in a single
     *             default LaunchpadPage), so legacy tab configs are stored
     *             and normalized exactly the same way as spaces() configs.
     *
     * @param  array<LaunchpadSpace>  $tabs
     */
    public function tabs(array $tabs): static
    {
        return $this->spaces($tabs);
    }

    /**
     * @deprecated No-op since the notification bell now lives in the native
     *             Filament topbar (use the panel's database notifications).
     *             Accepted for backwards-compat only.
     */
    public function notificationCount(int $count): static
    {
        $this->notificationCount = $count;

        return $this;
    }

    public function getBrandName(): string
    {
        return $this->brandName;
    }

    public function getBrandLogo(): ?string
    {
        return $this->brandLogo;
    }

    public function getBrandInitials(): string
    {
        if (filled($this->brandInitials)) {
            return $this->brandInitials;
        }

        return Str::of($this->brandName)
            ->explode(' ')
            ->filter()
            ->map(fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->take(2)
            ->implode('');
    }

    public function getAccentColor(): string
    {
        return $this->accentColor;
    }

    public function isDarkHeader(): bool
    {
        return $this->darkHeader;
    }

    public function getTileSize(): string
    {
        return $this->tileSize;
    }

    public function getTileWidth(): int
    {
        return $this->tileSize === 'compact' ? 150 : 176;
    }

    /**
     * What the tile markup reads from the plugin: accent, size, sizing and icon tone.
     *
     * @return array{accent: string, tileW: int, tileSizing: string, tileIconTone: string}
     */
    public function getTileTheme(): array
    {
        return [
            'accent' => $this->getAccentColor(),
            'tileW' => $this->getTileWidth(),
            'tileSizing' => $this->getTileSizing(),
            'tileIconTone' => $this->getTileIconTone(),
        ];
    }

    /**
     * The --lp-* colours of the tiles, light and dark, as a <style> block. A page
     * outside the launchpad prints it once before the tiles it draws with
     * renderCardTile(); the launchpad page carries its own.
     */
    public function renderTileStyles(): HtmlString
    {
        return new HtmlString(
            '<style>'.view('launchpad::pages.partials.tile-vars', ['theme' => $this->getTileTheme()])->render().'</style>'
        );
    }

    /**
     * A card drawn as its tile on the launchpad, the same markup and the same live
     * figure, for a page outside the launchpad (a search results page). The tile is
     * a plain link to the card's destination: $url stands in when the card has none.
     * Null when the user may not see the card or its destination, as on the launchpad.
     * A widget card has no tile of its own: it comes back with its title, subtitle
     * and icon.
     */
    public function renderCardTile(CardModel $card, ?string $url = null): ?HtmlString
    {
        if ($card->type === 'widget') {
            if (! LaunchpadVisibility::canView($card) || ! $this->cardTargetAccessible($card)) {
                return null;
            }

            $tile = Tile::make((string) $card->title);

            if (filled($card->subtitle)) {
                $tile->subtitle($card->subtitle);
            }

            if (filled($card->icon)) {
                $tile->icon($card->icon);
            }
        } else {
            $tile = $this->mapCardToDto($card);
        }

        if (! $tile instanceof Tile) {
            return null;
        }

        $data = $tile->toArray();

        if (blank($data['href']) && filled($url)) {
            $data['href'] = $url;
        }

        $theme = $this->getTileTheme();

        return new HtmlString(view('launchpad::pages.partials.tile', [
            'item' => ['tile' => $data, 'tileIndex' => 0],
            'groupIndex' => 0,
            'theme' => $theme,
            'tileW' => $theme['tileW'],
            'tileWidth' => '100%',
            'standalone' => true,
        ])->render());
    }

    /**
     * Header/tab-bar palette derived from the darkHeader() setting, per the
     * design's theming rules (the page body always stays light).
     *
     * @return array{headerBg: string, headerBorder: string, headerText: string, headerMuted: string, searchBg: string}
     */
    public function getHeaderColors(): array
    {
        if ($this->darkHeader) {
            return [
                'headerBg' => '#1f2937',
                'headerBorder' => '#374151',
                'headerText' => '#f9fafb',
                'headerMuted' => '#9ca3af',
                'searchBg' => '#111827',
            ];
        }

        return [
            'headerBg' => '#ffffff',
            'headerBorder' => '#e5e7eb',
            'headerText' => '#111827',
            'headerMuted' => '#6b7280',
            'searchBg' => '#f9fafb',
        ];
    }

    /**
     * Config wins when set via ->spaces([...]); otherwise the launchpad is
     * database-driven and spaces are built from the Models and mapped to the
     * DTOs the renderer already consumes.
     *
     * @return array<LaunchpadSpace>
     */
    public function getSpaces(): array
    {
        if (filled($this->spaces)) {
            return $this->spaces;
        }

        // Um pedido chama isto varias vezes — o mount(), o getTitle(), o
        // render, cada widget. Sem memoria, cada chamada reconstruia a arvore
        // inteira: no portal da ENH davam SETE construcoes e 636 consultas
        // numa so' pagina. A memoria e' por pedido e por utilizador, e cai
        // assim que qualquer modelo do launchpad muda (ver esquecerSpaces).
        $chave = implode('|', [
            static::$geracao,
            (string) (auth()->id() ?? 'visitante'),
            (string) LaunchpadTenant::id(),
            (string) LaunchpadPanel::id(),
        ]);

        return $this->spacesEmMemoria[$chave] ??= $this->getSpacesFromDatabase();
    }

    /**
     * Invalida o que esta' em memoria em TODAS as instancias do plugin. Chamado
     * pelos eventos dos modelos do launchpad: quem edita um space tem de ver a
     * edicao, mesmo no mesmo pedido.
     */
    public static function esquecerSpaces(): void
    {
        static::$geracao++;
    }

    /**
     * @return array<LaunchpadSpace>
     */
    protected function getSpacesFromDatabase(): array
    {
        if (! LaunchpadSchema::hasTable('launchpad_spaces')) {
            return [];
        }

        // Trava contra reentrancia. Construir um space avalia o canAccess() de
        // cada card, e um card pode apontar para uma pagina cujo canAccess()
        // volte a perguntar quais sao os spaces. A ida e volta nao tem fim e
        // esgota a memoria do processo. A quem pergunta a meio da construcao
        // responde-se com a verdade que ha' nesse instante: ainda nenhum.
        if ($this->aConstruirSpaces) {
            return [];
        }

        $this->aConstruirSpaces = true;

        try {
            return $this->buildSpacesFromDatabase();
        } finally {
            $this->aConstruirSpaces = false;
        }
    }

    /**
     * @return array<LaunchpadSpace>
     */
    protected function buildSpacesFromDatabase(): array
    {
        $authId = auth()->id();
        $userId = $authId === null ? null : (string) $authId;

        // Phase H: null on a single-tenant install (no resolver wired), which
        // makes every tenant filter below a no-op against all-null columns.
        $tenantId = LaunchpadTenant::id();
        $tenantAware = LaunchpadSchema::hasColumn('launchpad_spaces', 'tenant_id');

        $query = SpaceModel::query()->orderBy('sort');

        if (LaunchpadSchema::hasColumn('launchpad_spaces', 'panel_id') && filled($panelId = LaunchpadPanel::id())) {
            $query->forPanel($panelId);
        }

        if ($tenantAware) {
            // Phase H.3: the tenant's effective set — template it hasn't
            // diverged, plus its own overrides and new spaces.
            $query->effectiveForTenant($tenantId);
        }

        // A visibilidade por papel vem toda de uma vez. Sem isto, cada space,
        // pagina, seccao e card fazia o seu proprio SELECT EXISTS: 532 numa so'
        // pagina do portal da ENH. Ver HasLaunchpadVisibility::isRestricted(),
        // que passa a ler da relacao carregada quando ela ca' esta'.
        $comPapeis = LaunchpadVisibility::spatieAvailable() ? ['visibilityRoles'] : [];

        return $query
            ->with(array_merge($comPapeis, [
                'pages' => fn ($query) => $query
                    ->when($tenantAware, fn ($q) => $q->effectiveForTenant($tenantId))
                    ->with($comPapeis),
                'pages.sections' => fn ($query) => $query
                    ->where(function ($query) use ($userId) {
                        $query->whereNull('user_id')
                            ->when($userId !== null, fn ($query) => $query->orWhere('user_id', $userId));
                    })
                    // Sections of another tenant must never surface, and the
                    // parent's own view must never pick up a tenant's private
                    // sections — both handled by the same null-means-everyone
                    // rule used for panel_id.
                    ->when($tenantAware, fn ($q) => $q->effectiveForTenant($tenantId))
                    // Layer order, lowest first: parent template, then the
                    // tenant's own sections, then the viewer's personal ones.
                    // reorder() first: Page::sections() already orders by sort,
                    // and SQL Server rejects a repeated column in ORDER BY.
                    ->reorder()
                    ->orderByRaw($this->sectionLayerOrdering($tenantAware))
                    ->orderBy('sort')
                    ->with(array_merge($comPapeis, [
                        'cards' => fn ($query) => $query->with($comPapeis),
                        // The overlay rows that apply to this viewer: their
                        // tenant's layer plus their own. Tombstones come along
                        // too — they are subtracted in mapSectionToDto().
                        'userCards' => fn ($query) => $query
                            ->when(
                                $tenantAware,
                                fn ($q) => $q->visibleTo($tenantId, $userId),
                                fn ($q) => $q->when(
                                    $userId !== null,
                                    fn ($q) => $q->where('user_id', $userId),
                                    fn ($q) => $q->whereRaw('1 = 0'),
                                ),
                            )
                            ->with(['card' => fn ($query) => $query->with($comPapeis)]),
                    ])),
            ]))
            ->get()
            ->map(fn (SpaceModel $space): ?LaunchpadSpace => $this->mapSpaceToDto($space))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Orders sections by overlay layer, lowest first, so the parent's template
     * always renders above the tenant's own sections, which render above the
     * viewer's personal ones. Collapses to the pre-Phase H two-layer ordering
     * on an install whose schema predates the tenant columns.
     */
    protected function sectionLayerOrdering(bool $tenantAware): string
    {
        if (! $tenantAware) {
            return 'case when user_id is null then 0 else 1 end';
        }

        return 'case when tenant_id is null and user_id is null then 0 '
            .'when user_id is null then 1 else 2 end';
    }

    /**
     * Gated in cascade: a restricted Space is omitted outright; one that
     * originally had pages but ends up with none visible (every page either
     * restricted or itself emptied out by the same cascade) disappears too
     * — an empty Space is never shown. A Space with no pages at all (never
     * had any to begin with) still renders, unchanged from today.
     */
    protected function mapSpaceToDto(SpaceModel $space): ?LaunchpadSpace
    {
        if (! LaunchpadVisibility::canView($space)) {
            return null;
        }

        $pages = $space->pages
            ->map(fn (PageModel $page): ?LaunchpadPage => $this->mapPageToDto($page))
            ->filter()
            ->values()
            ->all();

        if ($space->pages->isNotEmpty() && blank($pages)) {
            return null;
        }

        return LaunchpadSpace::make($space->label, id: (string) $space->id)
            ->icon($space->icon)
            ->pages($pages);
    }

    /**
     * Same cascade rule as mapSpaceToDto(), one level down: a restricted
     * Page is omitted; a Page that had sections but none survive the
     * cascade disappears too; a Page with no sections at all still renders.
     */
    protected function mapPageToDto(PageModel $page): ?LaunchpadPage
    {
        if (! LaunchpadVisibility::canView($page)) {
            return null;
        }

        $sections = $page->sections
            ->map(fn (SectionModel $section): ?TileGroup => $this->mapSectionToDto($section))
            ->filter()
            ->values()
            ->all();

        if ($page->sections->isNotEmpty() && blank($sections)) {
            return null;
        }

        return LaunchpadPage::make($page->label, id: (string) $page->id)
            ->icon($page->icon)
            ->sections($sections);
    }

    /**
     * Same cascade rule one level further down, PLUS an authentic-Fiori rule
     * of its own: a restricted Section is omitted; a Section whose cards end
     * up with zero VISIBLE tiles is omitted too — whether that's because it
     * never referenced any card, every referenced card was gated out by
     * role, or a widget card's key no longer resolves. An empty section is
     * only ever meaningful in the Builder (where it's still a drop target);
     * on the rendered launchpad it simply does not exist.
     */
    protected function mapSectionToDto(SectionModel $section): ?TileGroup
    {
        if (! LaunchpadVisibility::canView($section)) {
            return null;
        }

        // A section renders, for the viewing user, the admin's PINNED cards
        // (fixed, shown to everyone, in the admin's order) followed by the
        // user's OWN added cards (from launchpad_user_cards, in their order).
        //
        // Phase H inserts one subtraction between the two: cards the viewer's
        // tenant (or the viewer) tombstoned are dropped from the parent's pinned
        // set. This is what makes inheritance an OVERLAY rather than a copy —
        // the parent keeps owning every slot nobody has overridden, so a card
        // the parent adds later still flows through, while a slot a tenant has
        // already replaced stays replaced.
        $hidden = $section->userCards
            ->filter(fn ($userCard): bool => (bool) ($userCard->is_hidden ?? false))
            ->map(fn ($userCard) => (int) $userCard->card_id)
            ->all();

        $pinned = $section->cards
            ->filter(fn (CardModel $card): bool => (bool) ($card->pivot->is_pinned ?? true))
            ->reject(fn (CardModel $card): bool => in_array((int) $card->getKey(), $hidden, true));

        $userCards = $section->userCards
            ->reject(fn ($userCard): bool => (bool) ($userCard->is_hidden ?? false))
            ->sortBy('sort')
            ->map(fn ($userCard): ?CardModel => $userCard->card)
            ->filter();

        $tiles = $pinned->concat($userCards)
            ->map(fn (CardModel $card): ?Tile => $this->mapCardToDto($card))
            ->filter()
            ->values()
            ->all();

        if (blank($tiles)) {
            return null;
        }

        return TileGroup::make($section->title)->tiles($tiles);
    }

    /**
     * Cards of type "widget" are mapped separately (see mapWidgetCardToDto())
     * and may resolve to null (omitted) when their widget_key is not/no
     * longer registered — hence the nullable return type here.
     *
     * KPI resolution (Phase G): a card's kpi_source is resolved at most once
     * here, then feeds value/unit/trend/badge. Both registration mechanisms
     * now share the SAME precedence — the LIVE SOURCE WINS, the card's static
     * value is the fallback — so an admin's fixed value only shows through
     * when there's no source (or the source returns null for that field,
     * which lets a source author selectively defer a field to the static
     * value). The two paths differ only in their degradation shape, which is
     * intrinsic to how each carries its value:
     *   - Legacy kpiSources() closure: handed to Tile as a Closure, so a
     *     throwing closure defers and degrades to "—" at render time
     *     (Tile::resolveKpi()); see tests/Feature/KpiSourceTest.php.
     *   - New kpis()/discoverKpis() class-based source: resolved eagerly here
     *     into a KpiResult, so authorize()=false or a throwing resolve()
     *     yields a null result → the card's static value (if any) shows,
     *     otherwise the value is simply absent — see Support\KpiResolver.
     */
    protected function mapCardToDto(CardModel $card): ?Tile
    {
        if (! LaunchpadVisibility::canView($card)) {
            return null;
        }

        if (! $this->cardTargetAccessible($card)) {
            return null;
        }

        if ($card->type === 'widget') {
            return $this->mapWidgetCardToDto($card)?->key($card->library_key);
        }

        $tile = Tile::make($card->title)->key($card->library_key);

        if (filled($card->subtitle)) {
            $tile->subtitle($card->subtitle);
        }

        if (filled($card->icon)) {
            $tile->icon($card->icon);
        }

        $legacyKpiSource = filled($card->kpi_source) ? $this->getKpiSource($card->kpi_source) : null;

        $kpiResult = ($legacyKpiSource === null && filled($card->kpi_source))
            ? $this->resolveKpiResult($card->kpi_source)
            : null;

        // The live source wins; the card's static value is the fallback. A
        // field the source leaves null (e.g. getUnit() === null) falls
        // through to the card's static value, giving the source author
        // per-field control.
        if ($card->type === 'kpi') {
            if ($legacyKpiSource !== null) {
                $tile->kpi($legacyKpiSource);
            } elseif ($kpiResult !== null && filled($kpiResult->getValue())) {
                $tile->kpi((string) $kpiResult->getValue());
            } elseif (filled($card->kpi_value)) {
                $tile->kpi($card->kpi_value);
            }

            if ($kpiResult !== null && filled($kpiResult->getUnit())) {
                $tile->unit($kpiResult->getUnit());
            } elseif (filled($card->unit)) {
                $tile->unit($card->unit);
            }
        } elseif (filled($card->note)) {
            $tile->note($card->note);
        }

        // Trend and badge apply to ANY card type — a "shortcut" tile can show
        // a live badge/trend ("3 pendentes") without ever becoming a
        // KPI-variant tile. Same source-wins-with-static-fallback rule.
        $sourceTrend = $kpiResult?->getTrend();

        if (filled($sourceTrend)) {
            $tile->trend($sourceTrend, $kpiResult->getTrendColor());
        } elseif (filled($card->trend)) {
            $tile->trend($card->trend, $card->trend_color ?? 'gray');
        }

        // The sparkline only comes from a live source: it is a series, not a
        // value an editor types into the card form.
        if (filled($kpiResult?->getSparkline())) {
            $tile->sparkline($kpiResult->getSparkline(), $kpiResult->getSparklineType(), $kpiResult->getSparklineColor());
        }

        // The progress bar too: done out of a total, both counted by the source.
        if (($progress = $kpiResult?->getProgress()) !== null) {
            $tile->progress($progress['value'], $progress['total'], $progress['color']);
        }

        $sourceBadge = $kpiResult?->getBadge();

        if (filled($sourceBadge)) {
            $tile->badge($sourceBadge, $kpiResult->getBadgeBg(), $kpiResult->getBadgeColor());
        } elseif (filled($card->badge)) {
            $tile->badge(
                $card->badge,
                $card->badge_bg ?? '#f3f4f6',
                $card->badge_color ?? '#374151',
            );
        }

        match ($card->target_type) {
            'url' => filled($card->target_value) ? $tile->url($card->target_value) : null,
            'resource' => filled($card->target_value) ? $tile->resource($card->target_value) : null,
            'page' => filled($card->target_value) ? $tile->page($card->target_value) : null,
            default => null,
        };

        return $tile;
    }

    /**
     * Authorization gate for a card's TARGET (the Filament Resource/Page it
     * links to). Without this, a card pointing at something the user cannot
     * access was still rendered, and clicking it hit a 403 — the user should
     * never have seen the tile at all. We defer to the target's own static
     * canAccess() (the same gate Filament + Shield use for navigation), so this
     * respects Shield permissions, policies AND host traits like HasPlanAccess.
     *
     * Three target shapes are handled: an explicit 'resource'/'page' class, or
     * a 'url' — which is resolved to its route's controller/page class so URL
     * shortcuts (the common case) are gated too. SOFT throughout: whenever the
     * target cannot be resolved to a class exposing canAccess(), we do NOT
     * hide, preserving prior behaviour (external URLs, custom routes, etc.).
     */
    /**
     * Whether the current user can open the card's destination: the same check that hides a tile on the
     * launchpad, for the places that list cards outside it (the global search).
     */
    public function canOpenCard(CardModel $card): bool
    {
        return $this->cardTargetAccessible($card);
    }

    protected function cardTargetAccessible(CardModel $card): bool
    {
        return match ($card->target_type) {
            'resource', 'page' => $this->classAccessible($card->target_value),
            'url' => $this->urlTargetAccessible($card->target_value),
            default => true,
        };
    }

    /**
     * True when the class does not exist / exposes no canAccess() (not
     * determinable → not hidden) or its canAccess() grants access.
     */
    protected function classAccessible(mixed $class): bool
    {
        if (! is_string($class) || blank($class) || ! class_exists($class)) {
            return true;
        }

        // A Filament resource PAGE (ListRecords, etc.) inherits a permissive
        // canAccess() that returns true regardless of the resource's real
        // authorization — the gate lives on the RESOURCE (plan/module + policy).
        // So a URL card resolving to a resource page must also clear the
        // resource's own gate, otherwise the tile shows and clicking it 403s.
        // Plain 'resource'/'page' targets are unaffected (they carry no
        // getResource()).
        if (method_exists($class, 'getResource')) {
            try {
                $resource = $class::getResource();
            } catch (Throwable) {
                $resource = null;
            }

            if (is_string($resource) && class_exists($resource) && ! $this->staticCanAccess($resource)) {
                return false;
            }
        }

        return $this->staticCanAccess($class);
    }

    /**
     * Calls a class's static canAccess() defensively: a class without the
     * method — or whose canAccess() throws — is treated as accessible (SOFT:
     * never hide a tile on an indeterminate gate).
     */
    protected function staticCanAccess(string $class): bool
    {
        if (! method_exists($class, 'canAccess')) {
            return true;
        }

        try {
            return (bool) $class::canAccess();
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Resolves an internal URL to the Filament route it hits and authorizes
     * that route's page/controller class via canAccess(). External URLs (a
     * different host), unmatched paths, or routes without a canAccess() are
     * left visible. Memoized per request — the same URL is resolved once.
     */
    protected function urlTargetAccessible(mixed $url): bool
    {
        if (! is_string($url) || blank($url)) {
            return true;
        }

        $path = parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);

        if (blank($path) || (filled($host) && $host !== request()->getHost())) {
            return true;
        }

        if (array_key_exists($path, $this->targetAccessCache)) {
            return $this->targetAccessCache[$path];
        }

        $accessible = true;

        try {
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
            $action = $route->getActionName();
            $class = str_contains($action, '@') ? explode('@', $action, 2)[0] : $action;
            $accessible = $this->classAccessible($class);
        } catch (Throwable) {
            $accessible = true;
        }

        return $this->targetAccessCache[$path] = $accessible;
    }

    /**
     * Maps a widget-type Card to a widget Tile, resolving its widget_key
     * against the developer-registered widgets(). Returns null (meaning: the
     * caller omits this tile entirely) when the key is blank or no longer
     * resolves to a registered widget — this can legitimately happen if a
     * widget was removed from the developer's registration after cards
     * referencing it were already saved. Never renders a class straight from
     * the database.
     */
    protected function mapWidgetCardToDto(CardModel $card): ?Tile
    {
        if (blank($card->widget_key)) {
            return null;
        }

        $widget = $this->getWidget($card->widget_key);

        if ($widget === null || blank($widget['class'] ?? null) || ! class_exists($widget['class'])) {
            return null;
        }

        return Tile::make($card->title ?: ($widget['label'] ?? $widget['class']))
            ->asWidget($widget['class'], $card->widget_column_span ?: ($widget['columnSpan'] ?? 'full'));
    }

    /**
     * @deprecated Use getSpaces() instead. Kept for backwards-compat.
     *
     * @return array<LaunchpadSpace>
     */
    public function getTabs(): array
    {
        return $this->getSpaces();
    }

    public function getNotificationCount(): int
    {
        return $this->notificationCount;
    }

    /**
     * Registers named KPI sources (legacy path, kept for backwards-compat —
     * see RF-03's "via legada" in the Phase G spec). Callable multiple
     * times — later calls are merged with (not replace) previously
     * registered sources. Each closure is ALSO wrapped into an anonymous
     * KpiSource (label = the given name, no caching, always authorized) and
     * folded into the unified registry, so it shows up in
     * getKpiSourceOptions() alongside class-based sources.
     *
     * @param  array<string, callable>  $sources
     */
    public function kpiSources(array $sources): static
    {
        $this->kpiSources = array_merge($this->kpiSources, $sources);

        foreach ($sources as $name => $callback) {
            $this->kpiSourceRegistry[$name] = $this->wrapLegacyKpiSource($name, $callback);
        }

        return $this;
    }

    /**
     * @return array<string, callable>
     */
    public function getKpiSources(): array
    {
        return $this->kpiSources;
    }

    public function getKpiSource(string $name): ?Closure
    {
        if (! array_key_exists($name, $this->kpiSources)) {
            return null;
        }

        return Closure::fromCallable($this->kpiSources[$name]);
    }

    /**
     * Registers class-based KPI sources by class-string (Phase G, RF-03 "via
     * explícita"). Purely lazy: only key() (a static method) is called here
     * — the class itself is never instantiated until a rendered card
     * actually references its key (see getRegisteredKpiSource()).
     *
     * @param  array<int, class-string<KpiSource>>  $classStrings
     */
    public function kpis(array $classStrings): static
    {
        $this->autoDiscoverKpis = false;

        foreach ($classStrings as $class) {
            $this->registerKpiClass($class);
        }

        return $this;
    }

    /**
     * Scans a directory (recursively) for concrete KpiSource classes and
     * registers each one, à la Filament's own discoverWidgets(). $for is the
     * base namespace matching $in (e.g. discoverKpis(in: app_path('Filament/Kpis'),
     * for: 'App\Filament\Kpis')). Safe to call more
     * than once (idempotent) and silently no-ops when $in doesn't exist yet.
     * Calling this (like kpis()) turns register()'s automatic discovery off
     * — see $autoDiscoverKpis.
     */
    public function discoverKpis(string $in, string $for): static
    {
        $this->autoDiscoverKpis = false;

        $this->scanForKpiClasses($in, $for);

        return $this;
    }

    /**
     * The actual directory scan behind discoverKpis(), factored out so
     * register()'s automatic discovery can reuse it WITHOUT flipping
     * $autoDiscoverKpis off (that flag only reacts to an explicit,
     * developer-initiated kpis()/discoverKpis() call).
     */
    protected function scanForKpiClasses(string $in, string $for): void
    {
        foreach ($this->discoverGeneratorClasses($in, $for) as $class) {
            $this->registerKpiClass($class);
        }
    }

    /**
     * The actual directory scan behind discoverCards(), mirroring
     * scanForKpiClasses() above for CardPreset classes (Phase H). Factored
     * out so register()'s automatic discovery can reuse it WITHOUT flipping
     * $autoDiscoverCards off.
     */
    protected function scanForCardClasses(string $in, string $for): void
    {
        foreach ($this->discoverGeneratorClasses($in, $for) as $class) {
            $this->registerCardClass($class);
        }
    }

    /**
     * Walks $in (recursively, à la Filament's own discoverWidgets()) and
     * returns every PHP file's fully-qualified class-string under $for,
     * WITHOUT instantiating or even class_exists()-checking anything —
     * that's left to the caller (registerKpiClass()/registerCardClass()),
     * since the same directory commonly holds both KpiSource and CardPreset
     * classes side by side and each scan only cares about its own interface.
     * Silently returns an empty array when $in doesn't exist yet.
     *
     * @return array<int, class-string>
     */
    protected function discoverGeneratorClasses(string $in, string $for): array
    {
        if (! is_dir($in)) {
            return [];
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($in, FilesystemIterator::SKIP_DOTS),
        );

        $classes = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relativeClass = Str::of($file->getPathname())
                ->after(rtrim($in, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
                ->beforeLast('.php')
                ->replace(DIRECTORY_SEPARATOR, '\\')
                ->toString();

            $classes[] = rtrim($for, '\\').'\\'.$relativeClass;
        }

        return $classes;
    }

    /**
     * Registers a single class-string in the unified registry, after
     * validating (via reflection, without instantiating) that it's a
     * concrete class implementing KpiSource. Silently ignores anything that
     * doesn't qualify (missing class, interface, abstract class, or a class
     * not implementing KpiSource) — a generator stub left half-written, or a
     * stray non-KPI class in a discovered folder, never breaks discovery.
     *
     * A class-based registration always wins over a same-keyed legacy
     * closure, regardless of call order — the legacy entry is dropped so
     * getKpiSource()/getKpiSources() stay in sync with "last registered
     * wins" (see the $kpiSources docblock).
     */
    protected function registerKpiClass(string $class): void
    {
        if (! class_exists($class)) {
            return;
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract() || $reflection->isInterface()) {
            return;
        }

        if (! $reflection->implementsInterface(KpiSource::class)) {
            return;
        }

        /** @var class-string<KpiSource> $class */
        $key = $class::key();

        $this->kpiSourceRegistry[$key] = $class;

        unset($this->kpiSources[$key]);
    }

    /**
     * Registers a single class-string in the card preset registry, after
     * validating (via reflection, without instantiating) that it's a
     * concrete class implementing CardPreset. Silently ignores anything
     * that doesn't qualify (missing class, interface, abstract class, or a
     * class not implementing CardPreset) — mirrors registerKpiClass(), and
     * in particular lets the SAME directory scan feed both registries: a
     * KpiSource file is simply ignored here, and vice-versa in
     * registerKpiClass().
     */
    protected function registerCardClass(string $class): void
    {
        if (! class_exists($class)) {
            return;
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract() || $reflection->isInterface()) {
            return;
        }

        if (! $reflection->implementsInterface(CardPreset::class)) {
            return;
        }

        /** @var class-string<CardPreset> $class */
        $key = $class::key();

        $this->cardPresetRegistry[$key] = $class;
    }

    /**
     * Wraps a legacy kpiSources() closure into an anonymous KpiSource, so it
     * can be folded into the unified registry (and thus appear in
     * getKpiSourceOptions()) without changing its resolution behaviour
     * elsewhere (mapCardToDto() still special-cases legacy keys via
     * getKpiSource()).
     */
    protected function wrapLegacyKpiSource(string $name, callable $callback): KpiSource
    {
        return new class($name, $callback) implements KpiSource
        {
            /**
             * @param  callable  $callback
             */
            public function __construct(
                protected string $name,
                protected $callback,
            ) {}

            public static function key(): string
            {
                // Never consulted: the unified registry is already keyed by
                // $name at registration time (see kpiSources()).
                return 'legacy';
            }

            public function label(): string
            {
                return $this->name;
            }

            public function resolve(): KpiResult
            {
                return KpiResult::make(($this->callback)());
            }

            public function cacheFor(): ?int
            {
                return null;
            }

            public function authorize(?Authenticatable $user): bool
            {
                return true;
            }

            public function panels(): array
            {
                // Legacy closures never carry panel restrictions — always
                // visible on every panel, exactly like before panels()
                // existed.
                return [];
            }
        };
    }

    /**
     * Resolves a key against the unified registry into a live KpiSource
     * instance — a class-string entry is instantiated (via the container,
     * for constructor DI) lazily, right here; an already-wrapped legacy
     * instance is returned as-is. Returns null when the key isn't
     * registered at all, OR when it's registered but restricted (via
     * panels()) to a set of panels that doesn't include the current one —
     * from the caller's perspective that's indistinguishable from "not
     * registered".
     */
    public function getRegisteredKpiSource(string $key): ?KpiSource
    {
        $this->absorbProvidedKpis();

        $entry = $this->kpiSourceRegistry[$key] ?? null;

        $source = match (true) {
            $entry instanceof KpiSource => $entry,
            is_string($entry) => $this->instantiateKpiSourceClass($entry),
            default => null,
        };

        if ($source === null || ! $this->isKpiSourceAvailableOnCurrentPanel($source)) {
            return null;
        }

        return $source;
    }

    /**
     * An empty panels() (the default) means "every panel". A non-empty
     * panels() only matches when the current panel's id
     * (Support\LaunchpadPanel::id()) is in that list — including when the
     * current panel can't be determined at all (e.g. outside an HTTP
     * request), which conservatively hides the source rather than showing
     * it everywhere.
     */
    protected function isKpiSourceAvailableOnCurrentPanel(KpiSource $source): bool
    {
        $panels = $source->panels();

        if (blank($panels)) {
            return true;
        }

        $currentPanel = LaunchpadPanel::id();

        return $currentPanel !== null && in_array($currentPanel, $panels, true);
    }

    protected function instantiateKpiSourceClass(string $class): ?KpiSource
    {
        if (! class_exists($class)) {
            return null;
        }

        try {
            /** @var KpiSource $instance */
            $instance = app($class);

            return $instance;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * key() => label() for every registered source (legacy closures included),
     * for the admin's kpi_source Select (HasCardForm). Instantiating a
     * class-based source here to read its label is acceptable — this is
     * admin/build-time context, never the hot render path.
     *
     * @return array<string, string>
     */
    public function getKpiSourceOptions(): array
    {
        $this->absorbProvidedKpis();

        $options = [];

        foreach (array_keys($this->kpiSourceRegistry) as $key) {
            $source = $this->getRegisteredKpiSource($key);

            if ($source === null) {
                continue;
            }

            try {
                $options[$key] = $source->label();
            } catch (Throwable) {
                $options[$key] = $key;
            }
        }

        return $options;
    }

    /**
     * Resolves a card's kpi_source key through the NEW class-based engine
     * (lazy + memoized + cached + authorized + degrading — see
     * Support\KpiResolver). Never called for a key that resolves to a legacy
     * closure (see mapCardToDto()) — legacy keys keep flowing through
     * getKpiSource() exactly as before.
     */
    protected function resolveKpiResult(string $key): ?KpiResult
    {
        return $this->kpiResolver()->resolve($key, fn (): ?KpiSource => $this->getRegisteredKpiSource($key));
    }

    /**
     * Folds the KPI sources other packages provided into the registry. The
     * app's own registration wins on a key collision.
     */
    protected function absorbProvidedKpis(): void
    {
        foreach (static::$provided['kpis'] as $class) {
            if (class_exists($class) && is_subclass_of($class, KpiSource::class) && ! array_key_exists($class::key(), $this->kpiSourceRegistry)) {
                $this->registerKpiClass($class);
            }
        }
    }

    /**
     * Card presets other packages provided, as preset arrays.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function providedCardPresets(): array
    {
        $presets = [];

        foreach (static::$provided['cards'] as $entry) {
            try {
                $items = match (true) {
                    $entry instanceof Closure => (array) $entry(),
                    is_string($entry) => [$this->instantiateCardPresetClass($entry)?->toArray()],
                    default => [$entry],
                };
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            foreach ($items as $item) {
                if (is_array($item) && filled($item['key'] ?? null)) {
                    $presets[] = $item;
                }
            }
        }

        return $presets;
    }

    protected function kpiResolver(): KpiResolver
    {
        return $this->kpiResolver ??= new KpiResolver;
    }

    /**
     * Registers card presets for the drag&drop Builder's library (legacy
     * array-based path). Callable multiple times — later calls are merged
     * with (not replace) previously registered presets.
     *
     * @param  array<int, array<string, mixed>>  $presets
     */
    public function cardLibrary(array $presets): static
    {
        $this->cardLibrary = [...$this->cardLibrary, ...$presets];

        return $this;
    }

    /**
     * Registers class-based card presets by class-string (Phase H, the
     * card-preset counterpart to kpis()). Purely lazy: only key() (a static
     * method) is called here — the class itself is never instantiated until
     * getCardLibrary() actually needs its toArray().
     *
     * @param  array<int, class-string<CardPreset>>  $classStrings
     */
    public function cards(array $classStrings): static
    {
        $this->autoDiscoverCards = false;

        foreach ($classStrings as $class) {
            $this->registerCardClass($class);
        }

        return $this;
    }

    /**
     * Scans a directory (recursively) for concrete CardPreset classes and
     * registers each one — the card-preset counterpart to discoverKpis().
     * Safe to call more than once (idempotent) and silently no-ops when $in
     * doesn't exist yet. Calling this (like cards()) turns register()'s
     * automatic discovery off — see $autoDiscoverCards.
     */
    public function discoverCards(string $in, string $for): static
    {
        $this->autoDiscoverCards = false;

        $this->scanForCardClasses($in, $for);

        return $this;
    }

    /**
     * Adds/overrides native Filament widgets available in the drag&drop
     * Builder's "Widgets" library group. Widgets already registered on the
     * panel via Filament's native widgets()/discoverWidgets() are auto-loaded;
     * this method is only needed for a custom label/icon/columnSpan or for a
     * widget not registered on the panel. Callable multiple times — later
     * calls are merged with (not replace) previously registered widgets. Each
     * entry: key,class,label,icon,columnSpan ('full' or an int).
     *
     * @param  array<int, array<string, mixed>>  $widgets
     */
    public function widgets(array $widgets): static
    {
        $this->widgets = [...$this->widgets, ...$widgets];

        return $this;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getWidgets(): array
    {
        return collect($this->getPanelWidgets())
            ->merge($this->widgets)
            ->filter(fn (array $widget): bool => filled($widget['key'] ?? null) && filled($widget['class'] ?? null))
            ->keyBy('key')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getWidget(string $key): ?array
    {
        foreach ($this->getWidgets() as $widget) {
            if (($widget['key'] ?? null) === $key) {
                return $widget;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function getPanelWidgets(): array
    {
        try {
            return collect(Filament::getWidgets())
                ->map(fn (string|WidgetConfiguration $widget): ?array => $this->normalizePanelWidget($widget))
                ->filter()
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function normalizePanelWidget(string|WidgetConfiguration $widget): ?array
    {
        $class = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

        if (blank($class) || ! class_exists($class)) {
            return null;
        }

        $properties = $widget instanceof WidgetConfiguration ? $widget->getProperties() : [];

        return [
            'key' => $properties['key'] ?? Str::of(class_basename($class))->kebab()->toString(),
            'class' => $class,
            'label' => $properties['label'] ?? Str::of(class_basename($class))->headline()->toString(),
            'icon' => $properties['icon'] ?? 'heroicon-o-squares-2x2',
            'columnSpan' => $properties['columnSpan'] ?? '6',
        ];
    }

    /**
     * The drag&drop Builder's full "Biblioteca de Cards": the legacy
     * array-based presets (cardLibrary(), or the built-in KPI/Atalho pair
     * when nothing was registered) FUSED with every class-based CardPreset
     * registered via cards()/discoverCards()/auto-discovery. A class-based
     * preset always wins over a same-keyed legacy array entry, regardless of
     * registration order — mirrors registerKpiClass()'s "class beats legacy"
     * rule for KPIs. A preset class that fails to instantiate is skipped
     * (never breaks the whole library).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCardLibrary(): array
    {
        $legacy = filled($this->cardLibrary) ? $this->cardLibrary : $this->getDefaultCardLibrary();

        // Other packages' presets first, so the app's own win a key collision.
        $legacy = collect($this->providedCardPresets())->concat($legacy)->keyBy('key')->values()->all();

        if (blank($this->cardPresetRegistry)) {
            return $legacy;
        }

        $classBased = collect($this->cardPresetRegistry)
            ->map(fn (string $class): ?array => $this->instantiateCardPresetClass($class)?->toArray())
            ->filter()
            ->values()
            ->all();

        return collect($legacy)
            ->concat($classBased)
            ->keyBy('key')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function getDefaultCardLibrary(): array
    {
        return [
            [
                'key' => 'kpi',
                'title' => 'KPI',
                'icon' => 'heroicon-o-chart-bar',
                'type' => 'kpi',
                'subtitle' => null,
                'kpi_value' => null,
                'unit' => null,
                'trend' => null,
                'badge' => null,
                'target_type' => 'none',
                'target_value' => null,
            ],
            [
                'key' => 'atalho',
                'title' => __('launchpad::launchpad.card_types.atalho'),
                'icon' => 'heroicon-o-squares-2x2',
                'type' => 'shortcut',
                'subtitle' => null,
                'kpi_value' => null,
                'unit' => null,
                'trend' => null,
                'badge' => null,
                'target_type' => 'none',
                'target_value' => null,
            ],
        ];
    }

    /**
     * Instantiates a registered CardPreset class-string (via the container,
     * for constructor DI), swallowing any failure — a preset that throws
     * while constructing is simply omitted from the library rather than
     * breaking the Builder page. Mirrors instantiateKpiSourceClass().
     */
    protected function instantiateCardPresetClass(string $class): ?CardPreset
    {
        if (! class_exists($class)) {
            return null;
        }

        try {
            /** @var CardPreset $instance */
            $instance = app($class);

            return $instance;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
