<?php

namespace App\Filament\Pages;

use App\Services\ExchangeRateService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Filament\Facades\Filament;

class ExchangeRatePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon =
        'heroicon-o-currency-dollar';

    protected static ?string $navigationLabel =
        'مدیریت نرخ دلار';

    protected static ?string $title =
        'مدیریت نرخ دلار';

    protected static ?string $navigationGroup =
        'Dentistry';

    protected static ?int $navigationSort = 2;

    protected static string $view =
        'filament.pages.exchange-rate-page';

    public ?array $data = [];

    public ?string $currentSource = null;

    public ?string $lastUpdatedAt = null;

    public function mount(): void
    {
        $this->loadCurrentRate();
    }

    protected function loadCurrentRate(): void
    {
        $settings = DB::table('exchange_rate_settings')
            ->where('id', 1)
            ->first();

        $this->form->fill([
            'rate_toman' => $settings?->rate_toman,
        ]);

        $this->currentSource = $settings?->source;

        $this->lastUpdatedAt =
            $settings?->source_updated_at;
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make(
                    'تنظیمات نرخ دلار'
                )
                    ->description(
                        'نرخ هر دلار را به تومان وارد کنید. قیمت خدمات دلاری به‌صورت خودکار محاسبه می‌شود.'
                    )
                    ->schema([
                        Forms\Components\TextInput::make(
                            'rate_toman'
                        )
                            ->label('نرخ هر دلار')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue(10000000)
                            ->suffix('تومان')
                            ->helperText(
                                'مثال: 150000 یعنی هر دلار ۱۵۰ هزار تومان'
                            ),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        try {
            $result = app(
                ExchangeRateService::class
            )->setManualRate(
                rateToman: (float) $data['rate_toman'],
                adminId: Filament::auth()->id()
            );

            $this->loadCurrentRate();

            Notification::make()
                ->title('نرخ دلار ذخیره شد')
                ->body(
                    'نرخ جدید ثبت شد و قیمت خدمات دلاری به‌روزرسانی شد.'
                )
                ->success()
                ->send();

        } catch (ValidationException $e) {

            Notification::make()
                ->title('خطا در ثبت نرخ دلار')
                ->body(
                    implode(
                        ' | ',
                        collect($e->errors())
                            ->flatten()
                            ->all()
                    )
                )
                ->danger()
                ->send();

        } catch (\Throwable $e) {

            report($e);

            Notification::make()
                ->title('خطا در به‌روزرسانی نرخ دلار')
                ->body(
                    'عملیات انجام نشد. گزارش خطای Laravel را بررسی کنید.'
                )
                ->danger()
                ->send();
        }
    }
}
