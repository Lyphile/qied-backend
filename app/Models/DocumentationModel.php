<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentationModel extends Model
{
    use HasFactory;

    protected $table = 'documentation';

    protected $fillable = [
        'title',
        'description',
        'category',
        'photo',
        'activity_date',
    ];

    protected function casts(): array
    {
        return ['activity_date' => 'date'];
    }
}
