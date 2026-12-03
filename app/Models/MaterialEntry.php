<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'material_id',
        'branch_id',
        'quantity',
        'invoice_number',
        'notes',
        'entry_date',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'entry_date' => 'datetime',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
