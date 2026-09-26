<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Shop extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'address', 'phone', 'email', 'logo_path', 'currency', 'tax_rate', 'timezone', 'status'];

    protected $attributes = [
        'currency' => 'BDT',
        'tax_rate' => 0,
        'timezone' => 'Asia/Dhaka',
        'status' => 'active',
    ];

    protected $appends = ['logo_url'];

    protected $hidden = ['logo_path'];

    protected function casts(): array
    {
        return ['tax_rate' => 'float'];
    }

    protected static function booted(): void
    {
        static::created(function (Shop $shop) {
            $shop->invoiceSetting()->create([]);
        });
    }

    public function invoiceSetting(): HasOne
    {
        return $this->hasOne(InvoiceSetting::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->oldestOfMany();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /** The shop-local calendar date for a moment in time (sales are stored in UTC). */
    public function localDate(?CarbonInterface $at = null): string
    {
        return ($at ? Carbon::instance($at) : now())->copy()->setTimezone($this->timezone)->toDateString();
    }

    public function localNow(): Carbon
    {
        return now()->setTimezone($this->timezone);
    }
}
