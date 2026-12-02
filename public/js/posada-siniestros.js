(function () {
    'use strict';

    var countdown = document.querySelector('[data-countdown]');

    if (countdown) {
        var eventTime = new Date(countdown.getAttribute('data-event-date')).getTime();
        var fields = {
            days: countdown.querySelector('[data-days]'),
            hours: countdown.querySelector('[data-hours]'),
            minutes: countdown.querySelector('[data-minutes]'),
            seconds: countdown.querySelector('[data-seconds]')
        };
        var message = document.querySelector('[data-countdown-message]');
        var timer;

        function pad(value) {
            return String(value).padStart(2, '0');
        }

        function render() {
            var distance = eventTime - Date.now();

            if (distance <= 0) {
                fields.days.textContent = '00';
                fields.hours.textContent = '00';
                fields.minutes.textContent = '00';
                fields.seconds.textContent = '00';
                message.textContent = '¡La celebración ha comenzado!';
                window.clearInterval(timer);
                return;
            }

            fields.days.textContent = pad(Math.floor(distance / 86400000));
            fields.hours.textContent = pad(Math.floor((distance % 86400000) / 3600000));
            fields.minutes.textContent = pad(Math.floor((distance % 3600000) / 60000));
            fields.seconds.textContent = pad(Math.floor((distance % 60000) / 1000));
        }

        render();
        timer = window.setInterval(render, 1000);
    }

    var audio = document.getElementById('posadaAudio');
    var musicControl = document.querySelector('[data-music-control]');

    if (!audio || !musicControl) {
        return;
    }

    var musicLabel = musicControl.querySelector('[data-music-label]');
    audio.volume = 0.36;

    function updateMusicControl() {
        var isPlaying = !audio.paused;

        musicControl.classList.toggle('is-playing', isPlaying);
        musicControl.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');
        musicControl.setAttribute('aria-label', isPlaying ? 'Pausar música de fondo' : 'Activar música de fondo');
        musicLabel.textContent = isPlaying ? 'Pausar música' : 'Activar música';
    }

    function tryToPlay() {
        var playPromise = audio.play();

        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(function () {
                updateMusicControl();
            });
        }
    }

    musicControl.addEventListener('click', function () {
        if (audio.paused) {
            tryToPlay();
        } else {
            audio.pause();
        }
    });

    audio.addEventListener('play', updateMusicControl);
    audio.addEventListener('pause', updateMusicControl);

    function unlockAudio(event) {
        if (event.target.closest && event.target.closest('[data-music-control]')) {
            return;
        }

        if (audio.paused) {
            tryToPlay();
        }
    }

    document.addEventListener('pointerdown', unlockAudio, { once: true });
    document.addEventListener('keydown', unlockAudio, { once: true });

    updateMusicControl();
    tryToPlay();
}());
