<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentHistoryModel extends Model
{
    use HasFactory;

    protected $table = 'payment_history';

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }

    protected $fillable = [
        'payment_code',
        'parent_code',
        'child_code',
        'status',
        'payment_category',
        'nominal',
        'payment_method',
        'payment_proof',
        'payment_type',
        'installment_number',
        'installment_count',
        'billing_period',
        'due_date',
        'billing_snapshot',
        'submitted_at',
        'verified_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'float',
            'due_date' => 'date',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }
}
