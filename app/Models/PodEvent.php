<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PodEvent extends Model
{
    protected $fillable = [
        'pod_id', 'server_id', 'event_type', 'from_phase',
        'to_phase', 'triggered_by', 'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    public function pod()
    {
        return $this->belongsTo(Pod::class);
    }

    public function server()
    {
        return $this->belongsTo(Server::class);
    }
}
