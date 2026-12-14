<?php
/**
 * ============================================================================
 * ISTOGRAMMA GIORNI CONSECUTIVI PER SOGLIA - grafico_stat2_isto_display.php
 * Versione: 1.2 - 2026-12-12
 *   - 1.2: Header Cache-Control: no-store, la pagina non viene
 *          salvata dal browser (iframe sempre fresco, anche a scheda riattivata)
 *   - 1.1: barre a meta' spessore (istogramma piu' compresso)
 * ============================================================================
 * Per la soglia scelta nella tabella stat2 mostra quante serie di giorni
 * consecutivi di ciascuna durata esatta (1, 2, 3, ... n) ci sono state nella
 * stagione in corso, confrontate con la stagione precedente.
 *
 * PARAMETRI GET:
 *   ?campo=temp_min_abs|temp_max_abs   (default temp_min_abs)
 *   ?op=>=|>|<=|<                      (default <)
 *   ?val=NUM                           (default 0)
 *   ?ref_data=YYYY-MM-DD               (opzionale, come la tabella)
 *   ?confronto=completa|periodo        (default completa)
 *   ?ritorno=tabella_stat2_display.php?...  (pagina da riaprire con "Tabella")
 *
 * Comunicazione con il padre (stat_display.php) via postMessage:
 *   - resize       : aggiorna altezza iframe
 *   - tornaTabella : torna alla tabella stat2 (srcRitorno = pagina esatta)
 *
 * Dati: getStat2IstoData() in api/api_tabella_stat_data.php
 */

// Il browser non deve salvare questa pagina: e' mostrata in un iframe e deve
// essere sempre fresca (anche quando Chrome riattiva la scheda o ripristina
// le schede). Va inviata PRIMA di qualsiasi require o output.
header('Cache-Control: no-store, max-age=0');

