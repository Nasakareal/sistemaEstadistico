<?php

namespace App\Http\Controllers;

class RadarRiesgoController extends Controller
{
    public function index()
    {
        // Conserva los marcadores antiguos, pero evita mantener dos formulas
        // contradictorias para la misma decision operativa.
        return redirect()->route('waze.riesgo.index');
    }
}
