<?php

namespace App\Filament\Resources\DoctorResource\Pages;

use App\Filament\Resources\DoctorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDoctor extends CreateRecord
{
    protected static string $resource = DoctorResource::class;

    /*
    |--------------------------------------------------------------------------
    | Set Doctor Role Before Creating
    |--------------------------------------------------------------------------
    */

    protected function mutateFormDataBeforeCreate(
        array $data
    ): array {
        // Always create a doctor, never ordinary staff.
        $data['role'] = 'doctor';

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | Redirect After Creation
    |--------------------------------------------------------------------------
    */

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /*
    |--------------------------------------------------------------------------
    | Success Notification
    |--------------------------------------------------------------------------
    */

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'پزشک با موفقیت ثبت شد.';
    }
}
