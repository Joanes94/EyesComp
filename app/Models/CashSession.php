<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CashSession extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'store_id',
        'user_id',
        'opening_amount',
        'closing_amount_cash',
        'theoretical_amount_cash',
        'cash_gap',
        'total_sales_amount',
        'total_cash_sales',
        'total_momo_sales',
        'total_card_sales',
        'total_credit_sales',
        'total_cash_in',
        'total_cash_out',
        'status',
        'opened_at',
        'closed_at',
        'notes',
    ];

    protected $casts = [
        'opening_amount' => 'integer',
        'closing_amount_cash' => 'integer',
        'theoretical_amount_cash' => 'integer',
        'cash_gap' => 'integer',
        'total_sales_amount' => 'integer',
        'total_cash_sales' => 'integer',
        'total_momo_sales' => 'integer',
        'total_card_sales' => 'integer',
        'total_credit_sales' => 'integer',
        'total_cash_in' => 'integer',
        'total_cash_out' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function customerPayments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Calculer les espèces théoriques dans le tiroir-caisse (F-CSH-02).
     */
    public function getTheoreticalCashAttribute(): int
    {
        return (int) ($this->opening_amount + $this->total_cash_sales + $this->total_cash_in - $this->total_cash_out);
    }
}
