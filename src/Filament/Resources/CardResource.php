<?php

namespace Filament\Launchpad\Filament\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Launchpad\Filament\Resources\CardResource\Pages\ListCards;
use Filament\Launchpad\Filament\Resources\Concerns\GatedByResourceAccess;
use Filament\Launchpad\Filament\Resources\Concerns\HasCardForm;
use Filament\Launchpad\Filament\Resources\Concerns\HasLaunchpadIconOptions;
use Filament\Launchpad\Filament\Resources\Concerns\ScopesToLaunchpadTenant;
use Filament\Launchpad\LaunchpadPlugin;
use Filament\Launchpad\Models\Card;
use Filament\Launchpad\Models\Section;
use Filament\Launchpad\Support\LaunchpadPanel;
use Filament\Launchpad\Support\LaunchpadUrl;
use Filament\Launchpad\Support\LaunchpadVisibility;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Never shown in the sidebar — reached only via a flat index page (from the
 * Spaces list header) or Filament's global search. This is also the ONLY
 * place a Card is permanently deleted: cards are a reusable catalog
 * (belongsToMany with Section), so removing one from a section's canvas or
 * from the CardsRelationManager only ever detaches it — the record itself,
 * and its cascade to `launchpad_section_card`, is only ever destroyed here.
 * Searching a Card's title/subtitle surfaces it in global search results,
 * and clicking it navigates to whatever the Card's own
 * target_type/target_value resolves to (mirroring Tile::getUrl()'s
 * semantics), falling back to the Launchpad page itself when the Card has no
 * target (or an invalid one).
 */
class CardResource extends Resource
{
    use GatedByResourceAccess;
    use HasCardForm;
    use HasLaunchpadIconOptions;
    use ScopesToLaunchpadTenant {
        // Aliased so getEloquentQuery() below can add to the tenant scope
        // instead of replacing it (a class method wins over a trait's).
        getEloquentQuery as tenantScopedEloquentQuery;
    }

    protected static ?string $model = Card::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Cards come first in the global search: they are the places people go to.
     * A host puts them elsewhere with CardResource::globalSearchSort(10).
     */
    protected static ?int $globalSearchSort = -100;

    public static function getModelLabel(): string
    {
        return __('launchpad::launchpad.models.card');
    }

    public static function getPluralModelLabel(): string
    {
        return __('launchpad::launchpad.models.cards');
    }

    /**
     * Personal bookmarks are one user's own (LaunchpadBookmarks): never in the
     * shared Cards list nor in anyone's global search.
     */
    public static function getEloquentQuery(): Builder
    {
        return static::tenantScopedEloquentQuery()->withoutBookmarks();
    }

