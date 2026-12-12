<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestockList extends Model
{
    protected function casts(): array
    {
        return [
            'list_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    protected $fillable = [
        'list_date',
        'status',
        'note',
        'closed_at',
        'closed_by',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(RestockListItem::class);
    }

    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}