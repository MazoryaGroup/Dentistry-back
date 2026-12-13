<?php

namespace App\Filament\Resources\TreatmentPlanResource\Pages;

use App\Filament\Resources\TreatmentPlanResource;
use App\Services\BookingService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateTreatmentPlan extends CreateRecord
{
    protected static string $resource =
        TreatmentPlanResource::class;

    /*
    |--------------------------------------------------------------------------
    | Database Transaction
    |--------------------------------------------------------------------------
    |
    | Treatment plan, items and appointments must either
    | all be saved or all be rolled back.
    |
    */

    protected ?bool $hasDatabaseTransactions = true;

    /*
    |--------------------------------------------------------------------------
    | Create Appointments
    |--------------------------------------------------------------------------
    */

    protected function afterCreate(): void
    {
        $plan = $this->record->load('items');

        // Draft plans do not create appointments.
        if ($plan->status !== 'active') {
            return;
        }

        $bookingService = app(BookingService::class);

        foreach ($plan->items as $item) {

            /*
            |--------------------------------------------------------------------------
            | Skip Finished Or Cancelled Stages
            |--------------------------------------------------------------------------
            */

            if (in_array($item->status, [
                'cancelled',
                'completed',
            ], true)) {
                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Agreed Price
            |--------------------------------------------------------------------------
            |
            | estimated_cost is stored in Toman.
            | This amount becomes the agreed stage price.
            |
            */

            if ($item->service_id) {

                if (
                    $item->estimated_cost === null ||
                    !is_numeric($item->estimated_cost) ||
                    !is_finite((float) $item->estimated_cost) ||
                    (float) $item->estimated_cost <= 0
                ) {
                    throw ValidationException::withMessages([
                        'items' =>
                            "مبلغ توافقی مرحله «{$item->title}» باید بیشتر از صفر باشد.",
                    ]);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Appointment Date
            |--------------------------------------------------------------------------
            |
            | The existing form currently uses started_at
            | as the planned appointment date and time.
            |
            | A stage without a date remains part of the
            | treatment plan, but no booking is created yet.
            |
            */

            if (!$item->started_at) {
                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Prevent Duplicate Booking
            |--------------------------------------------------------------------------
            */

            if ($item->bookingServices()->exists()) {
                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Service
            |--------------------------------------------------------------------------
            */

            if (!$item->service_id) {
                throw ValidationException::withMessages([
                    'items' =>
                        "برای مرحله «{$item->title}» باید خدمت انتخاب شود.",
                ]);
            }

            $agreedPrice = round(
                (float) $item->estimated_cost,
                2
            );

            if ($agreedPrice <= 0) {
                throw ValidationException::withMessages([
                    'items' =>
                        "قیمت توافقی مرحله «{$item->title}» معتبر نیست.",
                ]);
            }

            $appointmentDate = $item->started_at
                ->format('Y-m-d');

            $appointmentTime = $item->started_at
                ->format('H:i');

            /*
            |--------------------------------------------------------------------------
            | Create Booking Using Existing System
            |--------------------------------------------------------------------------
            |
            | BookingService performs:
            | - Staff availability validation
            | - Schedule conflict validation
            | - Service validation
            | - Appointment time validation
            |
            | The newly created booking is still inside
            | the parent database transaction.
            |
            */

            $booking = $bookingService->createBooking(
                clientId: (int) $plan->client_id,
                date: $appointmentDate,
                services: [
                    [
                        'service_id' => (int) $item->service_id,
                        'staff_id' => (int) $plan->staff_id,
                        'start_time' => $appointmentTime,
                    ],
                ],
                notes: "Treatment Plan #{$plan->id} - Step #{$item->id}"
            );

            /*
            |--------------------------------------------------------------------------
            | Get Booked Service
            |--------------------------------------------------------------------------
            */

            $bookingItem = $booking->bookingServices()
                ->where('service_id', $item->service_id)
                ->firstOrFail();

            /*
            |--------------------------------------------------------------------------
            | Preserve Fixed Deposit
            |--------------------------------------------------------------------------
            |
            | The deposit comes from the service pricing
            | configuration at booking creation.
            |
            | It is never recalculated using USD.
            |
            */

            $fixedDeposit = round(
                (float) $bookingItem->deposit_amount,
                2
            );

            if ($fixedDeposit < 0) {
                throw ValidationException::withMessages([
                    'items' =>
                        "بیعانه مرحله «{$item->title}» معتبر نیست.",
                ]);
            }

            if ($agreedPrice < $fixedDeposit) {
                throw ValidationException::withMessages([
                    'items' =>
                        "مبلغ توافقی مرحله «{$item->title}» نمی‌تواند کمتر از بیعانه ثابت خدمت باشد.",
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Reject Incorrect Free Booking State
            |--------------------------------------------------------------------------
            |
            | A paid treatment stage must not become
            | a free confirmed booking because the
            | current service price was configured as zero.
            |
            */

            if ((float) $booking->total_amount <= 0) {
                throw ValidationException::withMessages([
                    'items' =>
                        "قیمت فعلی خدمت «{$item->title}» معتبر نیست. ابتدا تنظیمات قیمت خدمت را اصلاح کنید.",
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Agreed Stage Price
            |--------------------------------------------------------------------------
            |
            | Do not use the current USD service price as
            | the final amount for this treatment session.
            |
            | Save the agreed stage price on the actual
            | booked service snapshot.
            |
            */

            $bookingItem->update([
                'price' => $agreedPrice,
                'treatment_plan_item_id' => $item->id,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Lock Booking Financial Amounts
            |--------------------------------------------------------------------------
            |
            | No discount or referral is applied in this
            | treatment plan booking flow.
            |
            | Later USD rate changes update services.price,
            | but must not change these booking values.
            |
            */

            $booking->update([
                'subtotal' => $agreedPrice,
                'discount_amount' => 0,
                'total_amount' => $agreedPrice,
                'deposit_amount' => $fixedDeposit,
            ]);
        }
    }
}
