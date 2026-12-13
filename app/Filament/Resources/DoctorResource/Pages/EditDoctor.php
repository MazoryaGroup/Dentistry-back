<?php

namespace App\Filament\Resources\DoctorResource\Pages;

use App\Filament\Resources\DoctorResource;
use App\Models\Staff;
use Filament\Resources\Pages\EditRecord;

class EditDoctor extends EditRecord
{
    protected static string $resource = DoctorResource::class;

    /*
    |--------------------------------------------------------------------------
    | Verify Doctor Record
    |--------------------------------------------------------------------------
    */

    protected function beforeFill(): void
    {
        $record = $this->getRecord();

        // Prevent editing ordinary personnel through this page.
        if (
            !($record instanceof Staff) ||
            !$record->isDoctor()
        ) {
            abort(404);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Protect Doctor Role
    |--------------------------------------------------------------------------
    */

    protected function mutateFormDataBeforeSave(
        array $data
    ): array {
        // The record must always remain a doctor.
        $data['role'] = 'doctor';

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | Redirect After Saving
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

    protected function getSavedNotificationTitle(): ?string
    {
        return 'اطلاعات پزشک با موفقیت ذخیره شد.';
    }
}
