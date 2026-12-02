<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PosadaSiniestrosPublicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        URL::forceRootUrl('http://localhost');
    }

    public function test_posada_de_siniestros_es_publica_y_muestra_los_datos_del_evento(): void
    {
        $response = $this->get('/posada-de-siniestros');

        $response->assertOk()
            ->assertSee('Posada de')
            ->assertSee('Siniestros')
            ->assertSee('15')
            ->assertSee('5:00 p. m.')
            ->assertSee('Jardín el Enkanto')
            ->assertSee('https://seguridadvial-mich.com/img/posada-siniestros/portada-whatsapp-v2.png', false)
            ->assertSee('img/posada-siniestros/favicon.png', false)
            ->assertSee('krampus.mpeg', false)
            ->assertSee('guardiacivil.png', false)
            ->assertSee('img/posada-siniestros/police-chase.png', false)
            ->assertSee('img/posada-siniestros/sport-car-chase.png', false)
            ->assertSee('https://maps.app.goo.gl/FsjwQL3vCQMHpNs97', false);
    }
}
