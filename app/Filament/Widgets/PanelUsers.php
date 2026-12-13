<?php

namespace App\Filament\Widgets;

use App\Models\Client;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class PanelUsers extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $dollarRate = DB::table('exchange_rate_settings')
            ->where('id', 1)
            ->value('rate_toman');

        return [
            Stat::make('تعداد کاربران', Client::count())
                ->description('کل کاربران ثبت‌نام‌شده')
                ->descriptionIcon('heroicon-m-users')
                ->color('primary'),

            Stat::make(
                'نرخ دلار سیستم',
                $dollarRate !== null
                    ? number_format((float) $dollarRate, 0) . ' تومان'
                    : 'ثبت نشده'
            )
                ->description('آخرین نرخ ذخیره‌شده در دیتابیس')
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color('primary'),
        ];
    }
}
