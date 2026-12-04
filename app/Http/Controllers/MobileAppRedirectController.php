<?php

namespace App\Http\Controllers;

use App\Support\MobileAppPlatform;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class MobileAppRedirectController extends Controller
{
    public function show(Request $request): Response
    {
        $platform = MobileAppPlatform::detect($request);
        $scheme = $this->safeScheme((string) config('mobile_app.scheme', 'seguridadvial'));
        $androidPackage = $this->safeAndroidPackage(
            (string) config('mobile_app.android.package', 'com.nasaka.seguridad_vial_app')
        );

        $androidStoreUrl = $this->absoluteUrl(
            (string) config('mobile_app.android.store_url'),
            'https://play.google.com/store/apps/details?id=' . $androidPackage
        );
        $iosStoreUrl = $this->absoluteUrl(
            (string) config('mobile_app.ios.store_url'),
            'https://apps.apple.com/us/app/seguridad-vial-michoacan/id6759019905'
        );
        $androidDownloadUrl = $this->absoluteUrl(
            (string) config('mobile_app.android.download_url'),
            '/app/seguridad-vial-michoacan.apk'
        );

        $deepLink = $scheme . '://open';
        $androidIntentUrl = 'intent://open#Intent;scheme=' . $scheme
            . ';package=' . $androidPackage
            . ';component=' . $androidPackage . '/.MainActivity'
            . ';S.browser_fallback_url=' . rawurlencode($androidStoreUrl)
            . ';end';

        return response()->view('mobile_app.open', [
            'platform' => $platform,
            'launchUrl' => $platform === MobileAppPlatform::IOS
                ? $deepLink
                : $androidIntentUrl,
            'fallbackUrl' => $platform === MobileAppPlatform::IOS
                ? $iosStoreUrl
                : $androidStoreUrl,
            'androidStoreUrl' => $androidStoreUrl,
            'iosStoreUrl' => $iosStoreUrl,
            'androidDownloadUrl' => $androidDownloadUrl,
        ], 200, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function safeScheme(string $scheme): string
    {
        $scheme = strtolower(trim($scheme));

        return preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme) === 1
            ? $scheme
            : 'seguridadvial';
    }

    private function safeAndroidPackage(string $package): string
    {
        $package = trim($package);

        return preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)+$/', $package) === 1
            ? $package
            : 'com.nasaka.seguridad_vial_app';
    }

    private function absoluteUrl(string $configured, string $fallback): string
    {
        $value = trim($configured) !== '' ? trim($configured) : $fallback;

        if (Str::startsWith($value, ['https://', 'http://'])) {
            return $value;
        }

        return url('/' . ltrim($value, '/'));
    }
}
