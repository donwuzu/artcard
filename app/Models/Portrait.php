<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use App\Support\ExchangeRateService;

class Portrait extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (Portrait $portrait): void {
            if (blank($portrait->title)) {
                $portrait->forceFill(['title' => 'Portrait #' . $portrait->getKey()])->saveQuietly();
            }
        });
    }

    protected $fillable = [
        'title',
        'image_path',
        'prices',
        'is_active',
        'is_featured',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'prices' => 'array',
    ];

    public function getImagePathAttribute($value): ?string
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }

        $path = str_replace('\\', '/', $value);
        $marker = '/portraits/';
        $position = strrpos($path, $marker);

        if ($position !== false) {
            return 'portraits/' . substr($path, $position + strlen($marker));
        }

        if (str_starts_with($path, 'portraits/')) {
            return $path;
        }

        return 'portraits/' . basename($path);
    }

    public function getImageUrlAttribute(): ?string
    {
        $path = $this->image_path;

        return $path ? (filter_var($path, FILTER_VALIDATE_URL) ? $path : Storage::disk('public')->url($path)) : null;
    }

    public function priceFor(string $currency, string $tier, array $fallback): float
    {
        $basePrice = (float) ($this->prices['KES'][$tier] ?? $fallback[$tier] ?? 0);

        return app(ExchangeRateService::class)->convert($basePrice, $currency);
    }
}
