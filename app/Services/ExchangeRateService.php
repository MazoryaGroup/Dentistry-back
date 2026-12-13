<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExchangeRateService
{
    /**
     * Get current USD exchange rate in Toman.
     */
    public function getCurrentRate(): ?float
    {
        $rate = DB::table('exchange_rate_settings')
            ->where('id', 1)
            ->value('rate_toman');

        return $rate !== null
            ? (float) $rate
            : null;
    }

    /**
     * Calculate a USD service price in Toman.
     */
    public function calculatePrice(
        float $priceUsd,
        ?float $rateToman = null
    ): float {
        $rate = $rateToman ?? $this->getCurrentRate();

        if ($rate === null || $rate <= 0) {
            throw ValidationException::withMessages([
                'rate_toman' =>
                    'ابتدا نرخ دلار را در پنل مدیریت ثبت کنید.',
            ]);
        }

        if (!is_finite($priceUsd) || $priceUsd < 0) {
            throw ValidationException::withMessages([
                'price_usd' =>
                    'قیمت دلاری خدمت نامعتبر است.',
            ]);
        }

        return round($priceUsd * $rate, 2);
    }

    /**
     * Update rate manually from Filament.
     */
    public function setManualRate(
        float $rateToman,
        ?int $adminId = null
    ): array {
        return $this->saveRate(
            rateToman: $rateToman,
            source: 'manual',
            updatedBy: $adminId
        );
    }

    /**
     * Save an already validated API rate.
     *
     * The external API fetch and response validation
     * will be implemented separately.
     */
    public function setApiRate(
        float $rateToman,
        ?CarbonInterface $sourceUpdatedAt = null
    ): array {
        return $this->saveRate(
            rateToman: $rateToman,
            source: 'api',
            updatedBy: null,
            sourceUpdatedAt: $sourceUpdatedAt
        );
    }

    /**
     * Save rate and update USD services atomically.
     */
    private function saveRate(
        float $rateToman,
        string $source,
        ?int $updatedBy = null,
        ?CarbonInterface $sourceUpdatedAt = null
    ): array {
        if (
            !is_finite($rateToman) ||
            $rateToman <= 0 ||
            $rateToman > 10000000
        ) {
            throw ValidationException::withMessages([
                'rate_toman' =>
                    'نرخ دلار باید یک عدد مثبت و معتبر به تومان باشد.',
            ]);
        }

        return DB::transaction(function () use (
            $rateToman,
            $source,
            $updatedBy,
            $sourceUpdatedAt
        ) {
            $settings = DB::table('exchange_rate_settings')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();

            if (!$settings) {
                throw ValidationException::withMessages([
                    'rate_toman' =>
                        'تنظیمات نرخ دلار در دیتابیس پیدا نشد.',
                ]);
            }

            // Never silently leave a USD service with
            // an undefined base price.
            $invalidServices = DB::table('services')
                ->where('pricing_currency', 'USD')
                ->where(function ($query) {
                    $query->whereNull('price_usd')
                        ->orWhere('price_usd', '<', 0);
                })
                ->count();

            if ($invalidServices > 0) {
                throw ValidationException::withMessages([
                    'price_usd' =>
                        "تعداد {$invalidServices} خدمت دلاری دارای قیمت نامعتبر است. ابتدا قیمت آن‌ها را اصلاح کنید.",
                ]);
            }

            $now = now();

            DB::table('exchange_rate_settings')
                ->where('id', 1)
                ->update([
                    'rate_toman' => $rateToman,
                    'source' => $source,
                    'source_updated_at' =>
                        $sourceUpdatedAt ?? $now,
                    'updated_by' => $updatedBy,
                    'updated_at' => $now,
                ]);

            // Update only USD service prices.
            // Deposit amounts remain unchanged.
            $updatedServices = DB::update(
                '
                UPDATE services
                SET
                    price = ROUND(price_usd * ?, 2),
                    updated_at = ?
                WHERE pricing_currency = ?
                  AND price_usd IS NOT NULL
                ',
                [
                    $rateToman,
                    $now,
                    'USD',
                ]
            );

            return [
                'success' => true,
                'rate_toman' => $rateToman,
                'source' => $source,
                'updated_services' => $updatedServices,
                'updated_at' => $now->toDateTimeString(),
            ];

        }, 3);
    }
}
