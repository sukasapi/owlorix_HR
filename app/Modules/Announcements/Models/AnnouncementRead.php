<?php

namespace App\Modules\Announcements\Models;

use Illuminate\Database\Eloquent\Model;

/** "Sudah saya baca" from one person on one announcement; reading a later revision replaces it. */
class AnnouncementRead extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['announcement_id', 'user_id', 'revision', 'read_at'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'read_at' => 'immutable_datetime'];
    }
}
