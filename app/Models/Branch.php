<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'address', 'city', 'country', 'phone', 'logo_path', 'logo_public_id', 'is_active', 'shop_type', 'enabled_product_types', 'show_kot',
    ];

    protected $casts = [
        'is_active'             => 'boolean',
        'show_kot'              => 'boolean',
        'enabled_product_types' => 'array',
    ];

    public function getLogoUrlAttribute(): ?string
    {
        $path = $this->logo_path;

        if (!$path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/' . ltrim($path, '/'));
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
