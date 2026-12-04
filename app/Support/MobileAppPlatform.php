<?php

namespace App\Support;

use Illuminate\Http\Request;

final class MobileAppPlatform
{
    public const ANDROID = 'android';
    public const IOS = 'ios';

    public static function detect(Request $request): ?string
    {
        $userAgent = strtolower((string) $request->userAgent());
        $platformHint = strtolower(trim(
            (string) $request->header('Sec-CH-UA-Platform'),
            " \t\n\r\0\x0B\""
        ));

        if (strpos($userAgent, 'android') !== false || $platformHint === 'android') {
            return self::ANDROID;
        }

        if (
            preg_match('/iphone|ipod/', $userAgent) === 1
            || (
                strpos($userAgent, 'macintosh') !== false
                && strpos($userAgent, 'mobile/') !== false
            )
        ) {
            return self::IOS;
        }

        return null;
    }
}
