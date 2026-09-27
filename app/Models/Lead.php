<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An enquiry or demo request sent from the landing page. */
class Lead extends Model
{
    public const TYPES = ['enquiry' => 'Enquiry', 'demo' => 'Demo request'];

    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'converted' => 'Converted', 'closed' => 'Closed'];

    public const BUSINESS_TYPES = [
        'grocery' => 'Grocery / general store',
        'cosmetics' => 'Cosmetics & beauty',
        'general' => 'Household / variety store',
        'other' => 'Other',
    ];

    protected $fillable = [
        'type', 'name', 'shop_name', 'mobile', 'email', 'business_type', 'city', 'message',
        'status', 'admin_note', 'shop_id', 'ip', 'user_agent', 'contacted_at', 'converted_at',
    ];

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime', 'converted_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** Demo catalogue that best matches what the lead sells (used when converting). */
    public function suggestedCatalog(): ?string
    {
        return in_array($this->business_type, ['grocery', 'cosmetics', 'general'], true) ? $this->business_type : null;
    }
}
