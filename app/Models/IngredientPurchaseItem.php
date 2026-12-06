<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IngredientPurchaseItem extends Model
{
    protected $fillable = ['purchase_id', 'ingredient_id', 'quantity', 'unit_price', 'total'];
    protected $casts    = ['quantity' => 'float', 'unit_price' => 'float', 'total' => 'float'];

    public function ingredient() { return $this->belongsTo(Product::class, 'ingredient_id'); }
}
