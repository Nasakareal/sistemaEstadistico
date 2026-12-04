<?php

namespace Tests\Feature;

use App\Http\Controllers\MobileAppRedirectController;
use App\Http\Middleware\RedirectPeritoMobileToApp;
use Illuminate\Http\Request;
use Tests\TestCase;

class RedirectPeritoMobileToAppTest extends TestCase
{
    private const ANDROID_USER_AGENT = 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Pro) '
        . 'AppleWebKit/537.36 Chrome/124.0.0.0 Mobile Safari/537.36';

    private const IPHONE_USER_AGENT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) '
        . 'AppleWebKit/605.1.15 Version/17.5 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile_app.force_perito_siniestros' => true]);
    }

    /**
     * @dataProvider phoneUserAgents
     */
    public function test_perito_de_siniestros_en_celular_es_enviado_al_lanzador(string $userAgent): void
    {
        $response = $this->runMiddleware(
            $this->request('/home', 'GET', $userAgent),
            $this->user(1, true)
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('mobile_app.open'), $response->headers->get('Location'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertSame('User-Agent, Cookie', $response->headers->get('Vary'));
    }

    public static function phoneUserAgents(): array
    {
        return [
            'Android' => [self::ANDROID_USER_AGENT],
            'iPhone' => [self::IPHONE_USER_AGENT],
        ];
    }

    public function test_no_redirige_escritorio_otros_roles_ni_otras_unidades(): void
    {
        $desktop = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/124.0 Safari/537.36';

        $this->assertSame(200, $this->runMiddleware(
            $this->request('/home', 'GET', $desktop),
            $this->user(1, true)
        )->getStatusCode());

        $this->assertSame(200, $this->runMiddleware(
            $this->request('/home', 'GET', self::ANDROID_USER_AGENT),
            $this->user(1, false)
        )->getStatusCode());

        $this->assertSame(200, $this->runMiddleware(
            $this->request('/home', 'GET', self::ANDROID_USER_AGENT),
            $this->user(2, true)
        )->getStatusCode());
    }

    public function test_no_redirige_invitados_peticiones_json_post_ni_la_pagina_lanzadora(): void
    {
        $this->assertSame(200, $this->runMiddleware(
            $this->request('/home', 'GET', self::ANDROID_USER_AGENT),
            null
        )->getStatusCode());

        $jsonRequest = $this->request('/home/feed', 'GET', self::ANDROID_USER_AGENT, [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $this->assertSame(200, $this->runMiddleware(
            $jsonRequest,
            $this->user(1, true)
        )->getStatusCode());

        $this->assertSame(200, $this->runMiddleware(
            $this->request('/home', 'POST', self::ANDROID_USER_AGENT),
            $this->user(1, true)
        )->getStatusCode());

        $this->assertSame(200, $this->runMiddleware(
            $this->request('/abrir-app', 'GET', self::ANDROID_USER_AGENT),
            $this->user(1, true)
        )->getStatusCode());
    }

    public function test_se_puede_desactivar_con_configuracion(): void
    {
        config(['mobile_app.force_perito_siniestros' => false]);

        $response = $this->runMiddleware(
            $this->request('/home', 'GET', self::ANDROID_USER_AGENT),
            $this->user(1, true)
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_el_lanzador_requiere_autenticacion(): void
    {
        $route = app('router')->getRoutes()->match(
            Request::create('/abrir-app', 'GET')
        );

        $this->assertSame('mobile_app.open', $route->getName());
        $this->assertContains('auth', $route->gatherMiddleware());
    }

    public function test_controlador_construye_lanzadores_y_respaldos_por_plataforma(): void
    {
        config([
            'mobile_app.scheme' => 'seguridadvial',
            'mobile_app.android.package' => 'com.nasaka.seguridad_vial_app',
            'mobile_app.android.store_url' => 'https://play.google.com/store/apps/details?id=com.nasaka.seguridad_vial_app',
            'mobile_app.android.download_url' => '/app/seguridad-vial-michoacan.apk',
            'mobile_app.ios.store_url' => 'https://apps.apple.com/app/id6759019905',
        ]);

        $controller = app(MobileAppRedirectController::class);
        $androidResponse = $controller->show(
            $this->request('/abrir-app', 'GET', self::ANDROID_USER_AGENT)
        );
        $androidData = $androidResponse->getOriginalContent()->getData();

        $this->assertSame('android', $androidData['platform']);
        $this->assertSame('no-store, private', $androidResponse->headers->get('Cache-Control'));
        $this->assertStringStartsWith(
            'intent://open#Intent;scheme=seguridadvial;package=com.nasaka.seguridad_vial_app;',
            $androidData['launchUrl']
        );
        $this->assertStringContainsString(
            'component=com.nasaka.seguridad_vial_app/.MainActivity',
            $androidData['launchUrl']
        );
        $this->assertSame(
            'https://play.google.com/store/apps/details?id=com.nasaka.seguridad_vial_app',
            $androidData['fallbackUrl']
        );

        $iosData = $controller->show(
            $this->request('/abrir-app', 'GET', self::IPHONE_USER_AGENT)
        )->getOriginalContent()->getData();

        $this->assertSame('ios', $iosData['platform']);
        $this->assertSame('seguridadvial://open', $iosData['launchUrl']);
        $this->assertSame(
            'https://apps.apple.com/app/id6759019905',
            $iosData['fallbackUrl']
        );
    }

    private function request(
        string $path,
        string $method,
        string $userAgent,
        array $server = []
    ): Request {
        return Request::create($path, $method, [], [], [], array_merge([
            'HTTP_USER_AGENT' => $userAgent,
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml',
        ], $server));
    }

    private function runMiddleware(Request $request, $user)
    {
        $request->setUserResolver(fn () => $user);

        return (new RedirectPeritoMobileToApp())->handle(
            $request,
            fn () => response('ok')
        );
    }

    private function user(int $unidadId, bool $isPerito): object
    {
        return new class($unidadId, $isPerito) {
            public int $unidad_id;
            private bool $isPerito;

            public function __construct(int $unidadId, bool $isPerito)
            {
                $this->unidad_id = $unidadId;
                $this->isPerito = $isPerito;
            }

            public function hasRole(string $role): bool
            {
                return $role === 'Perito' && $this->isPerito;
            }
        };
    }
}