ini_set('display_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../envelop_lettura.php';
require_once __DIR__ . '/api/api_tabella_stat_data.php';

// Pagina di ritorno: accettata solo se e' la tabella stat2 (con eventuali parametri)
$ritorno = 'tabella_stat2_display.php';
if (isset($_GET['ritorno'])
    && preg_match('/^tabella_stat2_display\.php(\?[A-Za-z0-9_=&%.\-+]*)?$/', $_GET['ritorno'])) {
    $ritorno = $_GET['ritorno'];
}

$response = getStat2IstoData();

if (!$response['success']) {
    echo "<div style='font-family:Arial;font-size:13px;color:#c00;padding:10px;'>
            Errore: " . htmlspecialchars($response['error'] ?? 'Dati non disponibili') . "
          </div>";
    exit;
}

$soglia    = $response['soglia'];
$confronto = $response['confronto'];
$meta      = $response['meta'];
$caldo     = ($soglia['tipo'] === 'caldo');

// Parametri correnti (per ricaricare la pagina cambiando solo il confronto)
$params_base = [
    'campo'   => $soglia['campo'],
    'op'      => $soglia['op'],
    'val'     => $soglia['val'],
    'ritorno' => $ritorno,
];
if ($meta['ref_data'] !== null) $params_base['ref_data'] = $meta['ref_data'];

$dati_js = json_encode([
    'att' => $response['att'],
    'rif' => $response['rif'],
], JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Istogramma giorni consecutivi</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            background: #fff;
            padding: 6px 0 10px 0;
        }

        /* ---- barra cima (speculare a grafico_stat2) ---- */
        .top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 95%;
            margin: 4px auto 6px auto;
            gap: 6px;
        }
        .btn-torna {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            font-size: 10px;
            font-weight: bold;
            cursor: pointer;
            padding: 4px 10px;
            border-radius: 3px;
            border: 2px solid black;
            background: transparent;
            color: black;
            user-select: none;
            white-space: nowrap;
            transition: all 0.2s ease;
        }
        .btn-torna:hover { border-color: #3366cc; color: #3366cc; }
        .titolo {
            flex: 1;
            text-align: center;
            font-size: 12px;
            font-weight: bold;
            color: #333;
        }
        .sel-confronto {
            font-size: 10px;
            padding: 2px 4px;
            border: 1px solid #ccc;
            border-radius: 3px;
            background: #fff;
            color: #333;
            cursor: pointer;
        }

        /* ---- legenda ---- */
        .legenda {
            max-width: 95%;
            margin: 0 auto 8px auto;
            display: flex;
            flex-wrap: wrap;
            gap: 4px 14px;
            font-size: 10px;
            color: #555;
        }
        .sw {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 2px;
            vertical-align: middle;
            margin-right: 4px;
        }
        .tratt { background-image: repeating-linear-gradient(45deg, rgba(255,255,255,0.45) 0 3px, transparent 3px 6px); }
        .ast { color: #e08000; font-weight: bold; }

        /* ---- istogramma ---- */
        .chart-wrap { max-width: 95%; margin: 0 auto; display: flex; }
        .y-axis { position: relative; width: 22px; height: 160px; flex-shrink: 0; }
        .y-axis span {
            position: absolute;
            right: 4px;
            font-size: 9px;
            color: #aaa;
            transform: translateY(50%);
        }
        .plot {
            position: relative;
            flex: 1;
            height: 160px;
            border-left: 1px solid #ccc;
            border-bottom: 1px solid #ccc;
            display: flex;
            align-items: flex-end;
        }
        .grid { position: absolute; left: 0; right: 0; height: 1px; background: #f0f0f0; }
        .grp {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: flex-end;
            gap: 1px;
            height: 100%;
            position: relative;
            z-index: 1;
        }
        .bar { width: 19%; max-width: 11px; border-radius: 2px 2px 0 0; position: relative; }
        .bar .n {
            position: absolute;
            top: -13px;
            left: -4px;
            right: -4px;
            text-align: center;
            font-size: 9px;
            font-weight: bold;
            color: #555;
            white-space: nowrap;
        }
        .x-axis { max-width: 95%; margin: 2px auto; display: flex; padding-left: 22px; }
        .x-axis span { flex: 1; text-align: center; font-size: 10px; color: #777; }
        .x-title {
            max-width: 95%;
            margin: 0 auto 10px auto;
            text-align: center;
            font-size: 10px;
            color: #999;
        }
        .vuoto {
            max-width: 95%;
            margin: 20px auto;
            text-align: center;
            color: #999;
            font-size: 11px;
        }

        /* ---- riepilogo ---- */
        .stats-wrap {
            max-width: 95%;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }
        .stats-anno { border: 1px solid #ddd; border-radius: 4px; padding: 6px 8px; }
        .stats-anno-title { font-size: 11px; font-weight: bold; color: #666; margin-bottom: 4px; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; }
        .stat-card { text-align: center; background: #fafafa; border-radius: 3px; padding: 4px 2px; }
        .stat-card .val { font-size: 15px; font-weight: bold; }
        .stat-card .lbl { font-size: 9px; color: #888; }
        .stat-card .sub { font-size: 8px; color: #aaa; }

        /* ---- serie interrotte e note ---- */
        .interrotte {
            max-width: 95%;
            margin: 8px auto 0 auto;
            font-size: 10px;
            color: #666;
            line-height: 1.5;
        }
        .interrotte b { color: #e08000; }
        .stat-footer {
            max-width: 95%;
            margin: 8px auto 0 auto;
            font-size: 9px;
            color: #aaa;
            text-align: right;
        }

        /* ---- tooltip ---- */
        .bar-tooltip {
            position: fixed;
            background: rgba(40,40,40,0.88);
            color: #fff;
            font-size: 11px;
            font-weight: bold;
            padding: 3px 7px;
            border-radius: 3px;
            pointer-events: none;
            white-space: nowrap;
            z-index: 9999;
            display: none;
        }

        th, td { font-size: 11px; }
    </style>
</head>
<body>

<div class="top-bar">
    <button class="btn-torna" id="btn-torna">&#8592; Tabella</button>
    <span class="titolo"><?= $soglia['label'] ?> &middot; giorni consecutivi</span>
    <select class="sel-confronto" id="sel-confronto" title="Periodo della stagione precedente usato per il confronto">
        <option value="completa"<?= $confronto === 'completa' ? ' selected' : '' ?>>Confronto: stagione completa</option>
        <option value="periodo"<?= $confronto === 'periodo' ? ' selected' : '' ?>>Confronto: stesso periodo</option>
    </select>
</div>

<div class="legenda" id="legenda"></div>

<div id="chart-area">
    <div class="chart-wrap">
        <div class="y-axis" id="y-axis"></div>
        <div class="plot" id="plot"></div>
    </div>
    <div class="x-axis" id="x-axis"></div>
    <div class="x-title">durata della serie (giorni consecutivi esatti) &middot; altezza = numero di serie</div>
</div>

<div class="stats-wrap" id="stats"></div>
<div class="interrotte" id="interrotte"></div>

<div class="stat-footer">
    <?php if ($meta['ref_data'] !== null): ?>situazione al <?= htmlspecialchars(stat2FmtDataBreve($meta['ref_data'])) ?> &middot; <?php endif; ?>aggiornato: <?= htmlspecialchars($meta['generato_il']) ?>
</div>

<div id="bar-tooltip" class="bar-tooltip"></div>

<script>
var DATI      = <?= $dati_js ?>;
var CALDO     = <?= $caldo ? 'true' : 'false' ?>;
var RITORNO   = <?= json_encode($ritorno) ?>;
var PARAMS    = <?= json_encode($params_base) ?>;
var COL_ATT   = CALDO ? '#E24B4A' : '#0C447C';
var COL_RIF   = CALDO ? '#d9c2c2' : '#b8c4d0';
var COL_RIF_T = CALDO ? '#9a6a6a' : '#6a7b8c';   // testo card stagione precedente

// ---- tooltip ----
var tip = document.getElementById('bar-tooltip');
function showTip(e, html) {
    tip.innerHTML = html;
    tip.style.display = 'block';
    var x = e.clientX + 10;
    if (x + tip.offsetWidth > window.innerWidth - 4) x = window.innerWidth - tip.offsetWidth - 4;
    tip.style.left = Math.max(4, x) + 'px';
    tip.style.top  = (e.clientY - tip.offsetHeight - 8) + 'px';
}
function hideTip() { tip.style.display = 'none'; }

function periodo(s) { return s.dal === s.al ? s.dal_lbl : s.dal_lbl + '&ndash;' + s.al_lbl; }
function notaInterr(s) {
    var m = [];
    if (s.manca_prima_lbl) m.push(s.manca_prima_lbl);
    if (s.manca_dopo_lbl)  m.push(s.manca_dopo_lbl);
    return m.length ? ' <span class="ast">(manca ' + m.join(' e ') + ')</span>' : '';
}

function render() {
    var A = DATI.att, R = DATI.rif;
    var tutte = A.serie.concat(R.serie);
    var haAperte = tutte.some(function (s) { return s.aperta; });
    var haInterr = tutte.some(function (s) { return s.interrotta; });

    // legenda
    document.getElementById('legenda').innerHTML =
        '<span><span class="sw" style="background:' + COL_ATT + '"></span>' + A.label + '</span>' +
        '<span><span class="sw" style="background:' + COL_RIF + '"></span>' + R.label + '</span>' +
        (haAperte ? '<span><span class="sw tratt" style="background-color:#888"></span>serie ancora aperta</span>' : '') +
        (haInterr ? '<span><span class="ast">*</span> serie interrotta da dato mancante</span>' : '');

    if (tutte.length === 0) {
        document.getElementById('chart-area').innerHTML =
            '<div class="vuoto">Nessun giorno oltre la soglia nei due periodi</div>';
    } else {
        // conteggi per durata
        var maxLen = 1, maxN = 1;
        function conta(serie) {
            var c = {};
            serie.forEach(function (s) {
                c[s.len] = (c[s.len] || 0) + 1;
                if (s.len > maxLen) maxLen = s.len;
            });
            return c;
        }
        var cA = conta(A.serie), cR = conta(R.serie);
        for (var k in cA) maxN = Math.max(maxN, cA[k]);
        for (var k2 in cR) maxN = Math.max(maxN, cR[k2]);
        maxN = Math.max(maxN, 2);
        var scala = maxN * 1.15;   // margine per l'etichetta sopra la barra piu' alta

        // asse Y (tacche intere) + griglia
        var plot = document.getElementById('plot'), yax = document.getElementById('y-axis');
        plot.innerHTML = '';
        yax.innerHTML  = '';
        var passo = maxN <= 6 ? 1 : Math.ceil(maxN / 6);
        for (var y = 0; y <= maxN; y += passo) {
            var pct = y / scala * 100;
            yax.innerHTML += '<span style="bottom:' + pct + '%">' + y + '</span>';
            if (y > 0) {
                var g = document.createElement('div');
                g.className = 'grid';
                g.style.bottom = pct + '%';
                plot.appendChild(g);
            }
        }

        // un gruppo per OGNI durata 1..maxLen, anche se vuoto
        var xax = document.getElementById('x-axis');
        xax.innerHTML = '';
        var passoX = maxLen <= 20 ? 1 : Math.ceil(maxLen / 20);   // etichette diradate se serie lunghe
        for (var L = 1; L <= maxLen; L++) {
            var grp = document.createElement('div');
            grp.className = 'grp';
            [[A, cA, COL_ATT], [R, cR, COL_RIF]].forEach(function (t) {
                var lato = t[0], n = t[1][L] || 0;
                var sel = lato.serie.filter(function (s) { return s.len === L; });
                var aperta = sel.some(function (s) { return s.aperta; });
                var interr = sel.some(function (s) { return s.interrotta; });

                var b = document.createElement('div');
                b.className = 'bar' + (aperta ? ' tratt' : '');
                b.style.height = (n / scala * 100) + '%';
                b.style.backgroundColor = t[2];
                if (n > 0) b.innerHTML = '<span class="n">' + n + (interr ? '<span class="ast">*</span>' : '') + '</span>';

                if (n > 0) {
                    var html = lato.label + ': ' + n + ' serie di ' + L + ' gg';
                    sel.forEach(function (s) {
                        html += '<br>' + periodo(s) + (s.aperta ? ' (aperta)' : '') + notaInterr(s);
                    });
                    b.addEventListener('mousemove', function (e) { showTip(e, html); });
                    b.addEventListener('mouseleave', hideTip);
                    b.addEventListener('click', function (e) { showTip(e, html); });   // touch
                }
                grp.appendChild(b);
            });
            plot.appendChild(grp);
            xax.innerHTML += '<span>' + ((L === 1 || L % passoX === 0) ? L : '') + '</span>';
        }
    }

    // card riepilogo
    var html = '';
    [[A, COL_ATT], [R, COL_RIF_T]].forEach(function (t) {
        var S = t[0], col = t[1], pl = null;
        S.serie.forEach(function (s) { if (!pl || s.len > pl.len) pl = s; });
        html += '<div class="stats-anno"><div class="stats-anno-title">' + S.label + '</div><div class="stats-grid">'
            + '<div class="stat-card"><div class="val" style="color:' + col + '">' + S.serie.length + '</div><div class="lbl">serie</div></div>'
            + '<div class="stat-card"><div class="val" style="color:' + col + '">' + S.giorni + '</div><div class="lbl">giorni totali</div></div>'
            + '<div class="stat-card"><div class="val" style="color:' + col + '">' + (pl ? pl.len : '&mdash;') + '</div><div class="lbl">serie pi&ugrave; lunga</div>'
            + (pl ? '<div class="sub">' + periodo(pl) + '</div>' : '') + '</div>'
            + '</div></div>';
    });
    document.getElementById('stats').innerHTML = html;

    // elenco serie interrotte da dati mancanti + giorni mancanti
    var righe = [];
    [A, R].forEach(function (S) {
        var el = S.serie.filter(function (s) { return s.interrotta; })
            .map(function (s) { return s.len + ' gg ' + periodo(s) + notaInterr(s); });
        if (el.length) righe.push('<b>' + S.label + ':</b> ' + el.join('; '));
    });
    var mm = 'giorni senza dato: ' + A.mancanti + ' (in corso) / ' + R.mancanti + ' (precedente)';
    document.getElementById('interrotte').innerHTML =
        (righe.length ? '<span class="ast">*</span> Serie interrotte da dati mancanti (la durata reale potrebbe essere maggiore):<br>'
                        + righe.join('<br>') + '<br>' : '')
        + '<span style="color:#aaa;">' + mm + '</span>';

    sendResize();
}

// ---- cambio confronto: ricarica con gli stessi parametri ----
document.getElementById('sel-confronto').addEventListener('change', function () {
    var p = [];
    for (var k in PARAMS) p.push(encodeURIComponent(k) + '=' + encodeURIComponent(PARAMS[k]));
    p.push('confronto=' + encodeURIComponent(this.value));
    window.location.href = window.location.pathname + '?' + p.join('&');
});

// ---- torna alla tabella (stessa ref_data / soglia custom di partenza) ----
document.getElementById('btn-torna').addEventListener('click', function () {
    window.parent.postMessage({
        action:     'tornaTabella',
        iframeId:   'stat-iframe-tab2',
        src:        'tabella_stat2_display.php',
        srcRitorno: RITORNO
    }, '*');
});

// ---- altezza reale al padre ----
function sendResize() {
    window.parent.postMessage({
        action:   'resize',
        iframeId: 'stat-iframe-tab2',
        height:   document.body.scrollHeight
    }, '*');
}

document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('.bar')) hideTip();
});
window.addEventListener('load', function () {
    render();
    setTimeout(sendResize, 300);
});
</script>

</body>
</html>
