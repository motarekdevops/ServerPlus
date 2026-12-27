<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class PodEvent extends Model
{
    use MassPrunable;

    protected $fillable = [
        'pod_id', 'server_id', 'event_type', 'from_phase',
        'to_phase', 'triggered_by', 'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    /** Keep pod event history for 30 days. */
    public function prunable(): Builder
    {
        return static::where('occurred_at', '<', now()->subDays(30));
    }

    public function pod()
    {
        return $this->belongsTo(Pod::class);
    }

    public function server()
    {
        return $this->belongsTo(Server::class);
    }
}
