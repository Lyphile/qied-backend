<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentModel extends Model {
    use HasFactory;

    protected $table = 'payment';
    protected $primaryKey = 'payment_code';
    public $incrementing = false;
    protected $keyType = 'string';

    public function child(): BelongsTo {
        return $this->belongsTo(ChildModel::class,'child_code');
    }

    public function histories(): HasMany {
        return $this->hasMany(PaymentHistoryModel::class, 'payment_code', 'payment_code');
    }

    protected $fillable = [
        'payment_code',
        'child_code',
        'nominal',
        'payment_method',
        'payment_proof',
        'is_pending',
        'is_pay',
        'status',
        'payment_category',
        'billing_period',
        'due_date',
        'due_time',
        'description',
        'rejection_reason',
        'paid_at',
        'payment_submitted_at',
        'rejected_at',
        'created_by_employee_code'
    ];

    protected function casts(): array {
        return [
            'is_pending' => 'boolean',
            'is_pay' => 'boolean',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'payment_submitted_at' => 'datetime',
            'rejected_at' => 'datetime'
        ];
    }
}
