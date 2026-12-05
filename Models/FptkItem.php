<?php

namespace App\Models\modules;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FptkItem extends Model
{
    use HasFactory;

    protected $table = 'fptk_items';

    protected $fillable = [
        'fptk_id',
        'item_name',
        'category',
        'description',
        'quantity',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function fptk(): BelongsTo
    {
        return $this->belongsTo(Fptk::class);
    }
}
