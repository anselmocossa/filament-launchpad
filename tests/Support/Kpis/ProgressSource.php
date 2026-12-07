<?php

namespace Filament\Launchpad\Tests\Support\Kpis;

use Filament\Launchpad\Launchpad\BaseKpiSource;
use Filament\Launchpad\Launchpad\KpiResult;

/**
 * A source that draws a progress bar (done out of total) under its value.
 */
class ProgressSource extends BaseKpiSource
{
    public function resolve(): KpiResult
    {
        return KpiResult::make(312)
            ->trend('52 sem conta', 'warning')
            ->progress(260, 312, 'warning');
    }
}
