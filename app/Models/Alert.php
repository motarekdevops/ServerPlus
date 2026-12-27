<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    use MassPrunable;

    protected $fillable = [
        'server_id', 'rule_triggered', 'message', 'is_resolved',
    ];

    /** Keep resolved alerts for 90 days; unresolved alerts are never pruned. */
    public function prunable(): Builder
    {
        return static::where('is_resolved', true)
            ->where('created_at', '<', now()->subDays(90));
    }

    public function server()
    {
        return $this->belongsTo(Server::class);
    }
}
