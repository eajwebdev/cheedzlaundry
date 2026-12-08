<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashOpening extends Model
{
    public const DENOMINATIONS = ['1000', '500', '200', '100', '50', '20', '10', '5', '1'];

    protected $fillable = [
        'branch_id',
        'business_date',
        'denominations',
        'counted_amount',
        'reason',
        'opened_by',
        'opened_at',
    ];

    protected $casts = [
        'business_date' => 'date',
        'denominations' => 'array',
        'counted_amount' => 'decimal:2',
        'opened_at' => 'datetime',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function opener()
    {
        return $this->belongsTo(User::class, 'opened_by');
    }
}
