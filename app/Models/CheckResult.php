<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class CheckResult extends Model
{
    use MassPrunable;

    protected $fillable = [
        'server_check_id', 'value', 'status',
    ];

    /** Keep raw check history for 30 days. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(30));
    }

    public function check()
    {
        return $this->belongsTo(ServerCheck::class, 'server_check_id');
    }
}
