<?php

namespace App\Services;

use App\Models\DeviceToken;

class LocationTrackingPushService
{
    public function notifyUser(int $userId, bool $enabled): void
    {
        $this->notifyUsers([$userId], $enabled);
    }

    public function notifyUsers(array $userIds, bool $enabled): void
    {
        $ids = collect($userIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return;
        }

        $issuedAt = (int) floor(microtime(true) * 1000);

        app()->terminating(function () use ($ids, $enabled, $issuedAt): void {
            foreach (array_chunk($ids, 100) as $chunk) {
                $tokens = DeviceToken::query()
                    ->whereIn('user_id', $chunk)
                    ->whereNotNull('token')
                    ->where('token', '!=', '')
                    ->pluck('token')
                    ->unique()
                    ->values()
                    ->all();

                if (empty($tokens)) {
                    continue;
                }

                app(PushService::class)->sendToTokens(
                    $tokens,
                    '',
                    '',
                    [
                        'type' => 'LOCATION_TRACKING_CONTROL',
                        'user_id' => count($chunk) === 1 ? (string) $chunk[0] : '',
                        'user_ids' => $chunk,
                        'enabled' => $enabled ? '1' : '0',
                        'issued_at' => (string) $issuedAt,
                    ]
                );
            }
        });
    }
}
