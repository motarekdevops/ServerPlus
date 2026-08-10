<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServerCommand extends Model
{
    protected $fillable = [
        'server_id', 'container_id', 'container_name', 'command_type',
        'status', 'output', 'executed_by', 'executed_at',
    ];

    protected $casts = [
        'executed_at' => 'datetime',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class);
    }

    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    public function executor()
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
