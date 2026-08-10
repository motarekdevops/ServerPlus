<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Container extends Model
{
    protected $fillable = [
        'server_id', 'container_id', 'name', 'image', 'status', 'state',
        'ports', 'docker_created_at', 'created_by', 'last_seen_at',
        'cpu_percent', 'mem_usage', 'mem_percent', 'stats_updated_at',
    ];

    protected $casts = [
        'docker_created_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'stats_updated_at' => 'datetime',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class);
    }

    public function events()
    {
        return $this->hasMany(ContainerEvent::class)->orderByDesc('occurred_at');
    }

    public function latestEvent()
    {
        return $this->hasOne(ContainerEvent::class)->latestOfMany('occurred_at');
    }
}
