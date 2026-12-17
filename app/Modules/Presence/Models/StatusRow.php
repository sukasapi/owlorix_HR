<?php

namespace App\Modules\Presence\Models;

use App\Modules\Presence\Enums\PresenceStatus;
use Illuminate\Database\Eloquent\Model;

/** The status a person set for now. Overwritten on every change, so there is no history to read back. */
class StatusRow extends Model
{
    protected $table = 'presence_statuses';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['user_id', 'status', 'note', 'meeting_room_id', 'set_at', 'until_at'];

    protected function casts(): array
    {
        return [
            'status' => PresenceStatus::class,
            'set_at' => 'immutable_datetime',
            'until_at' => 'immutable_datetime',
        ];
    }
}
