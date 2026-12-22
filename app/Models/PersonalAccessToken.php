<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $casts = [
        'abilities' => 'json',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_permanent' => 'boolean',
    ];

    public function save(array $options = [])
    {
        if ($this->exists && array_keys($this->getDirty()) === ['last_used_at']) {
            return $this->saveThrottledLastUsedAt();
        }

        return parent::save($options);
    }

    private function saveThrottledLastUsedAt(): bool
    {
        $value = $this->last_used_at ?: now();
        $cutoff = $value->copy()->subMinutes(
            max(1, (int) config('sanctum.last_used_write_interval_minutes', 5))
        );
        $updates = ['last_used_at' => $value];

        if ($this->usesTimestamps()) {
            $updates[$this->getUpdatedAtColumn()] = $value;
        }

        DB::connection($this->getConnectionName())
            ->table($this->getTable())
            ->where($this->getKeyName(), $this->getKey())
            ->where(function ($query) use ($cutoff) {
                $query->whereNull('last_used_at')
                    ->orWhere('last_used_at', '<=', $cutoff);
            })
            ->update($updates);

        $this->setRawAttributes(array_merge($this->getAttributes(), $updates), true);

        return true;
    }
}
