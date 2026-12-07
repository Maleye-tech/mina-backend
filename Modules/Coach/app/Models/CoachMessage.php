<?php

namespace Modules\Coach\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoachMessage extends Model
{
    use HasFactory;

    protected $table = 'coach_messages';

    protected $fillable = [
        'coach_session_id',
        'role',
        'body',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CoachSession::class, 'coach_session_id');
    }
}
