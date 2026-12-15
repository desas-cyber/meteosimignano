/**
 * =============================================================================
 *  AGGIORNAMENTO DATI - aggiorna_dati_meteo.js
 *  Versione: 2.7 - 14/12/2026
 *    2.7 (14/12/2026) Ritorno alla vista base: gli iframe con l'attributo
 *        data-torna-base, quando si torna sulla scheda, tornano alla loro
 *        pagina iniziale (attributo src) se nel frattempo erano su un'altra
 *        pagina (es. grafico_alba_tramonto_display.php) o avevano aperta una
 *        finestra interna (.lightbox.active / .modal.active, es. foto di
 *        alba e tramonto). Se sono gia' nella vista base non si toccano.
 *    2.6 (12/12/2026) Iframe a tempo: la versione nuova si carica in un
 *        riquadro nascosto e sostituisce la vecchia SOLO se arriva davvero
 *        (la pagina interna manda il messaggio 'resize' entro ATTESA_NUOVA_MS).
 *        Se il server non risponde (spento, senza rete, pagina di errore) la
 *        previsione vecchia resta e si riprova fra RIPROVA_MIN minuti.
 *        Richiede che il contenitore cerchi l'iframe per id a ogni messaggio.
 *    2.5 (12/12/2026) Iframe a tempo: data-aggiorna-ogni="30" (minuti).
 *        Quando si seleziona la scheda (e col timer) l'iframe si ricarica
 *        con &t= se e' stato caricato da almeno quei minuti. Serve per le
 *        pagine del server di casa (previsione, radiosondaggio): contenuto
 *        che cambia con l'ora e su un altro dominio, senza versione dati.
 *    2.4 (12/12/2026) Iframe arrivati da una copia salvata dal browser
 *        (scheda riattivata da Chrome 'Risparmio memoria', ripristino schede,
 *        Indietro/Avanti): al primo caricamento si riconoscono
 *        (transferSize = 0 oppure document.wasDiscarded) e si ricaricano
 *        con &t=. Cambio giorno: si ricaricano tutti gli iframe con &t=
 *        invece di location.reload() (che puo' riusare le copie salvate).
 *        Eventi del debug conservati nella scheda (sessionStorage).
 *    2.3 (11/12/2026) Banner di debug solo con ?debug=1 nell'indirizzo:
 *        non resta piu' acceso sulle altre pagine (niente localStorage).
 *    2.2 (11/12/2026) Soglia anti-raffica da 30 s a 2 s: ogni volta che si
 *        seleziona la scheda parte un controllo (prima, entro 30 s
 *        dall'ultimo, veniva saltato).
 *    2.1 (11/12/2026) Banner di debug (?debug=1): ultima richiesta, risposta,
 *        esito, prossimo controllo, storico eventi, errori JS. Richiesta con
 *        XMLHttpRequest al posto di fetch e anti-cache senza URL(): funziona
 *        anche su browser vecchi. Ogni errore viene catturato e mostrato.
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
 *
 *  Iframe A TEMPO (senza versione dati, anche di un altro dominio):
 *
 *    <iframe src="https://test.meteosimignano.it/previsione_ensemble.php"
 *            data-aggiorna-ogni="30"></iframe>
 *
 *  si ricarica quando si torna sulla scheda (o col timer) se e' stato
 *  caricato da almeno 30 minuti. La versione nuova si carica in un riquadro
 *  nascosto e prende il posto della vecchia solo se arriva davvero (la
 *  pagina interna manda {action:'resize', height}); altrimenti la vecchia
 *  resta com'e' e si riprova fra RIPROVA_MIN minuti.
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
 *     (online). Soglia anti-raffica: GAP_MIN_MS (2 s).
 *  4. Se e' cambiato "oggi" -> ricarica tutti gli iframe marcati.
 *     Se e' cambiato un canale -> ricarica solo gli iframe di quel canale,
 *     sull'URL in cui si trovano ADESSO (es. modalita' grafico resta tale),
 *     con ?t= anti-cache e location.replace (non sporca la cronologia).
 *
 *  DEBUG
 *  -----
 *  Aggiungi ?debug=1 all'indirizzo di una pagina: compare un banner in basso
 *  con lo stato. Vale solo per quell'indirizzo: senza ?debug=1 il banner
 *  non c'e' (lo stato resta leggibile da console con meteoIframe.stato()).
 *  Se con ?debug=1 il banner NON compare, il browser sta usando una
 *  versione vecchia di questo file (cache).
 *
 *  Da console:
 *    meteoIframe.controlla()     controlla ora
 *    meteoIframe.reload()        ricarica subito tutti gli iframe marcati
 *    meteoIframe.versioni()      ultimo JSON ricevuto
 *    meteoIframe.stato()         tutto lo stato del debug
 *    meteoIframe.stop() / start()
 *    window.dispatchEvent(new Event('meteo:refresh'))  come reload()
 * =============================================================================
 */
