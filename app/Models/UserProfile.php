<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected $fillable = ['avatar_path', 'bio', 'country_id', 'residence_location_id', 'whatsapp_number', 'preferred_contact_method', 'preferred_language', 'preferred_currency_id', 'onboarding_completed_at'];

    protected function casts(): array
    {
        return ['onboarding_completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function residenceLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function preferredCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
