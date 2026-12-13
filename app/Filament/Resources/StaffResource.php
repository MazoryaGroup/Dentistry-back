<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StaffResource\Pages;
use App\Helpers\JalaliHelper;
use App\Models\Service;
use App\Models\Staff;
use Ariaieboy\FilamentJalaliDatetimepicker\Forms\Components\JalaliDatePicker;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StaffResource extends Resource
{
    protected static ?string $model = Staff::class;

    protected static ?string $navigationIcon =
        'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'پرسنل';

    protected static ?string $modelLabel = 'پرسنل';

    protected static ?string $pluralModelLabel = 'پرسنل';

    protected static ?string $navigationGroup = 'Dentistry';

    /*
    |--------------------------------------------------------------------------
    | Show Only Personnel
    |--------------------------------------------------------------------------
    |
    | Doctors and personnel use the same staff table.
    | This resource must only manage role = staff.
    |
    */

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('role', 'staff');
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
            | Personnel Information
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('اطلاعات پرسنل')
                ->schema([

                    Forms\Components\Hidden::make('role')
                        ->default('staff')
                        ->dehydrateStateUsing(
                            fn (): string => 'staff'
                        ),

                    Forms\Components\TextInput::make('name')
                        ->label('نام و نام خانوادگی')
                        ->required()
                        ->maxLength(255),

                    Forms\Components\TextInput::make('phone')
                        ->label('شماره تلفن')
                        ->tel()
                        ->maxLength(50),

                    Forms\Components\TextInput::make('email')
                        ->label('ایمیل')
                        ->email()
                        ->maxLength(255),

                    Forms\Components\TextInput::make('avatar')
                        ->label('آدرس تصویر پروفایل')
                        ->maxLength(500),

                    Forms\Components\Toggle::make('is_active')
                        ->label('فعال')
                        ->default(true),

                ])
                ->columns(2),

            /*
            |--------------------------------------------------------------------------
            | Services
            |--------------------------------------------------------------------------
            |
            | Service prices are defined exclusively
            | in the services table.
            |
            | staff_services.price is not edited here.
            |
            */

            Forms\Components\Section::make('خدمات قابل ارائه')
                ->description(
                    'قیمت خدمات از بخش مدیریت خدمات تعیین می‌شود و برای همه ارائه‌دهندگان یکسان است.'
                )
                ->schema([

                    Forms\Components\Repeater::make('staffServices')
                        ->label('خدمات')
                        ->relationship()
                        ->schema([

                            Forms\Components\Select::make('service_id')
                                ->label('خدمت')
                                ->options(
                                    fn (): array => Service::query()
                                        ->orderBy('id')
                                        ->get()
                                        ->mapWithKeys(
                                            fn (Service $service): array => [
                                                $service->id =>
                                                    $service->name
                                                        ?: 'خدمت شماره ' . $service->id,
                                            ]
                                        )
                                        ->toArray()
                                )
                                ->searchable()
                                ->preload()
                                ->distinct()
                                ->required(),

                            Forms\Components\TextInput::make('duration')
                                ->label('مدت زمان (دقیقه)')
                                ->numeric()
                                ->minValue(1)
                                ->required(),

                            Forms\Components\Toggle::make('is_active')
                                ->label('فعال')
                                ->default(true),

                        ])
                        ->columns(3)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن خدمت')
                        ->collapsible()
                        ->reorderable(false)
                        ->itemLabel(
                            fn (array $state): ?string =>
                            !empty($state['service_id'])
                                ? (
                                Service::find(
                                    $state['service_id']
                                )?->name
                                ?? 'خدمت شماره ' . $state['service_id']
                            )
                                : null
                        )
                        ->columnSpanFull(),

                ])
                ->collapsible()
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Work Schedules
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('برنامه کاری')
                ->schema([

                    Forms\Components\Repeater::make('schedules')
                        ->relationship()
                        ->schema([

                            Forms\Components\Select::make('day_of_week')
                                ->label('روز')
                                ->options([
                                    0 => 'یکشنبه',
                                    1 => 'دوشنبه',
                                    2 => 'سه‌شنبه',
                                    3 => 'چهارشنبه',
                                    4 => 'پنجشنبه',
                                    5 => 'جمعه',
                                    6 => 'شنبه',
                                ])
                                ->required(),

                            Forms\Components\TimePicker::make('start_time')
                                ->label('شروع')
                                ->seconds(false)
                                ->required(),

                            Forms\Components\TimePicker::make('end_time')
                                ->label('پایان')
                                ->seconds(false)
                                ->after('start_time')
                                ->required(),

                            Forms\Components\Toggle::make('is_active')
                                ->label('فعال')
                                ->default(true),

                        ])
                        ->columns(4)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن برنامه کاری')
                        ->collapsible(),

                ])
                ->collapsible()
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Breaks
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('استراحت‌ها')
                ->schema([

                    Forms\Components\Repeater::make('breaks')
                        ->relationship()
                        ->schema([

                            Forms\Components\Select::make('day_of_week')
                                ->label('روز')
                                ->options([
                                    0 => 'یکشنبه',
                                    1 => 'دوشنبه',
                                    2 => 'سه‌شنبه',
                                    3 => 'چهارشنبه',
                                    4 => 'پنجشنبه',
                                    5 => 'جمعه',
                                    6 => 'شنبه',
                                ])
                                ->required(),

                            Forms\Components\TimePicker::make('start_time')
                                ->label('شروع')
                                ->seconds(false)
                                ->required(),

                            Forms\Components\TimePicker::make('end_time')
                                ->label('پایان')
                                ->seconds(false)
                                ->after('start_time')
                                ->required(),

                            Forms\Components\Toggle::make('is_active')
                                ->label('فعال')
                                ->default(true),

                        ])
                        ->columns(4)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن استراحت')
                        ->collapsible(),

                ])
                ->collapsible()
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Leaves
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('مرخصی‌ها')
                ->schema([

                    Forms\Components\Repeater::make('leaves')
                        ->relationship()
                        ->schema([

                            JalaliDatePicker::make('leave_date')
                                ->label('تاریخ مرخصی')
                                ->displayFormat('Y/m/d')
                                ->native(false)
                                ->required(),

                            Forms\Components\TimePicker::make('start_time')
                                ->label('شروع')
                                ->seconds(false),

                            Forms\Components\TimePicker::make('end_time')
                                ->label('پایان')
                                ->seconds(false)
                                ->after('start_time'),

                            Forms\Components\TextInput::make('reason')
                                ->label('دلیل مرخصی')
                                ->maxLength(500),

                            Forms\Components\Toggle::make('is_active')
                                ->label('فعال')
                                ->default(true),

                        ])
                        ->columns(5)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن مرخصی')
                        ->collapsible(),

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
                    ->label('نام و نام خانوادگی')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('phone')
                    ->label('شماره تلفن')
                    ->searchable(),

                Tables\Columns\TextColumn::make('email')
                    ->label('ایمیل')
                    ->searchable(),

                Tables\Columns\TextColumn::make('staffServices_count')
                    ->label('تعداد خدمات')
                    ->counts('staffServices'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('فعال')
                    ->boolean(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاریخ ایجاد')
                    ->formatStateUsing(
                        fn ($state) => $state
                            ? JalaliHelper::dateTime(
                                $state,
                                'Y/m/d H:i'
                            )
                            : '-'
                    )
                    ->sortable(),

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
            'index' => Pages\ListStaff::route('/'),
            'create' => Pages\CreateStaff::route('/create'),
            'edit' => Pages\EditStaff::route('/{record}/edit'),
        ];
    }
}
