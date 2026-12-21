<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class WebsiteEntry extends Model
{
    use BelongsToTenant;
    public const CATEGORIES = ['service', 'offer', 'gallery'];

    protected $fillable = ['category', 'image_category', 'title', 'description', 'image_path', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
