@extends('adminlte::page')

@section('title', 'Estadísticas Vialidades Urbanas')

@section('content_header')
    <div class="sv-hero">
        <div class="sv-hero__inner">
            <div class="sv-hero__badge">
                <span class="sv-dot"></span>
                <span>Vialidades Urbanas · Reportes · Exportaciones</span>
            </div>

            <div class="sv-hero__title">
                Estadísticas de Vialidades Urbanas
            </div>

            <div class="sv-hero__subtitle">
                Reportes diarios generados para la Unidad de Protección en Vialidades Urbanas
            </div>
        </div>
    </div>
@stop

@section('content')
    <div class="row">
        <div class="col-md-3 col-sm-6 col-12">
            <div class="sv-card">
                <div class="sv-card__icon bg-success">
                    <i class="fa-solid fa-file-excel"></i>
                </div>
                <div class="sv-card__body">
                    <div class="sv-card__title">Excel Diario</div>
                    <div class="sv-card__desc">Consulta, genera y descarga el corte diario de Vialidades Urbanas.</div>
                    <a href="{{ route('settings.estadisticas_vialidad.excel_diario') }}" class="btn sv-btn">
                        <i class="fas fa-arrow-right"></i> Acceder
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-3 col-sm-6 col-12">
            <div class="sv-card">
                <div class="sv-card__icon bg-info">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>
                <div class="sv-card__body">
                    <div class="sv-card__title">Aseguramientos</div>
                    <div class="sv-card__desc">Tablero común con conteo detallado y compartido nativo.</div>
                    <a href="{{ route('estadisticas_aseguramientos.index', ['unidad_slug' => 'vialidades-urbanas']) }}" class="btn sv-btn">
                        <i class="fas fa-arrow-right"></i> Acceder
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-3 col-sm-6 col-12">
            <div class="sv-card">
                <div class="sv-card__icon bg-teal">
                    <i class="fa-solid fa-warehouse"></i>
                </div>
                <div class="sv-card__body">
                    <div class="sv-card__title">Depósitos Vehiculares</div>
                    <div class="sv-card__desc">Consulta remolques, ingresos, liberaciones y descarga el concentrado en Excel.</div>
                    <a href="{{ route('estadisticas_globales.depositos_vehiculares.index', ['seccion' => 'vialidades-urbanas']) }}" class="btn sv-btn">
                        <i class="fas fa-arrow-right"></i> Acceder
                    </a>
                </div>
            </div>
        </div>
    </div>
@stop

@section('css')
<link rel="stylesheet" href="{{ asset('css/sv-dashboard.css') }}">
<style>
    .sv-card{
        display:flex;
        gap:14px;
        padding:14px;
        margin-bottom:16px;
        border-radius:var(--sv-radius);
        border:1px solid var(--sv-stroke);
        background:linear-gradient(180deg,var(--sv-card),var(--sv-card2));
        box-shadow:0 10px 35px rgba(0,0,0,.22);
        min-height:108px;
    }

    .sv-card__icon{
        width:52px;
        height:52px;
        border-radius:18px;
        display:grid;
        place-items:center;
        border:1px solid rgba(255,255,255,.14);
        box-shadow:0 12px 25px rgba(0,0,0,.22);
        flex:0 0 auto;
    }

    .sv-card__icon i{
        font-size:20px;
        color:rgba(255,255,255,.95);
    }

    .sv-card__body{
        flex:1;
        min-width:0;
    }

    .sv-card__title{
        font-weight:900;
        font-size:14px;
        color:var(--sv-text);
        line-height:1.15;
    }

    .sv-card__desc{
        margin-top:6px;
        font-weight:650;
        font-size:12.5px;
        color:var(--sv-muted);
    }
</style>
@stop