    /**
     * The name of the cards in a search: "Applications", as the people who use
     * the Launchpad call them, rather than the catalog's "Cards". Filament's own suggestions group by
     * getPluralModelLabel(); a search page or provider that groups the cards
     * itself (the Grafite theme does) uses this.
     */
    public static function getGlobalSearchGroupLabel(): string
    {
        return __('launchpad::launchpad.global_search.group');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'subtitle'];
    }

    /**
     * Only the cards that sit on a page of the current panel. A space with no
     * panel_id belongs to every panel (Space::scopeForPanel()), so does a card in it.
     * Without this the search of one panel listed the cards of another, with links
     * into that other panel.
     */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $panelId = LaunchpadPanel::id();

        if (blank($panelId)) {
            return;
        }

        $query->whereHas('sections.page.space', fn (Builder $space): Builder => $space->forPanel($panelId));
    }

    /**
     * The cards behind getGlobalSearchResults(), as models: the same query, order
     * and limit, and only those the user may open. For a page that shows each card
     * as its tile (LaunchpadPlugin::renderCardTile()) instead of a line of text.
     *
     * @return Collection<int, Card>
     */
    public static function getGlobalSearchCards(string $search): Collection
    {
        $query = static::getGlobalSearchEloquentQuery();

        static::applyGlobalSearchAttributeConstraints($query, $search);
        static::modifyGlobalSearchQuery($query, $search);

        return $query
            ->limit(static::getGlobalSearchResultsLimit())
            ->get()
            ->filter(fn (Card $card): bool => filled(static::getGlobalSearchResultUrl($card)))
            ->values()
            ->toBase();
    }

    /**
     * Where the card sits on the launchpad of the current panel, as "Space › Page",
     * once per page. A page named like its space is named once ("Início", not
     * "Início › Início").
     *
     * @return array<int, string>
     */
    public static function getCardPlaces(Card $card): array
    {
        return static::sectionsInCurrentPanel($card)
            ->map(fn (Section $section): string => implode(' › ', array_unique(array_filter([
                $section->page?->space?->label,
                $section->page?->label,
            ], fn (?string $part): bool => filled($part)))))
            ->filter(fn (string $place): bool => $place !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Section>
     */
    protected static function sectionsInCurrentPanel(Card $card): Collection
    {
        $panelId = LaunchpadPanel::id();

        return $card->sections()->with('page.space')->get()
            ->filter(function (Section $section) use ($panelId): bool {
                $space = $section->page?->space;

                return blank($panelId) || $space === null || blank($space->panel_id) || $space->panel_id === $panelId;
            })
            ->values()
            ->toBase();
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Card $record */
        return $record->title;
    }

    /**
     * Shows where the card lives so identically-named cards are told apart
     * (e.g. several "Receita do Mês" across different pages). A card is a
     * reusable catalog item that can be referenced by several sections at
     * once, so this lists all of them in the current panel (comma-separated)
     * rather than a single section/page/space.
     *
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Card $record */
        $sections = static::sectionsInCurrentPanel($record);

        if ($sections->isEmpty()) {
            return [];
        }

        return array_filter([
            __('launchpad::launchpad.table_columns.secoes') => $sections
                ->map(fn ($section): string => trim(
                    ($section->page?->space?->label ? $section->page->space->label.' › ' : '')
                    .($section->page?->label ? $section->page->label.' › ' : '')
                    .$section->title
                ))
                ->implode(', '),
        ]);
    }

    /**
     * Returns null (meaning: the caller drops this result entirely — see
     * Resource\Concerns\HasGlobalSearch::getGlobalSearchResults(), which
     * filters out any mapped result with a blank url) when the current user
     * cannot see this Card per the role-visibility gate. A restricted card
     * is therefore never exposed via global search to someone without the
     * role, title/details included.
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        /** @var Card $record */
        if (! LaunchpadVisibility::canView($record) || ! static::canOpenTarget($record)) {
            return null;
        }

        try {
            $url = match ($record->target_type) {
                'url' => filled($record->target_value) ? $record->target_value : null,
                'resource' => static::resolveClassUrl($record->target_value, 'index'),
                'page' => static::resolveClassUrl($record->target_value),
                default => null,
            };
        } catch (Throwable) {
            $url = null;
        }

        if (filled($url)) {
            return $url;
        }

        try {
            return LaunchpadUrl::panelHome();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * A card whose destination the user cannot open (a module the company does not have, a page their role
     * cannot reach) is left out of the search, as its tile is left out of the launchpad.
     */
    protected static function canOpenTarget(Card $card): bool
    {
        try {
            $plugin = Filament::getCurrentOrDefaultPanel()?->getPlugin('launchpad');
        } catch (Throwable) {
            return true;
        }

        return ! $plugin instanceof LaunchpadPlugin || $plugin->canOpenCard($card);
    }

    protected static function resolveClassUrl(?string $class, ?string $name = null): ?string
    {
        if (blank($class) || (! class_exists($class)) || (! method_exists($class, 'getUrl'))) {
            return null;
        }

        return $name === null ? $class::getUrl() : $class::getUrl($name);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                IconColumn::make('icon')
                    ->label(__('launchpad::launchpad.labels.icone'))
                    ->icon(fn (?string $state): ?string => $state)
                    ->color('gray')
                    ->grow(false),
                TextColumn::make('title')
                    ->label(__('launchpad::launchpad.labels.titulo'))
                    ->searchable(),
                TextColumn::make('type')
                    ->label(__('launchpad::launchpad.labels.tipo'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'kpi' ? __('launchpad::launchpad.card_types.kpi') : __('launchpad::launchpad.card_types.atalho'))
                    ->color(fn (string $state): string => $state === 'kpi' ? 'success' : 'gray'),
                TextColumn::make('sections')
                    ->label(__('launchpad::launchpad.table_columns.secoes'))
                    ->getStateUsing(fn (Card $record): string => $record->sections->pluck('title')->join(', ') ?: '—'),
            ])
            ->recordActions([
                EditAction::make()
                    ->slideOver()
                    ->schema(fn (): array => static::cardFormComponents())
                    ->visible(fn (Card $record): bool => static::launchpadRecordEditableByCurrentTenant($record)),
                // The ONLY place a Card is permanently destroyed — cascades
                // its `launchpad_section_card` pivot rows via the FK.
                DeleteAction::make()
                    ->visible(fn (Card $record): bool => static::launchpadRecordEditableByCurrentTenant($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCards::route('/'),
        ];
    }
}
