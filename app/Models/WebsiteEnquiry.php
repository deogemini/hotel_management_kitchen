<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class WebsiteEnquiry extends Model
{
    use BelongsToTenant;
    protected $fillable = ['name', 'email', 'phone', 'message', 'delivery_status', 'status'];
}
