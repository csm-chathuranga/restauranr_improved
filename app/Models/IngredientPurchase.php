<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IngredientPurchase extends Model
{
    protected $fillable = [
        'branch_id', 'user_id', 'reference_number', 'supplier_name',
        'invoice_number', 'notes', 'total_cost', 'purchased_at',
    ];

    protected $casts = ['purchased_at' => 'datetime', 'total_cost' => 'float'];

    public function items() { return $this->hasMany(IngredientPurchaseItem::class, 'purchase_id'); }
    public function user()  { return $this->belongsTo(User::class); }
}
