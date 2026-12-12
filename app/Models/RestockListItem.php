<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestockListItem extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'state_changed_at' => 'datetime',
        ];
    }

    protected $fillable = [
        'restock_list_id',
        'product_id',
        'name',
        'unit',
        'qty',
        'note',
        'state',
        'state_changed_at',
        'state_changed_by',
        'created_by',
    ];

    public function restockList(): BelongsTo
    {
        return $this->belongsTo(RestockList::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stateChangedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'state_changed_by');
    }
}