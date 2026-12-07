<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Customer extends Model
{
    use BelongsToTenant, HasFactory, LogsActivity;

    protected $fillable = [
        'tenant_id',
        'name',
        'phone',
        'email',
        'address',
        'credit_limit',
        'current_debt',
        'notes',
    ];

    protected $casts = [
        'credit_limit' => 'integer',
        'current_debt' => 'integer',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /**
     * Vérifier si le client peut souscrire un crédit supplémentaire.
     */
    public function canTakeCredit(int $amount): bool
    {
        if ($this->credit_limit <= 0) {
            return false;
        }

        return ($this->current_debt + $amount) <= $this->credit_limit;
    }
}
