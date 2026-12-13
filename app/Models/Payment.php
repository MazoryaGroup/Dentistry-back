<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $table = 'payments';

    /*
    |--------------------------------------------------------------------------
    | Fillable
    |--------------------------------------------------------------------------
    */

    protected $fillable = [

        // Booking and client
        'booking_id',
        'refunded_payment_id',
        'client_id',

        // Payment information
        'amount',
        'type',
        'payment_method',
        'status',
        'gateway',

        // Transaction information
        'transaction_id',
        'reference_number',
        'authority',
        'offline_id',
        'paid_at',

        // Online payment
        'initiation_token',
        'initiation_expires_at',
        'short_link_token',

        // POS payment
        'pos_terminal_id',

        /*
        |--------------------------------------------------------------------------
        | Bank Transfer
        |--------------------------------------------------------------------------
        */

        // Private receipt file path
        'bank_receipt_path',

        // Actual bank transfer date/time
        'bank_transferred_at',

        // Verification date/time
        'bank_verified_at',

        // Admin who verified the transfer
        'bank_verified_by',

        // Additional transfer notes
        'bank_transfer_note',
    ];

    /*
    |--------------------------------------------------------------------------
    | Casts
    |--------------------------------------------------------------------------
    */

    protected $casts = [
        'amount' => 'decimal:2',

        'paid_at' => 'datetime',

        'initiation_expires_at' => 'datetime',

        'bank_transferred_at' => 'datetime',

        'bank_verified_at' => 'datetime',

        'bank_verified_by' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Booking
    |--------------------------------------------------------------------------
    */

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Client
    |--------------------------------------------------------------------------
    */

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Refund Relations
    |--------------------------------------------------------------------------
    */

    public function refundedPayment(): BelongsTo
    {
        return $this->belongsTo(
            Payment::class,
            'refunded_payment_id'
        );
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(
            Payment::class,
            'refunded_payment_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Accounting
    |--------------------------------------------------------------------------
    */

    public function accountingTransactions(): HasMany
    {
        return $this->hasMany(
            AccountingTransaction::class,
            'payment_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | POS Terminal
    |--------------------------------------------------------------------------
    */

    public function posTerminal(): BelongsTo
    {
        return $this->belongsTo(
            PosTerminal::class,
            'pos_terminal_id'
        );
    }

    public function posPaymentRequests(): HasMany
    {
        return $this->hasMany(
            PosPaymentRequest::class,
            'payment_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Bank Transfer Helpers
    |--------------------------------------------------------------------------
    */

    public function isBankTransfer(): bool
    {
        return $this->payment_method === 'bank_transfer';
    }

    public function isPendingBankTransfer(): bool
    {
        return $this->isBankTransfer()
            && $this->status === 'pending';
    }

    public function isVerifiedBankTransfer(): bool
    {
        return $this->isBankTransfer()
            && $this->status === 'paid'
            && $this->bank_verified_at !== null;
    }
}