(function () {
    'use strict';
 
    /* ---------------- CONFIGURAZIONE ---------------- */
 
    var VERSIONE_SCRIPT = '2.7';
    var URL_VERSIONE    = 'api/versione_dati.php';
 
    var INTERVALLI_MS = {
        live:        60 * 1000,       // dati al minuto
        giornaliero:  5 * 60 * 1000,  // ricalcolo notturno
        pluvio:       5 * 60 * 1000   // import CFR
    };
    var INTERVALLO_DEFAULT_MS = 5 * 60 * 1000;
 
    var GAP_MIN_MS  =  2 * 1000;      // fra due controlli non forzati (solo anti-raffica)
    var TIMEOUT_MS  = 15 * 1000;      // richiesta versione
    var MAX_EVENTI  = 10;             // righe di storico nel banner
    var ATTESA_NUOVA_MS = 20 * 1000;  // iframe a tempo: attesa massima della versione nuova
    var RIPROVA_MIN     = 5;          // iframe a tempo: se il server non risponde, riprova fra 5 min
    var SEL_APERTI      = '.lightbox.active, .modal.active';  // finestre interne che contano come "fuori base"
 
    /* ---------------- STATO ---------------- */
 
    var versioni        = null;   // ultimo JSON valido
    var timerId         = null;
    var prossimoAt      = 0;      // ms epoch del prossimo controllo programmato
    var attivo          = true;   // false dopo meteoIframe.stop()
    var inCorso         = false;
    var ultimoControllo = 0;
    var ultimoReload    = 0;
 
    var dbg = {
        attivo:     false,
        richiesta:  null,   // {ora, motivo, url}
        risposta:   null,   // {ora, http, ms, testo}
        esito:      '-',
        eventi:     []
    };
 
    /* ---------------- DEBUG ---------------- */
 
    function oraBreve(ms) {
        var d = new Date(ms);
        function z(n) { return (n < 10 ? '0' : '') + n; }
        return z(d.getHours()) + ':' + z(d.getMinutes()) + ':' + z(d.getSeconds());
    }
 
    function evento(testo) {
        dbg.eventi.unshift(oraBreve(Date.now()) + '  ' + testo);
        if (dbg.eventi.length > MAX_EVENTI) dbg.eventi.length = MAX_EVENTI;
        try { window.sessionStorage.setItem('meteoEventi', JSON.stringify(dbg.eventi)); } catch (e) { /* ignora */ }
        disegnaBanner();
    }
 
    /** Eventi della stessa scheda prima di un ricaricamento della pagina. */
    function recuperaEventi() {
        try {
            var v = JSON.parse(window.sessionStorage.getItem('meteoEventi') || '[]');
            if (v.length) dbg.eventi = ['-------- pagina ricaricata --------'].concat(v).slice(0, MAX_EVENTI);
        } catch (e) { /* ignora */ }
    }
 
    function debugRichiesto() {
        try { window.localStorage.removeItem('meteoDebug'); } catch (e) { /* residuo della 2.1/2.2 */ }
        return /[?&]debug=1(&|$)/.test(window.location.search);
    }
 
    var bannerEl = null;
 
    function creaBanner() {
        if (bannerEl || !document.body) return;
        bannerEl = document.createElement('div');
        bannerEl.id = 'meteo-debug-banner';
        bannerEl.setAttribute('style',
            'position:fixed;left:0;right:0;bottom:0;z-index:99999;' +
            'max-height:45vh;overflow:auto;margin:0;padding:6px 8px;' +
            'background:rgba(0,0,0,0.85);color:#9f9;' +
            'font:11px/1.35 Menlo,Consolas,monospace;white-space:pre-wrap;' +
            'word-break:break-all;');
        bannerEl.addEventListener('click', function () {
            bannerEl.style.maxHeight = (bannerEl.style.maxHeight === '45vh') ? '2.8em' : '45vh';
        });
        document.body.appendChild(bannerEl);
        setInterval(disegnaBanner, 1000);   // contatori "x s fa"
    }
 
    function fa(ms) {
        if (!ms) return '-';
        return Math.round((Date.now() - ms) / 1000) + ' s fa';
    }
 
    function disegnaBanner() {
        if (!dbg.attivo || !bannerEl) return;
        var r = dbg.richiesta, p = dbg.risposta;
        var marcati = iframeMarcati().map(function (fr) {
            return (fr.id || '?') + '[' + canaliDi(fr).join(',') + ']';
        }).concat(iframeATempo().map(function (fr) {
            return (fr.id || '?') + '[ogni ' + minutiDi(fr) + ' min, caricato ' +
                   Math.round((Date.now() - (fr._meteoCaricato || 0)) / 60000) + ' min fa' +
                   (fr._meteoInArrivo ? ', versione nuova in arrivo' : '') + ']';
        }));
        var righe = [
            'DEBUG aggiorna_dati_meteo.js ' + VERSIONE_SCRIPT +
                '   (tocca per comprimere; senza ?debug=1 non compare)',
            'scheda: ' + (document.hidden ? 'NASCOSTA' : 'visibile') +
                '   timer: ' + (timerId ? 'attivo' : 'fermo') +
                '   prossimo: ' + (prossimoAt ? Math.max(0, Math.round((prossimoAt - Date.now()) / 1000)) + ' s' : '-') +
                '   iframe: ' + (marcati.length ? marcati.join(' ') : 'NESSUNO (manca data-aggiorna o data-aggiorna-ogni?)'),
            'richiesta: ' + (r ? oraBreve(r.ora) + ' (' + fa(r.ora) + ')  motivo=' + r.motivo + '  ' + r.url : '-'),
            'risposta:  ' + (p ? oraBreve(p.ora) + '  HTTP ' + p.http + '  ' + p.ms + ' ms  ' + p.testo : (inCorso ? 'in attesa...' : '-')),
            'esito:     ' + dbg.esito,
            'memoria:   ' + (versioni ? JSON.stringify({ oggi: versioni.oggi, canali: versioni.canali }) : '-'),
            '--- eventi ---'
        ].concat(dbg.eventi);
        bannerEl.textContent = righe.join('\n');
    }
 
    /* ---------------- HELPER ---------------- */
 
    function iframeMarcati() {
        return Array.prototype.slice.call(document.querySelectorAll('iframe[data-aggiorna]'));
    }
 
    function iframeATempo() {
        return Array.prototype.slice.call(document.querySelectorAll('iframe[data-aggiorna-ogni]'));
    }
 
    function minutiDi(fr) {
        var m = parseFloat(fr.getAttribute('data-aggiorna-ogni'));
        return m > 0 ? m : 30;
    }
 
    /** Ora di caricamento degli iframe a tempo (anche navigazioni interne). */
    function segnaCaricamenti() {
        iframeATempo().forEach(function (fr) {
            fr._meteoCaricato = Date.now();
            fr.addEventListener('load', function () { fr._meteoCaricato = Date.now(); });
        });
    }
 
    /**
     * Iframe a tempo: carica la versione nuova in un riquadro nascosto sopra
     * quello visibile; se entro ATTESA_NUOVA_MS arriva il suo messaggio di
     * altezza (= pagina arrivata davvero) prende il posto del vecchio, che
     * viene tolto. Altrimenti si scarta e il vecchio resta com'e'.
     * Il nuovo nasce gia' nel suo posto definitivo: spostare un iframe nel
     * DOM lo ricaricherebbe.
     */
    function sostituisciSeArriva(fr, motivo) {
        if (fr._meteoInArrivo) return;
        var padre = fr.parentNode;
        if (!padre) return;
        var id = fr.id || '?';
        var nuovo = document.createElement('iframe');
        // data-aggiorna-ogni NON si copia ora: il riquadro nascosto non deve essere sorvegliato a sua volta
        ['class', 'width', 'frameborder', 'scrolling', 'title'].forEach(function (a) {
            if (fr.hasAttribute(a)) nuovo.setAttribute(a, fr.getAttribute(a));
        });
        nuovo.setAttribute('aria-hidden', 'true');
        nuovo.style.cssText = 'position:absolute;left:0;top:0;width:' + (fr.clientWidth || padre.clientWidth) + 'px;' +
                              'height:' + (fr.clientHeight || 300) + 'px;visibility:hidden;pointer-events:none;';
        fr._meteoInArrivo = true;
        var inizio = Date.now(), chiuso = false, timer = null;
 
        function fine(ok, altezza) {
            if (chiuso) return;
            chiuso = true;
            clearTimeout(timer);
            window.removeEventListener('message', ascolta);
            fr._meteoInArrivo = false;
            if (ok) {
                nuovo.style.cssText = 'height:' + (altezza + 16) + 'px;';
                nuovo.removeAttribute('aria-hidden');
                if (fr.parentNode) fr.parentNode.removeChild(fr);
                nuovo.id = id;
                nuovo.setAttribute('data-aggiorna-ogni', fr.getAttribute('data-aggiorna-ogni'));
                nuovo._meteoCaricato = Date.now();
                nuovo.addEventListener('load', function () { nuovo._meteoCaricato = Date.now(); });
                ultimoReload = Date.now();
                dbg.esito = id + ': versione nuova arrivata in ' + Math.round((Date.now() - inizio) / 1000) + ' s -> sostituita (' + motivo + ')';
            } else {
                if (nuovo.parentNode) nuovo.parentNode.removeChild(nuovo);
                // la prossima prova fra RIPROVA_MIN minuti invece dei soliti minuti dell'iframe
                fr._meteoCaricato = Date.now() - (minutiDi(fr) - RIPROVA_MIN) * 60000;
                dbg.esito = id + ': server non raggiungibile (nessuna risposta in ' + ATTESA_NUOVA_MS / 1000 +
                            ' s): tengo la versione precedente, riprovo fra ' + RIPROVA_MIN + ' min';
            }
            evento(dbg.esito);
            programma();
        }
        function ascolta(e) {
            if (e.source !== nuovo.contentWindow) return;
            var d = e.data;
            if (d && d.action === 'resize' && d.height) {
                var h = parseInt(d.height, 10);
                if (h > 100 && h < 20000) fine(true, h);
            }
        }
        window.addEventListener('message', ascolta);
        timer = setTimeout(function () { fine(false); }, ATTESA_NUOVA_MS);
        nuovo.src = conAntiCache(fr.src);
        padre.appendChild(nuovo);
        evento(id + ': carico la versione nuova in un riquadro nascosto (' + motivo + ')');
    }
 
    /** Ricarica gli iframe a tempo caricati da almeno i loro minuti. */
    function controllaEta(motivo) {
        var ric = [];
        iframeATempo().forEach(function (fr) {
            var eta = Date.now() - (fr._meteoCaricato || 0);
            if (eta >= minutiDi(fr) * 60000 && !fr._meteoInArrivo) {
                ric.push((fr.id || '?') + ' (' + Math.round(eta / 60000) + ' min)');
                sostituisciSeArriva(fr, motivo);
            }
        });
        if (ric.length) dbg.esito = 'a tempo (' + motivo + '): ' + ric.join(' ') + ', attendo la versione nuova';
    }
 
    /** ms alla prossima scadenza di un iframe a tempo, o null se non ce ne sono. */
    function prossimaScadenza() {
        var min = null;
        iframeATempo().forEach(function (fr) {
            var r = (fr._meteoCaricato || 0) + minutiDi(fr) * 60000 - Date.now();
            if (min === null || r < min) min = r;
        });
        return min;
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
        return min;   // null se in pagina non ci sono iframe con canali
    }
 
    /** URL in cui l'iframe si trova ADESSO (non l'attributo src). */
    function urlCorrente(fr) {
        if (fr._meteoVersoBase) return fr._meteoVersoBase;   // ritorno alla base in corso (2.7)
        try {
            var h = fr.contentWindow.location.href;
            if (h && h !== 'about:blank') return h;
        } catch (e) { /* altro dominio: si usa src */ }
        return fr.src;
    }
 
    /** Imposta/sostituisce il parametro t= (senza URL(), per browser vecchi). */
    function conAntiCache(url) {
        var hash = '';
        var i = url.indexOf('#');
        if (i !== -1) { hash = url.slice(i); url = url.slice(0, i); }
        url = url.replace(/([?&])t=[^&]*(&|$)/, function (m, a, b) { return b ? a : ''; });
        url = url.replace(/[?&]$/, '');
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 't=' + Date.now() + hash;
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
 
    /* ---------------- RITORNO ALLA VISTA BASE (2.7) ---------------- */
 
    /** Percorso di un URL (senza URL(), per browser vecchi). */
    function percorso(url) {
        var a = document.createElement('a');
        a.href = url;
        var p = a.pathname || '';
        return p.charAt(0) === '/' ? p : '/' + p;
    }
 
    /** Perche' l'iframe NON e' nella vista base ('' se ci e'). */
    function fuoriBase(fr) {
        try {
            var w = fr.contentWindow;
            if (percorso(w.location.href) !== percorso(fr.getAttribute('src'))) return 'altra pagina';
            if (w.document.querySelector(SEL_APERTI)) return 'finestra aperta';
        } catch (e) { /* altro dominio: non si tocca */ }
        return '';
    }
 
    /** Iframe con data-torna-base: se non sono nella vista base, ci tornano. */
    function tornaAllaBase(motivo) {
        Array.prototype.slice.call(document.querySelectorAll('iframe[data-torna-base]')).forEach(function (fr) {
            var perche = fuoriBase(fr);
            if (!perche) return;
            var a = document.createElement('a');
            a.href = fr.getAttribute('src');                 // indirizzo completo della pagina iniziale
            var base = conAntiCache(a.href);
            // finche' la base non e' caricata, un reload per dati nuovi deve andare li' e non sulla pagina vecchia
            fr._meteoVersoBase = base;
            function caricata() { fr._meteoVersoBase = null; fr.removeEventListener('load', caricata); }
            fr.addEventListener('load', caricata);
            try { fr.contentWindow.location.replace(base); } catch (e) { fr.src = base; }
            ultimoReload = Date.now();
            evento((fr.id || '?') + ': ' + perche + ' -> torno alla vista base (' + motivo + ')');
        });
    }
 
    function ricaricaTutti() {
        evento('reload manuale di tutti gli iframe');
        iframeMarcati().forEach(ricaricaIframe);
        iframeATempo().forEach(function (fr) { sostituisciSeArriva(fr, 'manuale'); });
    }
 
    /* ---------------- CONTROLLO VERSIONE ---------------- */
 
    function applica(nuovo) {
        var vecchio = versioni;
        versioni = nuovo;
        if (!vecchio) { dbg.esito = 'prima versione memorizzata (nessun reload)'; return; }
 
        if (vecchio.oggi && nuovo.oggi && vecchio.oggi !== nuovo.oggi) {
            iframeMarcati().forEach(ricaricaIframe);
            dbg.esito = 'cambio giorno ' + vecchio.oggi + ' -> ' + nuovo.oggi + ': ricaricati tutti gli iframe';
            evento(dbg.esito);
            return;
        }
 
        var cambiati = Object.keys(nuovo.canali).filter(function (k) {
            var a = vecchio.canali ? vecchio.canali[k] : null;
            var b = nuovo.canali[k];
            return a != null && b != null && a !== b;  // null = errore -> ignora
        });
        if (!cambiati.length) { dbg.esito = 'invariato'; return; }
 
        var ricaricati = [];
        iframeMarcati().forEach(function (fr) {
            var tocca = canaliDi(fr).some(function (c) { return cambiati.indexOf(c) !== -1; });
            if (tocca) { ricaricaIframe(fr); ricaricati.push(fr.id || '?'); }
        });
        dbg.esito = 'cambiati: ' + cambiati.join(',') +
                    ' -> ricaricati: ' + (ricaricati.length ? ricaricati.join(' ') : 'nessun iframe di quel canale');
        evento(dbg.esito);
    }
 
    function controlla(forza, motivo) {
        motivo = motivo || 'manuale';
        if (attivo && motivo !== 'avvio') controllaEta(motivo);   // iframe a tempo: nessuna richiesta di rete
        if (inCorso) { evento('salto (' + motivo + '): richiesta gia\' in corso'); return; }
        if (!iframeMarcati().length) {                             // solo iframe a tempo (o nessuno)
            if (!iframeATempo().length) dbg.esito = 'nessun iframe con data-aggiorna: niente da fare';
            else if (motivo === 'avvio') dbg.esito = 'iframe a tempo: controllo quando torni sulla scheda';
            programma();
            disegnaBanner();
            return;
        }
        var ora = Date.now();
        if (!forza && ora - ultimoControllo < GAP_MIN_MS) {
            evento('salto (' + motivo + '): ultimo controllo ' + fa(ultimoControllo) + ' (< ' + GAP_MIN_MS / 1000 + ' s)');
            return;
        }
 
        inCorso = true;
        ultimoControllo = ora;
        var url = URL_VERSIONE + '?t=' + ora;
        dbg.richiesta = { ora: ora, motivo: motivo, url: url };
        dbg.risposta = null;
        evento('richiesta (' + motivo + ')');
 
        var finito = false;
        function fine(http, testo) {
            if (finito) return;
            finito = true;
            inCorso = false;
            dbg.risposta = { ora: Date.now(), http: http, ms: Date.now() - ora, testo: testo };
            programma();
            disegnaBanner();
        }
 
        try {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', url, true);
            xhr.timeout = TIMEOUT_MS;
            xhr.setRequestHeader('Cache-Control', 'no-cache');
            xhr.onload = function () {
                var testo = (xhr.responseText || '').slice(0, 300);
                if (xhr.status !== 200) {
                    dbg.esito = 'ERRORE: HTTP ' + xhr.status;
                    evento(dbg.esito);
                    return fine(xhr.status, testo);
                }
                try {
                    var j = JSON.parse(xhr.responseText);
                    if (j && j.canali) applica(j);
                    else { dbg.esito = 'ERRORE: JSON senza "canali"'; evento(dbg.esito); }
                } catch (e) {
                    dbg.esito = 'ERRORE: risposta non e\' JSON (' + e.message + ')';
                    evento(dbg.esito);
                }
                fine(xhr.status, testo);
            };
            xhr.onerror   = function () { dbg.esito = 'ERRORE: rete'; evento(dbg.esito); fine(0, ''); };
            xhr.ontimeout = function () { dbg.esito = 'ERRORE: timeout ' + TIMEOUT_MS / 1000 + ' s'; evento(dbg.esito); fine(0, ''); };
            xhr.send();
        } catch (e) {
            dbg.esito = 'ERRORE JS: ' + e.message;
            evento(dbg.esito);
            fine(0, '');
        }
    }
 
    function programma() {
        clearTimeout(timerId);
        timerId = null;
        prossimoAt = 0;
        if (!attivo || document.hidden) return;        // scheda nascosta: timer fermo
        var ms = intervallo(), sc = prossimaScadenza();
        if (sc !== null) ms = (ms === null) ? sc : Math.min(ms, sc);
        if (ms === null) return;                         // niente da sorvegliare
        ms = Math.max(ms, 1000);
        prossimoAt = Date.now() + ms;
        timerId = setTimeout(function () { controlla(true, 'timer'); }, ms);
    }
 
    /* ---------------- EVENTI ---------------- */
 
    document.addEventListener('visibilitychange', function () {
        evento('visibilitychange -> ' + (document.hidden ? 'nascosta' : 'visibile'));
        if (!attivo) return;
        if (document.hidden) { clearTimeout(timerId); timerId = null; prossimoAt = 0; return; }
        tornaAllaBase('scheda visibile');
        controlla(false, 'scheda visibile');
    });
 
    window.addEventListener('pageshow', function (e) {
        evento('pageshow persisted=' + !!e.persisted);
        if (attivo && e.persisted) { tornaAllaBase('bfcache'); controlla(true, 'bfcache'); }
    });
 
    window.addEventListener('online', function () {
        evento('online');
        if (attivo) controlla(false, 'online');
    });
 
    window.addEventListener('error', function (e) {
        if (dbg.attivo) evento('errore JS pagina: ' + (e.message || '?') + ' @ ' + (e.filename || '').split('/').pop() + ':' + (e.lineno || '?'));
    });
 
    window.addEventListener('meteo:refresh', ricaricaTutti);
 
    /**
     * L'iframe e' stato preso da una copia salvata dal browser invece che
     * dal server? (transferSize 0 con contenuto presente = nessun byte in rete)
     */
    function daCopiaSalvata(fr) {
        try {
            var e = fr.contentWindow.performance.getEntriesByType('navigation')[0];
            return !!(e && e.transferSize === 0 && e.decodedBodySize > 0);
        } catch (x) {
            return false;   // browser senza questo dato o altro dominio
        }
    }
 
    /** Al PRIMO caricamento di ogni iframe: se arriva da una copia, ricarica. */
    function sorvegliaPrimoCaricamento(fr) {
        var fatto = false;
        function verifica() {
            if (fatto) return;
            fatto = true;
            if (document.wasDiscarded || daCopiaSalvata(fr)) {
                evento((fr.id || '?') + ': arrivato da copia salvata' +
                       (document.wasDiscarded ? ' (scheda riattivata)' : '') + ' -> ricarico');
                if (fr.hasAttribute('data-aggiorna-ogni')) sostituisciSeArriva(fr, 'copia salvata');
                else ricaricaIframe(fr);
            }
        }
        var doc = null;
        try { doc = fr.contentDocument; } catch (x) { /* altro dominio */ }
        if (doc && doc.readyState === 'complete' && doc.URL !== 'about:blank') verifica();
        else fr.addEventListener('load', verifica);
    }
 
    function avvio() {
        dbg.attivo = debugRichiesto();
        recuperaEventi();
        if (dbg.attivo) creaBanner();
        evento('avvio script ' + VERSIONE_SCRIPT + (document.wasDiscarded ? ' (scheda riattivata)' : ''));
        segnaCaricamenti();
        iframeMarcati().concat(iframeATempo()).forEach(sorvegliaPrimoCaricamento);
        controlla(true, 'avvio');
    }
 
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', avvio);
    } else {
        avvio();
    }
 
    /* ---------------- API CONSOLE (compatibile con la 1.x) ---------------- */
 
    window.meteoIframe = {
        versione:      VERSIONE_SCRIPT,
        controlla:     function () { controlla(true, 'console'); },
        reload:        ricaricaTutti,
        start:         function () { attivo = true; controlla(true, 'start'); },
        stop:          function () { attivo = false; clearTimeout(timerId); timerId = null; prossimoAt = 0; evento('stop'); },
        isRunning:     function () { return attivo && timerId !== null; },
        lastRefreshAt: function () { return ultimoReload; },
        versioni:      function () { return versioni; },
        tornaBase:     function () { tornaAllaBase('console'); },
        invecchia:     function (min) { iframeATempo().forEach(function (fr) { fr._meteoCaricato -= (min || 31) * 60000; }); controlla(true, 'console'); },
        stato:         function () { return dbg; }
    };
})();
 