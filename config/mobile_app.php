<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Acceso móvil para Peritos de Siniestros
    |--------------------------------------------------------------------------
    |
    | Cuando está activo, las cuentas Perito de la Unidad 1 que navegan desde
    | un teléfono se envían al lanzador de la app. La API móvil no usa el
    | grupo de middleware web y, por lo tanto, no se ve afectada.
    |
    */
    'force_perito_siniestros' => env('MOBILE_APP_FORCE_PERITO_SINIESTROS', false),

    'scheme' => env('MOBILE_APP_SCHEME', 'seguridadvial'),

    'android' => [
        'package' => env('ANDROID_PACKAGE_ID', 'com.nasaka.seguridad_vial_app'),
        'store_url' => env(
            'ANDROID_STORE_URL',
            'https://play.google.com/store/apps/details?id=com.nasaka.seguridad_vial_app'
        ),
        'download_url' => env(
            'ANDROID_DOWNLOAD_URL',
            '/app/seguridad-vial-michoacan.apk'
        ),
    ],

    'ios' => [
        'store_url' => env(
            'IOS_STORE_URL',
            'https://apps.apple.com/us/app/seguridad-vial-michoacan/id6759019905'
        ),
    ],
];
