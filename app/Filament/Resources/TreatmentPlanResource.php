<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TreatmentPlanResource\Pages;
use App\Helpers\JalaliHelper;
use App\Models\Service;
use App\Models\TreatmentPlan;
use Ariaieboy\FilamentJalaliDatetimepicker\Forms\Components\JalaliDatePicker;
use Ariaieboy\FilamentJalaliDatetimepicker\Forms\Components\JalaliDateTimePicker;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TreatmentPlanResource extends Resource
{
    protected static ?string $model = TreatmentPlan::class;

    protected static ?string $navigationIcon =
        'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'طرح‌های درمان';

    protected static ?string $modelLabel = 'طرح درمان';

    protected static ?string $pluralModelLabel = 'طرح‌های درمان';

    protected static ?string $navigationGroup = 'Dentistry';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([

            /*
            |--------------------------------------------------------------------------
            | Treatment Plan Information
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('اطلاعات طرح درمان')
                ->schema([

                    Forms\Components\Select::make('client_id')
                        ->label('بیمار')
                        ->relationship(
                            name: 'client',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn ($query) => $query
                                ->whereNotNull('name')
                                ->where('name', '!=', '')
                        )
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\Select::make('staff_id')
                        ->label('پزشک معالج')
                        ->relationship(
                            name: 'staff',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn (Builder $query): Builder =>
                            $query
                                ->where('staff.role', 'doctor')
                                ->where('staff.is_active', true)
                                ->whereNotNull('staff.name')
                                ->where('staff.name', '!=', '')
                        )
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\TextInput::make('title')
                        ->label('عنوان طرح درمان')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('diagnosis')
                        ->label('تشخیص')
                        ->rows(3)
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('description')
                        ->label('شرح درمان')
                        ->rows(4)
                        ->columnSpanFull(),

                    Forms\Components\Select::make('status')
                        ->label('وضعیت طرح درمان')
                        ->options([
                            'draft' => 'پیش‌نویس',
                            'active' => 'فعال',
                            'completed' => 'تکمیل‌شده',
                            'cancelled' => 'لغوشده',
                        ])
                        ->default('draft')
                        ->required(),

                    /*
                    |--------------------------------------------------------------------------
                    | Jalali Planned Start Date
                    |--------------------------------------------------------------------------
                    */

                    JalaliDatePicker::make('planned_start_date')
                        ->label('تاریخ برنامه‌ریزی‌شده شروع درمان')
                        ->displayFormat('Y/m/d')
                        ->native(false),

                    /*
                    |--------------------------------------------------------------------------
                    | Jalali Treatment Completion Date
                    |--------------------------------------------------------------------------
                    */

                    JalaliDateTimePicker::make('completed_at')
                        ->label('تاریخ و ساعت تکمیل درمان')
                        ->displayFormat('Y/m/d H:i')
                        ->seconds(false)
                        ->native(false),

                ])
                ->columns(2),

            /*
            |--------------------------------------------------------------------------
            | Treatment Plan Items
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('مراحل درمان')
                ->description(
                    'با انتخاب خدمت، قیمت روز آن به تومان پیشنهاد می‌شود. '
                    . 'تا پیش از تأیید طرح می‌توانید مبلغ توافق‌شده را تنظیم کنید. '
                    . 'پس از تأیید طرح، قیمت مراحل باید ثابت باقی بماند.'
                )
                ->schema([

                    Forms\Components\Repeater::make('items')
                        ->label('مراحل طرح درمان')
                        ->relationship('items')
                        ->schema([

                            Forms\Components\TextInput::make('title')
                                ->label('عنوان درمان')
                                ->required()
                                ->maxLength(255)
                                ->columnSpanFull(),

                            /*
                            |--------------------------------------------------------------------------
                            | Service Selection
                            |--------------------------------------------------------------------------
                            */

                            Forms\Components\Select::make('service_id')
                                ->label('خدمت مرتبط')
                                ->relationship(
                                    name: 'service',
                                    titleAttribute: 'name',
                                    modifyQueryUsing: fn ($query) => $query
                                        ->whereNotNull('name')
                                        ->where('name', '!=', '')
                                )
                                ->searchable()
                                ->preload()
                                ->nullable()
                                ->live()
                                ->afterStateUpdated(
                                    function ($state, Set $set): void {

                                        if (blank($state)) {
                                            return;
                                        }

                                        $service = Service::query()
                                            ->whereKey((int) $state)
                                            ->first([
                                                'id',
                                                'price',
                                            ]);

                                        if ($service === null) {
                                            return;
                                        }

                                        /*
                                         * Suggest current service price
                                         * in Toman.
                                         *
                                         * Do not change old item prices
                                         * when the form is opened.
                                         */

                                        $set(
                                            'estimated_cost',
                                            (string) $service->price
                                        );
                                    }
                                ),

                            Forms\Components\TextInput::make('tooth_number')
                                ->label('شماره دندان')
                                ->placeholder('مثلاً: 16')
                                ->maxLength(10),

                            Forms\Components\Textarea::make('description')
                                ->label('شرح مرحله درمان')
                                ->rows(3)
                                ->columnSpanFull(),

                            /*
                            |--------------------------------------------------------------------------
                            | Treatment Stage Price
                            |--------------------------------------------------------------------------
                            */

                            Forms\Components\TextInput::make('estimated_cost')
                                ->label('مبلغ توافقی مرحله (تومان)')
                                ->numeric()
                                ->minValue(0)
                                ->default(0)
                                ->required()
                                ->suffix('تومان')
                                ->helperText(
                                    'هنگام انتخاب خدمت، قیمت تومانی روز '
                                    . 'پیشنهاد می‌شود. این مبلغ باید بعد '
                                    . 'از تأیید طرح درمان ثابت بماند.'
                                ),

                            /*
                            |--------------------------------------------------------------------------
                            | Treatment Stage Status
                            |--------------------------------------------------------------------------
                            */

                            Forms\Components\Select::make('status')
                                ->label('وضعیت مرحله درمان')
                                ->options([
                                    'pending' => 'در انتظار انجام',
                                    'in_progress' => 'در حال انجام',
                                    'completed' => 'تکمیل‌شده',
                                    'cancelled' => 'لغوشده',
                                ])
                                ->default('pending')
                                ->required(),

                            /*
                            |--------------------------------------------------------------------------
                            | Jalali Treatment Appointment Date
                            |--------------------------------------------------------------------------
                            */

                            JalaliDateTimePicker::make('started_at')
                                ->label('تاریخ و ساعت نوبت درمان')
                                ->displayFormat('Y/m/d H:i')
                                ->seconds(false)
                                ->native(false),

                            /*
                            |--------------------------------------------------------------------------
                            | Jalali Stage Completion Date
                            |--------------------------------------------------------------------------
                            */

                            JalaliDateTimePicker::make('completed_at')
                                ->label('تاریخ و ساعت تکمیل')
                                ->displayFormat('Y/m/d H:i')
                                ->seconds(false)
                                ->native(false),

                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن مرحله درمان')
                        ->collapsible()
                        ->cloneable()
                        ->reorderable()
                        ->orderColumn('sort_order')
                        ->columnSpanFull(),

                ]),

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

                Tables\Columns\TextColumn::make('client.name')
                    ->label('بیمار')
                    ->searchable(),

                Tables\Columns\TextColumn::make('staff.name')
                    ->label('پزشک')
                    ->searchable(),

                Tables\Columns\TextColumn::make('title')
                    ->label('طرح درمان')
                    ->searchable()
                    ->limit(40),

                Tables\Columns\TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(
                        fn (?string $state): string => match ($state) {
                            'draft' => 'پیش‌نویس',
                            'active' => 'فعال',
                            'completed' => 'تکمیل‌شده',
                            'cancelled' => 'لغوشده',
                            default => $state ?? 'نامشخص',
                        }
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'draft' => 'gray',
                            'active' => 'info',
                            'completed' => 'success',
                            'cancelled' => 'danger',
                            default => 'gray',
                        }
                    ),

                Tables\Columns\TextColumn::make('items_count')
                    ->label('تعداد مراحل')
                    ->counts('items'),

                /*
                |--------------------------------------------------------------------------
                | Jalali Planned Start Date Column
                |--------------------------------------------------------------------------
                */

                Tables\Columns\TextColumn::make('planned_start_date')
                    ->label('تاریخ شروع')
                    ->formatStateUsing(
                        fn ($state): string => $state
                            ? JalaliHelper::date($state, 'Y/m/d')
                            : '-'
                    ),

                /*
                |--------------------------------------------------------------------------
                | Jalali Created At Column
                |--------------------------------------------------------------------------
                */

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاریخ ثبت')
                    ->formatStateUsing(
                        fn ($state): string => $state
                            ? JalaliHelper::dateTime(
                                $state,
                                'Y/m/d H:i'
                            )
                            : '-'
                    )
                    ->sortable(),

            ])
            ->defaultSort('id', 'desc')
            ->filters([

                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'پیش‌نویس',
                        'active' => 'فعال',
                        'completed' => 'تکمیل‌شده',
                        'cancelled' => 'لغوشده',
                    ]),

            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([]);
    }

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    */

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTreatmentPlans::route('/'),
            'create' => Pages\CreateTreatmentPlan::route('/create'),
            'edit' => Pages\EditTreatmentPlan::route('/{record}/edit'),
        ];
    }
}
