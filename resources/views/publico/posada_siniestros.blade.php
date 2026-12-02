<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0d3429">
    <meta name="description" content="Invitación a la Posada Navideña de la Unidad de Atención a Siniestros 2026. Martes 15 de diciembre, a partir de las 5:00 p. m., en Jardín el Enkanto.">
    <meta property="og:title" content="Posada Navideña 2026 · Unidad de Atención a Siniestros">
    <meta property="og:description" content="Celebremos juntos este 15 de diciembre a partir de las 5:00 p. m. en Jardín el Enkanto.">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_MX">
    <meta property="og:url" content="https://seguridadvial-mich.com/posada-de-siniestros">
    <meta property="og:image" content="https://seguridadvial-mich.com/img/posada-siniestros/portada-whatsapp-v2.png">
    <meta property="og:image:secure_url" content="https://seguridadvial-mich.com/img/posada-siniestros/portada-whatsapp-v2.png">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="986">
    <meta property="og:image:height" content="637">
    <meta property="og:image:alt" content="Invitación a la Posada Navideña 2026 de la Unidad de Atención a Siniestros">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Posada Navideña 2026 · Unidad de Atención a Siniestros">
    <meta name="twitter:description" content="15 de diciembre, a partir de las 5:00 p. m., en Jardín el Enkanto.">
    <meta name="twitter:image" content="https://seguridadvial-mich.com/img/posada-siniestros/portada-whatsapp-v2.png">
    <title>Posada Navideña 2026 | Seguridad Vial</title>
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('img/posada-siniestros/favicon.png') }}?v=20261201">
    <link rel="apple-touch-icon" href="{{ asset('img/posada-siniestros/favicon.png') }}?v=20261201">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/posada-siniestros.css') }}">
