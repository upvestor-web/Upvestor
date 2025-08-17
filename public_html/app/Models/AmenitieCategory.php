<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AmenitieCategory extends Model
{
    use HasFactory;
    protected $fillable = [
        'id',
        'language_id',
        'category_id',
        'icon',
        'title',
    ];

    public function category()
    {
        $this->belongsTo(ListingCategory::class);
    }
}
