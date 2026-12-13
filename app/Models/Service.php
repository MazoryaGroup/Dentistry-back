<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Service extends Model
{
    protected $table = 'services';

    protected $fillable = [
        'name',
        'description',
        'title_2',
        'description_2',
        'duration',

        'pricing_currency',
        'price_usd',
        'price',
        'deposit_amount',

        'is_active',
        'image_1',
        'image_2',
    ];

    protected $attributes = [
        'pricing_currency' => 'IRT',
    ];

    protected $casts = [
        'duration' => 'integer',
        'price_usd' => 'decimal:2',
        'price' => 'decimal:2',
        'deposit_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | Model Events
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        /*
         * Automatically calculate the Toman price
         * whenever a USD service is saved.
         */
        static::saving(function (Service $service) {

            if (!$service->isDollarPriced()) {
                return;
            }

            if (
                $service->price_usd === null ||
                !is_numeric($service->price_usd) ||
                (float) $service->price_usd < 0
            ) {
                throw ValidationException::withMessages([
                    'price_usd' =>
                        'قیمت پایه دلاری خدمت معتبر نیست.',
                ]);
            }

            $rate = DB::table('exchange_rate_settings')
                ->where('id', 1)
                ->value('rate_toman');

            if ($rate === null || (float) $rate <= 0) {
                throw ValidationException::withMessages([
                    'price_usd' =>
                        'ابتدا نرخ دلار را در پنل مدیریت ثبت کنید.',
                ]);
            }

            // Automatically set the current Toman price.
            $service->price = $service->calculatePriceInToman(
                (float) $rate
            );

            // IMPORTANT:
            // deposit_amount is never recalculated.
        });

        /*
         * Keep the Persian translation synchronized
         * only when textual content changes.
         */
        static::saved(function (Service $service) {

            if (
                !$service->wasRecentlyCreated &&
                !$service->wasChanged([
                    'name',
                    'description',
                    'title_2',
                    'description_2',
                ])
            ) {
                return;
            }

            $service->translations()->updateOrCreate(
                ['locale' => 'fa'],
                [
                    'title_1' => $service->name,
                    'description_1' => $service->description,
                    'title_2' => $service->title_2,
                    'description_2' => $service->description_2,
                ]
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    */

    public function isDollarPriced(): bool
    {
        return $this->pricing_currency === 'USD';
    }

    public function calculatePriceInToman(
        float $dollarRate
    ): float {
        if (!$this->isDollarPriced()) {
            return (float) $this->price;
        }

        if (
            !is_finite($dollarRate) ||
            $dollarRate <= 0
        ) {
            throw ValidationException::withMessages([
                'rate_toman' =>
                    'نرخ دلار معتبر نیست.',
            ]);
        }

        return round(
            (float) $this->price_usd * $dollarRate,
            2
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Translations
    |--------------------------------------------------------------------------
    */

    public function translations(): HasMany
    {
        return $this->hasMany(ServiceTranslation::class);
    }

    public function persianTranslation(): HasOne
    {
        return $this->hasOne(ServiceTranslation::class)
            ->where('locale', 'fa');
    }

    public function englishTranslation(): HasOne
    {
        return $this->hasOne(ServiceTranslation::class)
            ->where('locale', 'en');
    }

    /*
    |--------------------------------------------------------------------------
    | Staff Relations
    |--------------------------------------------------------------------------
    */

    public function staffServices(): HasMany
    {
        return $this->hasMany(StaffService::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(
            Staff::class,
            'staff_services'
        )
            ->withPivot([
                'duration',
                'price',
                'is_active',
            ])
            ->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | Booking Relations
    |--------------------------------------------------------------------------
    */

    public function bookingServices(): HasMany
    {
        return $this->hasMany(BookingService::class);
    }
}
