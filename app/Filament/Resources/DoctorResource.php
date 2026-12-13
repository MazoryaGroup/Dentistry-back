<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DoctorResource\Pages;
use App\Helpers\JalaliHelper;
use App\Models\Service;
use App\Models\Staff;
use Ariaieboy\FilamentJalaliDatetimepicker\Forms\Components\JalaliDatePicker;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class DoctorResource extends Resource
{
    protected static ?string $model = Staff::class;

    protected static ?string $navigationIcon =
        'heroicon-o-academic-cap';

    protected static ?string $navigationLabel = 'پزشکان';

    protected static ?string $modelLabel = 'پزشک';

    protected static ?string $pluralModelLabel = 'پزشکان';

    protected static ?string $navigationGroup = 'Dentistry';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'doctors';

    protected static ?string $recordTitleAttribute = 'name';

    /*
    |--------------------------------------------------------------------------
    | Only Doctors
    |--------------------------------------------------------------------------
    */

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('role', 'doctor');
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
            | Basic Information
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('اطلاعات اصلی پزشک')
                ->schema([

                    Forms\Components\Hidden::make('role')
                        ->default('doctor')
                        ->dehydrateStateUsing(
                            fn (): string => 'doctor'
                        ),

                    Forms\Components\TextInput::make('phone')
                        ->label('شماره تماس')
                        ->tel()
                        ->maxLength(50),

                    Forms\Components\TextInput::make('email')
                        ->label('ایمیل')
                        ->email()
                        ->maxLength(255),

                    Forms\Components\TextInput::make('slug')
                        ->label('آدرس اختصاصی پزشک')
                        ->required()
                        ->maxLength(191)
                        ->regex(
                            '/^[a-z0-9]+(?:-[a-z0-9]+)*$/'
                        )
                        ->unique(
                            table: Staff::class,
                            column: 'slug',
                            ignoreRecord: true
                        )
                        ->helperText(
                            'مثال: dr-ali-ahmadi'
                        ),

                    Forms\Components\TextInput::make(
                        'medical_license_number'
                    )
                        ->label('شماره نظام پزشکی')
                        ->maxLength(50),

                    Forms\Components\TextInput::make(
                        'experience_years'
                    )
                        ->label('تعداد سال سابقه')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(80)
                        ->suffix('سال'),

                    Forms\Components\Toggle::make('is_active')
                        ->label('پزشک فعال باشد')
                        ->default(true),

                ])
                ->columns(2),

            /*
            |--------------------------------------------------------------------------
            | Doctor Image
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('تصویر پزشک')
                ->schema([

                    Forms\Components\FileUpload::make('avatar')
                        ->label('عکس پروفایل پزشک')
                        ->image()
                        ->disk('api_public')
                        ->directory('doctors')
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
                ->collapsible(),

            /*
            |--------------------------------------------------------------------------
            | Bilingual Profile
            |--------------------------------------------------------------------------
            */

            Forms\Components\Tabs::make('doctor_languages')
                ->tabs([

                    /*
                    |--------------------------------------------------------------------------
                    | Persian
                    |--------------------------------------------------------------------------
                    */

                    Forms\Components\Tabs\Tab::make('فارسی')
                        ->icon('heroicon-o-language')
                        ->schema([

                            Forms\Components\TextInput::make('name')
                                ->label('نام و نام خانوادگی فارسی')
                                ->required()
                                ->maxLength(255),

                            Forms\Components\TextInput::make(
                                'specialty_fa'
                            )
                                ->label('تخصص پزشک')
                                ->maxLength(255),

                            Forms\Components\TextInput::make(
                                'degree_fa'
                            )
                                ->label('مدرک تحصیلی')
                                ->maxLength(255),

                            Forms\Components\Textarea::make('bio_fa')
                                ->label('بیوگرافی فارسی')
                                ->rows(5)
                                ->columnSpanFull(),

                            Forms\Components\Textarea::make(
                                'education_fa'
                            )
                                ->label('سوابق تحصیلی')
                                ->rows(4)
                                ->columnSpanFull(),

                            Forms\Components\Textarea::make(
                                'experience_fa'
                            )
                                ->label('سوابق کاری')
                                ->rows(4)
                                ->columnSpanFull(),

                            Forms\Components\Textarea::make(
                                'certifications_fa'
                            )
                                ->label('مدارک، گواهینامه‌ها و افتخارات')
                                ->rows(4)
                                ->columnSpanFull(),

                        ])
                        ->columns(2),

                    /*
                    |--------------------------------------------------------------------------
                    | English
                    |--------------------------------------------------------------------------
                    */

                    Forms\Components\Tabs\Tab::make('English')
                        ->icon('heroicon-o-language')
                        ->schema([

                            Forms\Components\TextInput::make('name_en')
                                ->label('Doctor Full Name')
                                ->maxLength(255)
                                ->live(onBlur: true)
                                ->afterStateUpdated(
                                    function (
                                        ?string $state,
                                        Get $get,
                                        Set $set
                                    ): void {
                                        if (
                                            filled($state) &&
                                            blank($get('slug'))
                                        ) {
                                            $set(
                                                'slug',
                                                Str::slug($state)
                                            );
                                        }
                                    }
                                ),

                            Forms\Components\TextInput::make(
                                'specialty_en'
                            )
                                ->label('Specialty')
                                ->maxLength(255),

                            Forms\Components\TextInput::make(
                                'degree_en'
                            )
                                ->label('Academic Degree')
                                ->maxLength(255),

                            Forms\Components\Textarea::make('bio_en')
                                ->label('Biography')
                                ->rows(5)
                                ->columnSpanFull(),

                            Forms\Components\Textarea::make(
                                'education_en'
                            )
                                ->label('Education')
                                ->rows(4)
                                ->columnSpanFull(),

                            Forms\Components\Textarea::make(
                                'experience_en'
                            )
                                ->label('Work Experience')
                                ->rows(4)
                                ->columnSpanFull(),

                            Forms\Components\Textarea::make(
                                'certifications_en'
                            )
                                ->label('Certifications and Awards')
                                ->rows(4)
                                ->columnSpanFull(),

                        ])
                        ->columns(2),

                ])
                ->activeTab(1)
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Doctor Services
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make(
                'خدمات قابل ارائه توسط پزشک'
            )
                ->description(
                    'قیمت خدمات در بخش خدمات تعیین می‌شود. '
                    . 'برای پزشکان تعرفه جداگانه نداریم.'
                )
                ->schema([

                    Forms\Components\Repeater::make('staffServices')
                        ->label('خدمات پزشک')
                        ->relationship()
                        ->schema([

                            Forms\Components\Select::make('service_id')
                                ->label('خدمت')
                                ->options(
                                    fn (): array => Service::query()
                                        ->where('is_active', true)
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
                                ->required()
                                ->live()
                                ->afterStateUpdated(
                                    function ($state, Set $set): void {
                                        if (!$state) {
                                            return;
                                        }

                                        $duration = Service::query()
                                            ->whereKey($state)
                                            ->value('duration');

                                        if ($duration) {
                                            $set(
                                                'duration',
                                                (int) $duration
                                            );
                                        }
                                    }
                                ),

                            Forms\Components\TextInput::make('duration')
                                ->label('مدت زمان (دقیقه)')
                                ->numeric()
                                ->minValue(1)
                                ->required()
                                ->default(60),

                            Forms\Components\Toggle::make('is_active')
                                ->label('فعال')
                                ->default(true),

                        ])
                        ->columns(3)
                        ->defaultItems(0)
                        ->addActionLabel('افزودن خدمت')
                        ->collapsible()
                        ->reorderable(false),

                ])
                ->collapsible()
                ->columnSpanFull(),

            /*
            |--------------------------------------------------------------------------
            | Schedules
            |--------------------------------------------------------------------------
            */

            Forms\Components\Section::make('برنامه کاری پزشک')
                ->schema([

                    Forms\Components\Repeater::make('schedules')
                        ->relationship()
                        ->schema([

                            Forms\Components\Select::make('day_of_week')
                                ->label('روز هفته')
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

            Forms\Components\Section::make('استراحت‌های پزشک')
                ->schema([

                    Forms\Components\Repeater::make('breaks')
                        ->relationship()
                        ->schema([

                            Forms\Components\Select::make('day_of_week')
                                ->label('روز هفته')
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

            Forms\Components\Section::make('مرخصی‌های پزشک')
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
    | Doctors Table
    |--------------------------------------------------------------------------
    */

    public static function table(Table $table): Table
    {
        return $table
            ->columns([

                Tables\Columns\TextColumn::make('id')
                    ->label('شناسه')
                    ->sortable(),

                Tables\Columns\ImageColumn::make('avatar')
                    ->label('تصویر')
                    ->disk('api_public')
                    ->circular()
                    ->size(55),

                Tables\Columns\TextColumn::make('name')
                    ->label('نام پزشک')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('name_en')
                    ->label('نام انگلیسی')
                    ->searchable(),

                Tables\Columns\TextColumn::make('specialty_fa')
                    ->label('تخصص')
                    ->searchable(),

                Tables\Columns\TextColumn::make(
                    'medical_license_number'
                )
                    ->label('شماره نظام پزشکی'),

                Tables\Columns\TextColumn::make('experience_years')
                    ->label('سابقه')
                    ->suffix(' سال'),

                Tables\Columns\TextColumn::make('staffServices_count')
                    ->label('تعداد خدمات')
                    ->counts('staffServices'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('فعال')
                    ->boolean(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاریخ ثبت')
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

            ])
            ->bulkActions([])
            ->defaultSort('id', 'desc');
    }

    /*
    |--------------------------------------------------------------------------
    | Resource Pages
    |--------------------------------------------------------------------------
    */

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDoctors::route('/'),
            'create' => Pages\CreateDoctor::route('/create'),
            'edit' => Pages\EditDoctor::route('/{record}/edit'),
        ];
    }
}
