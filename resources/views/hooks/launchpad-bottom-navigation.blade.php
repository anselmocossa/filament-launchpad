{{-- LaunchpadPlugin::bottomNavigation(): below 768 px the spaces sit in a tab bar
     at the bottom of the screen. The sub-navigation bar, the topbar navigation and
     the compact ☰ hide there, so the spaces show once; with the compact menu on, the
     logo was already gone, so the topbar keeps the search, the full row, and the user
     menu. A long space name takes two lines; the page and the sheets follow the bar's
     real height (--lp-bottom-height, measured by the bar). bottomNavigation(floating:)
     lifts the bar and its sheets off the edges (--lp-bottom-inset, --lp-bottom-radius,
     --lp-bottom-shadow). Colours come from --lp-bottom-* (a theme sets them),
     Filament's grays else. --}}
<style>
    .fi-launchpad-bottom-nav,
    .fi-launchpad-bottom-nav [x-cloak] {
        display: none !important;
    }

    @media (width < 48rem) {
        .fi-launchpad-bottom-nav {
            display: block !important;
        }

        .fi-body {
            padding-bottom: var(--lp-bottom-height, calc(3.625rem + env(safe-area-inset-bottom)));
        }

        .fi-launchpad-bar-ctn,
        .fi-launchpad-compact-menu,
        .fi-launchpad-topbar-navigation {
            display: none !important;
        }

        @if ($compactMenu ?? false)
            .fi-topbar > .fi-topbar-start:has(> .fi-launchpad-compact-menu),
            .fi-topbar > .fi-topbar-start:has(> .fi-launchpad-topbar-navigation) {
                display: none !important;
            }

            .fi-topbar > .fi-topbar-end {
                flex: 1 1 auto;
                min-width: 0;
            }

            .fi-topbar > .fi-topbar-end > .fi-global-search-ctn {
                flex: 1 1 auto;
                min-width: 0;
            }

            .fi-topbar .fi-topbar-end .fi-global-search,
            .fi-topbar .fi-topbar-end .fi-global-search-field {
                width: 100%;
            }
        @endif

        .fi-launchpad-bottom-nav-items {
            position: fixed;
            inset-inline: 0;
            bottom: 0;
            z-index: 30;
            display: flex;
            margin: 0;
            padding: 0.25rem 0.125rem calc(0.25rem + env(safe-area-inset-bottom));
            list-style: none;
            background-color: var(--lp-bottom-bg, #fff);
            box-shadow: 0 -1px 0 0 var(--lp-bottom-border, var(--gray-200));
        }

        .fi-launchpad-bottom-nav-items > li {
            flex: 1 1 0%;
            min-width: 0;
            padding-inline: 0.25rem;
        }

        .fi-launchpad-bottom-nav-tab {
            display: flex;
            width: 100%;
            flex-direction: column;
            align-items: center;
            gap: 0.125rem;
            padding: 0.3125rem 0.25rem 0.375rem;
            border: 0;
            border-radius: var(--lp-bottom-pill-radius, 9999px);
            background: none;
            font-size: 0.6875rem;
            line-height: 1rem;
            color: var(--lp-bottom-text, var(--gray-500));
            cursor: pointer;
        }

        .fi-launchpad-bottom-nav-tab:focus-visible {
            outline: 2px solid var(--lp-bottom-active, var(--gray-950));
            outline-offset: -2px;
        }

        .fi-launchpad-bottom-nav-tile:focus-visible,
        .fi-launchpad-bottom-nav-row:focus-visible,
        .fi-launchpad-bottom-nav-back > button:focus-visible {
            outline: 2px solid var(--lp-bottom-active, var(--gray-950));
            outline-offset: -2px;
            border-radius: 0.5rem;
        }

        .fi-launchpad-bottom-nav-tab-icon {
            display: flex;
            height: 1.5rem;
            align-items: center;
            justify-content: center;
        }

        .fi-launchpad-bottom-nav-tab-icon > .fi-icon,
        .fi-launchpad-bottom-nav-tab-icon > svg {
            width: 1.25rem;
            height: 1.25rem;
        }

        .fi-launchpad-bottom-nav-tab-label {
            display: -webkit-box;
            max-width: 100%;
            overflow: hidden;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            line-height: 0.875rem;
            text-align: center;
            overflow-wrap: anywhere;
        }

        /* The active tab sits in a pill, icon and name together. */
        .fi-launchpad-bottom-nav-tab.fi-active {
            font-weight: 600;
            color: var(--lp-bottom-active, var(--gray-950));
            background-color: var(--lp-bottom-pill, var(--gray-100));
        }

        .fi-launchpad-bottom-nav-backdrop {
            position: fixed;
            inset: 0;
            z-index: 30;
            background-color: rgb(0 0 0 / 0.35);
        }

        .fi-launchpad-bottom-nav-sheet {
            position: fixed;
            inset-inline: 0;
            bottom: var(--lp-bottom-height, calc(3.625rem + env(safe-area-inset-bottom)));
            z-index: 30;
            max-height: 60vh;
            overflow-y: auto;
            padding: 0.375rem 0.75rem 0.75rem;
            border-radius: 1rem 1rem 0 0;
            background-color: var(--lp-bottom-bg, #fff);
        }

        .fi-launchpad-bottom-nav-grip {
            width: 2rem;
            height: 0.25rem;
            margin: 0 auto 0.5rem;
            border-radius: 9999px;
            background-color: var(--lp-bottom-border, var(--gray-200));
        }

        .fi-launchpad-bottom-nav-heading {
            margin: 0.5rem 0.5rem 0.25rem;
            font-size: 0.75rem;
            color: var(--lp-bottom-text, var(--gray-500));
        }

        .fi-launchpad-bottom-nav-row {
            display: flex;
            width: 100%;
            min-height: 2.75rem;
            align-items: center;
            gap: 0.75rem;
            padding: 0 0.75rem;
            border: 0;
            border-radius: 0.5rem;
            background: none;
            font-size: 0.875rem;
            text-align: start;
            color: var(--lp-bottom-active, var(--gray-950));
            cursor: pointer;
        }

        .fi-launchpad-bottom-nav-row > .fi-icon,
        .fi-launchpad-bottom-nav-row > svg {
            width: 1.25rem;
            height: 1.25rem;
            flex: none;
            color: var(--lp-bottom-text, var(--gray-500));
        }

        .fi-launchpad-bottom-nav-row.fi-active {
            font-weight: 600;
            background-color: var(--lp-bottom-pill, var(--gray-100));
        }

        .fi-launchpad-bottom-nav-row > .fi-launchpad-bottom-nav-check {
            margin-inline-start: auto;
            color: var(--lp-bottom-active, var(--gray-950));
        }

        .fi-launchpad-bottom-nav-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.75rem 0.25rem;
            padding: 0.25rem 0 0.5rem;
        }

        .fi-launchpad-bottom-nav-tile {
            display: flex;
            min-width: 0;
            flex-direction: column;
            align-items: center;
            gap: 0.375rem;
            padding: 0 0.125rem;
            border: 0;
            background: none;
            font-size: 0.6875rem;
            line-height: 0.875rem;
            color: var(--lp-bottom-active, var(--gray-950));
            cursor: pointer;
        }

        .fi-launchpad-bottom-nav-tile-icon {
            display: flex;
            width: 3rem;
            height: 3rem;
            flex: none;
            align-items: center;
            justify-content: center;
            border-radius: 0.875rem;
            background-color: var(--lp-bottom-pill, var(--gray-100));
        }

        .fi-launchpad-bottom-nav-tile-icon > .fi-icon,
        .fi-launchpad-bottom-nav-tile-icon > svg {
            width: 1.5rem;
            height: 1.5rem;
        }

        .fi-launchpad-bottom-nav-tile-label {
            display: -webkit-box;
            max-width: 100%;
            overflow: hidden;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            text-align: center;
            overflow-wrap: anywhere;
        }

        .fi-launchpad-bottom-nav-tile.fi-active {
            font-weight: 600;
        }

        .fi-launchpad-bottom-nav-tile.fi-active > .fi-launchpad-bottom-nav-tile-icon {
            box-shadow: inset 0 0 0 1.5px var(--lp-bottom-active, var(--gray-950));
        }

        .fi-launchpad-bottom-nav-list {
            padding-bottom: 0.25rem;
        }

        .fi-launchpad-bottom-nav-count {
            display: flex;
            align-items: center;
            gap: 0.125rem;
            margin-inline-start: auto;
            font-size: 0.75rem;
            font-weight: 400;
            color: var(--lp-bottom-text, var(--gray-500));
        }

        .fi-launchpad-bottom-nav-count > .fi-icon,
        .fi-launchpad-bottom-nav-count > svg {
            width: 1rem;
            height: 1rem;
        }

        .fi-launchpad-bottom-nav-back {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            margin: 0.25rem 0;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--lp-bottom-active, var(--gray-950));
        }

        .fi-launchpad-bottom-nav-back > button {
            display: flex;
            width: 2.25rem;
            height: 2.25rem;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 0.5rem;
            background: none;
            color: inherit;
            cursor: pointer;
        }

        .fi-launchpad-bottom-nav-back > button > .fi-icon,
        .fi-launchpad-bottom-nav-back > button > svg {
            width: 1.25rem;
            height: 1.25rem;
        }

        @if ($floating ?? false)
            .fi-body {
                padding-bottom: calc(var(--lp-bottom-height, 3.25rem) + var(--lp-bottom-inset, 0.5rem) + env(safe-area-inset-bottom));
            }

            .fi-launchpad-bottom-nav-items,
            .fi-launchpad-bottom-nav-sheet {
                inset-inline: var(--lp-bottom-inset, 0.5rem);
                border-radius: var(--lp-bottom-radius, 1rem);
                box-shadow: var(--lp-bottom-shadow, 0 0 0 1px var(--lp-bottom-border, var(--gray-200)), 0 4px 16px rgb(0 0 0 / 0.08));
            }

            .fi-launchpad-bottom-nav-items {
                bottom: calc(var(--lp-bottom-inset, 0.5rem) + env(safe-area-inset-bottom));
                padding-bottom: 0.25rem;
            }

            .fi-launchpad-bottom-nav-sheet {
                bottom: calc(var(--lp-bottom-height, 3.25rem) + 2 * var(--lp-bottom-inset, 0.5rem) + env(safe-area-inset-bottom));
            }
        @endif

        .dark .fi-launchpad-bottom-nav {
            --lp-bottom-bg: var(--lp-bottom-bg-dark, var(--gray-900));
            --lp-bottom-border: var(--lp-bottom-border-dark, rgb(255 255 255 / 0.1));
            --lp-bottom-text: var(--lp-bottom-text-dark, var(--gray-400));
            --lp-bottom-active: var(--lp-bottom-active-dark, #fff);
            --lp-bottom-pill: var(--lp-bottom-pill-dark, rgb(255 255 255 / 0.1));
        }
    }
</style>

@livewire(\Filament\Launchpad\Livewire\LaunchpadBar::class, ['bottom' => true])
