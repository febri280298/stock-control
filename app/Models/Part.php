<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Part extends Model
{
    protected $fillable = [
    'model', 'commodity', 'part_name', 'part_number', 'uniq', 'supplier', 'plant', 'stock', 'min_stock', 'qty_per_box',
    'price', 'price_valid_from', 'price_valid_until', 'tarikan_sales',
    ];

    protected $casts = [
        'price'              => 'decimal:2',
        'tarikan_sales'      => 'decimal:2',
        'price_valid_from'   => 'date:Y-m-d',
        'price_valid_until'  => 'date:Y-m-d',
        'archived_at'        => 'datetime',
    ];

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }
}