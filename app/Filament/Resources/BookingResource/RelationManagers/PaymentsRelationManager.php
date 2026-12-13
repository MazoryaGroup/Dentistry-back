<?php

namespace App\Filament\Resources\BookingResource\RelationManagers;

use App\Filament\Resources\BookingResource;
use App\Helpers\JalaliHelper;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PosTerminal;
use App\Services\PaymentService;
use App\Services\PosPaymentService;
use App\Services\SmsService;
use App\Services\ZarinPalService;
use Ariaieboy\FilamentJalaliDatetimepicker\Forms\Components\JalaliDateTimePicker;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use RuntimeException;
use Throwable;
use App\Services\RefundService;
use App\Services\ShortPaymentLinkService;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'پرداخت‌ها و تسویه حساب';

    protected static ?string $recordTitleAttribute = 'id';

    protected function booking(): Booking
    {
        return $this->getOwnerRecord();
    }

    protected function remainingAmount(): float
    {
        return (float) app(PaymentService::class)
            ->getBookingRemainingAmount(
                $this->booking()->fresh()
            );
    }

    protected function canSettle(): bool
    {
        $booking = $this->booking()->fresh();

        return $booking !== null
            && $booking->status !== 'cancelled'
            && app(PaymentService::class)
                ->getBookingRemainingAmount($booking) > 0;
    }


    /*
    |--------------------------------------------------------------------------
    | Bank transfer form helpers and access control
    |--------------------------------------------------------------------------
    |
    | Reuse the edit permission of the parent BookingResource. If the clinic
    | requires a separate financial-approval role, apply that permission here.
    */
    protected function canManageBankTransfers(): bool
    {
        return BookingResource::canEdit($this->booking());
    }

    protected function canRegisterBankTransfer(): bool
    {
        if (!$this->canManageBankTransfers() || !$this->canSettle()) {
            return false;
        }

        return !Payment::query()
            ->where('booking_id', $this->booking()->id)
            ->where('payment_method', 'bank_transfer')
            ->where('status', 'pending')
            ->exists();
    }

    protected function canRecordDeposit(): bool
    {
        $booking = $this->booking()->fresh();

        return $booking !== null
            && !in_array($booking->status, ['cancelled', 'completed'], true)
            && (float) $booking->deposit_amount > 0
            && $this->remainingAmount() >= (float) $booking->deposit_amount
            && !Payment::query()
                ->where('booking_id', $booking->id)
                ->where('type', 'deposit')
                ->where('status', 'paid')
                ->exists();
    }

    protected function bankTransferTypes(): array
    {
        $types = ['remaining' => 'واریز بابت مانده حساب'];

        if ($this->canRecordDeposit()) {
            $types = ['deposit' => 'واریز بیعانه'] + $types;
        }

        return $types;
    }

    protected function suggestedBankTransferAmount(?string $type): float
    {
        if ($type === 'deposit' && $this->canRecordDeposit()) {
            return (float) $this->booking()->deposit_amount;
        }

        return $this->remainingAmount();
    }

    protected function canReviewBankTransfer(Payment $payment): bool
    {
        return $this->canManageBankTransfers()
            && (int) $payment->booking_id === (int) $this->booking()->id
            && $payment->payment_method === 'bank_transfer'
            && $payment->status === 'pending';
    }

    protected function canAccessBankReceipt(Payment $payment): bool
    {
        return $this->canManageBankTransfers()
            && (int) $payment->booking_id === (int) $this->booking()->id
            && $payment->payment_method === 'bank_transfer'
            && !empty($payment->bank_receipt_path);
    }

    /**
     * Check if an existing ZarinPal link
     * can still be shown or sent.
     *
     * This validates local state only.
     * It does not query the gateway.
     */
    protected function validateOnlinePayment(
        Payment $payment
    ): Booking {

        $payment = $payment->fresh();

        if (
            !$payment
            || $payment->type !== 'remaining'
            || $payment->payment_method !== 'online'
            || $payment->gateway !== 'zarinpal'
            || $payment->status !== 'pending'
            || empty($payment->authority)
            || !empty($payment->initiation_token)
        ) {
            throw new RuntimeException(
                'این پرداخت آنلاین در وضعیت قابل استفاده نیست.'
            );
        }

        $booking = $payment->booking?->fresh();

        if (!$booking || $booking->status === 'cancelled') {
            throw new RuntimeException(
                'رزرو لغو شده یا پیدا نشد.'
            );
        }

        if ((int) $payment->client_id !== (int) $booking->client_id) {
            throw new RuntimeException(
                'مشتری پرداخت با مشتری رزرو مطابقت ندارد.'
            );
        }

        $remaining = (float) app(PaymentService::class)
            ->getBookingRemainingAmount($booking);

        if ($remaining <= 0) {
            throw new RuntimeException(
                'مانده قابل پرداختی وجود ندارد.'
            );
        }

        if (abs((float) $payment->amount - $remaining) > 0.001) {
            throw new RuntimeException(
                'مبلغ لینک پرداخت با مانده فعلی رزرو مطابقت ندارد.'
            );
        }

        return $booking;
    }

    /**
     * Rebuild the gateway URL from the saved Authority.
     *
     * IMPORTANT:
     * ZarinPalService::getPaymentUrl() must use the
     * same sandbox/production environment as requestPayment().
     */
    protected function paymentUrl(Payment $payment): string
    {
        return app(ZarinPalService::class)
            ->getPaymentUrl((string) $payment->authority);
    }

    protected function paymentLinkAvailable(Payment $payment): bool
    {
        return $payment->type === 'remaining'
            && $payment->payment_method === 'online'
            && $payment->gateway === 'zarinpal'
            && $payment->status === 'pending'
            && !empty($payment->authority);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('پرداخت‌ها و تسویه حساب')

            ->description(function (): HtmlString {

                $booking = $this->booking()->fresh();

                $paymentService = app(PaymentService::class);

                $remaining = (float) $paymentService
                    ->getBookingRemainingAmount($booking);

                $subtotal = (float) $booking->subtotal;
                $discountAmount = (float) $booking->discount_amount;
                $hasDiscount = $discountAmount > 0;
                $total = (float) $booking->total_amount;

                $grossPaid = (float) Payment::query()
                    ->where('booking_id', $booking->id)
                    ->where('status', 'paid')
                    ->whereIn('type', ['deposit', 'remaining'])
                    ->sum('amount');

                $refunded = (float) Payment::query()
                    ->where('booking_id', $booking->id)
                    ->where('type', 'refund')
                    ->whereIn('status', ['paid', 'refunded'])
                    ->sum('amount');

                $netPaid = max(0, $grossPaid - $refunded);
                $overpaid = max(0, $netPaid - $total);

                $format = fn ($amount): string =>
                    number_format((float) $amount) . ' تومان';

                $discountBadge = $hasDiscount
                    ? '<span style="display:inline-block;padding:4px 10px;border-radius:8px;background:#dcfce7;color:#166534;font-weight:700">دارای تخفیف</span>'
                    : '<span style="display:inline-block;padding:4px 10px;border-radius:8px;background:#f3f4f6;color:#6b7280;font-weight:700">بدون تخفیف</span>';

                return new HtmlString(
                    '<div style="display:flex;gap:18px 25px;flex-wrap:wrap;align-items:center;padding:15px 0;direction:rtl">'
                    . '<div><strong>شماره رزرو:</strong> #' . (int) $booking->id . '</div>'
                    . '<div><strong>جمع خدمات:</strong> ' . $format($subtotal) . '</div>'
                    . '<div><strong>وضعیت تخفیف:</strong> ' . $discountBadge . '</div>'
                    . '<div><strong>مبلغ تخفیف:</strong> '
                    . '<span style="font-weight:700;color:' . ($hasDiscount ? '#15803d' : '#6b7280') . '">'
                    . $format($discountAmount) . '</span></div>'
                    . '<div><strong>مبلغ نهایی:</strong> ' . $format($total) . '</div>'
                    . '<div><strong>پرداخت خالص:</strong> ' . $format($netPaid) . '</div>'
                    . '<div><strong>مانده بدهی:</strong> ' . $format($remaining) . '</div>'
                    . '<div><strong>اضافه‌پرداخت:</strong> '
                    . '<span style="font-weight:bold;color:#d97706">'
                    . $format($overpaid) . '</span></div>'
                    . '</div>'
                );
            })

            ->columns([

                Tables\Columns\TextColumn::make('id')
                    ->label('#')
                    ->sortable(),

                Tables\Columns\TextColumn::make('client.name')
                    ->label('مشتری'),

                Tables\Columns\TextColumn::make('amount')
                    ->label('مبلغ')
                    ->numeric(decimalPlaces: 0)
                    ->suffix(' تومان'),

                Tables\Columns\TextColumn::make('type')
                    ->label('نوع پرداخت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'deposit' => 'بیعانه',
                        'remaining' => 'تسویه',
                        'refund' => 'بازپرداخت',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('payment_method')
                    ->label('روش پرداخت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'cash' => 'نقدی',
                        'pos' => 'کارت‌خوان',
                        'online' => 'آنلاین',
                        'bank_transfer' => 'واریز بانکی',
                        default => $state ?: '-',
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'در انتظار',
                        'paid' => 'پرداخت‌شده',
                        'failed' => 'ناموفق',
                        'refunded' => 'بازپرداخت‌شده',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'paid' => 'success',
                        'pending' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('reference_number')
                    ->label('شماره پیگیری')
                    ->placeholder('-'),

                Tables\Columns\IconColumn::make('bank_receipt_path')
                    ->label('فیش بانکی')
                    ->boolean()
                    ->state(fn (Payment $record): bool =>
                        $record->payment_method === 'bank_transfer'
                        && !empty($record->bank_receipt_path)
                    ),

                Tables\Columns\TextColumn::make('bank_transferred_at')
                    ->label('تاریخ واریز بانکی')
                    ->formatStateUsing(fn ($state) => $state
                        ? JalaliHelper::dateTime($state, 'Y/m/d H:i')
                        : '-'
                    )
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('paid_at')
                    ->label('زمان پرداخت')
                    ->formatStateUsing(
                        fn ($state) => $state
                            ? JalaliHelper::dateTime(
                                $state,
                                'Y/m/d H:i'
                            )
                            : '-'
                    ),
            ])

            ->headerActions([

                /*
                |--------------------------------------------------------------------------
                | Bank transfer with private receipt upload
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('registerBankTransfer')
                    ->label('ثبت واریز بانکی')
                    ->icon('heroicon-o-building-library')
                    ->color('primary')
                    ->visible(fn (): bool => $this->canRegisterBankTransfer())
                    ->form([
                        Forms\Components\Placeholder::make('remaining_bank')
                            ->label('مانده بدهی فعلی')
                            ->content(fn () =>
                                number_format($this->remainingAmount()) . ' تومان'
                            ),

                        Forms\Components\Select::make('type')
                            ->label('نوع واریز')
                            ->options(fn (): array => $this->bankTransferTypes())
                            ->default('remaining')
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                                $set('amount', $this->suggestedBankTransferAmount($state));
                            })
                            ->required(),

                        Forms\Components\TextInput::make('amount')
                            ->label('مبلغ واقعی واریزشده')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(9999999999.99)
                            ->suffix('تومان')
                            ->default(fn (): float => $this->remainingAmount())
                            ->helperText('برای واریز مانده حساب می‌توانید مبلغ کمتر از بدهی را هم ثبت کنید.')
                            ->required(),

                        Forms\Components\TextInput::make('reference_number')
                            ->label('شماره پیگیری / ارجاع بانکی')
                            ->maxLength(255)
                            ->required(),

                        JalaliDateTimePicker::make('bank_transferred_at')
                            ->label('تاریخ و ساعت واقعی واریز')
                            ->displayFormat('Y/m/d H:i')
                            ->seconds(false)
                            ->native(false)
                            ->default(now())
                            ->required(),

                        Forms\Components\FileUpload::make('bank_receipt_path')
                            ->label('تصویر یا PDF فیش بانکی')
                            ->disk('local')
                            ->directory('bank-receipts')
                            ->visibility('private')
                            ->acceptedFileTypes([
                                'image/jpeg',
                                'image/png',
                                'application/pdf',
                            ])
                            ->maxSize(5120)
                            ->previewable(false)
                            ->openable(false)
                            ->downloadable(false)
                            ->helperText('JPG، PNG یا PDF، حداکثر ۵ مگابایت؛ فایل در فضای خصوصی نگهداری می‌شود.')
                            ->required(),

                        Forms\Components\Textarea::make('bank_transfer_note')
                            ->label('توضیحات تکمیلی (اختیاری)')
                            ->rows(3)
                            ->maxLength(1000),
                    ])
                    ->modalHeading('ثبت فیش واریز بانکی')
                    ->modalDescription(
                        'فیش ابتدا در انتظار تأیید مالی ذخیره می‌شود و تا تأیید، بدهی بیمار کاهش پیدا نمی‌کند.'
                    )
                    ->modalSubmitActionLabel('ثبت فیش برای بررسی')
                    ->modalWidth('lg')
                    ->action(function (array $data): void {
                        try {
                            abort_unless($this->canRegisterBankTransfer(), 403);

                            $payment = app(PaymentService::class)
                                ->registerBankTransfer(
                                    booking: $this->booking(),
                                    type: (string) $data['type'],
                                    amount: (float) $data['amount'],
                                    referenceNumber: trim((string) $data['reference_number']),
                                    receiptPath: (string) $data['bank_receipt_path'],
                                    transferredAt: (string) $data['bank_transferred_at'],
                                    note: isset($data['bank_transfer_note'])
                                        ? trim((string) $data['bank_transfer_note'])
                                        : null,
                                    createdBy: auth()->id()
                                );

                            Notification::make()
                                ->title('فیش بانکی ثبت شد')
                                ->body('پرداخت #' . $payment->id . ' در انتظار بررسی مالی است.')
                                ->success()
                                ->send();
                        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                            throw $e;
                        } catch (Throwable $e) {
                            report($e);

                            Notification::make()
                                ->title('خطا در ثبت واریز بانکی')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                /*
                |--------------------------------------------------------------------------
                | Cash settlement
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('settleCash')
                    ->label('تسویه نقدی')
                    ->icon('heroicon-o-banknotes')
                    ->color('primary')
                    ->visible(fn () => $this->canSettle())

                    ->form([
                        Forms\Components\Placeholder::make('remaining')
                            ->label('مبلغ قابل تسویه')
                            ->content(fn () =>
                                number_format($this->remainingAmount())
                                . ' تومان'
                            ),

                        Forms\Components\Placeholder::make('method')
                            ->label('روش پرداخت')
                            ->content('نقدی'),
                    ])

                    ->requiresConfirmation()
                    ->modalHeading('تأیید تسویه نقدی')
                    ->modalDescription(
                        'فقط پس از دریافت وجه نقد، پرداخت را تأیید کنید.'
                    )
                    ->modalSubmitActionLabel('تأیید دریافت وجه')

                    ->action(function () {

                        try {

                            $payment = app(PaymentService::class)
                                ->settleRemainingByCash(
                                    booking: $this->booking(),
                                    createdBy: auth()->id()
                                );

                            Notification::make()
                                ->title('تسویه نقدی ثبت شد')
                                ->body(
                                    'مبلغ ' .
                                    number_format((float) $payment->amount) .
                                    ' تومان تسویه شد.'
                                )
                                ->success()
                                ->send();

                        } catch (Throwable $e) {

                            report($e);

                            Notification::make()
                                ->title('خطا در تسویه نقدی')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                /*
                |--------------------------------------------------------------------------
                | Manual POS settlement
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('settlePos')
                    ->label('تسویه با کارت‌خوان')
                    ->icon('heroicon-o-credit-card')
                    ->color('primary')
                    ->visible(fn () => $this->canSettle())

                    ->form([

                        Forms\Components\Placeholder::make('remaining_pos')
                            ->label('مبلغ قابل تسویه')
                            ->content(fn () =>
                                number_format($this->remainingAmount())
                                . ' تومان'
                            ),

                        Forms\Components\Select::make('pos_terminal_id')
                            ->label('دستگاه کارت‌خوان')
                            ->options(fn () =>
                            PosTerminal::query()
                                ->where('is_active', true)
                                ->where('connection_type', 'manual')
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->toArray()
                            )
                            ->searchable()
                            ->required(),

                        Forms\Components\TextInput::make('reference_number')
                            ->label('شماره پیگیری تراکنش')
                            ->placeholder('شماره پیگیری روی رسید کارت‌خوان')
                            ->required()
                            ->maxLength(100),
                    ])

                    ->requiresConfirmation()
                    ->modalHeading('تأیید تسویه با کارت‌خوان')
                    ->modalDescription(
                        'فقط پس از دریافت وجه و تأیید تراکنش موفق روی کارت‌خوان، پرداخت را ثبت کنید.'
                    )
                    ->modalSubmitActionLabel('ثبت پرداخت کارت‌خوان')

                    ->action(function (array $data) {

                        try {

                            $payment = app(PaymentService::class)
                                ->settleRemainingByPos(
                                    booking: $this->booking(),
                                    terminalId: (int) $data['pos_terminal_id'],
                                    referenceNumber: trim(
                                        (string) $data['reference_number']
                                    ),
                                    createdBy: auth()->id()
                                );

                            Notification::make()
                                ->title('پرداخت کارت‌خوان ثبت شد')
                                ->body(
                                    'مبلغ ' .
                                    number_format((float) $payment->amount) .
                                    ' تومان تسویه شد.'
                                )
                                ->success()
                                ->send();

                        } catch (Throwable $e) {

                            report($e);

                            Notification::make()
                                ->title('خطا در پرداخت کارت‌خوان')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                /*
                |--------------------------------------------------------------------------
                | ZarinPal payment link + automatic SMS
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('onlinePaymentLink')
                    ->label('لینک پرداخت آنلاین')
                    ->icon('heroicon-o-link')
                    ->color('primary')
                    ->visible(fn () => $this->canSettle())

                    ->form([

                        Forms\Components\Placeholder::make('online_amount')
                            ->label('مبلغ قابل پرداخت')
                            ->content(fn () =>
                                number_format($this->remainingAmount())
                                . ' تومان'
                            ),

                        Forms\Components\Placeholder::make('gateway')
                            ->label('درگاه پرداخت')
                            ->content('زرین‌پال'),
                    ])

                    ->modalHeading('ایجاد لینک پرداخت زرین‌پال')
                    ->modalDescription(
                        'پس از ایجاد لینک، در صورت فعال بودن قالب SMS.ir، لینک برای مشتری پیامک می‌شود.'
                    )
                    ->modalSubmitActionLabel('ایجاد لینک پرداخت')

                    ->action(function () {

                        $paymentService = app(PaymentService::class);
                        $payment = null;
                        $authority = null;

                        try {

                            $booking = $this->booking()->fresh();

                            if ($booking->status === 'cancelled') {
                                throw new RuntimeException(
                                    'رزرو لغو شده است.'
                                );
                            }

                            $client = $booking->client;

                            if (!$client) {
                                throw new RuntimeException(
                                    'مشتری رزرو پیدا نشد.'
                                );
                            }

                            /*
                            | 1. Reserve payment initiation
                            */

                            $reservation = $paymentService
                                ->reserveRemainingPaymentInitiation(
                                    $booking,
                                    $client
                                );

                            $payment = $reservation['payment'];
                            $token = $reservation['token'];

                            /*
                            | 2. Request payment from ZarinPal
                            */

                            $paymentData = app(ZarinPalService::class)
                                ->requestPayment(
                                    amount: (float) $payment->amount,
                                    callbackUrl: config(
                                        'services.zarinpal.callback_url'
                                    ),
                                    description:
                                    ' booking remaining payment #'
                                    . $booking->id,
                                    email: $client->email,
                                    mobile: $client->phone
                                );

                            $authority = trim(
                                (string) ($paymentData['authority'] ?? '')
                            );

                            $paymentUrl = trim(
                                (string) ($paymentData['payment_url'] ?? '')
                            );

                            if ($authority === '' || $paymentUrl === '') {
                                throw new RuntimeException(
                                    'زرین‌پال اطلاعات معتبر پرداخت برنگرداند.'
                                );
                            }

                            /*
                            | 3. Save Authority
                            */

                            $payment = $paymentService
                                ->completeRemainingPaymentInitiation(
                                    payment: $payment,
                                    token: $token,
                                    authority: $authority
                                );
                            $shortPaymentUrl = app(ShortPaymentLinkService::class)
                                ->getOrCreate($payment);

                            /*
                            | 4. Send SMS independently
                            */

                            $smsSent = false;
                            $smsError = null;

                            try {

                                $templateId = (int) config(
                                    'services.smsir.templates.payment_link'
                                );

                                if ($templateId <= 0) {
                                    throw new RuntimeException(
                                        'قالب پیامکی هنوز تنظیم نشده است.'
                                    );
                                }

                                app(SmsService::class)
                                    ->sendPaymentLink(
                                        booking: $booking,
                                        paymentUrl: $shortPaymentUrl
                                    );

                                $smsSent = true;

                            } catch (Throwable $smsException) {

                                $smsError = $smsException->getMessage();

                                Log::warning('Payment link SMS failed', [
                                    'booking_id' => $booking->id,
                                    'payment_id' => $payment->id,
                                    'error' => $smsError,
                                ]);
                            }

                            if ($smsSent) {

                                Notification::make()
                                    ->title('لینک پرداخت ایجاد و ارسال شد')
                                    ->body(
                                        'لینک زرین‌پال به شماره مشتری پیامک شد.'
                                    )
                                    ->success()
                                    ->send();

                            } else {

                                Notification::make()
                                    ->title('لینک پرداخت ایجاد شد')
                                    ->body(
                                        'پرداخت ایجاد شد، اما پیامک ارسال نشد. '
                                        . ($smsError ?? '')
                                    )
                                    ->warning()
                                    ->send();
                            }

                        } catch (Throwable $e) {

                            Log::error(
                                'Filament ZarinPal payment initiation failed',
                                [
                                    'booking_id' => $this->booking()->id,
                                    'payment_id' => $payment?->id,
                                    'authority' => $authority,
                                    'error' => $e->getMessage(),
                                ]
                            );

                            Notification::make()
                                ->title('خطا در ایجاد لینک پرداخت')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])

            ->actions([

                /*
                |--------------------------------------------------------------------------
                | Secure download of the privately stored bank receipt
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('downloadBankReceipt')
                    ->label('دریافت فیش')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn (Payment $record): bool =>
                    $this->canAccessBankReceipt($record)
                    )
                    ->action(function (Payment $record) {
                        abort_unless($this->canAccessBankReceipt($record), 403);

                        $path = (string) $record->bank_receipt_path;

                        if (
                            !str_starts_with($path, 'bank-receipts/') ||
                            str_contains($path, '..') ||
                            str_contains($path, '\\') ||
                            !Storage::disk('local')->exists($path)
                        ) {
                            throw new RuntimeException('فایل فیش بانکی پیدا نشد.');
                        }

                        $mimeType = (string) Storage::disk('local')->mimeType($path);
                        $extension = match ($mimeType) {
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'application/pdf' => 'pdf',
                            default => throw new RuntimeException(
                                'نوع فایل فیش بانکی معتبر نیست.'
                            ),
                        };

                        return Storage::disk('local')->download(
                            $path,
                            'bank-receipt-' . $record->id . '.' . $extension,
                            [
                                'Content-Type' => $mimeType,
                                'X-Content-Type-Options' => 'nosniff',
                            ]
                        );
                    }),

                /*
                |--------------------------------------------------------------------------
                | Verify bank receipt after checking the actual bank transaction
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('verifyBankTransfer')
                    ->label('تأیید واریز')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Payment $record): bool =>
                    $this->canReviewBankTransfer($record)
                    )
                    ->form([
                        Forms\Components\Placeholder::make('receipt_amount')
                            ->label('مبلغ فیش')
                            ->content(fn (Payment $record): string =>
                                number_format((float) $record->amount) . ' تومان'
                            ),

                        Forms\Components\Placeholder::make('receipt_reference')
                            ->label('شماره پیگیری')
                            ->content(fn (Payment $record): string =>
                            (string) $record->reference_number
                            ),

                        Forms\Components\Checkbox::make('bank_transaction_confirmed')
                            ->label('واریز واقعی را در حساب بانکی بررسی و تأیید کرده‌ام.')
                            ->accepted()
                            ->required(),
                    ])
                    ->modalHeading('تأیید نهایی واریز بانکی')
                    ->modalDescription(
                        'صرف داشتن فیش کافی نیست. ابتدا رسید را دریافت کنید و شماره پیگیری و مبلغ را با حساب بانک تطبیق دهید.'
                    )
                    ->modalSubmitActionLabel('تأیید و ثبت در حسابداری')
                    ->requiresConfirmation()
                    ->action(function (Payment $record, array $data): void {
                        try {
                            abort_unless($this->canReviewBankTransfer($record), 403);

                            if (empty($data['bank_transaction_confirmed'])) {
                                throw new RuntimeException(
                                    'تأیید بررسی واقعی تراکنش بانکی الزامی است.'
                                );
                            }

                            $userId = auth()->id();

                            if (!$userId) {
                                throw new RuntimeException('مدیر وارد سیستم نشده است.');
                            }

                            $payment = app(PaymentService::class)
                                ->verifyBankTransfer($record, (int) $userId);

                            Notification::make()
                                ->title('واریز بانکی تأیید شد')
                                ->body(
                                    number_format((float) $payment->amount)
                                    . ' تومان در حسابداری ثبت شد.'
                                )
                                ->success()
                                ->send();
                        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                            throw $e;
                        } catch (Throwable $e) {
                            report($e);

                            Notification::make()
                                ->title('خطا در تأیید واریز بانکی')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                /*
                |--------------------------------------------------------------------------
                | Reject a bank transfer (does not affect paid amount)
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('rejectBankTransfer')
                    ->label('رد فیش')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Payment $record): bool =>
                    $this->canReviewBankTransfer($record)
                    )
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('دلیل رد فیش')
                            ->required()
                            ->maxLength(1000)
                            ->rows(3),
                    ])
                    ->modalHeading('رد کردن فیش بانکی')
                    ->modalDescription(
                        'پرداخت به وضعیت ناموفق تغییر می‌کند و هیچ مبلغی به حساب بیمار اضافه نمی‌شود.'
                    )
                    ->modalSubmitActionLabel('رد فیش')
                    ->action(function (Payment $record, array $data): void {
                        try {
                            abort_unless($this->canReviewBankTransfer($record), 403);

                            $userId = auth()->id();

                            if (!$userId) {
                                throw new RuntimeException('مدیر وارد سیستم نشده است.');
                            }

                            app(PaymentService::class)->rejectBankTransfer(
                                $record,
                                (string) $data['reason'],
                                (int) $userId
                            );

                            Notification::make()
                                ->title('فیش بانکی رد شد')
                                ->success()
                                ->send();
                        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                            throw $e;
                        } catch (Throwable $e) {
                            report($e);

                            Notification::make()
                                ->title('خطا در رد فیش بانکی')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Tables\Actions\Action::make('refundOverpayment')
                    ->label('ثبت استرداد')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')

                    ->visible(function (Payment $record): bool {

                        if (
                            $record->status !== 'paid' ||
                            !in_array($record->type, ['deposit', 'remaining'], true)
                        ) {
                            return false;
                        }

                        $booking = $record->booking;

                        if (!$booking) {
                            return false;
                        }

                        $grossPaid = (float) $booking->payments()
                            ->where('status', 'paid')
                            ->whereIn('type', ['deposit', 'remaining'])
                            ->sum('amount');

                        $refunded = (float) $booking->payments()
                            ->where('type', 'refund')
                            ->whereIn('status', ['paid', 'refunded'])
                            ->sum('amount');

                        $overpaid = max(
                            0,
                            round(
                                $grossPaid
                                - $refunded
                                - (float) $booking->total_amount,
                                2
                            )
                        );

                        $alreadyRefunded = (float) $record->refunds()
                            ->whereIn('status', ['paid', 'refunded'])
                            ->sum('amount');

                        $paymentRefundable = max(
                            0,
                            (float) $record->amount - $alreadyRefunded
                        );

                        return $overpaid > 0 && $paymentRefundable > 0;
                    })

                    ->form([

                        Forms\Components\Placeholder::make('refund_amount_available')
                            ->label('اضافه‌پرداخت رزرو')
                            ->content(function (Payment $record) {

                                $booking = $record->booking;

                                $grossPaid = (float) $booking->payments()
                                    ->where('status', 'paid')
                                    ->whereIn('type', ['deposit', 'remaining'])
                                    ->sum('amount');

                                $refunded = (float) $booking->payments()
                                    ->where('type', 'refund')
                                    ->whereIn('status', ['paid', 'refunded'])
                                    ->sum('amount');

                                $overpaid = max(
                                    0,
                                    $grossPaid
                                    - $refunded
                                    - (float) $booking->total_amount
                                );

                                $paymentRefundable = max(
                                    0,
                                    (float) $record->amount
                                    - (float) $record->refunds()
                                        ->whereIn('status', ['paid', 'refunded'])
                                        ->sum('amount')
                                );

                                return number_format(
                                        min($overpaid, $paymentRefundable)
                                    ) . ' تومان';
                            }),

                        Forms\Components\TextInput::make('amount')
                            ->label('مبلغ استرداد')
                            ->numeric()
                            ->required()
                            ->gt(0)
                            ->suffix('تومان')
                            ->helperText(
                                'مبلغ استرداد نمی‌تواند از اضافه‌پرداخت و مانده قابل استرداد این تراکنش بیشتر باشد.'
                            ),

                        Forms\Components\Select::make('payment_method')
                            ->label('روش استرداد وجه')
                            ->options([
                                'cash' => 'نقدی',
                                'pos' => 'کارت‌خوان / دستگاه بانکی',
                                'bank_transfer' => 'انتقال بانکی',
                                'other' => 'سایر',
                            ])
                            ->required()
                            ->live(),

                        Forms\Components\TextInput::make('reference_number')
                            ->label('شماره پیگیری استرداد')
                            ->maxLength(100)
                            ->required(
                                fn (Forms\Get $get): bool =>
                                    $get('payment_method') !== 'cash'
                            )
                            ->helperText(
                                'برای استرداد غیرنقدی شماره پیگیری انتقال واقعی وجه را وارد کنید.'
                            ),

                        Forms\Components\Textarea::make('description')
                            ->label('توضیحات استرداد')
                            ->rows(3)
                            ->maxLength(1000)
                            ->required(),

                        Forms\Components\Checkbox::make('refund_confirmed')
                            ->label('تأیید می‌کنم که وجه واقعاً به مشتری برگشت داده شده است.')
                            ->accepted()
                            ->required(),

                    ])

                    ->modalHeading('ثبت استرداد اضافه‌پرداخت')
                    ->modalDescription(
                        'این عملیات انتقال بانکی انجام نمی‌دهد؛ فقط وجهی را که واقعاً مسترد شده، در پرداخت‌ها و حسابداری ثبت می‌کند.'
                    )
                    ->modalSubmitActionLabel('ثبت نهایی استرداد')
                    ->modalWidth('lg')

                    ->action(function (Payment $record, array $data) {

                        try {

                            if (empty($data['refund_confirmed'])) {
                                throw new RuntimeException(
                                    'تأیید بازگشت واقعی وجه الزامی است.'
                                );
                            }

                            $method = (string) $data['payment_method'];

                            $referenceNumber = trim(
                                (string) ($data['reference_number'] ?? '')
                            );

                            if (
                                $method !== 'cash'
                                && $referenceNumber === ''
                            ) {
                                throw new RuntimeException(
                                    'شماره پیگیری برای استرداد غیرنقدی الزامی است.'
                                );
                            }

                            $refund = app(RefundService::class)
                                ->createOverpaymentRefund(
                                    payment: $record,
                                    amount: (float) $data['amount'],
                                    paymentMethod: $method,
                                    referenceNumber: $referenceNumber ?: null,
                                    description: trim(
                                        (string) $data['description']
                                    ),
                                    createdBy: auth()->id()
                                );

                            Notification::make()
                                ->title('استرداد با موفقیت ثبت شد')
                                ->body(
                                    'مبلغ '
                                    . number_format((float) $refund->amount)
                                    . ' تومان در سیستم مالی ثبت شد.'
                                )
                                ->success()
                                ->send();

                        } catch (Throwable $e) {

                            report($e);

                            Notification::make()
                                ->title('خطا در ثبت استرداد')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                /*
                |--------------------------------------------------------------------------
                | Show existing payment link
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('showPaymentLink')
                    ->label('نمایش لینک')
                    ->icon('heroicon-o-link')
                    ->color('info')
                    ->visible(
                        fn (Payment $record): bool =>
                        $this->paymentLinkAvailable($record)
                    )

                    ->modalHeading('لینک پرداخت زرین‌پال')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('بستن')

                    ->modalContent(function (Payment $record): HtmlString {

                        $this->validateOnlinePayment($record);

                        $url = $this->paymentUrl($record);

                        $safeUrl = e($url);

                        return new HtmlString(
                            '<div style="direction:ltr;word-break:break-all;
                            padding:15px;border:1px solid #ddd;
                            border-radius:8px">

                                <a href="' . $safeUrl . '"
                                   target="_blank"
                                   rel="noopener noreferrer">
                                    ' . $safeUrl . '
                                </a>

                            </div>'
                        );
                    }),

                /*
                |--------------------------------------------------------------------------
                | Resend payment link SMS
                |--------------------------------------------------------------------------
                */

                Tables\Actions\Action::make('resendPaymentLink')
                    ->label('ارسال مجدد پیامک')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->visible(
                        fn (Payment $record): bool =>
                        $this->paymentLinkAvailable($record)
                    )

                    ->requiresConfirmation()
                    ->modalHeading('ارسال مجدد لینک پرداخت')
                    ->modalDescription(
                        'همان لینک پرداخت قبلی برای مشتری پیامک می‌شود. درخواست پرداخت جدیدی ایجاد نخواهد شد.'
                    )
                    ->modalSubmitActionLabel('ارسال پیامک')

                    ->action(function (Payment $record) {

                        try {

                            $booking = $this->validateOnlinePayment(
                                $record
                            );

                            $url = app(ShortPaymentLinkService::class)
                                ->getOrCreate($record);

                            app(SmsService::class)
                                ->sendPaymentLink(
                                    booking: $booking,
                                    paymentUrl: $url
                                );

                            Notification::make()
                                ->title('پیامک ارسال شد')
                                ->body(
                                    'لینک پرداخت مجدداً برای مشتری ارسال شد.'
                                )
                                ->success()
                                ->send();

                        } catch (Throwable $e) {

                            report($e);

                            Notification::make()
                                ->title('خطا در ارسال مجدد پیامک')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])

            ->bulkActions([]);
    }
}
