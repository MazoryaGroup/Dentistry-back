<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ServiceResource\Pages;
use App\Helpers\JalaliHelper;
use App\Models\Service;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static ?string $navigationIcon =
        'heroicon-o-squares-plus';

    protected static ?string $navigationLabel = 'خدمات';

    protected static ?string $modelLabel = 'خدمت';

    protected static ?string $pluralModelLabel = 'خدمات';

    protected static ?string $navigationGroup = 'Dentistry';

    /*
    |--------------------------------------------------------------------------
    | Exchange Rate
    |--------------------------------------------------------------------------
    */

    protected static function currentDollarRate(): ?float
    {
        $rate = DB::table('exchange_rate_settings')
            ->where('id', 1)
            ->value('rate_toman');

        if ($rate === null || (float) $rate <= 0) {
            return null;
        }

        return (float) $rate;
    }

    /*
    |--------------------------------------------------------------------------
    | Form
    |--------------------------------------------------------------------------
    */

    public static function form(Form $form): Form
    {
        return $form->schema([

            /*
            |--------------------------------------------------------------------------
            | Language Tabs
            |--------------------------------------------------------------------------
            */

            Forms\Components\Tabs::make('service_languages')
                ->tabs([

                    Forms\Components\Tabs\Tab::make('فارسی')
                        ->icon('heroicon-o-language')
                        ->schema([

                            Forms\Components\Section::make(
                                'محتوای فارسی - بخش اول'
                            )
                                ->schema([

                                    Forms\Components\TextInput::make('name')
                                        ->label('عنوان اول (فارسی)')
                                        ->required()
                                        ->maxLength(255),

                                    Forms\Components\Textarea::make('description')
                                        ->label('توضیحات اول (فارسی)')
                                        ->rows(5)
                                        ->columnSpanFull(),

                                ])
                                ->columns(2),

                            Forms\Components\Section::make(
                                'محتوای فارسی - بخش دوم'
                            )
                                ->schema([

                                    Forms\Components\TextInput::make('title_2')
                                        ->label('عنوان دوم (فارسی)')
                                        ->maxLength(255),

                                    Forms\Components\Textarea::make('description_2')
                                        ->label('توضیحات دوم (فارسی)')
                                        ->rows(5)
                                        ->columnSpanFull(),

                                ])
                                ->columns(2),

                        ]),

                    Forms\Components\Tabs\Tab::make('English')
                        ->icon('heroicon-o-language')
                        ->schema([

                            Forms\Components\Section::make(
                                'English Translation'
                            )
                                ->relationship('englishTranslation')
                                ->schema([

                                    Forms\Components\Hidden::make('locale')
                                        ->default('en'),

                                    Forms\Components\TextInput::make('title_1')
                                        ->label('Title 1')
                                        ->maxLength(255),

                                    Forms\Components\Textarea::make('description_1')
                                        ->label('Description 1')
                                        ->rows(5)
                                        ->columnSpanFull(),

                                    Forms\Components\TextInput::make('title_2')
                                        ->label('Title 2')
                                        ->maxLength(255),

                                    Forms\Components\Textarea::make('description_2')
                                        ->label('Description 2')
                                        ->rows(5)
                                        ->columnSpanFull(),

                                ])
                                ->columns(2),

                        ]),

                ])
                ->activeTab(1)
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Images
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('تصاویر خدمت')
                ->description('تصاویر بین هر دو زبان مشترک هستند.')
                ->schema([

                    Forms\Components\FileUpload::make('image_1')
                        ->label('تصویر اول')
                        ->image()
                        ->disk('api_public')
                        ->directory('service')
                        ->visibility('public')
                        ->acceptedFileTypes([
                            'image/jpeg',
                            'image/png',
                            'image/webp',
                        ])
                        ->maxSize(5120)
                        ->imagePreviewHeight('250')
                        ->openable()
                        ->downloadable(),

                    Forms\Components\FileUpload::make('image_2')
                        ->label('تصویر دوم')
                        ->image()
                        ->disk('api_public')
                        ->directory('service')
                        ->visibility('public')
                        ->acceptedFileTypes([
                            'image/jpeg',
                            'image/png',
                            'image/webp',
                        ])
                        ->maxSize(5120)
                        ->imagePreviewHeight('250')
                        ->openable()
                        ->downloadable(),

                ])
                ->columns(2)
                ->collapsible()
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Pricing & Booking
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('اطلاعات رزرو و قیمت')
                ->description(
                    'قیمت خدمت به دلار ثبت می‌شود. مبلغ تومانی بر اساس نرخ دلار سیستم محاسبه خواهد شد. بیعانه همیشه ثابت و تومانی است.'
                )
                ->schema([

                    Forms\Components\TextInput::make('duration')
                        ->label('مدت زمان (دقیقه)')
                        ->numeric()
                        ->minValue(1)
                        ->required()
                        ->default(60),

                    /*
                     * Every newly saved service uses
                     * USD-based pricing.
                     *
                     * Old IRT services remain untouched until
                     * they are edited and given a USD base price.
                     */
                    Forms\Components\Hidden::make('pricing_currency')
                        ->default('USD')
                        ->dehydrateStateUsing(
                            fn (): string => 'USD'
                        ),

                    Forms\Components\TextInput::make('price_usd')
                        ->label('قیمت پایه خدمت (دلار)')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.01)
                        ->required()
                        ->live(debounce: 500)
                        ->suffix('USD')
                        ->helperText(
                            'مثال: 100 یعنی قیمت پایه این خدمت ۱۰۰ دلار است.'
                        ),

                    Forms\Components\TextInput::make('deposit_amount')
                        ->label('بیعانه ثابت (تومان)')
                        ->numeric()
                        ->minValue(0)
                        ->required()
                        ->default(0)
                        ->suffix('تومان')
                        ->helperText(
                            'این مبلغ با افزایش یا کاهش نرخ دلار تغییر نمی‌کند.'
                        ),

                    Forms\Components\Placeholder::make('dollar_rate_preview')
                        ->label('نرخ دلار ثبت‌شده در سیستم')
                        ->content(function (): string {

                            $rate = static::currentDollarRate();

                            if ($rate === null) {
                                return 'هنوز نرخ دلار ثبت نشده است.';
                            }

                            return number_format(
                                    $rate,
                                    0
                                ) . ' تومان';

                        }),

                    Forms\Components\Placeholder::make('price_preview')
                        ->label('قیمت نهایی خدمت (محاسبه خودکار)')
                        ->content(function (Get $get): string {

                            $priceUsd = $get('price_usd');

                            $rate = static::currentDollarRate();

                            if ($rate === null) {
                                return 'ابتدا نرخ دلار را ثبت کنید.';
                            }

                            if (
                                $priceUsd === null ||
                                $priceUsd === '' ||
                                !is_numeric($priceUsd) ||
                                (float) $priceUsd < 0
                            ) {
                                return 'قیمت دلاری خدمت را وارد کنید.';
                            }

                            $priceToman = round(
                                (float) $priceUsd * $rate,
                                2
                            );

                            return number_format(
                                    $priceToman,
                                    0
                                ) . ' تومان';

                        })
                        ->columnSpanFull(),

                    Forms\Components\Toggle::make('is_active')
                        ->label('خدمت فعال باشد')
                        ->default(true),

                ])
                ->columns(2)
                ->collapsible()
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Service Providers
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make(
                'پزشکان ارائه‌دهنده خدمت'
            )
                ->description(
                    'پزشکان این خدمت را انتخاب کنید. قیمت خدمت برای تمام پزشکان یکسان است.'
                )
                ->schema([

                    Forms\Components\Repeater::make('staffServices')
                        ->label('پزشکان')
                        ->relationship('staffServices')
                        ->schema([


                            Forms\Components\Select::make('staff_id')
                                ->label('انتخاب پزشک')
                                ->relationship(
                                    name: 'staff',
                                    titleAttribute: 'name',
                                    modifyQueryUsing: fn (Builder $query): Builder =>
                                    $query
                                        ->where('role', 'doctor')
                                        ->where('is_active', true)
                                )
                                ->searchable()
                                ->preload()
                                ->distinct()
                                ->required(),


                            Forms\Components\TextInput::make('duration')
                                ->label('مدت زمان انجام خدمت (دقیقه)')
                                ->numeric()
                                ->minValue(1)
                                ->required()
                                ->default(60),

                            /*
                             * Compatibility with the existing
                             * staff_services.price column.
                             *
                             * Do not expose provider-specific
                             * prices in the admin form.
                             */
                            Forms\Components\Hidden::make('price')
                                ->default(0),

                            Forms\Components\Toggle::make('is_active')
                                ->label('فعال')
                                ->default(true),

                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن پزشک')
                        ->collapsible()
                        ->reorderable(false)
                        ->columnSpanFull(),

                ])
                ->collapsible()
                ->columnSpanFull(),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Table
    |--------------------------------------------------------------------------
    */

    public static function table(Table $table): Table
    {
        return $table
            ->columns([

                Tables\Columns\TextColumn::make('id')
                    ->label('شناسه')
                    ->sortable(),



                Tables\Columns\TextColumn::make('name')
                    ->label('عنوان فارسی')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make(
                    'englishTranslation.title_1'
                )
                    ->label('عنوان انگلیسی')
                    ->placeholder('ترجمه نشده')
                    ->searchable(),




                Tables\Columns\TextColumn::make('doctor_names')
                    ->label('پزشکان ارائه‌دهنده')
                    ->getStateUsing(
                        fn (Service $record): array =>
                        $record->staff()
                            ->where('staff.role', 'doctor')
                            ->where('staff.is_active', true)
                            ->wherePivot('is_active', true)
                            ->orderBy('staff.name')
                            ->pluck('staff.name')
                            ->all()
                    )
                    ->badge()
                    ->placeholder('پزشکی انتخاب نشده'),


                Tables\Columns\TextColumn::make('duration')
                    ->label('مدت زمان')
                    ->suffix(' دقیقه')
                    ->sortable(),

                Tables\Columns\TextColumn::make('price_usd')
                    ->label('قیمت پایه دلاری')
                    ->formatStateUsing(
                        fn ($state) => $state !== null
                            ? number_format(
                                (float) $state,
                                2
                            ) . ' USD'
                            : 'تعیین نشده'
                    )
                    ->sortable(),

                Tables\Columns\TextColumn::make('price')
                    ->label('قیمت نهایی (تومان)')
                    ->formatStateUsing(
                        fn ($state) =>
                            number_format(
                                (float) $state,
                                0
                            ) . ' تومان'
                    )
                    ->sortable(),

                Tables\Columns\TextColumn::make('deposit_amount')
                    ->label('بیعانه ثابت')
                    ->formatStateUsing(
                        fn ($state) =>
                            number_format(
                                (float) $state,
                                0
                            ) . ' تومان'
                    )
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('فعال')
                    ->boolean(),



            ])
            ->filters([

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('وضعیت فعال'),

            ])
            ->actions([

                Tables\Actions\EditAction::make()
                    ->label('ویرایش'),

                Tables\Actions\DeleteAction::make()
                    ->label('حذف'),

            ])
            ->bulkActions([

                Tables\Actions\BulkActionGroup::make([

                    Tables\Actions\DeleteBulkAction::make()
                        ->label('حذف گروهی'),

                ]),

            ])
            ->defaultSort('id', 'desc');
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public static function getRelations(): array
    {
        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    */

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServices::route('/'),
            'create' => Pages\CreateService::route('/create'),
            'edit' => Pages\EditService::route('/{record}/edit'),
        ];
    }
}
