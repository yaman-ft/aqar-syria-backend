<?php

namespace App\Models;

use App\Enums\ContactRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactRequest extends Model
{
    protected $hidden = ['shared_contact', 'approved_whatsapp'];

    protected function casts(): array
    {
        return [
            'status' => ContactRequestStatus::class,
            'shared_contact' => 'encrypted',
            'approved_whatsapp' => 'encrypted',
            'consented_at' => 'immutable_datetime',
        ];
    }

    public function publicListing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id')->publiclyVisible()
            ->select(['listings.id', 'listings.slug', 'listings.title']);
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(ContactRequestStatusChange::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ContactRequestNote::class);
    }
}
