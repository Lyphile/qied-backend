<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogModel extends Model
{
    use HasFactory;

    protected $table = 'blog';

    protected $fillable = [
        'title',
        'category',
        'summary',
        'content',
        'cover_photo',
        'published_at',
        'view_count',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
