<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceToken extends Model
{
    protected $fillable = [
        'user_id',
        'token',
        'target_type',
        'platform',
        'last_seen_at',
        'personal_access_token_id',
    ];
}
