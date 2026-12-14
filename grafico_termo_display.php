<?php
/**
 * ============================================================================
 * STATISTICA TERMICA (STI) - grafico_termo_display.php
 * ============================================================================
 * Versione: 1.9 - 12/12/2026
 *
 * Storico versioni:
 *   1.9 (12/12/2026) Header Cache-Control: no-store, la pagina non viene
 *       salvata dal browser (iframe sempre fresco, anche a scheda riattivata).
 *   1.8 (15/11/2026) Clima mese per mese: selettore dell'anno (menu e frecce),
 *       intestazione a due righe con quattro colonne nuove: massima e minima
 *       assoluta del mese nell'anno scelto (con il giorno) e record assoluti
 *       del mese (con giorno e anno), dai dati giornalieri della stazione
 *       (dal 15/04/2025, chiave 'estremi' dell'API v1.1). Sul telefono la
 *       tabella scorre in orizzontale col dito, la colonna Mese resta fissa.
 *   1.7 (15/11/2026) Classifiche: barre su scala comune alle due tabelle.
 *       Barra piena = periodo piu' caldo di tutti gli anni, quasi vuota = il
 *       piu' freddo; nella tabella dei freddi la barra non e' piu' rovesciata.
 *   1.6 (14/11/2026) Classifiche sotto il Theil-Sen: seguono periodo e
 *       variabile scelti per il Theil-Sen; a sinistra i piu' caldi, a destra
 *       i piu' freddi. Tolti il selettore Variabile delle classifiche, i
 *       pulsanti Piu' caldi / Piu' freddi e le classifiche fisse
 *       (gennaio-ultimo mese chiuso, ultima stagione completa).
 *   1.5 (25/10/2026) Anomalia scritta in °C. Legenda della tabella
 *       Situazione in forma di tabella a una riga: ogni cella ha colore,
 *       intervallo di STI e frequenza attesa (1/N, distribuzione normale),
 *       cosi' sul telefono le corrispondenze restano allineate.
 *   1.4 (25/10/2026) Tabella Situazione: accanto allo STI, tra parentesi,
 *       l'anomalia in °C rispetto alla media di riferimento della stessa
 *       finestra (valore − media). Sul telefono va a capo sotto lo STI.
 *   1.3 (25/10/2026) Zoom a finestra come in Plotly: col mouse si trascina sul
 *       grafico e si disegna il periodo da ingrandire (rettangolo azzurro);
 *       al rilascio il grafico mostra solo quel periodo. Shift + trascina =
 *       spostamento nel tempo; doppio clic o ✕ = serie intera. Tolto lo zoom
 *       con la rotellina: la rotellina torna a scorrere la pagina.
 *   1.2 (25/10/2026) Zoom solo col mouse, senza pulsanti: rotellina sul
 *       grafico = zoom attorno al cursore; trascinamento = spostamento;
 *       doppio clic = ingrandisci / torna alla serie intera. Quando c'e'
 *       zoom compare in alto a destra nel grafico un'etichetta col periodo
 *       visibile e una ✕ per tornare alla serie intera. Due dita sul telefono.
 *   1.1 (25/10/2026) Zoom orizzontale del grafico Andamento (vista Indice STI):
 *       pulsanti ◀ − + ▶ Tutto; Ctrl/Cmd + rotellina o pizzico del trackpad;
 *       due dita sul telefono; trascinamento col mouse per spostarsi;
 *       doppio clic per ingrandire / tornare alla serie intera.
 *       Con lo zoom l'asse Y si adatta ai dati visibili e compaiono le
 *       righe verticali di gennaio. Tooltip a un dito solo (due dita = zoom).
 *   1.0 prima versione.
 *
 * Iframe di termo_stat_display.php: indice termico standardizzato di
 * Simignano, analogo all'SPI della pioggia (grafico2_pluvio_display.php).
 *
 * Un iframe per blocco: ?sezione=situazione | andamento | anni | clima
 * (senza parametro mostra tutto, utile per le prove).
 *
 * Sezioni:
 *   1. Situazione: STI per media / media delle massime / media delle minime
 *      su 1, 3, 6, 12 mesi. Selettore: ultimo mese chiuso o stima di oggi.
 *   2. Andamento: serie dello STI oppure percentili mese per mese
 *      (p10-p90, p25-p75, mediana) con l'anno in corso sovrapposto.
 *      PALLINO PULSANTE = stima al giorno corrente, con barretta d'incertezza.
 *      Vista STI zoommabile sull'asse del tempo (v1.1).
 *   3. Confronto Theil-Sen: anomalie per anno di un periodo a scelta (anno,
 *      stagione, mese) con tendenza di Theil-Sen e test di Mann-Kendall;
 *      classifiche dello stesso periodo e variabile: piu' caldi a sinistra,
 *      piu' freddi a destra (v1.6).
 *   4. Clima mese per mese: normali, record e anno in corso, ordinabile.
 *
 * Dati: api/api_termo_stat_data.php (getTermoStatData). La pagina riceve i
 * valori mensili e i parametri di riferimento e calcola finestre, STI e
 * percentili nel browser: una sola richiesta, nessuna chiamata successiva.
 *
 * Comunicazione con la pagina contenitore via postMessage (action: resize).
 * iframeId: stat-iframe-termo1..4, uno per sezione (vedi $SEZIONI)
 */

// Il browser non deve salvare questa pagina: e' mostrata in un iframe e deve
// essere sempre fresca (anche quando Chrome riattiva la scheda o ripristina
// le schede). Va inviata PRIMA di qualsiasi require o output.
header('Cache-Control: no-store, max-age=0');

ini_set('display_errors', 0);
error_reporting(0);

// envelop.php fornisce $pdo (lettura+scrittura): serve a salvare i mesi chiusi.
require_once __DIR__ . '/../envelop.php';
require_once __DIR__ . '/api/api_termo_stat_data.php';

// Sezione richiesta dalla pagina contenitore e id dell'iframe corrispondente
$SEZIONI = [
    'situazione' => 'stat-iframe-termo1',
    'andamento'  => 'stat-iframe-termo2',
    'anni'       => 'stat-iframe-termo3',
    'clima'      => 'stat-iframe-termo4',
];
$sezione   = $_GET['sezione'] ?? '';
$tutto     = !isset($SEZIONI[$sezione]);
$iframe_id = $tutto ? 'stat-iframe-termo' : $SEZIONI[$sezione];
$mostra    = fn(string $s): bool => $tutto || $sezione === $s;

$response = getTermoStatData(true);

if (!$response['success']) {
    echo "<div style='font-family:Arial;font-size:13px;color:#c00;padding:10px;'>
            Errore: " . htmlspecialchars($response['error'] ?? 'Dati non disponibili') . "
          </div>";
    exit;
}

// Serie compatta: [ 'YYYY-MM', [media, media_max, media_min] ] (null = mese non valido)
$mesi = [];
foreach ($response['serie'] as $r) {
    $mesi[] = [
        substr($r['mese'], 0, 7),
        [$r['media'][1]['valore'], $r['media_max'][1]['valore'], $r['media_min'][1]['valore']],
    ];
}

