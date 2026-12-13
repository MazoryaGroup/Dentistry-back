<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HomeHeroResource\Pages;
use App\Models\HomeHero;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

class HomeHeroResource extends Resource
{
    protected static ?string $model = HomeHero::class;

    protected static ?string $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationLabel = 'خانه';

    protected static ?string $modelLabel = 'Hero';

    protected static ?string $pluralModelLabel = 'Hero';

    protected static ?int $navigationSort = 1;

    /**
     * Form
     */
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('ویدئوی صفحه اصلی')
                    ->description('ویدئوی بخش Hero صفحه اصلی سایت را از این قسمت مدیریت کنید.')
                    ->schema([
                        Forms\Components\FileUpload::make('video')
                            ->label('Hero Video')
                            ->disk('api_public')
                            ->directory('hero')
                            ->visibility('public')
                            ->acceptedFileTypes([
                                'video/mp4',
                                'video/webm',
                            ])
                            ->maxFiles(1)
                            ->maxSize(212000)
                            ->downloadable()
                            ->openable()
                            ->nullable()
                            ->helperText(
                                'فرمت‌های مجاز: MP4 و WebM — حداکثر حجم: 200MB'
                            )
                            ->columnSpanFull(),
                    ])
                    ->columns(1),
            ]);
    }

    /**
     * Singleton Hero Page
     *
     * Only one Hero record is editable.
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\EditHomeHero::route('/'),
        ];
    }

    /**
     * Disable creating additional Hero records.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Prevent deleting the Hero record.
     */
    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
