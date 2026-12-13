<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class LiveDollarRateWidget extends Widget
{
    protected static string $view =
        'filament.widgets.live-dollar-rate-widget';

    protected static ?int $sort = 3;

    protected int | string | array $columnSpan = 'full';
}
