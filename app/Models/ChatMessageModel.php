<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessageModel extends Model {
    use HasFactory;

    protected $table = 'chat_message';

    protected $fillable = [
        'parent_code', 'employee_code', 'sender_type', 'message', 'photo', 'is_read', 'admin_hidden_at', 'parent_hidden_at'
    ];

    protected function casts(): array {
        return ['is_read' => 'boolean', 'admin_hidden_at' => 'datetime', 'parent_hidden_at' => 'datetime'];
    }

    public function parent(): BelongsTo {
        return $this->belongsTo(ParentModel::class, 'parent_code', 'parent_code');
    }

    public function employee(): BelongsTo {
        return $this->belongsTo(EmployeeModel::class, 'employee_code', 'employee_code');
    }
}