</head>
<body>
    <a class="skip-link" href="#invitacion">Ir a la invitación</a>

    <audio id="posadaAudio" loop preload="auto" playsinline>
        <source src="{{ asset('krampus.mpeg') }}" type="audio/mpeg">
    </audio>
    <button class="music-control" type="button" data-music-control aria-label="Activar música de fondo" aria-pressed="false">
        <span class="music-control__icon" aria-hidden="true">♪</span>
        <span class="music-control__copy">
            <strong data-music-label>Activar música</strong>
            <small>Krampus · ambiente navideño</small>
        </span>
        <span class="music-control__bars" aria-hidden="true"><i></i><i></i><i></i></span>
    </button>

    <div class="snow" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </div>

    <header class="hero" id="inicio">
        <div class="patrol-accent" aria-hidden="true"><span></span><span></span></div>
        <div class="hero-glow" aria-hidden="true"></div>
        <div class="ornament ornament-left" aria-hidden="true"><i></i></div>
        <div class="ornament ornament-right" aria-hidden="true"><i></i></div>

        <div class="hero-content">
            <div class="service-identity">
                <span class="service-identity__seal">
                    <img src="{{ asset('guardiacivil.png') }}" alt="Emblema de Guardia Civil">
                </span>
                <span class="service-identity__copy">
                    <small>Guardia Civil Michoacán</small>
                    <strong>Servicio · Lealtad · Disciplina</strong>
                </span>
            </div>
            <p class="institution">La unidad de atención a siniestros</p>
            <div class="holly-rule" aria-hidden="true"><span>✦</span></div>
            <p class="invites">Tiene el gusto de invitarte a nuestra</p>
            <h1><span>Posada</span>NAVIDEÑA</h1>
            <p class="year">2026</p>
            <p class="hero-message">Una noche para celebrar lo vivido, brindar por lo que viene<br>y compartir la alegría de estar juntos.</p>
            <a class="scroll-cue" href="#invitacion" aria-label="Ver detalles de la invitación">
                <span>Descubre los detalles</span>
                <i aria-hidden="true">↓</i>
            </a>
        </div>

        <div class="hero-trees" aria-hidden="true">
            <span></span><span></span><span></span><span></span><span></span>
        </div>
    </header>

    <main id="invitacion">
        <section class="welcome-section section-shell" aria-labelledby="welcome-title">
            <p class="eyebrow">La mejor época del año</p>
            <h2 id="welcome-title">Celebremos <em>juntos</em></h2>
            <div class="gold-rule" aria-hidden="true"><span>✦</span></div>
            <p class="lead">Después de un año de trabajo, historias y retos compartidos, llegó el momento de hacer una pausa, reencontrarnos y disfrutar de una gran velada.</p>

            <div class="countdown" data-countdown data-event-date="2026-12-15T17:00:00-06:00" aria-label="Cuenta regresiva para la posada">
                <div><strong data-days>00</strong><span>Días</span></div>
                <b>:</b>
                <div><strong data-hours>00</strong><span>Horas</span></div>
                <b>:</b>
                <div><strong data-minutes>00</strong><span>Minutos</span></div>
                <b>:</b>
                <div><strong data-seconds>00</strong><span>Segundos</span></div>
            </div>
            <p class="countdown-message" data-countdown-message aria-live="polite">Falta poco para celebrar</p>
        </section>

        <section class="chase-section" aria-labelledby="chase-title">
            <div class="chase-copy">
                <p class="eyebrow eyebrow-light">Operativo navideño</p>
                <h2 id="chase-title">Rumbo a la <em>posada</em></h2>
                <p>La misión de esta noche: que nadie se quede fuera de la celebración.</p>
            </div>
            <div class="chase-skyline" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
            <div class="chase-road">
                <div class="chase-vehicle chase-police">
                    <span class="siren-glow" aria-hidden="true"></span>
                    <img src="{{ asset('img/posada-siniestros/police-chase.png') }}" alt="Patrulla de policía siguiendo al automóvil rojo">
                </div>
                <div class="chase-vehicle chase-sport">
                    <span class="speed-lines" aria-hidden="true"><i></i><i></i><i></i></span>
                    <img src="{{ asset('img/posada-siniestros/sport-car-chase.png') }}" alt="Automóvil deportivo rojo avanzando por la carretera">
                </div>
            </div>
        </section>

        <section class="details-section" aria-labelledby="details-title">
            <div class="section-shell">
                <p class="eyebrow eyebrow-light">Guarda la fecha</p>
                <h2 id="details-title">La cita es este</h2>

                <div class="date-lockup" aria-label="Martes 15 de diciembre de 2026">
                    <span class="weekday">Martes</span>
                    <span class="date-number">15</span>
                    <span class="month">Diciembre</span>
                    <span class="date-year">2026</span>
                </div>

                <div class="detail-grid">
                    <article class="detail-card">
                        <div class="detail-icon" aria-hidden="true">
                            <svg viewBox="0 0 48 48" role="img"><circle cx="24" cy="24" r="18"></circle><path d="M24 13v12l8 5"></path></svg>
                        </div>
                        <p>Hora</p>
                        <h3>A partir de las<br><strong>5:00 p. m.</strong></h3>
                    </article>
                    <article class="detail-card">
                        <div class="detail-icon" aria-hidden="true">
                            <svg viewBox="0 0 48 48" role="img"><path d="M38 20c0 11-14 21-14 21S10 31 10 20a14 14 0 1 1 28 0Z"></path><circle cx="24" cy="20" r="5"></circle></svg>
                        </div>
                        <p>Lugar</p>
                        <h3><strong>Jardín el Enkanto</strong></h3>
                        <span>Morelia, Michoacán</span>
                    </article>
                </div>
            </div>
        </section>

        <section class="location-section" aria-labelledby="location-title">
            <div class="location-copy">
                <p class="eyebrow">Nos vemos en</p>
                <h2 id="location-title">Jardín<br><em>el Enkanto</em></h2>
                <p>Haz clic en el botón para abrir la ubicación y obtener la mejor ruta desde donde te encuentres.</p>
                <a class="primary-button" href="https://maps.app.goo.gl/FsjwQL3vCQMHpNs97" target="_blank" rel="noopener noreferrer">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"></path><circle cx="12" cy="10" r="2.5"></circle></svg>
                    Abrir ubicación en Google Maps
                </a>
            </div>
            <a class="map-art" href="https://maps.app.goo.gl/FsjwQL3vCQMHpNs97" target="_blank" rel="noopener noreferrer" aria-label="Abrir ubicación de Jardín el Enkanto en Google Maps">
                <span class="road road-one" aria-hidden="true"></span>
                <span class="road road-two" aria-hidden="true"></span>
                <span class="road road-three" aria-hidden="true"></span>
                <span class="map-pin" aria-hidden="true"><i></i></span>
                <span class="map-label"><b>Jardín el Enkanto</b><small>Ver ubicación</small></span>
            </a>
        </section>

        <section class="closing-section" aria-labelledby="closing-title">
            <div class="closing-stars" aria-hidden="true">✦&nbsp;&nbsp;&nbsp;✦&nbsp;&nbsp;&nbsp;✦</div>
            <p class="eyebrow eyebrow-light">Tu presencia hace la diferencia</p>
            <h2 id="closing-title">¡Te esperamos!</h2>
            <p>Ven con toda la actitud para compartir, brindar<br>y crear nuevos recuerdos juntos.</p>
            <a class="outline-button" href="#inicio">Volver al inicio ↑</a>
        </section>
    </main>

    <footer>
        <span aria-hidden="true">✦</span>
        <p>Posada de Siniestros · 2026</p>
        <small>Coordinación del Agrupamiento de Seguridad Vial</small>
    </footer>

    <script src="{{ asset('js/posada-siniestros.js') }}" defer></script>
</body>
</html>
