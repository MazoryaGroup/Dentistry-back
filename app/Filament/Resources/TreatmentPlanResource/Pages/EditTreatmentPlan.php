<?php

namespace App\Filament\Resources\TreatmentPlanResource\Pages;

use App\Filament\Resources\TreatmentPlanResource;
use App\Services\BookingService;
use Filament\Resources\Pages\EditRecord;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class EditTreatmentPlan extends EditRecord
{
    protected static string $resource = TreatmentPlanResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    private array $originalItemsBeforeSave = [];
    private string $originalPlanStatus = 'draft';
    private ?int $originalClientId = null;
    private ?int $originalStaffId = null;
    private array $newBookingIds = [];
    private array $rescheduledBookingIds = [];

    protected function getHeaderActions(): array
    {
        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | Snapshot Before Saving
    |--------------------------------------------------------------------------
    */

    protected function beforeSave(): void
    {
        $plan = $this->getRecord();

        $this->originalClientId = (int) $plan->client_id;
        $this->originalStaffId = (int) $plan->staff_id;
        $this->originalPlanStatus = (string) $plan->status;

        $this->originalItemsBeforeSave = [];
        $this->newBookingIds = [];
        $this->rescheduledBookingIds = [];

        foreach ($plan->items()->with('bookingServices')->get() as $item) {
            $this->originalItemsBeforeSave[(int) $item->id] = [
                'service_id' => $item->service_id === null
                    ? null
                    : (int) $item->service_id,

                'estimated_cost' => $item->estimated_cost === null
                    ? null
                    : (string) $item->estimated_cost,

                'has_booking' => $item->bookingServices->isNotEmpty(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Sync Treatment Plan Appointments
    |--------------------------------------------------------------------------
    */

    protected function afterSave(): void
    {
        $plan = $this->getRecord()->fresh(['items']);

        if (! $plan) {
            throw ValidationException::withMessages([
                'items' => 'طرح درمان پیدا نشد.',
            ]);
        }

        Log::info('Treatment plan appointment sync started', [
            'plan_id' => $plan->id,
            'status' => $plan->status,
            'items_count' => $plan->items->count(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Protect Approved Plans
        |--------------------------------------------------------------------------
        */

        if (
            $this->originalPlanStatus !== 'draft' &&
            $plan->status === 'draft'
        ) {
            $this->fail(
                'طرح درمان تأییدشده را نمی‌توان به پیش‌نویس برگرداند.'
            );
        }

        $wasLockedPlan = in_array(
            $this->originalPlanStatus,
            ['active', 'completed', 'cancelled'],
            true
        );

        $hadBookings = collect($this->originalItemsBeforeSave)
            ->contains(
                fn (array $original) => $original['has_booking']
            );

        if (
            ($wasLockedPlan || $hadBookings) &&
            (
                (int) $plan->client_id !== $this->originalClientId ||
                (int) $plan->staff_id !== $this->originalStaffId
            )
        ) {
            $this->fail(
                'بیمار یا پزشک طرح درمان تأییدشده/دارای نوبت را نمی‌توان تغییر داد.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Lock Agreed Stage Prices
        |--------------------------------------------------------------------------
        |
        | Once a plan is active, its existing stages must
        | keep their agreed Toman prices.
        |
        | The same restriction applies to booked stages.
        |
        */

        foreach ($this->originalItemsBeforeSave as $itemId => $original) {

            $locked = $wasLockedPlan || $original['has_booking'];

            if (! $locked) {
                continue;
            }

            $item = $plan->items->firstWhere('id', $itemId);

            if (! $item) {
                $this->fail(
                    'مرحله طرح درمان تأییدشده یا دارای نوبت را نمی‌توان حذف کرد.'
                );
            }

            $currentServiceId = $item->service_id === null
                ? null
                : (int) $item->service_id;

            if ($currentServiceId !== $original['service_id']) {
                $this->fail(
                    "خدمت مرحله «{$item->title}» پس از تأیید قابل تغییر نیست."
                );
            }

            $oldCost = $original['estimated_cost'];
            $newCost = $item->estimated_cost;

            if (
                ($oldCost === null) !== ($newCost === null) ||
                (
                    $oldCost !== null &&
                    abs(
                        (float) $oldCost - (float) $newCost
                    ) > 0.001
                )
            ) {
                $this->fail(
                    "مبلغ توافقی مرحله «{$item->title}» قفل شده است و تغییر نمی‌کند."
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Draft / Cancelled Plans
        |--------------------------------------------------------------------------
        */

        if (in_array($plan->status, ['draft', 'cancelled'], true)) {

            if ($this->hasLiveAppointments($plan)) {
                $this->fail(
                    'ابتدا نوبت‌های فعال را از بخش رزروها تعیین‌تکلیف کنید.'
                );
            }

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Completed Plans
        |--------------------------------------------------------------------------
        */

        if ($plan->status === 'completed') {

            if ($this->hasLiveAppointments($plan, futureOnly: true)) {
                $this->fail(
                    'این طرح هنوز نوبت آینده دارد؛ ابتدا آن را تعیین‌تکلیف کنید.'
                );
            }

            return;
        }

        if ($plan->status !== 'active') {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Prices Of Newly Approved Stages
        |--------------------------------------------------------------------------
        */

        foreach ($plan->items as $item) {

            if (
                $item->service_id &&
                ! in_array($item->status, ['cancelled'], true) &&
                (
                    $this->originalPlanStatus === 'draft' ||
                    ! array_key_exists(
                        (int) $item->id,
                        $this->originalItemsBeforeSave
                    )
                )
            ) {
                $this->getAgreedPrice($item);
            }
        }

        $bookingService = app(BookingService::class);

        /*
        |--------------------------------------------------------------------------
        | Create Or Reschedule Appointments
        |--------------------------------------------------------------------------
        */

        foreach ($plan->items as $item) {

            $links = $item->bookingServices()
                ->with('booking')
                ->get();

            if (in_array($item->status, [
                'completed',
                'cancelled',
            ], true)) {

                if ($this->hasLiveAppointmentInLinks(
                    $links,
                    futureOnly: true
                )) {
                    $this->fail(
                        "مرحله «{$item->title}» نوبت آینده فعال دارد."
                    );
                }

                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | No Appointment Date
            |--------------------------------------------------------------------------
            */

            if (! $item->started_at) {

                if ($this->hasLiveAppointmentInLinks($links)) {
                    $this->fail(
                        "تاریخ نوبت مرحله «{$item->title}» را خالی نکنید."
                    );
                }

                continue;
            }

            if (! $item->service_id) {
                $this->fail(
                    "برای مرحله «{$item->title}» باید خدمت انتخاب شود."
                );
            }

            $date = $item->started_at->format('Y-m-d');
            $time = $item->started_at->format('H:i');
            $desired = "{$date} {$time}";

            /*
            |--------------------------------------------------------------------------
            | Create New Appointment
            |--------------------------------------------------------------------------
            */

            if ($links->isEmpty()) {

                if (! in_array(
                    $item->status,
                    ['pending', 'in_progress'],
                    true
                )) {
                    continue;
                }

                try {

                    $this->getAgreedPrice($item);

                    $booking = $bookingService->createBooking(
                        clientId: (int) $plan->client_id,
                        date: $date,
                        services: [
                            [
                                'service_id' => (int) $item->service_id,
                                'staff_id' => (int) $plan->staff_id,
                                'start_time' => $time,
                            ],
                        ],
                        notes: "Treatment Plan #{$plan->id} - Step #{$item->id}"
                    );

                    /*
                     * Replace the current service price with
                     * the agreed treatment-plan price.
                     *
                     * This happens inside the same transaction.
                     */
                    $this->lockStageBookingPrice(
                        $booking,
                        $item
                    );

                    $this->newBookingIds[] = (int) $booking->id;

                    Log::info('Treatment plan appointment created', [
                        'plan_id' => $plan->id,
                        'item_id' => $item->id,
                        'booking_id' => $booking->id,
                        'date' => $date,
                        'time' => $time,
                    ]);

                } catch (ValidationException $e) {

                    $message = implode(
                        ' | ',
                        collect($e->errors())->flatten()->all()
                    );

                    $this->fail(
                        "نوبت مرحله «{$item->title}» ثبت نشد: {$message}"
                    );
                }

                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Multiple Visits
            |--------------------------------------------------------------------------
            */

            if ($links->count() > 1) {

                $matches = $links->contains(
                    fn ($link) =>
                        $this->appointmentDateTime($link) === $desired
                );

                if (! $matches) {
                    $this->fail(
                        "مرحله «{$item->title}» چند جلسه دارد؛ تاریخ جلسات را از بخش نوبت‌ها مدیریت کنید."
                    );
                }

                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Existing Appointment
            |--------------------------------------------------------------------------
            */

            $link = $links->first();
            $booking = $link->booking;

            if (! $booking) {
                $this->fail(
                    'رزرو متصل به مرحله درمان پیدا نشد.'
                );
            }

            // Date unchanged: do not touch price or booking.
            if ($this->appointmentDateTime($link) === $desired) {
                continue;
            }

            if (in_array($booking->status, [
                'cancelled',
                'rejected',
                'no_show',
                'completed',
            ], true)) {
                $this->fail(
                    'نوبت لغوشده یا خاتمه‌یافته را نمی‌توان از طرح درمان جابه‌جا کرد.'
                );
            }

            if ($booking->bookingServices()->count() !== 1) {
                $this->fail(
                    'این رزرو چند خدمت دارد؛ تغییر زمان را از بخش نوبت‌ها انجام دهید.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Pending Gateway Payment
            |--------------------------------------------------------------------------
            */

            $hasGatewayInProgress = $booking->payments()
                ->where('status', 'pending')
                ->where(function ($query) {
                    $query
                        ->whereNotNull('authority')
                        ->orWhereNotNull('initiation_token');
                })
                ->exists();

            if ($hasGatewayInProgress) {
                $this->fail(
                    'پرداخت این رزرو هنوز در جریان است؛ فعلاً زمانش را تغییر ندهید.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Reschedule Without Repricing
            |--------------------------------------------------------------------------
            */

            try {

                $bookingService->rescheduleBooking(
                    bookingId: (int) $booking->id,
                    clientId: (int) $plan->client_id,
                    newDate: $date,
                    newStartTime: $time
                );

                $this->rescheduledBookingIds[] = (int) $booking->id;

                Log::info('Treatment plan appointment rescheduled', [
                    'plan_id' => $plan->id,
                    'item_id' => $item->id,
                    'booking_id' => $booking->id,
                    'date' => $date,
                    'time' => $time,
                ]);

            } catch (ValidationException $e) {

                $message = implode(
                    ' | ',
                    collect($e->errors())->flatten()->all()
                );

                $this->fail(
                    "نوبت مرحله «{$item->title}» جابه‌جا نشد: {$message}"
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Success Notification
        |--------------------------------------------------------------------------
        */

        if (
            $this->newBookingIds ||
            $this->rescheduledBookingIds
        ) {

            Notification::make()
                ->title('نوبت‌های طرح درمان همگام شدند')
                ->body(
                    'رزرو جدید: ' . count($this->newBookingIds)
                    . ' | جابه‌جایی: ' . count($this->rescheduledBookingIds)
                    . ' | تأیید نهایی رزروهای مبلغ‌دار پس از پرداخت بیعانه انجام می‌شود.'
                )
                ->success()
                ->send();

        } else {

            Log::info(
                'Treatment plan appointment sync: no booking changes',
                [
                    'plan_id' => $plan->id,
                    'status' => $plan->status,
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Get Locked Treatment Price
    |--------------------------------------------------------------------------
    */

    private function getAgreedPrice($item): float
    {
        $raw = $item->estimated_cost;

        if (
            $raw === null ||
            ! is_numeric($raw) ||
            ! is_finite((float) $raw) ||
            (float) $raw <= 0
        ) {
            $this->fail(
                "مبلغ توافقی مرحله «{$item->title}» باید بیشتر از صفر باشد."
            );
        }

        return round((float) $raw, 2);
    }

    /*
    |--------------------------------------------------------------------------
    | Lock Booking Price From Treatment Plan
    |--------------------------------------------------------------------------
    */

    private function lockStageBookingPrice(
        $booking,
        $item
    ): void {

        $agreedPrice = $this->getAgreedPrice($item);

        $bookingItem = $booking->bookingServices()
            ->firstOrFail();

        $fixedDeposit = round(
            (float) $bookingItem->deposit_amount,
            2
        );

        if (
            $fixedDeposit < 0 ||
            $agreedPrice < $fixedDeposit
        ) {
            $this->fail(
                "مبلغ مرحله «{$item->title}» نمی‌تواند کمتر از بیعانه ثابت باشد."
            );
        }

        if ((float) $booking->total_amount <= 0) {
            $this->fail(
                "قیمت خدمت مرحله «{$item->title}» در تنظیمات خدمات معتبر نیست."
            );
        }

        /*
         * Save agreed price on the booked service.
         */
        $serviceUpdate = [
            'price' => $agreedPrice,
            'treatment_plan_item_id' => (int) $item->id,
        ];

        if (
            Schema::hasColumn(
                'booking_services',
                'final_price'
            )
        ) {
            $serviceUpdate['final_price'] = $agreedPrice;
        }

        $bookingItem->forceFill($serviceUpdate)->save();

        /*
         * Store agreed totals on the booking.
         *
         * Future exchange rate changes must not
         * modify these values.
         */
        $booking->update([
            'subtotal' => $agreedPrice,
            'discount_amount' => 0,
            'total_amount' => $agreedPrice,
            'deposit_amount' => $fixedDeposit,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Appointment Date Helper
    |--------------------------------------------------------------------------
    */

    private function appointmentDateTime($link): string
    {
        $date = $link->booking->booking_date;

        $date = $date instanceof \DateTimeInterface
            ? $date->format('Y-m-d')
            : \Carbon\Carbon::parse($date)->format('Y-m-d');

        return $date . ' ' . substr(
                (string) $link->start_time,
                0,
                5
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Check Active Appointments
    |--------------------------------------------------------------------------
    */

    private function hasLiveAppointments(
        $plan,
        bool $futureOnly = false
    ): bool {

        foreach ($plan->items as $item) {

            $links = $item->bookingServices()
                ->with('booking')
                ->get();

            if (
                $this->hasLiveAppointmentInLinks(
                    $links,
                    $futureOnly
                )
            ) {
                return true;
            }
        }

        return false;
    }

    private function hasLiveAppointmentInLinks(
        $links,
        bool $futureOnly = false
    ): bool {

        foreach ($links as $link) {

            if (
                ! $link->booking ||
                in_array(
                    $link->booking->status,
                    [
                        'cancelled',
                        'rejected',
                        'no_show',
                        'completed',
                    ],
                    true
                )
            ) {
                continue;
            }

            if (! $futureOnly) {
                return true;
            }

            if (
                $this->appointmentDateTime($link) >
                now()->format('Y-m-d H:i')
            ) {
                return true;
            }
        }

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Error
    |--------------------------------------------------------------------------
    */

    private function fail(string $message): never
    {
        Log::warning(
            'Treatment plan appointment sync rejected',
            [
                'plan_id' => $this->getRecord()->getKey(),
                'message' => $message,
            ]
        );

        Notification::make()
            ->title('ثبت یا تغییر نوبت انجام نشد')
            ->body($message)
            ->danger()
            ->persistent()
            ->send();

        throw ValidationException::withMessages([
            'items' => $message,
        ]);
    }
}
