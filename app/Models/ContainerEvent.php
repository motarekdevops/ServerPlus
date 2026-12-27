<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class ContainerEvent extends Model
{
    use MassPrunable;

    protected $fillable = [
        'container_id', 'server_id', 'event_type', 'from_state',
        'to_state', 'triggered_by', 'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    /** Keep container event history for 30 days. */
    public function prunable(): Builder
    {
        return static::where('occurred_at', '<', now()->subDays(30));
    }

    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    public function server()
    {
        return $this->belongsTo(Server::class);
    }
}
