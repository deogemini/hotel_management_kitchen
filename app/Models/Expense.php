<?php
namespace App\Models;

use App\Models\Concerns\BelongsToTenant;use App\Models\Concerns\TracksPerformer;
use Illuminate\Database\Eloquent\Model;
class Expense extends Model {
    use BelongsToTenant;
    use TracksPerformer;

    public const CATEGORIES = ['UMEME', 'UFUNDI', 'STATIONARY', 'MATUMIZI YA JIKONI', 'DRINKS'];

    protected $fillable = ['lodge_id','category','description','amount','payment_method','spent_at','created_by'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'spent_at' => 'date']; }
}
