<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
        return ['tax_rate' => 'float', 'is_demo' => 'boolean'];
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

    /**
     * Permanently delete the shop and everything in it. Rows are removed child-first because
     * MySQL refuses a single cascading delete that also has to null sale_items.product_id.
     */
    public function purge(): void
    {
        $files = DB::table('product_images')->where('shop_id', $this->id)->pluck('path')->push($this->logo_path)->filter();

        DB::transaction(function () {
            foreach (['return_items', 'payments', 'returns', 'sale_items', 'sales', 'stock_movements', 'price_changes',
                'product_images', 'products', 'categories', 'brands', 'daily_summaries'] as $table) {
                DB::table($table)->where('shop_id', $this->id)->delete();
            }
            DB::table('sessions')->whereIn('user_id', $this->users()->pluck('id'))->delete();
            $this->delete(); // users, invoice settings; leads keep their row (shop_id → null)
        });

        Storage::disk('public')->delete($files->all());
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
