<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodRecordModel extends Model
{
    use HasFactory;

    protected $table = 'food_record';

    protected $fillable = [
        'child_code',
        'record_date',
        'category',
        'menu',
        'vegetable',
        'rice',
        'status',
        'notes',
        'photo',
    ];

    protected function casts(): array
    {
        return ['record_date' => 'date'];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