$meta      = $response['meta'];
$mesi_js   = json_encode($mesi, JSON_UNESCAPED_UNICODE);
$par_js    = json_encode($response['parametri'], JSON_UNESCAPED_UNICODE);
$ult_js    = json_encode($response['ultimo'], JSON_UNESCAPED_UNICODE);
$stima_js  = json_encode($response['stima_oggi'], JSON_UNESCAPED_UNICODE);
$meta_js   = json_encode($meta, JSON_UNESCAPED_UNICODE);
// v1.8: estremi assoluti mensili; (object) cosi' anche vuoto e' un oggetto JS
$est_js    = json_encode((object)($response['estremi'] ?? []), JSON_UNESCAPED_UNICODE);
$oggi_disp = (new DateTime($meta['oggi']))->format('d/m/Y');
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- grafico_termo_display.php v1.8 - 15/11/2026 -->
    <title>Indice termico STI</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            background: #fff;
            padding: 6px 0 10px 0;
            color: #333;
            overflow-x: hidden;   /* l'alone del pallino pulsante non deve allargare la pagina */
        }
        .top-bar {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            max-width: 95%;
            margin: 4px auto 4px auto;
            gap: 6px;
            flex-wrap: wrap;
        }
        .titolo { font-size: 12px; font-weight: bold; color: #555; }
        .sottotitolo { font-size: 10px; color: #999; }
        .pannello { max-width: 95%; margin: 10px auto 0 auto; }
        .pannello + .pannello { margin-top: 22px; border-top: 1px dashed rgba(128,128,128,0.2); padding-top: 12px; }
        .pan-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }
        .pan-tit { font-size: 11px; font-weight: bold; color: #555; }
        .pan-nota { font-size: 10px; color: #888; margin-top: 4px; line-height: 1.4; }

        /* ---- selettori (stesso stile del pulsante grafico di tabella_stat) ---- */
        .sel-riga { display: flex; flex-wrap: wrap; gap: 6px 12px; margin-bottom: 6px; }
        .sel-gruppo { display: inline-flex; align-items: center; gap: 3px; flex-wrap: wrap; }
        .sel-periodo {
            font-family: Arial, sans-serif; font-size: 11px; font-weight: bold;
            border: 2px solid #000; border-radius: 3px; background: #fff; padding: 2px 4px; cursor: pointer;
        }
        .sel-periodo:focus-visible { outline: 2px solid #3366cc; }
        .sel-lab { font-size: 9px; color: #999; text-transform: uppercase; letter-spacing: .04em; margin-right: 2px; }
        .btn {
            font-family: Arial, sans-serif;
            font-size: 10px;
            font-weight: bold;
            cursor: pointer;
            padding: 3px 8px;
            border-radius: 3px;
            border: 2px solid #000;
            background: transparent;
            color: #000;
            user-select: none;
            white-space: nowrap;
            transition: all 0.2s ease;
        }
        .btn:hover { border-color: #3366cc; color: #3366cc; }
        .btn.attivo, .btn.attivo:hover { background: #333; border-color: #333; color: #fff; }
        .btn:focus-visible { outline: 2px solid #3366cc; outline-offset: 1px; }
        .btn:disabled, .btn:disabled:hover { opacity: .3; cursor: default; border-color: #000; color: #000; }

        /* ---- zoom del grafico Andamento (v1.1) ---- */
        .zoom-reset {
            position: absolute; top: 4px; right: 26px; z-index: 3;
            display: none; align-items: center; gap: 5px;
            font-family: Arial, sans-serif; font-size: 10px; font-weight: bold;
            color: #333; background: rgba(255,255,255,0.88);
            border: 1px solid #bbb; border-radius: 3px; padding: 2px 6px;
            cursor: pointer; white-space: nowrap;
        }
        .zoom-reset:hover { border-color: #3366cc; color: #3366cc; }
        .zoom-reset:focus-visible { outline: 2px solid #3366cc; }
        .zoom-reset .x { font-size: 12px; line-height: 1; }
        #chart-and { touch-action: none; }          /* due dita = zoom del grafico, non della pagina */
        #chart-and.seleziona { cursor: crosshair; }
        #chart-and.trascinando { cursor: grabbing; }
        .zoom-sel {
            position: absolute; display: none; pointer-events: none; z-index: 2;
            background: rgba(51,102,204,0.12);
            border-left: 1px solid #3366cc; border-right: 1px solid #3366cc;
        }

        /* ---- tabelle (stile tabella_stat_display) ---- */
        table {
            border-collapse: collapse;
            font-family: Arial, sans-serif;
            font-size: 11px;
            width: 100%;
            table-layout: fixed;
        }
        th, td { padding: 4px 2px; vertical-align: middle; text-align: center; border: 1px solid #bbb; }
        th { background-color: rgba(173,173,173,0.8); font-weight: bold; }
        th:first-child, td:first-child { text-align: left; padding-left: 4px; }
        .t-sti td { font-weight: bold; font-size: 12px; line-height: 1.2; }
        .t-sti td small { display: block; font-size: 9px; font-weight: normal; opacity: .9; }
        .leg-tab { width: 100%; flex: 1 1 100%; table-layout: fixed; border-collapse: collapse; }
        .leg-tab td, .leg-tab td:first-child {
            text-align: center; padding: 3px 1px; border: 1px solid #fff;
            font-size: 9px; font-weight: bold; line-height: 1.25; vertical-align: middle;
        }
        .leg-tab td small { display: block; font-size: 9px; font-weight: normal; }
        .leg-tab td small.nome { font-size: 8px; opacity: .9; }
        .leg-tab-nota { font-size: 9px; color: #999; margin-top: 2px; }
        .t-sti td .anom { font-size: 10px; font-weight: normal; white-space: nowrap; }
        .t-sti td:first-child { font-weight: bold; font-size: 11px; background: #f4f4f4; color: #333; }
        .t-clima td { font-variant-numeric: tabular-nums; }
        .t-clima th button {
            all: unset; cursor: pointer; font-weight: bold; display: inline-flex; gap: 2px; align-items: center;
        }
        .t-clima th button:focus-visible { outline: 2px solid #3366cc; }
        .t-clima th .ar { font-size: 8px; color: #333; min-width: 7px; display: inline-block; }
        .t-clima td .anno { font-size: 9px; color: #777; }
        .t-clima tr.riga-anno td { background: rgba(200,200,200,0.5); font-weight: bold; }
        .t-clima td.caldo { color: #B2182B; font-weight: bold; }
        .t-clima td.freddo { color: #2166AC; font-weight: bold; }
        .tab-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        /* v1.8: la tabella clima si allarga quanto serve e scorre col dito;
           la colonna Mese resta ferma a sinistra */
        .t-clima { table-layout: auto; border-collapse: separate; border-spacing: 0; }
        .t-clima th, .t-clima td { white-space: nowrap; padding: 4px 5px; border: 0; border-right: 1px solid #bbb; border-bottom: 1px solid #bbb; }
        .t-clima thead tr:first-child th { border-top: 1px solid #bbb; }
        .t-clima td { background: #fff; }
        .t-clima th:first-child, .t-clima td:first-child {
            position: sticky; left: 0; z-index: 1; border-left: 1px solid #bbb; box-shadow: 2px 0 0 rgba(0,0,0,0.08);
        }
        .t-clima td:first-child { background: #f4f4f4; font-weight: bold; }
        .t-clima th:first-child { background: #c3c3c3; }   /* pieno: la colonna fissa copre quelle che scorrono */
        .t-clima th.grp { font-size: 10px; color: #444; }
        .t-clima th.ass { background-color: rgba(102,153,204,0.45); }
        .t-clima td .data { font-size: 9px; color: #777; }
        .sel-anno-clima { display: inline-flex; align-items: center; gap: 3px; }
        .scorri-hint { display: none; font-size: 9px; color: #999; text-align: right; margin-top: 2px; }

        .classifiche { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 8px; }
        .t-rank td { text-align: left; padding: 3px 4px; }
        .t-rank td.pos { width: 22px; color: #888; text-align: center; }
        .t-rank td.anno { width: 44px; font-weight: bold; }
        .t-rank td.val { width: 52px; text-align: right; font-variant-numeric: tabular-nums; }
        .t-rank tr.sep td { text-align: center; color: #999; font-size: 10px; padding: 1px 0; border-left: none; border-right: none; }
        .t-rank .barra { height: 18px; border-radius: 0 3px 3px 0; }
        .t-rank tr.corr td { color: #D62828; }
        .t-rank-tit { font-size: 10px; font-weight: bold; color: #555; }
        .rank-head { display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap; margin-bottom: 4px; }
        .rank-head .btn { padding: 2px 6px; font-size: 9px; }

        /* ---- grafici ---- */
        .chart-container { position: relative; width: 100%; }
        canvas { display: block; width: 100% !important; }
        .pulse {
            position: absolute;
            width: 12px; height: 12px;
            margin: -6px 0 0 -6px;
            border-radius: 50%;
            background: #D62828;
            color: #D62828;
            border: 2px solid #fff;
            display: none;
            pointer-events: none;
            z-index: 2;
        }
        .pulse::after {
            content: "";
            position: absolute;
            inset: -2px;
            border-radius: 50%;
            border: 2px solid currentColor;
            animation: pulsa 1.6s ease-out infinite;
        }
        @keyframes pulsa {
            0%   { transform: scale(1);   opacity: 0.9; }
            100% { transform: scale(3.2); opacity: 0; }
        }
        @media (prefers-reduced-motion: reduce) {
            .pulse::after { animation: none; opacity: 0; }
        }
        .legend {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 6px;
            font-size: 10px;
            color: #666;
            align-items: center;
        }
        .leg-item { display: flex; align-items: center; gap: 4px; }
        .leg-box  { width: 12px; height: 9px; border-radius: 1px; flex-shrink: 0; }
        .leg-line { width: 18px; height: 2px; flex-shrink: 0; }
        .leg-dot  { width: 9px; height: 9px; border-radius: 50%; background: #D62828; flex-shrink: 0; }
        .stat-footer {
            text-align: center;
            font-size: 9px;
            color: #bbb;
            margin-top: 12px;
            max-width: 95%;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.5;
        }
        .chart-tooltip {
            position: fixed;
            background: rgba(40,40,40,0.90);
            color: #fff;
            font-size: 11px;
            font-weight: bold;
            padding: 4px 8px;
            border-radius: 3px;
            pointer-events: none;
            white-space: nowrap;
            z-index: 9999;
            display: none;
            line-height: 1.5;
        }
        @media (max-width: 480px) {
            .classifiche { grid-template-columns: 1fr; }
            .legend { gap: 8px; font-size: 9px; }
            .leg-opt { display: none; }
            table { font-size: 10px; }
            .t-sti td { font-size: 11px; }
            .t-sti td small { font-size: 8px; }
            .t-sti td .anom { display: block; font-size: 9px; }
            .t-clima th, .t-clima td { padding: 3px 1px; }
            .btn { padding: 3px 6px; }
        }
        @media (min-width: 600px) {
            .titolo   { font-size: 14px; }
            .sottotitolo { font-size: 11px; }
            .pan-tit  { font-size: 13px; }
            .pan-nota { font-size: 11px; }
            .legend   { font-size: 11px; }
            .btn      { font-size: 11px; }
            table     { font-size: 12px; }
            .t-sti td { font-size: 14px; }
            .t-rank-tit { font-size: 12px; }
        }
    </style>
</head>
<body>

<?php if ($mostra('situazione')): ?>
<div class="top-bar">
    <span class="titolo">Indice STI al <?= $oggi_disp ?></span>
    <span class="sottotitolo">riferimento <?= htmlspecialchars($meta['periodo_rif']) ?> &middot; <?= htmlspecialchars($meta['versione']) ?></span>
</div>
<?php endif; ?>

<div id="chart-tooltip" class="chart-tooltip"></div>

<!-- 1. SITUAZIONE -->
<?php if ($mostra('situazione')): ?>
<div class="pannello">
    <div class="pan-head">
        <span class="pan-tit" id="sit-tit">Situazione</span>
        <span class="sel-gruppo" id="sel-sit"></span>
    </div>
    <table class="t-sti" id="tab-sti" aria-label="Indice STI per variabile e finestra"></table>
    <div class="legend" id="leg-sti"></div>
    <div class="pan-nota" id="sit-nota"></div>
</div>
<?php endif; ?>

<!-- 2. ANDAMENTO -->
<?php if ($mostra('andamento')): ?>
<div class="pannello">
    <?php if ($tutto): ?><div class="pan-head"><span class="pan-tit">Andamento</span></div><?php endif; ?>
    <div class="sel-riga">
        <span class="sel-gruppo" id="sel-vista"><span class="sel-lab">Vista</span></span>
        <span class="sel-gruppo" id="sel-fin"><span class="sel-lab">Finestra</span></span>
        <span class="sel-gruppo" id="sel-var"><span class="sel-lab">Variabile</span></span>
    </div>
    <div class="chart-container" id="cont-and">
        <canvas id="chart-and" role="img" aria-label="Andamento dell'indice termico"></canvas>
        <div class="pulse" id="pulse-and"></div>
        <div class="zoom-sel" id="zoom-sel"></div>
        <button type="button" class="zoom-reset" id="zoom-reset" title="Torna alla serie intera" aria-label="Torna alla serie intera"></button>
    </div>
    <div class="legend" id="leg-and"></div>
    <div class="pan-nota" id="nota-and"></div>
</div>
<?php endif; ?>

<!-- 3. ANNI A CONFRONTO -->
<?php if ($mostra('anni')): ?>
<div class="pannello">
    <?php if ($tutto): ?><div class="pan-head"><span class="pan-tit">Anni a confronto</span></div><?php endif; ?>
    <div class="sel-riga">
        <span class="sel-gruppo"><span class="sel-lab">Periodo</span>
            <select id="sel-periodo" class="sel-periodo" aria-label="Periodo per la tendenza">
                <option value="anno">Anno intero</option>
                <optgroup label="Stagioni">
                    <option value="inv">Inverno (dic&ndash;feb)</option>
                    <option value="pri">Primavera (mar&ndash;mag)</option>
                    <option value="est">Estate (giu&ndash;ago)</option>
                    <option value="aut">Autunno (set&ndash;nov)</option>
                </optgroup>
                <optgroup label="Mesi">
                    <option value="m1">Gennaio</option><option value="m2">Febbraio</option><option value="m3">Marzo</option>
                    <option value="m4">Aprile</option><option value="m5">Maggio</option><option value="m6">Giugno</option>
                    <option value="m7">Luglio</option><option value="m8">Agosto</option><option value="m9">Settembre</option>
                    <option value="m10">Ottobre</option><option value="m11">Novembre</option><option value="m12">Dicembre</option>
                </optgroup>
            </select>
        </span>
        <span class="sel-gruppo" id="sel-var-trend"><span class="sel-lab">Variabile</span></span>
    </div>
    <div class="chart-container" id="cont-anni">
        <canvas id="chart-anni" role="img" aria-label="Anomalie per anno con tendenza di Theil-Sen"></canvas>
    </div>
    <div class="pan-nota" id="nota-anni"></div>
    <!-- classifiche (v1.6): periodo e variabile del Theil-Sen; sinistra caldi, destra freddi -->
    <div class="classifiche" style="margin-top:12px;">
        <div>
            <div class="rank-head"><span class="t-rank-tit" id="rank1-tit"></span></div>
            <table class="t-rank" id="rank1"></table>
        </div>
        <div>
            <div class="rank-head"><span class="t-rank-tit" id="rank2-tit"></span></div>
            <table class="t-rank" id="rank2"></table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 4. CLIMA MESE PER MESE -->
<?php if ($mostra('clima')): ?>
<div class="pannello">
    <div class="sel-riga">
        <span class="sel-gruppo" id="sel-var-clima"><span class="sel-lab">Variabile</span></span>
        <!-- v1.8: anno scelto -->
        <span class="sel-gruppo sel-anno-clima"><span class="sel-lab">Anno</span>
            <button type="button" class="btn" id="anno-clima-prec" aria-label="Anno precedente">&lsaquo;</button>
            <select id="anno-clima" class="sel-periodo" aria-label="Anno"></select>
            <button type="button" class="btn" id="anno-clima-succ" aria-label="Anno successivo">&rsaquo;</button>
        </span>
    </div>
    <div class="tab-scroll" id="scroll-clima"><table class="t-clima" id="tab-clima"></table></div>
    <div class="scorri-hint" id="hint-clima">&larr; scorri col dito &rarr;</div>
    <div class="pan-nota" id="nota-clima"></div>
</div>
<?php endif; ?>

<?php if ($mostra('clima')): ?><div class="stat-footer" id="footer-note"></div><?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
<script>
var MESI  = <?= $mesi_js ?>;
var PAR   = <?= $par_js ?>;
var ULT   = <?= $ult_js ?>;
var STIMA = <?= $stima_js ?>;
var META  = <?= $meta_js ?>;
var EST   = <?= $est_js ?>;   // 'YYYY-MM' => [max, data_max, min, data_min, giorni_validi] (v1.8)
var IFRAME_ID = '<?= $iframe_id ?>';
function c$(id) { return document.getElementById(id); }   // null se la sezione non e' in pagina

var MOBILE = false;
var VARS  = ['media', 'media_max', 'media_min'];
var VLAB  = { media: 'Media', media_max: 'Media max', media_min: 'Media min' };
var VLUNGA = { media: 'temperatura media', media_max: 'media delle massime', media_min: 'media delle minime' };
var FIN   = [1, 3, 6, 12];
var MESI_BREVI = ['gen','feb','mar','apr','mag','giu','lug','ago','set','ott','nov','dic'];
var ANNO_RIF_FINE = +META.periodo_rif.slice(-4);

var COL = {
    fanLargo:  'rgba(141,190,110,0.28)',   // verde chiaro: p10-p90
    fanStretto:'rgba(70,130,60,0.38)',     // verde scuro, sovrapposto: p25-p75
    fanBordo:  'rgba(70,130,60,0.45)',
    mediana:   '#2E6B2E',
    corr:      '#D62828',
    corrProj:  'rgba(214,40,40,0.55)',
    serie:     '#333',
    caldo:     'rgba(214,40,40,0.07)',
    freddo:    'rgba(33,102,172,0.07)',
    testo:     '#999'
};

// Classi STI come nell'SPI (McKee), scala caldo/freddo: [da, a, sfondo, testo, etichetta]
var CLASSI = [
    [-99, -2,   '#2166AC', '#fff',    'estremo freddo'],
    [-2,  -1.5, '#4393C3', '#fff',    'molto freddo'],
    [-1.5, -1,  '#92C5DE', '#08306b', 'moderato freddo'],
    [-1,   1,   '#D9D9D9', '#444',    'nella norma'],
    [1,    1.5, '#F4A582', '#6b1a00', 'moderato caldo'],
    [1.5,  2,   '#D6604D', '#fff',    'molto caldo'],
    [2,    99,  '#B2182B', '#fff',    'estremo caldo']
];
// Stessi confini di termoClasse() nell'API: >= per il caldo, > per il freddo
function classe(s) {
    if (s == null) return null;
    if (s >= 2)    return CLASSI[6];
    if (s >= 1.5)  return CLASSI[5];
    if (s >= 1)    return CLASSI[4];
    if (s > -1)    return CLASSI[3];
    if (s > -1.5)  return CLASSI[2];
    if (s > -2)    return CLASSI[1];
    return CLASSI[0];
}
function hexA(hex, a) {
    var n = parseInt(hex.slice(1), 16);
    return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
}
// Legenda delle classi: a = opacita' dei riquadri (senza a: colori pieni della tabella)
function legendaClassi(a) {
    var lab = [['\u2264 \u22122', 'estremo freddo'], ['\u22122 \u00f7 \u22121,5', 'molto freddo'], ['\u22121,5 \u00f7 \u22121', 'moderato freddo'],
               ['\u22121 \u00f7 +1', 'nella norma'], ['+1 \u00f7 +1,5', 'moderato caldo'], ['+1,5 \u00f7 +2', 'molto caldo'], ['\u2265 +2', 'estremo caldo']];
    return CLASSI.map(function(cl, k) {
        if (a != null && k === 3) return '';
        var col = a == null ? cl[2] : hexA(cl[2], a);
        return '<span class="leg-item"><span class="leg-box" style="background:' + col + ';"></span>'
             + (MOBILE ? lab[k][0] : lab[k][0] + ' ' + lab[k][1]) + '</span>';
    }).join('');
}
// Funzione di ripartizione normale per ogni z (phi() vale per z >= 0)
function cdfNorm(z) { return z >= 0 ? phi(z) : 1 - phi(-z); }
// Legenda della tabella Situazione: una riga, una cella per classe con
// colore, intervallo e frequenza attesa (in media 1 mese su N).
function legendaTabella() {
    var lim = [-99, -2, -1.5, -1, 1, 1.5, 2, 99];
    var lab = ['\u2264 \u22122', '\u22122 \u00f7 \u22121,5', '\u22121,5 \u00f7 \u22121', '\u22121 \u00f7 +1',
               '+1 \u00f7 +1,5', '+1,5 \u00f7 +2', '\u2265 +2'];
    var h = '<table class="leg-tab" aria-label="Classi dello STI e frequenza attesa"><tr>';
    CLASSI.forEach(function(cl, k) {
        var p = cdfNorm(Math.min(lim[k + 1], 8)) - cdfNorm(Math.max(lim[k], -8));
        var freq = k === 3 ? '2/3' : '1/' + Math.round(1 / p);
        h += '<td style="background:' + cl[2] + ';color:' + cl[3] + ';">' + lab[k]
           + '<small>' + freq + '</small>'
           + (MOBILE ? '' : '<small class="nome">' + cl[4] + '</small>') + '</td>';
    });
    return h + '</tr></table>'
         + '<div class="leg-tab-nota">sotto l\u2019intervallo: frequenza attesa, in media 1 caso su N mesi (distribuzione normale)</div>';
}
function fmt(v, d) {
    if (v == null) return '–';
    return (v < 0 ? '−' : '') + Math.abs(v).toFixed(d == null ? 1 : d).replace('.', ',');
}
function fmtSti(s) {
    if (s == null) return 'n/d';
    return (s > 0 ? '+' : s < 0 ? '−' : '') + Math.abs(s).toFixed(2).replace('.', ',');
}
function nomeMese(ym) { return MESI_BREVI[+ym.slice(5, 7) - 1] + ' ' + ym.slice(0, 4); }
function giornoIt(d) { var p = d.split('-'); return +p[2] + '/' + +p[1]; }

// ---------------------------------------------------------------------------
// Calcoli: finestre mobili, STI, percentili (stesse regole dell'API)
// ---------------------------------------------------------------------------
var CACHE = {};
function finestre(vi, w) {
    var k = vi + '|' + w;
    if (CACHE[k]) return CACHE[k];
    var out = MESI.map(function(m, i) {
        if (i < w - 1) return null;
        var s = 0;
        for (var j = 0; j < w; j++) {
            var v = MESI[i - j][1][vi];
            if (v == null) return null;
            // la finestra richiede mesi consecutivi
            if (j > 0 && !consecutivi(MESI[i - j][0], MESI[i - j + 1][0])) return null;
            s += v;
        }
        return s / w;
    });
    return (CACHE[k] = out);
}
function consecutivi(a, b) {
    var ya = +a.slice(0, 4), ma = +a.slice(5, 7), yb = +b.slice(0, 4), mb = +b.slice(5, 7);
    return (yb * 12 + mb) - (ya * 12 + ma) === 1;
}
function stiDi(v, w, mese, val) {
    var p = PAR[v] && PAR[v][w] && PAR[v][w][mese - 1];
    if (val == null || !p) return null;
    return Math.round((val - p[0]) / p[1] * 100) / 100;
}
function quantile(arr, q) {
    var v = arr.slice().sort(function(a, b) { return a - b; });
    var p = q * (v.length - 1), lo = Math.floor(p), hi = Math.ceil(p);
    return v[lo] + (p - lo) * (v[hi] - v[lo]);
}
function mediana(arr) { return quantile(arr, 0.5); }

// ---------------------------------------------------------------------------
// Stato dei selettori
// ---------------------------------------------------------------------------
var ST = { sit: STIMA ? 'oggi' : 'chiuso', vista: 'sti', w: 12, v: 'media', vTrend: 'media', per: 'anno', vClima: 'media', sortK: 'mese', sortDir: 1,
           // v1.8: anno della tabella clima; all'apertura quello in corso
           annoClima: STIMA ? +STIMA.mese.slice(0, 4) : +MESI[MESI.length - 1][0].slice(0, 4) };

function gruppoBottoni(id, voci, chiave, dopo) {
    var g = document.getElementById(id);
    if (!g) return;
    voci.forEach(function(x) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn' + (ST[chiave] === x[0] ? ' attivo' : '');
        b.textContent = x[1];
        b.setAttribute('aria-pressed', ST[chiave] === x[0]);
        b.addEventListener('click', function() {
            ST[chiave] = x[0];
            g.querySelectorAll('.btn').forEach(function(o) { o.classList.remove('attivo'); o.setAttribute('aria-pressed', 'false'); });
            b.classList.add('attivo'); b.setAttribute('aria-pressed', 'true');
            dopo();
        });
        g.appendChild(b);
    });
}

// ---------------------------------------------------------------------------
// 1. Situazione
// ---------------------------------------------------------------------------
function indiceMese(ym) {
    ym = ym.slice(0, 7);
    for (var i = MESI.length - 1; i >= 0; i--) if (MESI[i][0] === ym) return i;
    return -1;
}
// Anomalia in °C della finestra che termina nel mese ym: valore − media di
// riferimento. Senza valore si ricava dallo STI (STI × deviazione standard).
function anomaliaGradi(v, w, ym, valore, sti) {
    var p = PAR[v] && PAR[v][w] && PAR[v][w][+ym.slice(5, 7) - 1];
    if (!p) return null;
    if (valore != null) return valore - p[0];
    return sti == null ? null : sti * p[1];
}
function disegnaSituazione() {
    var oggi = ST.sit === 'oggi' && STIMA;
    document.getElementById('sit-tit').textContent = oggi
        ? 'Situazione al ' + giornoIt(STIMA.fino_al) + ' (stima)'
        : 'Situazione a ' + (ULT ? nomeMese(ULT.mese) : 'n/d');
    var h = '<thead><tr><th>' + (MOBILE ? '' : 'Variabile') + '</th>';
    FIN.forEach(function(w) { h += '<th>' + w + (MOBILE ? ' m' : (w === 1 ? ' mese' : ' mesi')) + '</th>'; });
    h += '</tr></thead><tbody>';
    VARS.forEach(function(v) {
        h += '<tr><td>' + VLAB[v] + '</td>';
        FIN.forEach(function(w) {
            var s = null, extra = '', an = null;
            if (oggi) {
                var f = STIMA.var[v] && STIMA.var[v].finestre[w];
                if (f) {
                    s = f.sti; extra = '±' + fmt(f.sig_sti, 1);
                    an = anomaliaGradi(v, w, STIMA.mese, f.valore, s);
                }
            } else if (ULT && ULT[v] && ULT[v][w]) {
                s = ULT[v][w].sti;
                var i = indiceMese(ULT.mese);
                an = anomaliaGradi(v, w, ULT.mese, i >= 0 ? finestre(VARS.indexOf(v), w)[i] : null, s);
            }
            var cl = classe(s);
            if (!cl) { h += '<td style="background:#f4f4f4;color:#999;">n/d</td>'; return; }
            h += '<td style="background:' + cl[2] + ';color:' + cl[3] + ';">' + fmtSti(s)
               + (an == null ? '' : ' <span class="anom">(' + (an > 0 ? '+' : '') + fmt(an, 1) + ' °C)</span>')
               + '<small>' + (MOBILE ? (extra || cl[4].split(' ')[0]) : cl[4] + (extra ? ' ' + extra : '')) + '</small></td>';
        });
        h += '</tr>';
    });
    h += '</tbody>';
    document.getElementById('tab-sti').innerHTML = h;

    var nota = '';
    if (oggi) {
        var sm = STIMA.var.media;
        nota = 'Stima su ' + STIMA.giorni + ' giorni validi di ' + STIMA.giorni_mese + '. '
             + 'La media dei giorni disponibili (' + fmt(sm.parziale) + ' °C) è riportata al mese intero '
             + 'togliendo ' + fmt(sm.delta) + ' °C di effetto stagionale. '
             + 'Il valore ± è l’incertezza in unità di STI dovuta ai giorni che mancano. '
             + 'Tra parentesi lo scarto in °C dalla media di riferimento ' + META.periodo_rif + ' della stessa finestra.';
    } else {
        nota = 'Valori del mese chiuso: definitivi.';
        nota += ' Tra parentesi lo scarto in °C dalla media di riferimento ' + META.periodo_rif + ' della stessa finestra.';
        if (!STIMA) {
            // mese in corso senza stima: servono almeno 5 giorni validi (TERMO_PROVV_GIORNI_MIN nell'API)
            var gg = +META.oggi.slice(8, 10), mm = +META.oggi.slice(5, 7);
            var nomeMc = ['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'][mm - 1];
            nota += gg <= 6
                ? ' La stima di ' + nomeMc + ' sarà disponibile dal 6/' + mm + ', con almeno 5 giorni completi.'
                : ' La stima di ' + nomeMc + ' comparirà quando ci saranno almeno 5 giorni validi.';
        }
    }
    document.getElementById('sit-nota').textContent = nota;
    document.getElementById('leg-sti').innerHTML = legendaTabella();
}

// ---------------------------------------------------------------------------
// 2. Andamento (Chart.js + plugin di disegno, come grafico2_pluvio)
// ---------------------------------------------------------------------------
var chartAnd = null, chartAnni = null;

// ---- Zoom orizzontale (v1.1), solo vista Indice STI ----
// ZOOM = { a, b } in indici di MESI (asse x del grafico); null = serie intera.
// L'asse x va da 0 a MESI.length: l'ultima posizione e' la stima di oggi.
var ZOOM = null;
var ZOOM_MIN = 12;   // ampiezza minima visibile: 12 mesi
function xMaxAnd() { return MESI.length; }
function rangeX() { return ZOOM ? [ZOOM.a, ZOOM.b] : [0, xMaxAnd()]; }

// Limiti dell'asse Y sui soli dati visibili (con lo zoom la base e' piu' stretta)
function limitiYSti(d, a, b) {
    var base = ZOOM ? 2.2 : 3.2, top = base, bot = -base;
    var i0 = Math.max(0, Math.floor(a)), i1 = Math.min(d.sti.length - 1, Math.ceil(b));
    for (var i = i0; i <= i1; i++) {
        var s = d.sti[i];
        if (s != null) { top = Math.max(top, s + 0.3); bot = Math.min(bot, s - 0.3); }
    }
    if (d.stima && b >= xMaxAnd() - 0.5) {
        top = Math.max(top, d.stima.sti + d.stima.sig_sti + 0.3);
        bot = Math.min(bot, d.stima.sti - d.stima.sig_sti - 0.3);
    }
    return [Math.floor(bot), Math.ceil(top)];
}

function impostaZoom(a, b) {
    var full = xMaxAnd(), span = b - a;
    if (span >= full - 0.01) {
        ZOOM = null;
    } else {
        span = Math.max(ZOOM_MIN, span);
        if (a < 0) a = 0;
        if (a + span > full) a = full - span;
        ZOOM = { a: a, b: a + span };
    }
    aggiornaZoom();
}
// f < 1 ingrandisce, f > 1 riduce; c = indice che resta fermo
function zoomIntorno(c, f) {
    var r = rangeX(), span = r[1] - r[0];
    var ns = Math.max(ZOOM_MIN, Math.min(xMaxAnd(), span * f));
    var a = c - (c - r[0]) * ns / span;
    impostaZoom(a, a + ns);
}
function spostaZoom(delta) {
    if (!ZOOM) return;
    var r = rangeX();
    impostaZoom(r[0] + delta, r[1] + delta);
}

// Applica il range al grafico gia' costruito, senza ricrearlo
function aggiornaZoom() {
    if (!chartAnd || ST.vista !== 'sti') { statoZoom(); return; }
    var d = chartAnd.options.plugins.andPlugin.d, r = rangeX(), y = limitiYSti(d, r[0], r[1]);
    var sc = chartAnd.options.scales;
    sc.x.min = r[0]; sc.x.max = r[1];
    sc.y.min = y[0]; sc.y.max = y[1];
    chartAnd.update('none');
    statoZoom();
}

// Etichetta nel grafico: periodo visibile + ✕ per tornare alla serie intera
function statoZoom() {
    var bt = c$('zoom-reset');
    if (!bt) return;
    var sti = ST.vista === 'sti';
    if (sti && ZOOM) {
        var r = rangeX();
        var i0 = Math.min(MESI.length - 1, Math.max(0, Math.ceil(r[0])));
        var i1 = Math.min(MESI.length - 1, Math.max(0, Math.floor(r[1])));
        bt.innerHTML = nomeMese(MESI[i0][0]) + ' – ' + nomeMese(MESI[i1][0]) + '<span class="x">\u2715</span>';
        bt.style.display = 'inline-flex';
    } else {
        bt.style.display = 'none';
    }
    var cv = c$('chart-and');
    if (cv) cv.classList.toggle('seleziona', sti);
}
if (c$('zoom-reset')) c$('zoom-reset').addEventListener('click', function() { impostaZoom(0, xMaxAnd()); });

// Gesti sul canvas (v1.3):
//   trascina col mouse      = disegna la finestra da ingrandire (come Plotly)
//   Shift + trascina        = sposta il periodo visibile (se c'e' zoom)
//   scorrimento orizzontale = sposta (trackpad), la rotellina scorre la pagina
//   doppio clic             = torna alla serie intera
//   due dita sul telefono   = pizzico/spostamento
// Il canvas sopravvive ai destroy: i listener si aggiungono una volta sola.
function abilitaZoomCanvas(cv) {
    if (cv.$zoomOk) return;
    cv.$zoomOk = true;
    function attivo() { return chartAnd && ST.vista === 'sti'; }
    function idxDaPx(px) { return chartAnd.scales.x.getValueForPixel(px); }
    function larghezza() { var ca = chartAnd.chartArea; return Math.max(1, ca.right - ca.left); }
    function pxCanvas(clientX) {
        var ca = chartAnd.chartArea, x = clientX - cv.getBoundingClientRect().left;
        return Math.max(ca.left, Math.min(ca.right, x));
    }
    var sel = c$('zoom-sel');

    // solo lo scorrimento orizzontale del trackpad sposta; quello verticale resta alla pagina
    cv.addEventListener('wheel', function(e) {
        if (!attivo() || !ZOOM || Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return;
        e.preventDefault();
        var r = rangeX();
        spostaZoom(e.deltaX * (r[1] - r[0]) / larghezza());
    }, { passive: false });

    var drag = null;   // { modo: 'sel' | 'pan', x0, ... }
    cv.addEventListener('mousedown', function(e) {
        if (!attivo() || e.button !== 0) return;
        var ca = chartAnd.chartArea, x = e.clientX - cv.getBoundingClientRect().left;
        if (x < ca.left || x > ca.right) return;
        e.preventDefault();
        nascondiTooltip();
        if (e.shiftKey && ZOOM) {
            drag = { modo: 'pan', x: e.clientX, r: rangeX() };
            cv.classList.add('trascinando');
        } else {
            drag = { modo: 'sel', x0: pxCanvas(e.clientX), x1: pxCanvas(e.clientX) };
            sel.style.top = ca.top + 'px';
            sel.style.height = (ca.bottom - ca.top) + 'px';
        }
    });
    window.addEventListener('mousemove', function(e) {
        if (!drag) return;
        nascondiTooltip();
        if (drag.modo === 'pan') {
            var span = drag.r[1] - drag.r[0];
            var dI = -(e.clientX - drag.x) * span / larghezza();
            impostaZoom(drag.r[0] + dI, drag.r[1] + dI);
            return;
        }
        drag.x1 = pxCanvas(e.clientX);
        var l = Math.min(drag.x0, drag.x1), w = Math.abs(drag.x1 - drag.x0);
        sel.style.left = l + 'px';
        sel.style.width = w + 'px';
        sel.style.display = w > 2 ? 'block' : 'none';
    });
    window.addEventListener('mouseup', function() {
        if (!drag) return;
        var d = drag;
        drag = null;
        cv.classList.remove('trascinando');
        sel.style.display = 'none';
        if (d.modo !== 'sel' || Math.abs(d.x1 - d.x0) < 6) return;   // un clic semplice non zooma
        var a = idxDaPx(Math.min(d.x0, d.x1)), b = idxDaPx(Math.max(d.x0, d.x1));
        if (b - a < ZOOM_MIN) { var c = (a + b) / 2; a = c - ZOOM_MIN / 2; b = c + ZOOM_MIN / 2; }
        impostaZoom(a, b);
    });
    cv.addEventListener('dblclick', function() {
        if (attivo() && ZOOM) impostaZoom(0, xMaxAnd());
    });

    // Due dita: pizzico = zoom, spostamento delle dita = scorrimento
    var pz = null;
    function distX(t) { return Math.max(30, Math.abs(t[0].clientX - t[1].clientX)); }
    function medioX(t) { return (t[0].clientX + t[1].clientX) / 2 - cv.getBoundingClientRect().left; }
    cv.addEventListener('touchstart', function(e) {
        if (!attivo() || e.touches.length !== 2) return;
        e.preventDefault();
        pz = { d: distX(e.touches), r: rangeX(), c: idxDaPx(medioX(e.touches)) };
        nascondiTooltip();
    }, { passive: false });
    cv.addEventListener('touchmove', function(e) {
        if (!pz || e.touches.length !== 2) return;
        e.preventDefault();
        var span = (pz.r[1] - pz.r[0]) * pz.d / distX(e.touches);
        span = Math.max(ZOOM_MIN, Math.min(xMaxAnd(), span));
        var ca = chartAnd.chartArea;
        var frac = (medioX(e.touches) - ca.left) / larghezza();
        var a = pz.c - frac * span;
        impostaZoom(a, a + span);
        nascondiTooltip();
    }, { passive: false });
    cv.addEventListener('touchend', function(e) { if (e.touches.length < 2) pz = null; });
    cv.addEventListener('touchcancel', function() { pz = null; });
}

function datiAndamento() {
    var v = ST.v, vi = VARS.indexOf(v), w = ST.w;
    var fv = finestre(vi, w);
    var st = STIMA && STIMA.var[v] ? STIMA.var[v].finestre[w] : null;
    var d = { v: v, vi: vi, w: w, fv: fv, stima: st };

    if (ST.vista === 'sti') {
        d.sti = MESI.map(function(m, i) { return stiDi(v, w, +m[0].slice(5, 7), fv[i]); });
    } else {
        // percentili per mese finale, sugli anni di riferimento
        d.perc = [];
        for (var mo = 1; mo <= 12; mo++) {
            var ref = [];
            MESI.forEach(function(m, i) {
                if (+m[0].slice(5, 7) === mo && +m[0].slice(0, 4) <= ANNO_RIF_FINE && fv[i] != null) ref.push(fv[i]);
            });
            d.perc.push(ref.length ? { n: ref.length, ref: ref, p10: quantile(ref, .1), p25: quantile(ref, .25), p50: quantile(ref, .5), p75: quantile(ref, .75), p90: quantile(ref, .9) } : null);
        }
        // anno in corso: quello della stima se c'e', altrimenti dell'ultimo mese chiuso
        d.anno = STIMA ? +STIMA.mese.slice(0, 4) : +MESI[MESI.length - 1][0].slice(0, 4);
        d.corr = [];
        MESI.forEach(function(m, i) { if (+m[0].slice(0, 4) === d.anno && fv[i] != null) d.corr.push({ mo: +m[0].slice(5, 7), v: fv[i] }); });
        d.meseStima = STIMA ? +STIMA.mese.slice(5, 7) : null;
    }
    return d;
}

var andPlugin = {
    id: 'andPlugin',
    beforeDatasetsDraw: function(chart) {
        var d = chart.options.plugins.andPlugin.d;
        var ctx = chart.ctx, ca = chart.chartArea;
        var xp = function(v) { return chart.scales.x.getPixelForValue(v); };
        var yp = function(v) { return chart.scales.y.getPixelForValue(v); };
        var hit = chart.$hit = { dot: null };
        var pulse = document.getElementById('pulse-and');
        pulse.style.display = 'none';

        function baffo(x, v, sig) {
            ctx.strokeStyle = COL.corr; ctx.lineWidth = 2;
            ctx.beginPath(); ctx.moveTo(x, yp(v + sig)); ctx.lineTo(x, yp(v - sig)); ctx.stroke();
            [v + sig, v - sig].forEach(function(e) { ctx.beginPath(); ctx.moveTo(x - 4, yp(e)); ctx.lineTo(x + 4, yp(e)); ctx.stroke(); });
        }
        function mettiPulse(x, y) {
            // con lo zoom il punto puo' essere fuori dall'area visibile
            if (x < ca.left - 1 || x > ca.right + 1) return;
            pulse.style.left = x + 'px'; pulse.style.top = y + 'px'; pulse.style.display = 'block';
            hit.dot = { x: x, y: y };
        }

        if (ST.vista === 'sti') {
            var yMax = chart.scales.y.max, yMin = chart.scales.y.min;
            var r = rangeX(), span = r[1] - r[0], full = xMaxAnd();
            // fasce caldo (> +1) e freddo (< -1)
            // bande delle classi (come il termometro SPI): colori delle classi, schiariti
            CLASSI.forEach(function(cl, k) {
                if (k === 3) return;   // nella norma: nessuna banda
                var a = Math.max(cl[0], yMin), b = Math.min(cl[1], yMax);
                if (a >= b) return;
                ctx.fillStyle = hexA(cl[2], 0.45);
                ctx.fillRect(ca.left, yp(b), ca.right - ca.left, yp(a) - yp(b));
            });
            ctx.strokeStyle = 'rgba(128,128,128,0.55)'; ctx.lineWidth = 1;
            ctx.beginPath(); ctx.moveTo(ca.left, yp(0)); ctx.lineTo(ca.right, yp(0)); ctx.stroke();

            // anni sotto l'asse: passo scelto sullo spazio disponibile quando c'e' lo zoom
            var passo = MOBILE ? 5 : 3;
            if (ZOOM) {
                var anniVis = span / 12, maxEt = Math.max(2, (ca.right - ca.left) / (MOBILE ? 30 : 34));
                passo = [1, 2, 3, 5, 10].filter(function(p) { return anniVis / p <= maxEt; })[0] || 10;
            }
            ctx.font = '9px Arial'; ctx.fillStyle = COL.testo; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
            MESI.forEach(function(m, i) {
                var x = xp(i);
                if (x < ca.left - 0.5 || x > ca.right + 0.5) return;
                if (ZOOM && span <= 48) {
                    // tacche dei mesi quando lo zoom e' stretto
                    ctx.fillRect(x - 0.5, ca.bottom, 1, 3);
                }
                if (m[0].slice(5, 7) !== '01') return;
                var y = +m[0].slice(0, 4);
                if (ZOOM) {
                    // righe verticali leggere a gennaio, per orientarsi
                    ctx.save();
                    ctx.strokeStyle = 'rgba(128,128,128,0.22)'; ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(x, ca.top); ctx.lineTo(x, ca.bottom); ctx.stroke();
                    ctx.restore();
                }
                if (y % passo === 0) ctx.fillText(y, x, ca.bottom + 4);
            });

            // da qui in poi si disegna solo dentro l'area del grafico
            // (a destra si lascia il margine per la barretta della stima di oggi)
            ctx.save();
            ctx.beginPath();
            ctx.rect(ca.left - 1, ca.top - 2, ca.right - ca.left + 2 + (r[1] >= full - 0.01 ? 20 : 0), ca.bottom - ca.top + 4);
            ctx.clip();

            // serie
            ctx.strokeStyle = COL.serie;
            ctx.lineWidth = d.w === 1 ? (ZOOM && span <= 60 ? 1.6 : 1.1) : 1.8;
            ctx.lineJoin = 'round';
            ctx.beginPath();
            var penna = false, ultimo = null;
            d.sti.forEach(function(s, i) {
                if (s == null) { penna = false; return; }
                if (penna) ctx.lineTo(xp(i), yp(s)); else ctx.moveTo(xp(i), yp(s));
                penna = true; ultimo = i;
            });
            ctx.stroke();

            // con lo zoom stretto si vedono anche i singoli mesi
            if (ZOOM && span <= 60) {
                ctx.fillStyle = COL.serie;
                var i0 = Math.max(0, Math.floor(r[0])), i1 = Math.min(d.sti.length - 1, Math.ceil(r[1]));
                for (var k = i0; k <= i1; k++) {
                    if (d.sti[k] == null) continue;
                    ctx.beginPath(); ctx.arc(xp(k), yp(d.sti[k]), 2, 0, Math.PI * 2); ctx.fill();
                }
            }

            if (ultimo != null) {
                ctx.beginPath(); ctx.arc(xp(ultimo), yp(d.sti[ultimo]), 3.5, 0, Math.PI * 2);
                ctx.fillStyle = COL.serie; ctx.fill();
            }
            if (d.stima && ultimo != null) {
                var xi = MESI.length;
                ctx.strokeStyle = COL.corrProj; ctx.lineWidth = 1.5; ctx.setLineDash([4, 3]);
                ctx.beginPath(); ctx.moveTo(xp(ultimo), yp(d.sti[ultimo])); ctx.lineTo(xp(xi), yp(d.stima.sti)); ctx.stroke();
                ctx.setLineDash([]);
                baffo(xp(xi), d.stima.sti, d.stima.sig_sti);
                mettiPulse(xp(xi), yp(d.stima.sti));
                if (!MOBILE) {
                    ctx.font = 'bold 9px Arial'; ctx.fillStyle = COL.corr; ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
                    ctx.fillText(fmtSti(d.stima.sti), xp(xi) - 10, yp(d.stima.sti));
                }
            } else if (ultimo != null) {
                mettiPulse(xp(ultimo), yp(d.sti[ultimo]));
            }
            ctx.restore();
        } else {
            // ventaglio dei percentili
            function banda(a, b, colore) {
                ctx.beginPath();
                for (var mo = 1; mo <= 12; mo++) if (d.perc[mo - 1]) ctx.lineTo(xp(mo), yp(d.perc[mo - 1][a]));
                for (var mo2 = 12; mo2 >= 1; mo2--) if (d.perc[mo2 - 1]) ctx.lineTo(xp(mo2), yp(d.perc[mo2 - 1][b]));
                ctx.closePath(); ctx.fillStyle = colore; ctx.fill();
            }
            function linea(chiave, colore, spessore, tratt) {
                ctx.strokeStyle = colore; ctx.lineWidth = spessore; ctx.setLineDash(tratt || []);
                ctx.beginPath();
                for (var mo = 1; mo <= 12; mo++) if (d.perc[mo - 1]) ctx.lineTo(xp(mo), yp(d.perc[mo - 1][chiave]));
                ctx.stroke(); ctx.setLineDash([]);
            }
            banda('p10', 'p90', COL.fanLargo);
            banda('p25', 'p75', COL.fanStretto);
            linea('p10', COL.fanBordo, 1); linea('p90', COL.fanBordo, 1);
            linea('p50', COL.mediana, 2, [5, 4]);

            ctx.font = 'bold 9px Arial'; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
            for (var mo = 1; mo <= 12; mo++) {
                ctx.fillStyle = (mo === d.meseStima) ? COL.corr : COL.testo;
                ctx.fillText(MOBILE ? MESI_BREVI[mo - 1].charAt(0).toUpperCase() : MESI_BREVI[mo - 1], xp(mo), ca.bottom + 4);
            }

            // anno in corso
            if (d.corr.length) {
                ctx.strokeStyle = COL.corr; ctx.lineWidth = 2.2; ctx.lineJoin = 'round';
                ctx.beginPath();
                d.corr.forEach(function(c) { ctx.lineTo(xp(c.mo), yp(c.v)); });
                ctx.stroke();
                d.corr.forEach(function(c) {
                    ctx.beginPath(); ctx.arc(xp(c.mo), yp(c.v), 3, 0, Math.PI * 2);
                    ctx.fillStyle = COL.corr; ctx.fill();
                });
            }
            var ult = d.corr.length ? d.corr[d.corr.length - 1] : null;
            if (d.stima && d.meseStima) {
                if (ult) {
                    ctx.strokeStyle = COL.corrProj; ctx.lineWidth = 1.5; ctx.setLineDash([4, 3]);
                    ctx.beginPath(); ctx.moveTo(xp(ult.mo), yp(ult.v)); ctx.lineTo(xp(d.meseStima), yp(d.stima.valore)); ctx.stroke();
                    ctx.setLineDash([]);
                }
                baffo(xp(d.meseStima), d.stima.valore, d.stima.sig_t);
                mettiPulse(xp(d.meseStima), yp(d.stima.valore));
                if (!MOBILE) {
                    ctx.font = 'bold 9px Arial'; ctx.fillStyle = COL.corr; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
                    ctx.fillText(fmt(d.stima.valore) + ' °C', xp(d.meseStima) + 10, yp(d.stima.valore));
                }
            } else if (ult) {
                mettiPulse(xp(ult.mo), yp(ult.v));
            }
        }
    }
};

function costruisciAndamento(W) {
    if (chartAnd) chartAnd.destroy();
    var d = datiAndamento();
    var H = MOBILE ? Math.max(240, Math.round(W * 0.78)) : Math.max(240, Math.min(Math.round(W * 0.42), 330));
    document.getElementById('cont-and').style.height = H + 'px';
    document.getElementById('chart-and').style.height = H + 'px';

    var xs, ys;
    if (ST.vista === 'sti') {
        var r = rangeX(), yl = limitiYSti(d, r[0], r[1]);
        xs = { min: r[0], max: r[1], display: false };
        ys = { min: yl[0], max: yl[1],
               grid: { color: 'rgba(128,128,128,0.1)' },
               ticks: { stepSize: 1, font: { size: MOBILE ? 8 : 9 }, color: '#666',
                        callback: function(v) { return Number.isInteger(v) ? (v > 0 ? '+' : '') + v : ''; } } };
    } else {
        var lo = 99, hi = -99;
        d.perc.forEach(function(p) { if (p) { lo = Math.min(lo, p.p10); hi = Math.max(hi, p.p90); } });
        d.corr.forEach(function(c) { lo = Math.min(lo, c.v); hi = Math.max(hi, c.v); });
        if (d.stima) { lo = Math.min(lo, d.stima.valore - d.stima.sig_t); hi = Math.max(hi, d.stima.valore + d.stima.sig_t); }
        xs = { min: 0.5, max: 12.5, display: false };
        ys = { min: Math.floor(lo - 1), max: Math.ceil(hi + 1),
               grid: { color: 'rgba(128,128,128,0.1)' },
               ticks: { maxTicksLimit: 7, font: { size: MOBILE ? 8 : 9 }, color: '#666',
                        callback: function(v) { return MOBILE ? v : v + '°'; } } };
    }

    chartAnd = new Chart(document.getElementById('chart-and').getContext('2d'), {
        type: 'scatter',
        data: { datasets: [{ data: [], pointRadius: 0 }] },
        options: {
            animation: false, responsive: true, maintainAspectRatio: false, events: [],
            plugins: { legend: { display: false }, tooltip: { enabled: false }, andPlugin: { d: d } },
            layout: { padding: { left: 2, right: MOBILE ? 16 : 22, top: 10, bottom: 16 } },
            scales: { x: xs, y: ys }
        },
        plugins: [andPlugin]
    });
    tooltipCanvas(chartAnd, testoAndamento);
    abilitaZoomCanvas(chartAnd.canvas);
    legendaAndamento(d);
    statoZoom();
}

function legendaAndamento(d) {
    var l = document.getElementById('leg-and');
    var stima = d.stima ? '<span class="leg-item"><span class="leg-dot"></span>oggi (stima ± incertezza)</span>' : '';
    if (ST.vista === 'sti') {
        l.innerHTML = '<span class="leg-item"><span class="leg-line" style="background:' + COL.serie + ';"></span>STI ' + d.w + (d.w === 1 ? ' mese' : ' mesi') + '</span>'
            + stima + legendaClassi(0.45);
    } else {
        l.innerHTML = '<span class="leg-item"><span class="leg-box" style="background:' + COL.fanLargo + ';border:1px solid ' + COL.fanBordo + ';"></span>p10–p90</span>'
            + '<span class="leg-item"><span class="leg-box" style="background:rgba(84,145,70,0.58);"></span>p25\u2013p75</span>'
            + '<span class="leg-item"><span style="display:inline-block;width:18px;border-top:2px dashed ' + COL.mediana + ';"></span>mediana</span>'
            + '<span class="leg-item"><span class="leg-line" style="background:' + COL.corr + ';height:3px;"></span>' + d.anno + '</span>'
            + stima;
    }
    var nota = VLUNGA[d.v] + ', finestra di ' + d.w + (d.w === 1 ? ' mese' : ' mesi');
    if (ST.vista === 'perc') nota += ' che termina nel mese indicato; percentili ' + META.periodo_rif;
    if (d.stima) nota += '. Oggi: ' + (ST.vista === 'sti' ? 'STI ' + fmtSti(d.stima.sti) + ' ± ' + fmt(d.stima.sig_sti, 2) : fmt(d.stima.valore) + ' ± ' + fmt(d.stima.sig_t) + ' °C')
                     + ', stima su ' + STIMA.giorni + ' giorni al ' + giornoIt(STIMA.fino_al);
    nota += '.';
    if (ST.vista === 'sti') {
        nota += MOBILE
            ? ' Zoom: due dita sul grafico.'
            : ' Zoom: trascina sul grafico per scegliere il periodo; Shift + trascina per spostarti; doppio clic per tornare alla serie intera.';
    }
    document.getElementById('nota-and').textContent = nota;
}

function testoAndamento(ch, mx, my) {
    var d = ch.options.plugins.andPlugin.d, ca = ch.chartArea, hit = ch.$hit || {};
    if (hit.dot && Math.hypot(mx - hit.dot.x, my - hit.dot.y) <= 14 && d.stima) {
        var r = ['<b>Oggi, stima al ' + giornoIt(STIMA.fino_al) + '</b>', STIMA.giorni + ' giorni validi su ' + STIMA.giorni_mese];
        if (ST.vista === 'sti') r.push('STI ' + fmtSti(d.stima.sti) + ' ± ' + fmt(d.stima.sig_sti, 2) + ' · ' + classe(d.stima.sti)[4]);
        else r.push(fmt(d.stima.valore) + ' ± ' + fmt(d.stima.sig_t) + ' °C');
        return r.join('<br>');
    }
    if (mx < ca.left || mx > ca.right || my < ca.top || my > ca.bottom) return null;
    var xv = ch.scales.x.getValueForPixel(mx);
    if (ST.vista === 'sti') {
        var i = Math.max(0, Math.min(MESI.length - 1, Math.round(xv)));
        var s = d.sti[i], m = MESI[i][0];
        if (s == null) return nomeMese(m) + '<br>finestra non valida';
        return '<b>' + nomeMese(m) + '</b> · ' + VLAB[d.v] + ' ' + d.w + (d.w === 1 ? ' mese' : ' mesi')
             + '<br>STI ' + fmtSti(s) + ' · ' + classe(s)[4] + '<br>valore ' + fmt(d.fv[i], 2) + ' °C';
    }
    var mo = Math.max(1, Math.min(12, Math.round(xv))), p = d.perc[mo - 1];
    if (!p) return null;
    var rr = ['<b>' + MESI_BREVI[mo - 1] + '</b> · ' + p.n + ' anni', 'p90 ' + fmt(p.p90) + ' · p75 ' + fmt(p.p75),
              'mediana ' + fmt(p.p50), 'p25 ' + fmt(p.p25) + ' · p10 ' + fmt(p.p10)];
    var c = d.corr.filter(function(z) { return z.mo === mo; })[0];
    if (c) {
        var sotto = p.ref.filter(function(x) { return x < c.v; }).length;
        rr.push(d.anno + ': ' + fmt(c.v) + ' °C, più caldo di ' + sotto + ' anni su ' + p.n);
    }
    if (d.stima && mo === d.meseStima) rr.push('oggi: ' + fmt(d.stima.valore) + ' ± ' + fmt(d.stima.sig_t) + ' °C');
    return rr.join('<br>');
}

// ---------------------------------------------------------------------------
// 3. Anni a confronto
// ---------------------------------------------------------------------------
function theilSen(pts) {
    var sl = [];
    for (var i = 0; i < pts.length; i++) for (var j = i + 1; j < pts.length; j++) sl.push((pts[j].v - pts[i].v) / (pts[j].y - pts[i].y));
    var b = mediana(sl);
    var a = mediana(pts.map(function(p) { return p.v - b * p.y; }));
    return { b: b, a: a };
}

var anniPlugin = {
    id: 'anniPlugin',
    beforeDatasetsDraw: function(chart) {
        var d = chart.options.plugins.anniPlugin.d, ctx = chart.ctx, ca = chart.chartArea;
        var xp = function(v) { return chart.scales.x.getPixelForValue(v); };
        var yp = function(v) { return chart.scales.y.getPixelForValue(v); };
        var bw = Math.max(4, (xp(1) - xp(0)) - 2);   // barre accostate, 2 px di stacco
        ctx.strokeStyle = 'rgba(128,128,128,0.55)'; ctx.lineWidth = 1;
        ctx.beginPath(); ctx.moveTo(ca.left, yp(0)); ctx.lineTo(ca.right, yp(0)); ctx.stroke();
        d.anni.forEach(function(a) {
            var an = a.v - d.norm;
            ctx.fillStyle = an >= 0 ? '#D6604D' : '#4393C3';
            var y0 = yp(Math.max(an, 0)), y1 = yp(Math.min(an, 0));
            ctx.fillRect(xp(a.y) - bw / 2, y0, bw, Math.max(1, y1 - y0));
        });
        ctx.font = '9px Arial'; ctx.fillStyle = COL.testo; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
        var passo = MOBILE ? 4 : 2;
        d.anni.forEach(function(a) { if (a.y % passo === 0) ctx.fillText(MOBILE ? "'" + String(a.y).slice(2) : a.y, xp(a.y), ca.bottom + 4); });
        // tendenza
        var y0 = d.anni[0].y, y1 = d.anni[d.anni.length - 1].y;
        ctx.strokeStyle = '#333'; ctx.lineWidth = 1.6; ctx.setLineDash([6, 4]);
        ctx.beginPath(); ctx.moveTo(xp(y0), yp(d.ts.a + d.ts.b * y0 - d.norm)); ctx.lineTo(xp(y1), yp(d.ts.a + d.ts.b * y1 - d.norm)); ctx.stroke();
        ctx.setLineDash([]);
    }
};

// Periodi selezionabili per la tendenza. Inverno: dicembre dell'anno prima
// + gennaio e febbraio (l'anno e' quello di gennaio, come per la pioggia).
var PERIODI = {
    anno: { nome: 'anno intero', mesi: [[1,0],[2,0],[3,0],[4,0],[5,0],[6,0],[7,0],[8,0],[9,0],[10,0],[11,0],[12,0]] },
    inv:  { nome: 'inverno (dic–feb)',   mesi: [[12,-1],[1,0],[2,0]] },
    pri:  { nome: 'primavera (mar–mag)', mesi: [[3,0],[4,0],[5,0]] },
    est:  { nome: 'estate (giu–ago)',    mesi: [[6,0],[7,0],[8,0]] },
    aut:  { nome: 'autunno (set–nov)',   mesi: [[9,0],[10,0],[11,0]] }
};
for (var mm = 1; mm <= 12; mm++) PERIODI['m' + mm] = { nome: ['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'][mm - 1], mesi: [[mm, 0]] };

// Valore del periodo per ogni anno: media dei suoi mesi, solo se tutti validi
function valoriPeriodo(vi, chiave) {
    var idx = {};
    MESI.forEach(function(m) { idx[m[0]] = m[1][vi]; });
    var y0 = +MESI[0][0].slice(0, 4), y1 = +MESI[MESI.length - 1][0].slice(0, 4), out = [];
    for (var y = y0; y <= y1; y++) {
        var s = 0, ok = true;
        PERIODI[chiave].mesi.forEach(function(q) {
            var k = (y + q[1]) + '-' + (q[0] < 10 ? '0' : '') + q[0];
            var v = idx[k];
            if (v == null) ok = false; else s += v;
        });
        if (ok) out.push({ y: y, v: s / PERIODI[chiave].mesi.length });
    }
    return out;
}

// Test di Mann-Kendall (approssimazione normale, senza correzione per i pari)
function mannKendall(pts) {
    var n = pts.length, S = 0;
    for (var i = 0; i < n; i++) for (var j = i + 1; j < n; j++) S += Math.sign(pts[j].v - pts[i].v);
    var varS = n * (n - 1) * (2 * n + 5) / 18;
    var z = S === 0 ? 0 : (S - Math.sign(S)) / Math.sqrt(varS);
    return { S: S, z: z, p: 2 * (1 - phi(Math.abs(z))) };
}
function phi(x) {   // funzione di ripartizione normale (Abramowitz-Stegun 7.1.26)
    var t = 1 / (1 + 0.3275911 * x / Math.SQRT2);
    var e = 1 - (((((1.061405429 * t - 1.453152027) * t) + 1.421413741) * t - 0.284496736) * t + 0.254829592) * t * Math.exp(-x * x / 2);
    return 0.5 * (1 + e);
}

function costruisciAnni(W) {
    if (chartAnni) chartAnni.destroy();
    var vi = VARS.indexOf(ST.vTrend), P = PERIODI[ST.per];
    var anni = valoriPeriodo(vi, ST.per);
    var nota = document.getElementById('nota-anni');
    if (anni.length < 5) {
        nota.textContent = 'Dati insufficienti per questo periodo.';
        disegnaClassifiche();
        return;
    }
    var rif = anni.filter(function(a) { return a.y <= ANNO_RIF_FINE; });
    var norm = rif.reduce(function(s, a) { return s + a.v; }, 0) / rif.length;
    var ts = theilSen(anni), mk = mannKendall(anni);
    var d = { anni: anni, norm: norm, ts: ts };
    var H = MOBILE ? Math.max(200, Math.round(W * 0.60)) : Math.max(200, Math.min(Math.round(W * 0.32), 260));
    document.getElementById('cont-anni').style.height = H + 'px';
    document.getElementById('chart-anni').style.height = H + 'px';
    var lo = 0, hi = 0;
    anni.forEach(function(a) { lo = Math.min(lo, a.v - norm); hi = Math.max(hi, a.v - norm); });
    var passoY = (hi - lo) > 6 ? 2 : 1;
    chartAnni = new Chart(document.getElementById('chart-anni').getContext('2d'), {
        type: 'scatter',
        data: { datasets: [{ data: [], pointRadius: 0 }] },
        options: {
            animation: false, responsive: true, maintainAspectRatio: false, events: [],
            plugins: { legend: { display: false }, tooltip: { enabled: false }, anniPlugin: { d: d } },
            layout: { padding: { left: 2, right: MOBILE ? 8 : 14, top: 8, bottom: 16 } },
            scales: {
                x: { min: anni[0].y - 0.5, max: anni[anni.length - 1].y + 0.5, display: false },
                y: { min: Math.floor(lo - 0.3), max: Math.ceil(hi + 0.3), grid: { color: 'rgba(128,128,128,0.1)' },
                     ticks: { stepSize: passoY, font: { size: MOBILE ? 8 : 9 }, color: '#666', callback: function(v) { return (v > 0 ? '+' : '') + v + '°'; } } }
            }
        },
        plugins: [anniPlugin]
    });
    tooltipCanvas(chartAnni, function(ch, mx, my) {
        var ca = ch.chartArea;
        if (mx < ca.left || mx > ca.right || my < ca.top || my > ca.bottom) return null;
        var y = Math.round(ch.scales.x.getValueForPixel(mx));
        var a = anni.filter(function(z) { return z.y === y; })[0];
        if (!a) return y + '<br>dati incompleti';
        return '<b>' + P.nome + ' ' + a.y + '</b><br>' + fmt(a.v, 2) + ' °C · anomalia ' + fmtSti(a.v - norm) + ' °C'
             + '<br>tendenza in quell’anno: ' + fmtSti(ts.a + ts.b * a.y - norm) + ' °C';
    });
    var dec = ts.b * 10;
    var giudizio = mk.p < 0.01 ? 'tendenza significativa (p < 0,01)'
                 : mk.p < 0.05 ? 'tendenza significativa (p = ' + fmt(mk.p, 3) + ')'
                 : 'tendenza non significativa (p = ' + fmt(mk.p, 2) + ')';
    // esito in grassetto: verde se significativa, rosso se no
    giudizio = '<b style="color:' + (mk.p < 0.05 ? '#1E8E3E' : '#D62828') + ';">' + giudizio + '</b>';
    var vl = VLUNGA[ST.vTrend];
    nota.innerHTML = '<b>' + vl.charAt(0).toUpperCase() + vl.slice(1) + ', ' + P.nome + ': ' + (dec >= 0 ? '+' : '−') + fmt(Math.abs(dec), 2)
        + ' °C per decennio</b>, ' + giudizio + ' (Mann–Kendall, ' + anni.length + ' anni). '
        + 'Barre: scarto dalla normale ' + rif[0].y + '–' + rif[rif.length - 1].y + ' (' + fmt(norm) + ' °C); '
        + 'tratteggio: retta di Theil–Sen, mediana delle pendenze fra tutte le coppie di anni.';
    disegnaClassifiche();
}

// Classifiche (v1.6): stesso periodo e stessa variabile del Theil-Sen.
// A sinistra i periodi piu' caldi, a destra i piu' freddi. In rosso l'ultimo
// anno disponibile per quel periodo; se e' fuori dai primi, riga aggiuntiva.
function disegnaClassifiche() {
    var vi = VARS.indexOf(ST.vTrend), P = PERIODI[ST.per];
    var righe = valoriPeriodo(vi, ST.per);
    var nome = P.nome.split(' (')[0];
    nome = nome.charAt(0).toUpperCase() + nome.slice(1);
    // anno intero e mesi: "i piu' caldi"; stagioni: "le piu' calde"
    var stag = ['inv', 'pri', 'est', 'aut'].indexOf(ST.per) >= 0;
    var suffVar = ST.vTrend === 'media' ? '' : ' \u00b7 ' + VLAB[ST.vTrend].toLowerCase();
    var tabs = [
        { id: 'rank1', freddi: false, suff: stag ? ', le pi\u00f9 calde'  : ', i pi\u00f9 caldi' },
        { id: 'rank2', freddi: true,  suff: stag ? ', le pi\u00f9 fredde' : ', i pi\u00f9 freddi' }
    ];
    tabs.forEach(function(t) {
        document.getElementById(t.id + '-tit').textContent = nome + t.suff + suffVar;
        if (!righe.length) {
            document.getElementById(t.id).innerHTML = '<tbody><tr class="sep"><td colspan="4">dati insufficienti</td></tr></tbody>';
            return;
        }
        var evid = righe[righe.length - 1].y;   // valoriPeriodo restituisce gli anni in ordine crescente
        var tutti = righe.map(function(r) { return r.v; });
        var hi = Math.max.apply(null, tutti), lo = Math.min.apply(null, tutti), span = hi - lo + 0.6;
        var ord = righe.slice().sort(function(a, b) { return t.freddi ? a.v - b.v : b.v - a.v; });
        var nMax = MOBILE ? 5 : 6;
        var riga = function(r, i) {
            // v1.7: scala comune alle due tabelle, barra piena = periodo piu' caldo
            // di tutti gli anni; i piu' freddi hanno le barre piu' corte
            var w = (r.v - lo + 0.6) / span;
            return '<tr class="' + (r.y === evid ? 'corr' : '') + '"><td class="pos">' + (i + 1) + '</td><td class="anno">'
               + (ST.per === 'inv' ? (r.y - 1) + '/' + String(r.y).slice(2) : r.y) + '</td>'
               + '<td><div class="barra" style="width:' + Math.round(w * 100) + '%;background:' + (t.freddi ? '#4393C3' : '#D6604D') + ';"></div></td>'
               + '<td class="val">' + fmt(r.v, 2) + '</td></tr>';
        };
        var h = ord.slice(0, nMax).map(riga).join('');
        var iEv = ord.findIndex(function(r) { return r.y === evid; });
        if (iEv >= nMax) {
            h += '<tr class="sep"><td colspan="4">&middot;&middot;&middot; su ' + ord.length + ' anni</td></tr>' + riga(ord[iEv], iEv);
        }
        document.getElementById(t.id).innerHTML = '<tbody>' + h + '</tbody>';
    });
}

// ---------------------------------------------------------------------------
// 4. Clima mese per mese (ordinabile)
// ---------------------------------------------------------------------------
// v1.8: anni della tabella clima (dal piu' recente) e scelta dell'anno
function anniClima() {
    var y0 = +MESI[0][0].slice(0, 4), y1 = +MESI[MESI.length - 1][0].slice(0, 4), out = [];
    Object.keys(EST).forEach(function(k) { y1 = Math.max(y1, +k.slice(0, 4)); });
    for (var y = y1; y >= y0; y--) out.push(y);
    return out;
}
function impostaAnnoClima(y) {
    var anni = anniClima();
    y = Math.max(anni[anni.length - 1], Math.min(anni[0], y));
    ST.annoClima = y;
    var sel = c$('anno-clima');
    if (sel) sel.value = String(y);
    if (c$('anno-clima-prec')) c$('anno-clima-prec').disabled = y <= anni[anni.length - 1];
    if (c$('anno-clima-succ')) c$('anno-clima-succ').disabled = y >= anni[0];
}
// Giorno di una data 'Y-m-d': "14/8", con l'anno breve se richiesto ("14/8/'25")
function giornoBreve(d, conAnno) {
    var p = d.split('-');
    return +p[2] + '/' + +p[1] + (conAnno ? "/'" + p[0].slice(2) : '');
}

function righeClima() {
    var v = ST.vClima, vi = VARS.indexOf(v);
    var anno = ST.annoClima;
    var righe = [];
    for (var mo = 1; mo <= 12; mo++) {
        var p = PAR[v][1][mo - 1];
        var hi = null, lo = null, corr = null;
        MESI.forEach(function(m) {
            if (+m[0].slice(5, 7) !== mo) return;
            var x = m[1][vi]; if (x == null) return;
            var y = +m[0].slice(0, 4);
            if (!hi || x > hi.v) hi = { v: x, y: y };
            if (!lo || x < lo.v) lo = { v: x, y: y };
            if (y === anno) corr = x;
        });
        // estremi assoluti: mese dell'anno scelto e record su tutti gli anni
        var mm2 = (mo < 10 ? '0' : '') + mo;
        var ea = EST[anno + '-' + mm2] || null;
        var rMx = null, rMn = null;
        Object.keys(EST).forEach(function(k) {
            if (k.slice(5, 7) !== mm2) return;
            var e = EST[k];
            if (e[0] != null && (!rMx || e[0] > rMx.v)) rMx = { v: e[0], d: e[1] };
            if (e[2] != null && (!rMn || e[2] < rMn.v)) rMn = { v: e[2], d: e[3] };
        });
        righe.push({ mese: mo, norm: p ? p[0] : null, sd: p ? p[1] : null, hi: hi ? hi.v : null, hiY: hi ? hi.y : null,
                     lo: lo ? lo.v : null, loY: lo ? lo.y : null, corr: corr, sti: stiDi(v, 1, mo, corr),
                     mxA: ea ? ea[0] : null, mxAd: ea ? ea[1] : null, mnA: ea ? ea[2] : null, mnAd: ea ? ea[3] : null,
                     rMx: rMx ? rMx.v : null, rMxD: rMx ? rMx.d : null, rMn: rMn ? rMn.v : null, rMnD: rMn ? rMn.d : null });
    }
    return { righe: righe, anno: anno };
}

function disegnaClima() {
    var dati = righeClima(), righe = dati.righe.slice(), A = dati.anno;
    var k = ST.sortK, dir = ST.sortDir;
    righe.sort(function(a, b) {
        var x = a[k], y = b[k];
        if (x == null && y == null) return a.mese - b.mese;
        if (x == null) return 1;
        if (y == null) return -1;
        return (x - y) * dir || a.mese - b.mese;
    });
    function intest(key, testo, cls, rowspan) {
        var on = k === key;
        return '<th' + (rowspan ? ' rowspan="2"' : '') + (cls ? ' class="' + cls + '"' : '')
             + ' aria-sort="' + (on ? (dir > 0 ? 'ascending' : 'descending') : 'none') + '"><button type="button" data-k="' + key + '">'
             + testo + '<span class="ar">' + (on ? (dir > 0 ? '\u25b2' : '\u25bc') : '') + '</span></button></th>';
    }
    var h = '<thead><tr>'
          + intest('mese', 'Mese', '', true)
          + intest('norm', MOBILE ? 'Norm.' : 'Normale', '', true)
          + intest('sd', '\u03c3', '', true)
          + '<th class="grp" colspan="2">' + (MOBILE ? 'Record medie' : 'Record del mese (medie)') + '</th>'
          + '<th class="grp" colspan="2">Anno ' + A + '</th>'
          + '<th class="grp ass" colspan="2">Assolute ' + A + '</th>'
          + '<th class="grp ass" colspan="2">Record assoluti</th>'
          + '</tr><tr>'
          + intest('hi', MOBILE ? 'Max' : 'Pi\u00f9 caldo') + intest('lo', MOBILE ? 'Min' : 'Pi\u00f9 freddo')
          + intest('corr', 'Valore') + intest('sti', 'STI')
          + intest('mxA', 'Max', 'ass') + intest('mnA', 'Min', 'ass')
          + intest('rMx', 'Max', 'ass') + intest('rMn', 'Min', 'ass')
          + '</tr></thead><tbody>';
    function cellaEstremo(v, d, conAnno, cls) {
        if (v == null) return '<td>\u2013</td>';
        return '<td class="' + (cls || '') + '">' + fmt(v) + ' <span class="data">' + giornoBreve(d, conAnno) + '</span></td>';
    }
    righe.forEach(function(r) {
        var cls = r.sti == null ? '' : (r.sti >= 1 ? 'caldo' : r.sti <= -1 ? 'freddo' : '');
        h += '<tr><td>' + MESI_BREVI[r.mese - 1] + '</td><td>' + fmt(r.norm) + '</td><td>' + fmt(r.sd) + '</td>'
           + '<td class="' + (r.hiY === A ? 'caldo' : '') + '">' + fmt(r.hi) + ' <span class="anno">' + (r.hiY ? "'" + String(r.hiY).slice(2) : '') + '</span></td>'
           + '<td class="' + (r.loY === A ? 'freddo' : '') + '">' + fmt(r.lo) + ' <span class="anno">' + (r.loY ? "'" + String(r.loY).slice(2) : '') + '</span></td>'
           + '<td class="' + cls + '">' + fmt(r.corr) + '</td><td class="' + cls + '">' + (r.sti == null ? '\u2013' : fmtSti(r.sti)) + '</td>'
           + cellaEstremo(r.mxA, r.mxAd, false) + cellaEstremo(r.mnA, r.mnAd, false)
           + cellaEstremo(r.rMx, r.rMxD, true, r.rMxD && +r.rMxD.slice(0, 4) === A ? 'caldo' : '')
           + cellaEstremo(r.rMn, r.rMnD, true, r.rMnD && +r.rMnD.slice(0, 4) === A ? 'freddo' : '')
           + '</tr>';
    });
    h += '</tbody>';
    var t = document.getElementById('tab-clima');
    t.innerHTML = h;
    t.querySelectorAll('th button').forEach(function(b) {
        b.addEventListener('click', function() {
            var key = b.getAttribute('data-k');
            if (ST.sortK === key) ST.sortDir = -ST.sortDir;
            else { ST.sortK = key; ST.sortDir = key === 'mese' ? 1 : -1; }
            disegnaClima(); sendResize();
            var nb = document.querySelector('#tab-clima th button[data-k="' + key + '"]');
            if (nb) nb.focus();
        });
    });

    // indicazione di scorrimento solo se la tabella non ci sta
    var sc = c$('scroll-clima'), hint = c$('hint-clima');
    if (sc && hint) hint.style.display = sc.scrollWidth > sc.clientWidth + 2 ? 'block' : 'none';

    var nEst = Object.keys(EST).sort();
    c$('nota-clima').textContent =
        'Record del mese: la media mensile pi\u00f9 alta e pi\u00f9 bassa della serie, con l\u2019anno. '
        + 'Assolute ' + A + ': temperatura pi\u00f9 alta e pi\u00f9 bassa misurate in quel mese, con il giorno. '
        + 'Record assoluti: le pi\u00f9 alte e pi\u00f9 basse mai misurate in quel mese, con giorno e anno. '
        + 'Le assolute vengono dai dati giornalieri della stazione'
        + (nEst.length ? ' (da ' + nomeMese(nEst[0]) + ')' : ', al momento non disponibili')
        + ': per gli anni precedenti compare \u2013. Il mese in corso arriva fino a ieri. '
        + 'In colore i record che appartengono all\u2019anno scelto. '
        + 'Tocca l\u2019intestazione di una colonna per ordinarla; un secondo tocco inverte l\u2019ordine.';
}

// ---------------------------------------------------------------------------
// Tooltip (stesso comportamento di grafico2_pluvio_display)
// ---------------------------------------------------------------------------
var tooltipEl = document.getElementById('chart-tooltip');
function mostraTooltip(html, x, y) {
    tooltipEl.innerHTML = html;
    tooltipEl.style.display = 'block';
    var l = x - tooltipEl.offsetWidth / 2;
    l = Math.max(4, Math.min(l, window.innerWidth - tooltipEl.offsetWidth - 4));
    var t = y - tooltipEl.offsetHeight - 12;
    if (t < 4) t = y + 16;
    tooltipEl.style.left = l + 'px';
    tooltipEl.style.top  = t + 'px';
}
function nascondiTooltip() { tooltipEl.style.display = 'none'; }
function tooltipCanvas(ch, fn) {
    var canvas = ch.canvas;
    canvas.$fn = fn; canvas.$ch = ch;
    if (canvas.$tooltipOk) return;   // il canvas sopravvive ai destroy: listener una volta sola
    canvas.$tooltipOk = true;
    function aggiorna(cx, cy) {
        var rect = canvas.getBoundingClientRect();
        var t = canvas.$fn(canvas.$ch, cx - rect.left, cy - rect.top);
        if (t) mostraTooltip(t, cx, cy); else nascondiTooltip();
    }
    canvas.addEventListener('mousemove', function(e) { aggiorna(e.clientX, e.clientY); });
    canvas.addEventListener('mouseleave', nascondiTooltip);
    // un dito = tooltip; due dita sono riservate allo zoom (v1.1)
    canvas.addEventListener('touchmove', function(e) {
        if (e.touches.length === 1) { e.preventDefault(); aggiorna(e.touches[0].clientX, e.touches[0].clientY); }
    }, { passive: false });
    canvas.addEventListener('touchstart', function(e) {
        if (e.touches.length === 1) aggiorna(e.touches[0].clientX, e.touches[0].clientY);
    }, { passive: true });
    canvas.addEventListener('touchend', function() { setTimeout(nascondiTooltip, 1200); });
}

// ---------------------------------------------------------------------------
// Build
// ---------------------------------------------------------------------------
function build() {
    var W = document.querySelector('.pannello').offsetWidth || 400;
    MOBILE = W < 480;
    if (c$('tab-sti'))     disegnaSituazione();
    if (c$('chart-and'))   costruisciAndamento(W);
    if (c$('chart-anni'))  costruisciAnni(W);
    if (c$('tab-clima'))   disegnaClima();
    if (c$('footer-note')) scriviFooter();
    sendResize();
}
function soloAndamento() { costruisciAndamento(document.querySelector('.pannello').offsetWidth || 400); sendResize(); }
function soloAnni() { costruisciAnni(document.querySelector('.pannello').offsetWidth || 400); sendResize(); }

function scriviFooter() {
    var nota = 'aggiornato: ' + META.generato_il
             + ' • riferimento ' + META.periodo_rif + ' (' + META.versione + ')'
             + ' • STI = (valore − media di riferimento) / deviazione standard; mese valido con almeno ' + META.giorni_mese_min + ' giorni'
             + ' • serie 2003–2024 ricostruita da Mensano, Scorgiano, Pentolina; reale dal 2025';
    if (META.mesi_calcolati && META.mesi_calcolati.length) nota += ' • mesi calcolati ora: ' + META.mesi_calcolati.join(', ');
    if (/^errore/.test(META.aggiornamento || '') || META.errore_aggiornamento)
        nota += ' • ATTENZIONE aggiornamento mesi: ' + META.aggiornamento + (META.errore_aggiornamento ? ' (' + META.errore_aggiornamento + ')' : '');
    document.getElementById('footer-note').textContent = nota;
}

function sendResize() {
    window.parent.postMessage({
        action:   'resize',
        iframeId: IFRAME_ID,
        height:   document.body.scrollHeight
    }, '*');
}

// Selettori
var voci_sit = [['chiuso', ULT ? nomeMese(ULT.mese) : 'mese chiuso']];
if (STIMA) voci_sit.push(['oggi', 'oggi (stima)']);
gruppoBottoni('sel-sit',  voci_sit, 'sit', function() { disegnaSituazione(); sendResize(); });
gruppoBottoni('sel-vista', [['sti', 'Indice STI'], ['perc', 'Percentili']], 'vista', soloAndamento);
gruppoBottoni('sel-fin',   [[1, '1'], [3, '3'], [6, '6'], [12, '12']].map(function(x) { return [x[0], x[1] + ' m']; }), 'w', soloAndamento);
gruppoBottoni('sel-var',   VARS.map(function(v) { return [v, VLAB[v]]; }), 'v', soloAndamento);
gruppoBottoni('sel-var-trend', VARS.map(function(v) { return [v, VLAB[v]]; }), 'vTrend', soloAnni);
if (document.getElementById('sel-periodo')) document.getElementById('sel-periodo').addEventListener('change', function() { ST.per = this.value; soloAnni(); });
gruppoBottoni('sel-var-clima', VARS.map(function(v) { return [v, VLAB[v]]; }), 'vClima', function() { disegnaClima(); sendResize(); });
// v1.8: anno della tabella clima (menu + frecce: sinistra = indietro nel tempo)
if (c$('anno-clima')) {
    var selAnno = c$('anno-clima');
    anniClima().forEach(function(y) {
        var o = document.createElement('option');
        o.value = String(y); o.textContent = String(y);
        selAnno.appendChild(o);
    });
    impostaAnnoClima(ST.annoClima);
    selAnno.addEventListener('change', function() { impostaAnnoClima(+this.value); disegnaClima(); sendResize(); });
    c$('anno-clima-prec').addEventListener('click', function() { impostaAnnoClima(ST.annoClima - 1); disegnaClima(); sendResize(); });
    c$('anno-clima-succ').addEventListener('click', function() { impostaAnnoClima(ST.annoClima + 1); disegnaClima(); sendResize(); });
}

var resizeTimer = null, ultimaW = 0;
window.addEventListener('resize', function() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function() {
        var W = document.querySelector('.pannello').offsetWidth;
        if (W !== ultimaW) { ultimaW = W; build(); }   // i cambi di sola altezza non ridisegnano
    }, 200);
});

build();
ultimaW = document.querySelector('.pannello').offsetWidth;
setTimeout(sendResize, 150);
setTimeout(sendResize, 500);
</script>

</body>
</html>
