<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $type
 * @property array<string, mixed> $payload
 * @property Carbon $occurred_at
 * @property Carbon|null $sent_at
 *
 * Something that happened on a kiosk PC and still has to reach the main
 * server, e.g. a student changing their password while offline.
 */
#[Fillable(['uuid', 'type', 'payload', 'occurred_at', 'sent_at'])]
class SyncOutboxEvent extends Model
{
    public $timestamps = false;

    protected $table = 'sync_outbox';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<SyncOutboxEvent>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('sent_at');
    }
}
