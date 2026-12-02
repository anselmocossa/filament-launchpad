<?php

namespace Filament\Launchpad\Enums;

/**
 * How the "More" sheet of the bottom navigation shows the spaces that do not
 * fit in the tab bar (LaunchpadPlugin::bottomNavigation(more: ...)).
 */
enum BottomNavigationMore: string
{
    /** Tiles, four to a row, each with its icon and name. */
    case Grid = 'grid';

    /** One row per space, with its icon, its name and how many pages it has. */
    case List = 'list';
}
