<?php

namespace App\Models;

use Database\Factories\AlertNotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['message', 'channel'])]
class AlertNotification extends Model
{
    /** @use HasFactory<AlertNotificationFactory> */
    use HasFactory, HasUuids;

    protected $table = 'notifications';

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'uuid');
    }

    public function smartAlert(): BelongsTo
    {
        return $this->belongsTo(SmartAlert::class);
    }
}
