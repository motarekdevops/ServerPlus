<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pod extends Model
{
    protected $fillable = [
        'server_id', 'namespace', 'name', 'uid', 'phase',
        'restarts', 'node', 'k8s_created_at', 'last_seen_at', 'cpu_usage', 'mem_usage', 'stats_updated_at',
    ];

    protected $casts = [
        'k8s_created_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'stats_updated_at' => 'datetime',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class);
    }

    public function events()
    {
        return $this->hasMany(PodEvent::class)->orderByDesc('occurred_at');
    }

    public function latestEvent()
    {
        return $this->hasOne(PodEvent::class)->latestOfMany('occurred_at');
    }
}
