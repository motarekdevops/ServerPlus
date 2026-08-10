<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContainerEvent extends Model
{
    protected $fillable = [
        'container_id', 'server_id', 'event_type', 'from_state',
        'to_state', 'triggered_by', 'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    public function server()
    {
        return $this->belongsTo(Server::class);
    }
}
