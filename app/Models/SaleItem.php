<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id', 'product_id', 'quantity', 'unit_price', 'discount', 'serving_ml', 'open_bottle_id', 'total', 'kot_sent', 'note',
    ];

    protected $casts = [
        'quantity'    => 'float',
        'unit_price'  => 'float',
        'discount'    => 'float',
        'serving_ml'  => 'float',
        'total'       => 'float',
        'kot_sent'    => 'boolean',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function openBottle()
    {
        return $this->belongsTo(OpenBottle::class);
    }
}
