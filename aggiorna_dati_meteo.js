/**
 * =============================================================================
 *  AGGIORNAMENTO DATI - aggiorna_dati_meteo.js
 *  Versione: 2.0 - 07/12/2026
 *    2.0 (07/12/2026) Riscrittura: niente piu' reload alla cieca ogni 5 min.
 *        Controlla api/versione_dati.php e ricarica solo gli iframe il cui
 *        canale e' cambiato. Vale per tutte le pagine (data-aggiorna).
 *    1.x  Reload periodico del solo iframe della home.
 * =============================================================================
 *
 *  COME SI USA
 *  -----------
 *  Basta includere lo script e marcare gli iframe da tenere aggiornati:
 *
 *    <iframe src="tabella_home_display.php" data-aggiorna="live"></iframe>
 *    <iframe src="tabella_stat_display.php" data-aggiorna="giornaliero pluvio"></iframe>
 *
 *  Canali (vedi api/versione_dati.php): live, giornaliero, pluvio.
 *  Un iframe puo' dipendere da piu' canali (separati da spazio).
 *  Gli iframe SENZA data-aggiorna non vengono mai toccati.
 *
 *  COSA FA
 *  -------
 *  1. All'avvio memorizza la versione corrente (non ricarica nulla).
 *  2. Mentre la scheda e' visibile richiede la versione ogni
 *     INTERVALLI_MS[canale] (il piu' breve fra i canali presenti in pagina).
 *     Con la scheda nascosta il timer e' fermo: zero richieste.
 *  3. Controlla subito quando: torni sulla scheda (visibilitychange),
 *     la pagina viene ripescata dalla bfcache (pageshow), torna la rete
 *     (online). Soglia anti-raffica: GAP_MIN_MS.
 *  4. Se e' cambiato "oggi" -> ricarica la pagina intera.
 *     Se e' cambiato un canale -> ricarica solo gli iframe di quel canale,
 *     sull'URL in cui si trovano ADESSO (es. modalita' grafico resta tale),
 *     con ?t= anti-cache e location.replace (non sporca la cronologia).
 *
 *  DEBUG DA CONSOLE
 *  ----------------
 *    meteoIframe.controlla()     controlla ora
 *    meteoIframe.reload()        ricarica subito tutti gli iframe marcati
 *    meteoIframe.versioni()      ultimo JSON ricevuto
 *    meteoIframe.stop() / start()
 *    window.dispatchEvent(new Event('meteo:refresh'))  come reload()
 * =============================================================================
 */
(function () {
    'use strict';

    /* ---------------- CONFIGURAZIONE ---------------- */

    var URL_VERSIONE = 'api/versione_dati.php';

    var INTERVALLI_MS = {
        live:        60 * 1000,       // dati al minuto
        giornaliero:  5 * 60 * 1000,  // ricalcolo notturno
        pluvio:       5 * 60 * 1000   // import CFR
    };
    var INTERVALLO_DEFAULT_MS = 5 * 60 * 1000;

    var GAP_MIN_MS = 30 * 1000;       // fra due controlli non forzati

    /* ---------------- STATO ---------------- */

    var versioni        = null;   // ultimo JSON valido
    var timerId         = null;
    var attivo          = true;   // false dopo meteoIframe.stop()
    var inCorso         = false;
    var ultimoControllo = 0;
    var ultimoReload    = 0;

    /* ---------------- HELPER ---------------- */

    function iframeMarcati() {
        return Array.prototype.slice.call(document.querySelectorAll('iframe[data-aggiorna]'));
    }

    function canaliDi(fr) {
        return (fr.getAttribute('data-aggiorna') || '').split(/\s+/).filter(Boolean);
    }

    function intervallo() {
        var min = null;
        iframeMarcati().forEach(function (fr) {
            canaliDi(fr).forEach(function (c) {
                var ms = INTERVALLI_MS[c] || INTERVALLO_DEFAULT_MS;
                if (min === null || ms < min) min = ms;
            });
        });
        return min || INTERVALLO_DEFAULT_MS;
    }

    /** URL in cui l'iframe si trova ADESSO (non l'attributo src). */
    function urlCorrente(fr) {
        try {
            var h = fr.contentWindow.location.href;
            if (h && h !== 'about:blank') return h;
        } catch (e) { /* cross-origin: non capita, ma per sicurezza */ }
        return fr.src;
    }

    function conAntiCache(url) {
        var u = new URL(url, window.location.href);
        u.searchParams.set('t', Date.now());
        return u.href;
    }

    function ricaricaIframe(fr) {
        var nuovo = conAntiCache(urlCorrente(fr));
        try {
            fr.contentWindow.location.replace(nuovo);   // niente voce in cronologia
        } catch (e) {
            fr.src = nuovo;
        }
        ultimoReload = Date.now();
    }

    function ricaricaTutti() {
        iframeMarcati().forEach(ricaricaIframe);
    }

    /* ---------------- CONTROLLO VERSIONE ---------------- */

    function applica(nuovo) {
        var vecchio = versioni;
        versioni = nuovo;
        if (!vecchio) return;                          // primo giro: solo memorizza

        if (vecchio.oggi && nuovo.oggi && vecchio.oggi !== nuovo.oggi) {
            window.location.reload();                  // cambio giorno
            return;
        }

        var cambiati = Object.keys(nuovo.canali).filter(function (k) {
            var a = vecchio.canali ? vecchio.canali[k] : null;
            var b = nuovo.canali[k];
            return a != null && b != null && a !== b;  // null = errore -> ignora
        });
        if (!cambiati.length) return;

        iframeMarcati().forEach(function (fr) {
            var tocca = canaliDi(fr).some(function (c) { return cambiati.indexOf(c) !== -1; });
            if (tocca) ricaricaIframe(fr);
        });
    }

    function controlla(forza) {
        if (inCorso || !iframeMarcati().length) return;
        var ora = Date.now();
        if (!forza && ora - ultimoControllo < GAP_MIN_MS) return;

        inCorso = true;
        ultimoControllo = ora;

        function fine() { inCorso = false; programma(); }

        fetch(URL_VERSIONE + '?t=' + ora, { cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) { if (j && j.canali) applica(j); })
            .then(fine, fine);                         // errori di rete: si riprova al giro dopo
    }

    function programma() {
        clearTimeout(timerId);
        timerId = null;
        if (!attivo || document.hidden) return;        // scheda nascosta: timer fermo
        timerId = setTimeout(function () { controlla(true); }, intervallo());
    }

    /* ---------------- EVENTI ---------------- */

    document.addEventListener('visibilitychange', function () {
        if (!attivo) return;
        if (document.hidden) { clearTimeout(timerId); timerId = null; return; }
        controlla(false);
    });

    window.addEventListener('pageshow', function (e) {
        if (attivo && e.persisted) controlla(true);    // ripescata dalla bfcache
    });

    window.addEventListener('online', function () {
        if (attivo) controlla(false);
    });

    window.addEventListener('meteo:refresh', ricaricaTutti);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { controlla(true); });
    } else {
        controlla(true);
    }

    /* ---------------- API DEBUG (compatibile con la 1.x) ---------------- */

    window.meteoIframe = {
        controlla:     function () { controlla(true); },
        reload:        ricaricaTutti,
        start:         function () { attivo = true; controlla(true); },
        stop:          function () { attivo = false; clearTimeout(timerId); timerId = null; },
        isRunning:     function () { return attivo && timerId !== null; },
        lastRefreshAt: function () { return ultimoReload; },
        versioni:      function () { return versioni; }
    };
})();
