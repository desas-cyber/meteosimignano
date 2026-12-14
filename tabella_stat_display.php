<?php
/**
 * ============================================================================
 * TABELLA STATISTICHE PERIODICHE - DISPLAY LAYER tabella_stat_display.php
 * ============================================================================
 *
 * RESPONSABILITA':
 * - Include dati da api_tabella_stat_data.php
 * - Rendering HTML della tabella orizzontale (righe = metriche, colonne = periodi)
 * - Pensato per essere caricato come iframe in stat_display.php
 *
 * STRUTTURA COLONNE:
 *   | Parametro | ieri | 10 gg prima | mese | anno |
 *
 * BARRA STI (colonna mese, righe T media / Max media / Min media):
 *   indice termico standardizzato a 1 mese, da api_termo_stat_data.php.
 *   - mese in corso : stima al giorno corrente (barra tratteggiata, parziale)
 *   - mese intero   : valore definitivo del mese chiuso
 *   - mese troncato da una selezione, o modalita' "Delta Anno": nessuna barra
 *
 * BARRA ANOMALIA (colonne ieri, 10 gg e anno): scarto in gradi dalla norma
 *   di quei giorni (termoNormaPeriodo, curva vincolata alle 12 normali mensili).
 *   - ieri  : solo T media (Max abs e Min abs senza barra, come nelle
 *             altre colonne)
 *   - 10 gg : T media, Max media, Min media
 *   - anno  : T media, Max media, Min media, dal 1 gennaio all'ultimo giorno
 *             mostrato; solo se quasi tutti i giorni hanno il dato
 *   Non e' un indice standardizzato: solo gradi, due colori, niente classi.
 *
 * Versione: 1.1 - 12/12/2026
 *   1.1 (12/12/2026) Header Cache-Control: no-store, la pagina non viene
 *       salvata dal browser (iframe sempre fresco, anche a scheda riattivata).
 *   1.0 versione precedente (senza numero).
 */

// Il browser non deve salvare questa pagina: e' mostrata in un iframe e deve
// essere sempre fresca (anche quando Chrome riattiva la scheda o ripristina
// le schede). Va inviata PRIMA di qualsiasi require o output.
header('Cache-Control: no-store, max-age=0');

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../envelop.php';
require_once __DIR__ . '/api/api_tabella_stat_data.php';
require_once __DIR__ . '/api/api_termo_stat_data.php';   // indice STI (barra nella colonna mese)

// Cella di raffronto non calcolabile: una delle due parti ha copertura
// insufficiente. Diverso da 'N/D', che significa valore assente.
const SOGLIA_RAFFRONTO = 0.75;
$NA_CELLA = 'NA<span style="color:#c00;font-size:0.85em;vertical-align:super;">*</span>';

/**
 * Il raffronto fra due periodi regge?
 * Entrambe le parti devono superare la soglia, sulla copertura della
 * sorgente da cui la riga legge davvero.
 */
$raffrontoValido = function (array $riga, string $periodo, array $a, array $b): bool {
    // Default 'termica': se una riga non dichiara la sorgente, il criterio
    // piu' restrittivo e' anche il piu' sicuro.
    $fonte = $riga['fonte_dati'] ?? 'termica';
    $ca = $a['copertura_eff'][$fonte][$periodo] ?? 0.0;
    $cb = $b['copertura_eff'][$fonte][$periodo] ?? 0.0;
    if ($ca < SOGLIA_RAFFRONTO || $cb < SOGLIA_RAFFRONTO) return false;
    if (!empty($riga['dipende_dal_giorno'])) {
        if (!($a['conv_ok'][$periodo] ?? true)) return false;
        if (!($b['conv_ok'][$periodo] ?? true)) return false;
    }
    return true;
};

$response = getStatData();

// ============================================================================
// BLOCCO "Δ ANNO" — confronta i periodi correnti con lo stesso periodo
// dell'anno precedente. Attivato dal pulsante "Δ Anno" in stat_display.php,
// che aggiunge ?diff=1 all'src dell'iframe.
// ============================================================================
$modo_diff  = !empty($_GET['diff']);
$righe_diff = null;

if ($modo_diff && $response['success']) {
    $oggi_fa     = statSottraiAnno($response['meta']['oggi']);
    $response_fa = getStatData($oggi_fa, true);
$response_fa = getStatData($oggi_fa, true);

// DEBUG TEMPORANEO — rimuovere dopo
error_log('DEBUG oggi=' . $response['meta']['oggi'] . ' oggi_fa=' . $oggi_fa);
foreach ($response['righe'] as $rdbg) {
    if (in_array($rdbg['label'], ['T media','Max abs','Min abs'])) {
        error_log('DEBUG ' . $rdbg['label'] . ' now=' . var_export($rdbg['raw']['oggi'] ?? null, true));
    }
}
if ($response_fa['success']) {
    foreach ($response_fa['righe'] as $rdbg) {
        if (in_array($rdbg['label'], ['T media','Max abs','Min abs'])) {
            error_log('DEBUG ' . $rdbg['label'] . ' prev=' . var_export($rdbg['raw']['oggi'] ?? null, true));
        }
    }
}
// FINE DEBUG
    if ($response_fa['success']) {
        $righe_fa_by_label = [];
        foreach ($response_fa['righe'] as $r) $righe_fa_by_label[$r['label']] = $r;

        $righe_diff = [];
        foreach ($response['righe'] as $r) {
            $fa    = $righe_fa_by_label[$r['label']] ?? null;
            $nuova = $r;

            if (!empty($r['separatore']) && $r['label'] === 'Data') {
                $righe_diff[] = $nuova;
                continue;
            }

            foreach (['oggi','p10','mese','anno'] as $periodo) {
                if (!$raffrontoValido($r, $periodo, $response, $response_fa)) {
                    $nuova[$periodo] = ($r[$periodo] === '&mdash;') ? '&mdash;' : $NA_CELLA;
                    continue;
                }
                $now  = $r['raw'][$periodo] ?? null;
                $prev = $fa['raw'][$periodo]  ?? null;
                $d = statDiffValore($now, $prev);
                if ($d === null) {
                    $nuova[$periodo] = ($r[$periodo] === '&mdash;') ? '&mdash;' : 'N/D';
                    continue;
                }
                $dec   = $r['dec']  ?? 1;
                $unit  = $r['unit'] ?? '';
                $val   = round($d, $dec);
                $segno = $val > 0 ? '+' : '';
                $info  = statColoreDiff($val);

                $nuova[$periodo] = '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:'
                                  . $info['colore'] . ';margin-right:4px;" title="' . $info['label'] . '"></span>'
                                  . $segno . $val . $unit;
            }
            $righe_diff[] = $nuova;
        }
    }
}


$giorno_esplicito  = !empty($_GET['data']);
$righe_con_pallino = null;

// Il confronto "vs oggi" ha senso solo se non sei gia' nella modalita' "Delta Anno"
// (che sostituisce del tutto i valori) e solo se hai scelto un giorno diverso da oggi.
$sel_oggi = !empty($_GET['data']);
$sel_p10  = !empty($_GET['p10_centro']);
$sel_mese = !empty($_GET['mese']);
$sel_anno = !empty($_GET['anno']);
$giorno_esplicito = $sel_oggi || $sel_p10 || $sel_mese || $sel_anno;

$righe_con_pallino = null;

if ($giorno_esplicito && empty($modo_diff) && $response['success']) {

    $oggi_reale_rif = date('Y-m-d', strtotime($response['meta']['oggi_reale'] . ' -1 day'));
    $response_rif   = getStatData($oggi_reale_rif, true);

    if ($response_rif['success']) {
        $righe_rif_by_label = [];
        foreach ($response_rif['righe'] as $r) $righe_rif_by_label[$r['label']] = $r;

        if ($sel_oggi) {
            // Selezione del giorno: pallino su tutte le colonne
            $selezionato = ['oggi' => true, 'p10' => true, 'mese' => true, 'anno' => true];
        } else {
            // Selezione di un singolo periodo (10gg / mese / anno): pallino solo su quella colonna
            $selezionato = ['oggi' => false, 'p10' => $sel_p10, 'mese' => $sel_mese, 'anno' => $sel_anno];
        }

        $righe_con_pallino = [];
        foreach ($response['righe'] as $r) {
            $rif   = $righe_rif_by_label[$r['label']] ?? null;
            $nuova = $r;

            if (!empty($r['separatore']) && $r['label'] === 'Data') {
                $righe_con_pallino[] = $nuova;
                continue;
            }

                foreach (['oggi','p10','mese','anno'] as $periodo) {
                    if (!$selezionato[$periodo]) continue;
    
                    if (!$raffrontoValido($r, $periodo, $response, $response_rif)) {
                        // Il valore resta, il confronto no
                        $nuova[$periodo] = $r[$periodo] . ' ' . $NA_CELLA;
                        continue;
                    }

                $now     = $r['raw'][$periodo] ?? null;
                $rif_val = $rif['raw'][$periodo] ?? null;
                $d = statDiffValore($now, $rif_val);
                if ($d === null) continue;
                $dec  = $r['dec'] ?? 1;
                $val  = round($d, $dec);
                $info = statColoreDiff($val);

                $pallino = ' <span style="display:inline-block;width:8px;height:8px;border-radius:50%;'
                         . 'background:' . $info['colore'] . ';vertical-align:middle;" title="' . $info['label'] . '"></span>';

                $nuova[$periodo] = $r[$periodo] . $pallino;
            }
            $righe_con_pallino[] = $nuova;
        }
    }
}

$righe_da_mostrare = $righe_con_pallino ?? ($righe_diff ?? $response['righe']);

if (!$response['success']) {
    echo "<div style='font-family:Arial;font-size:13px;color:#c00;padding:10px;'>
            Errore: " . htmlspecialchars($response['error'] ?? 'Dati non disponibili') . "
          </div>";
    exit;
}

$headers   = $response['headers'];
$righe     = $response['righe'];
$meta      = $response['meta'];
$copertura = $response['copertura'] ?? ['oggi'=>1.0,'p10'=>1.0,'mese'=>1.0,'anno'=>1.0];

// ============================================================================
// BARRE SOTTO I VALORI TERMICI
// - mese       : indice STI a 1 mese, scala fissa -3 ... +3
// - ieri, 10 gg: anomalia in gradi rispetto alla norma di quei giorni
// Centro della barra = norma del periodo di riferimento.
// Qualsiasi errore qui lascia la tabella com'e', senza barre.
// ============================================================================
const STI_BARRA_RIGHE  = ['T media' => 'media', 'Max media' => 'media_max', 'Min media' => 'media_min'];
const STI_BARRA_SCALA  = 3.0;
const STI_BARRA_COLORI = ['E-' => '#2166AC', 'M-' => '#4393C3', 'm-' => '#92C5DE', 'N' => '#8c8c8c',
                          'm+' => '#F4A582', 'M+' => '#D6604D', 'E+' => '#B2182B'];

// Anomalia: righe per colonna e fondo scala in gradi. Le scale coprono circa
// il 99% degli scarti osservati nei dati reali apr 2025 - set 2026.
const ANOM_RIGHE = [
    'oggi' => ['T media' => 'media'],   // Max abs e Min abs senza barra, come nelle colonne 10 gg e mese
    'p10'  => ['T media' => 'media', 'Max media' => 'media_max', 'Min media' => 'media_min'],
    'anno' => ['T media' => 'media', 'Max media' => 'media_max', 'Min media' => 'media_min'],
];
// Anno: +/-3 copre il 99% degli scarti da aprile in poi nella serie 2003-2025
// (a gennaio, con pochi giorni, circa una volta su dieci va a fondo scala).
const ANOM_SCALA  = ['oggi' => 8.0, 'p10' => 6.0, 'anno' => 3.0];
// Quota minima di giorni con il dato termico. L'anno e' piu' severo: la norma
// e' calcolata su tutti i giorni del periodo, e giorni mancanti concentrati in
// una stagione sposterebbero la media osservata (3% in inverno = circa 0,3 gradi).
const ANOM_COPERTURA_MIN = ['oggi' => 0.75, 'p10' => 0.75, 'anno' => 0.97];
const ANOM_COLORI = ['caldo' => '#D6604D', 'freddo' => '#4393C3'];

/** Numero con segno e virgola decimale: +0,85 */
function statStiNum(float $v, int $dec = 2): string {
    $segno = $v > 0 ? '+' : ($v < 0 ? "\u{2212}" : '');
    return $segno . number_format(abs($v), $dec, ',', '');
}

/**
 * HTML di una barra centrata sulla norma. Il numero va a destra sulla riga
 * del valore, la barra occupa tutta la larghezza della cella.
 * $valore null = traccia vuota.
 */
function statBarra(?float $valore, float $scala, string $colore, string $numero, string $titolo, bool $tratteggio = false): string {
    $t   = htmlspecialchars($titolo, ENT_QUOTES);
    $num = '<span class="sti-num" title="' . $t . '">' . $numero . '</span>';
    if ($valore === null) {
        return $num . '<div class="sti-wrap" title="' . $t . '"><div class="sti-track"></div></div>';
    }
    $pct  = max(2.0, min(abs($valore), $scala) / $scala * 50.0);
    $left = $valore >= 0 ? 50.0 : 50.0 - $pct;
    return $num . '<div class="sti-wrap" title="' . $t . '">'
         . '<div class="sti-track"><div class="sti-fill' . ($tratteggio ? ' parz' : '') . '" style="left:'
         . round($left, 1) . '%;width:' . round($pct, 1) . '%;background-color:' . $colore . ';"></div></div></div>';
}

/**
 * Barra dell'indice STI. $sti null = indice non ancora disponibile.
 * $parziale = mese in corso: riempimento tratteggiato e "~" davanti al numero.
 */
function statBarraSti(?float $sti, bool $parziale, string $titolo): string {
    if ($sti === null) return statBarra(null, STI_BARRA_SCALA, '', 'STI n/d', $titolo);
    $cl = termoClasse($sti);
    return statBarra($sti, STI_BARRA_SCALA, STI_BARRA_COLORI[$cl['id']] ?? '#8c8c8c',
                     ($parziale ? '~' : '') . statStiNum($sti), $titolo, $parziale);
}

/** Barra dell'anomalia in gradi: valore osservato meno norma del periodo. */
function statBarraAnomalia(float $anom, float $norma, float $scala): string {
    $anom = round($anom, 1);
    return statBarra($anom, $scala, ANOM_COLORI[$anom >= 0 ? 'caldo' : 'freddo'],
                     statStiNum($anom, 1) . '&#176;',
                     'Anomalia ' . statStiNum($anom, 1) . ' gradi (norma del periodo '
                     . number_format($norma, 1, ',', '') . ' gradi)');
}

$barre     = ['oggi' => [], 'p10' => [], 'mese' => [], 'anno' => []];   // [colonna][label riga] => html
$sti_nota  = null;    // righe di legenda sotto la tabella
$anom_nota = null;

if (!$modo_diff) {
    try {
        $termo = getTermoStatData(true);
        if (!empty($termo['success'])) {
            $mese_col    = substr($meta['mese_inizio'], 0, 7) . '-01';
            $mese_intero = ($meta['mese_fine'] === date('Y-m-t', strtotime($mese_col)));
            $ieri_termo  = date('Y-m-d', strtotime($termo['meta']['oggi'] . ' -1 day'));
            $in_corso    = !$mese_intero
                        && substr($mese_col, 0, 7) === substr($termo['meta']['oggi'], 0, 7)
                        && $meta['mese_fine'] === $ieri_termo;
            $rif = $termo['meta']['periodo_rif'];

            if ($mese_intero) {
                // Mese chiuso: valore definitivo dalla serie
                foreach ($termo['serie'] as $r) {
                    if ($r['mese'] !== $mese_col || !$r['valido']) continue;
                    foreach (STI_BARRA_RIGHE as $label => $var) {
                        $sti = $r[$var][1]['sti'] ?? null;
                        if ($sti === null) continue;
                        $barre['mese'][$label] = statBarraSti((float)$sti, false,
                            'STI ' . statStiNum((float)$sti) . ' - ' . $r[$var][1]['classe']['label'] . ' (mese chiuso)');
                    }
                    $sti_nota = 'Colonna mese: indice STI (scala &minus;3 &hellip; +3, centro = norma ' . htmlspecialchars($rif) . ')';
                }
            } elseif ($in_corso) {
                $stima = $termo['stima_oggi'];
                foreach (STI_BARRA_RIGHE as $label => $var) {
                    $f = $stima['var'][$var]['finestre'][1] ?? null;
                    if ($f) {
                        $barre['mese'][$label] = statBarraSti((float)$f['sti'], true,
                            'STI ' . statStiNum((float)$f['sti']) . ' +/- ' . number_format((float)$f['sig_sti'], 2, ',', '')
                            . ' - ' . $f['classe']['label'] . ' (stima su ' . $stima['giorni'] . ' giorni di ' . $stima['giorni_mese'] . ')');
                    } else {
                        $barre['mese'][$label] = statBarraSti(null, true,
                            'Stima STI disponibile con almeno ' . TERMO_PROVV_GIORNI_MIN . ' giorni validi del mese');
                    }
                }
                $sti_nota = $stima
                    ? 'Colonna mese: indice STI (scala &minus;3 &hellip; +3, centro = norma ' . htmlspecialchars($rif)
                      . '). Tratteggiata = stima parziale su ' . (int)$stima['giorni'] . ' giorni di ' . (int)$stima['giorni_mese']
                    : 'Colonna mese: stima STI disponibile con almeno ' . TERMO_PROVV_GIORNI_MIN . ' giorni validi';
            }

            // ---- anomalie in gradi: ieri e 10 giorni ----
            $periodi_anom = [
                'oggi' => [$meta['oggi'],       $meta['oggi']],
                'p10'  => [$meta['p10_inizio'], $meta['p10_fine']],
                'anno' => [$meta['anno_inizio'], $meta['anno_fine']],
            ];
            foreach ($response['righe'] as $r) {
                foreach ($periodi_anom as $col => [$da, $a]) {
                    $var = ANOM_RIGHE[$col][$r['label'] ?? ''] ?? null;
                    $oss = $r['raw'][$col] ?? null;
                    if ($var === null || $oss === null || !is_numeric($oss)) continue;
                    // giorni mancanti: la media osservata non copre il periodo della norma
                    if (($response['copertura_eff']['termica'][$col] ?? 0.0) < ANOM_COPERTURA_MIN[$col]) continue;
                    $norma = termoNormaPeriodo($termo['normali'], $var, $da, $a);
                    if ($norma === null) continue;
                    $barre[$col][$r['label']] = statBarraAnomalia((float)$oss - $norma, $norma, ANOM_SCALA[$col]);
                }
            }
            $col_nota = []; $scale_nota = [];
            foreach (['oggi' => 'ieri', 'p10' => '10 gg', 'anno' => 'anno'] as $col => $nome) {
                if (!$barre[$col]) continue;
                $col_nota[]   = $nome;
                $scale_nota[] = '&plusmn;' . (int)ANOM_SCALA[$col] . ' &#176;C ' . $nome;
            }
            if ($col_nota) {
                $anom_nota = 'Colonne ' . implode(', ', $col_nota) . ': scarto in &#176;C dalla norma '
                           . htmlspecialchars($rif) . ' di quei giorni (fondo scala ' . implode(', ', $scale_nota) . ')';
            }
        }
    } catch (Throwable $e) {
        error_log('tabella_stat_display barra STI: ' . $e->getMessage());
        $barre = ['oggi' => [], 'p10' => [], 'mese' => [], 'anno' => []]; $sti_nota = null; $anom_nota = null;
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiche Periodiche</title>
    <style>
        /* ================================================================
           STILE IDENTICO A tabella_home_display.php
        ================================================================ */
        body {
            font-family: Arial, sans-serif;
            font-size: 11px;
            margin: 0;
            padding: 4px 0 8px 0;
            background: #fff;
        }

        table {
            border-collapse: collapse;
            font-family: Arial, sans-serif;
            font-size: 11px;
            max-width: 95%;
            margin: 0 auto;
            width: 100%;
            table-layout: fixed;
        }

        th, td {
            padding: 2px 1px 2px 4px;
            vertical-align: middle;
            overflow: hidden;
            white-space: normal;
            font-size: 11px;
        }

        tr { height: 3.1em; }

        th {
            background-color: rgba(173, 173, 173, 0.8);
            font-weight: bold;
            text-align: center;
        }

        /* Prima colonna: label parametro */
        th:first-child, td:first-child {
            text-align: left;
            width: 22%;
        }

        /* Separatori di sezione (identici all'originale) */
        .riga-separatore {
            border-bottom: 3px solid #666 !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            position: relative;
        }

        .riga-separatore td {
            border-bottom: 3px solid #666 !important;
            padding-bottom: 4px;
        }

        /* Riga date (intestazione dati) */
        tr.riga-data th,
        tr.riga-data td {
            background-color: rgba(173, 173, 173, 0.8);
            font-weight: bold;
            text-align: center;
        }

        tr.riga-data td:first-child {
            text-align: left;
        }

        /* Righe grigie: Max media, Min media, Gg pioggia */
        tr.riga-grigia td {
            background-color: rgba(200, 200, 200, 0.5);
            color: #444;
        }

        /* Colonna oggi: leggero highlight */
        td.col-oggi {
            background-color: rgba(240, 248, 255, 0.7);
        }

        /* Data accanto al valore: "(3mar)" */
        .stat-data-date {
            font-size: 9px;
            color: #777;
            white-space: nowrap;
        }

        /* ================================================================
           RESPONSIVE
        ================================================================ */
        @media (max-width: 480px) {
            table { font-size: 9px; }
            th, td { padding: 2px 1px; }
            .stat-data-date { font-size: 8px; }
            th:first-child, td:first-child { width: 26%; }
        }

        @media (min-width: 768px) {
            table {
                font-size: 16px;
                width: 85%;
                max-width: 75%;
            }
            th, td {
                padding: 5px 1px 5px 5px;
            }
            tr { height: auto; }
            .stat-data-date { font-size: 12px; }
        }

        /* ================================================================
           BARRE STI (mese) E ANOMALIA (ieri, 10 gg, anno)
        ================================================================ */
        .sti-wrap {
            clear: both;
            margin: 2px 4px 0 0;
        }
        .sti-track {
            position: relative;
            height: 5px;
            background: #dcdcdc;
            border-radius: 2px;
        }
        /* tacca centrale = norma */
        .sti-track::after {
            content: '';
            position: absolute;
            left: 50%;
            top: -2px;
            bottom: -2px;
            width: 1px;
            background: #444;
        }
        .sti-fill { position: absolute; top: 0; bottom: 0; }
        /* mese in corso: stima parziale */
        .sti-fill.parz {
            background-image: repeating-linear-gradient(45deg,
                rgba(255,255,255,0.6) 0, rgba(255,255,255,0.6) 2px, transparent 2px, transparent 4px);
        }
        .sti-num { float: right; font-size: 8px; color: #555; white-space: nowrap; margin: 2px 4px 0 2px; }
        .sti-nota { font-size: 10px; color: #777; text-align: center; margin-top: 3px; padding: 0 8px; }
        @media (min-width: 768px) {
            .sti-track { height: 7px; }
            .sti-num { font-size: 11px; }
        }

        .stat-footer {
            text-align: center;
            font-size: clamp(5px, 2vw, 9px);
            color: #aaa;
            margin-top: 4px;
            white-space: nowrap;
        }

        /* ---- pulsante grafico ---- */
        .top-bar-stat1 {
            display: flex;
            align-items: stretch;
            justify-content: flex-end;
            max-width: 98%;
            margin: 4px auto 4px auto;
            gap: 6px;
        }
        .btn-grafico-stat1 {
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
        .btn-grafico-stat1:hover { border-color: #3366cc; color: #3366cc; }
        @media (min-width: 768px) {
            .btn-grafico-stat1 { font-size: 13px; }
        }

        /* ================================================================
           ASTERISCO COPERTURA DATI
        ================================================================ */
        .dato-scarso::after {
            content: '*';
            color: #c00;
            font-size: 0.85em;
            vertical-align: super;
            margin-left: 1px;
        }

        /* ================================================================
           CALENDARIETTO INTESTAZIONE
        ================================================================ */
        .col-header {
            position: relative;
            cursor: default;
        }
        .cal-icon {
            display: inline-block;
            font-size: 0.85em;
            cursor: pointer;
            opacity: 0.65;
            vertical-align: middle;
            margin-left: 2px;
            line-height: 1;
            user-select: none;
        }
        .cal-icon:hover { opacity: 1; }

        .refresh-icon {
            display: inline-block;
            font-size: 1em;
            cursor: pointer;
            opacity: 0.5;
            vertical-align: middle;
            margin-left: 3px;
            line-height: 1;
            user-select: none;
        }
        .refresh-icon:hover { opacity: 1; color: #3366cc; }

        /* Popup calendario - posizionato via JS con coordinate fixed */
        .cal-popup {
            display: none;
            position: fixed;
            background: #fff;
            border: 1px solid #aaa;
            border-radius: 4px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.25);
            z-index: 9999;
            padding: 6px;
            min-width: 170px;
            text-align: center;
            font-size: 11px;
            font-weight: normal;
            color: #333;
            white-space: nowrap;
        }
        .cal-popup.open { display: block; }

        /* Griglia mesi */
        .cal-mesi-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 3px;
            margin-top: 4px;
        }
        .cal-btn {
            padding: 3px 2px;
            cursor: pointer;
            border: 1px solid #ccc;
            border-radius: 3px;
            background: #f5f5f5;
            font-size: 10px;
            text-align: center;
            transition: background 0.15s;
        }
        .cal-btn:hover { background: #dde8f5; border-color: #6699cc; }
        .cal-btn.selected { background: #6699cc; color: #fff; border-color: #4477aa; }
        

        /* Navigazione anno */
        .cal-nav {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-bottom: 4px;
        }
        .cal-nav-btn {
            cursor: pointer;
            font-weight: bold;
            font-size: 13px;
            padding: 0 4px;
            border: none;
            background: none;
            color: #555;
            line-height: 1;
        }
        .cal-nav-btn:hover { color: #000; }
        .cal-nav-year { font-weight: bold; min-width: 36px; }

        .cal-mese-anno-sel {
            font-size: 11px;
            font-weight: bold;
            border: 1px solid #ccc;
            border-radius: 3px;
            background: #fff;
            padding: 2px 4px;
            cursor: pointer;
            max-width: 140px;
}

        /* Mini-calendario giorno */
        .cal-days-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
            margin-top: 3px;
            font-size: 9.5px;
        }
        .cal-day-head {
            font-weight: bold;
            color: #888;
            text-align: center;
        }
        .cal-day {
            text-align: center;
            padding: 2px 1px;
            cursor: pointer;
            border-radius: 2px;
        }
        .cal-day:hover { background: #dde8f5; }
        .cal-day.empty { cursor: default; }
        .cal-day.today-day { font-weight: bold; color: #c00; }
        .cal-day.selected-day { background: #6699cc; color: #fff; border-radius: 2px; }

        /* ================================================================
           RESPONSIVE
        ================================================================ */
        @media (max-width: 480px) {
            table { font-size: 9px; }
            th, td { padding: 2px 1px; }
            .stat-data-date { font-size: 8px; }
            th:first-child, td:first-child { width: 26%; }
        }

        @media (min-width: 768px) {
            table {
                font-size: 16px;
                width: 85%;
                max-width: 75%;
            }
            th, td {
                padding: 5px 1px 5px 5px;
            }
            tr { height: auto; }
            .stat-data-date { font-size: 12px; }
        }
    </style>
</head>
<body>

<?php $soglia = 0.75; ?>
<table border='1' cellpadding='10' cellspacing='0'>

    <!-- INTESTAZIONE COLONNE -->
    <!-- I popup stanno fuori dalla tabella: div dentro th = HTML non valido -->
    <thead>
        <tr>
            <th>Parametro <span class="refresh-icon" onclick="window.location.href=window.location.pathname" title="Ripristina dati di default">&#8635;</span></th>
            <th><span>ieri</span><?php if($copertura['oggi']<$soglia):?><span style="color:#c00;font-size:0.85em;vertical-align:super;">*</span><?php endif;?> <span class="cal-icon" data-cal="cal-oggi">&#128197;</span></th>
            <th><span>10 gg</span><?php if($copertura['p10']<$soglia):?><span style="color:#c00;font-size:0.85em;vertical-align:super;">*</span><?php endif;?> <span class="cal-icon" data-cal="cal-p10">&#128197;</span></th>
            <th><span>mese</span><?php if($copertura['mese']<$soglia):?><span style="color:#c00;font-size:0.85em;vertical-align:super;">*</span><?php endif;?> <span class="cal-icon" data-cal="cal-mese">&#128197;</span></th>
            <th><span>anno</span><?php if($copertura['anno']<$soglia):?><span style="color:#c00;font-size:0.85em;vertical-align:super;">*</span><?php endif;?> <span class="cal-icon" data-cal="cal-anno">&#128197;</span></th>
        </tr>
    </thead>

    <!-- CORPO TABELLA -->
    <tbody>
    <?php
    $soglia = 0.75;
    $cls_cov = [
        'oggi' => ($copertura['oggi'] < $soglia) ? ' dato-scarso' : '',
        'p10'  => ($copertura['p10']  < $soglia) ? ' dato-scarso' : '',
        'mese' => ($copertura['mese'] < $soglia) ? ' dato-scarso' : '',
        'anno' => ($copertura['anno'] < $soglia) ? ' dato-scarso' : '',
    ];
    foreach ($righe_da_mostrare as $riga):
        $cls = [];
        if ($riga['grigio']     ?? false) $cls[] = 'riga-grigia';
        if ($riga['separatore'] ?? false) $cls[] = 'riga-separatore';
        if (($riga['label'] ?? '') === 'Data') $cls[] = 'riga-data';
        $cls_str = !empty($cls) ? 'class="' . implode(' ', $cls) . '"' : '';
        // Per la riga Data non si applica dato-scarso
        $is_data_row = (($riga['label'] ?? '') === 'Data');
    ?>
        <tr <?= $cls_str ?>>
            <td><?= $riga['label'] ?></td>
            <td class="col-oggi"><?= $riga['oggi'] ?><?= $barre['oggi'][$riga['label'] ?? ''] ?? '' ?></td>
            <td><?= $riga['p10'] ?><?= $barre['p10'][$riga['label'] ?? ''] ?? '' ?></td>
            <td><?= $riga['mese'] ?><?= $barre['mese'][$riga['label'] ?? ''] ?? '' ?></td>
            <td><?= $riga['anno'] ?><?= $barre['anno'][$riga['label'] ?? ''] ?? '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>

</table>

<?php if ($righe_diff !== null || $righe_con_pallino !== null): ?>
    <div style="font-size:10px; color:#777; text-align:center; margin-top:3px;">
        NA<span style="color:#c00;font-size:0.85em;vertical-align:super;">*</span>
        = non calcolabile per dati incompleti
    </div>
        <div style="font-size:10px; color:#777; text-align:center; margin-top:3px;">
        <?php if ($righe_diff !== null): ?>
            Differenza: anno corrente &minus; stesso periodo anno precedente
        <?php else: ?>
            Differenza: valore selezionato &minus; dato attuale
        <?php endif; ?>
    </div>
</div>
<div style="font-size:10px; color:#555; margin-top:3px; padding:0 8px; display:flex; flex-wrap:wrap; gap:8px; justify-content:center; box-sizing:border-box;">
    <?php foreach ([2.01, 1.0, 0.0, -1.0, -2.01] as $campione):
        $info = statColoreDiff($campione); ?>
        <span style="display:inline-flex; align-items:center; gap:3px; white-space:nowrap;">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= $info['colore'] ?>;flex-shrink:0;"></span>
            <?= htmlspecialchars($info['label']) ?>
        </span>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php foreach (array_filter([$sti_nota, $anom_nota]) as $nota_barre): ?>
<div class="sti-nota"><?= $nota_barre ?></div>
<?php endforeach; ?>

<!-- POPUP CALENDARIO - fuori dalla tabella per HTML valido -->
<div id="cal-oggi" class="cal-popup"></div>
<div id="cal-p10"  class="cal-popup"></div>
<div id="cal-mese" class="cal-popup"></div>
<div id="cal-anno" class="cal-popup"></div>

<div class="stat-footer">
    aggiornato: <?= htmlspecialchars($meta["generato_il"]) ?>
    <?php if (min($copertura) < 0.75): ?>
    &nbsp;|&nbsp; <span style="color:#c00;">* dato con copertura &lt;75%</span>
    <?php endif; ?>
</div>

<script>
var CTX = {
    oggi:       '<?= $meta["oggi"] ?>',
    oggi_reale: '<?= $meta["oggi_reale"] ?>',
    p10_fine:   '<?= $meta["p10_fine"] ?>',
    mese_fine:  '<?= $meta["mese_fine"] ?>',
    anno_fine:  '<?= $meta["anno_fine"] ?>',
};

var MESI_IT      = ['','gen','feb','mar','apr','mag','giu','lug','ago','set','ott','nov','dic'];
var MESI_IT_LONG = ['','Gennaio','Febbraio','Marzo','Aprile','Maggio','Giugno',
                    'Luglio','Agosto','Settembre','Ottobre','Novembre','Dicembre'];

var CAL_STATE = {}; // stato popup indicizzato per id

// ---- helper date ----
function parseDate(s) { var p=s.split('-'); return {y:+p[0],m:+p[1],d:+p[2]}; }
function zeroPad(n)   { return n<10?'0'+n:''+n; }
function isoDate(y,m,d){ return y+'-'+zeroPad(m)+'-'+zeroPad(d); }
function daysInMonth(y,m){ return new Date(y,m,0).getDate(); }

// ---- navigazione: ricarica iframe con nuovi params ----
function navigaA(params) {
    var base  = window.location.pathname;
    var parts = [];
    for (var k in params) {
        if (params[k] !== null && params[k] !== undefined)
            parts.push(encodeURIComponent(k)+'='+encodeURIComponent(params[k]));
    }
    window.location.href = base + (parts.length ? '?'+parts.join('&') : '');
}

// ---- apri/chiudi popup ----
function apriCal(id, anchorEl) {
    var popup = document.getElementById(id);
    if (!popup) return;

    var isOpen = popup.classList.contains('open');
    // chiudi tutti
    document.querySelectorAll('.cal-popup.open').forEach(function(p){ p.classList.remove('open'); });
    if (isOpen) return;

    // inizializza stato se prima volta
    if (!CAL_STATE[id]) initCalState(id);
    renderCal(id);

    // posiziona centrato orizzontalmente nella viewport
    var r = anchorEl.getBoundingClientRect();
    popup.style.visibility = 'hidden';
    popup.style.display = 'block';
    var pw = popup.offsetWidth;
    popup.style.display = '';
    popup.style.visibility = '';
    var left = Math.max(4, Math.round((window.innerWidth - pw) / 2));
    popup.style.left = left + 'px';
    popup.style.top  = (r.bottom + 4) + 'px';
    popup.classList.add('open');
}

document.addEventListener('click', function(e) {
    var icon = e.target.closest('.cal-icon');
    if (icon) {
        e.stopPropagation();
        apriCal(icon.dataset.cal, icon);
        return;
    }
    // click fuori dai popup: chiudi
    if (!e.target.closest('.cal-popup')) {
        document.querySelectorAll('.cal-popup.open').forEach(function(p){ p.classList.remove('open'); });
    }
});

// ---- inizializza stato ----
function initCalState(id) {
    if (id === 'cal-oggi') {
        var r = parseDate(CTX.oggi);
        CAL_STATE[id] = {tipo:'giorno', param:'data',       y:r.y, m:r.m, sel:CTX.oggi};
    } else if (id === 'cal-p10') {
        var r = parseDate(CTX.p10_fine);
        CAL_STATE[id] = {tipo:'giorno', param:'p10_centro', y:r.y, m:r.m, sel:CTX.p10_fine};
    } else if (id === 'cal-mese') {
        var r = parseDate(CTX.mese_fine);
        CAL_STATE[id] = {tipo:'mese', y:r.y, selY:r.y, selM:r.m};
    } else if (id === 'cal-anno') {
        var r = parseDate(CTX.anno_fine);
        CAL_STATE[id] = {tipo:'anno', selY:r.y};
    }
}

// ---- render ----
function renderCal(id) {
    var popup = document.getElementById(id);
    var st    = CAL_STATE[id];
    var oggi  = parseDate(CTX.oggi_reale);
    var html  = '';

    if (st.tipo === 'giorno') {
        var y=st.y, m=st.m;
        var maxM = (y === oggi.y) ? oggi.m : 12;
        if (m > maxM) { m = maxM; st.m = maxM; }
        var primo = (new Date(y,m-1,1).getDay()+6)%7;
        var ngg   = daysInMonth(y,m);

        html += '<div class="cal-nav"><select class="cal-mese-anno-sel" data-cal="'+id+'">';
        for (var yy=oggi.y; yy>=2001; yy--) {
            var maxMm = (yy===oggi.y) ? oggi.m : 12;
            for (var mm=maxMm; mm>=1; mm--) {
                var selAttr = (yy===y && mm===m) ? ' selected' : '';
                html += '<option value="'+yy+'-'+mm+'"'+selAttr+'>'+MESI_IT_LONG[mm]+' '+yy+'</option>';
            }
        }
        html += '</select></div><div class="cal-days-grid">';
        ['L','M','M','G','V','S','D'].forEach(function(g){ html+='<span class="cal-day-head">'+g+'</span>'; });
        for (var i=0;i<primo;i++) html+='<span class="cal-day empty"></span>';
        for (var d=1;d<=ngg;d++) {
            var ds = isoDate(y,m,d);
            var futuro = new Date(y,m-1,d) > new Date(oggi.y,oggi.m-1,oggi.d);
            if (futuro) {
                html+='<span class="cal-day empty" style="color:#ccc;">'+d+'</span>';
            } else {
                var cls='cal-day'+(ds===st.sel?' selected-day':'')+(y===oggi.y&&m===oggi.m&&d===oggi.d?' today-day':'');
                html+='<span class="'+cls+'" data-cal="'+id+'" data-sel="'+ds+'">'+d+'</span>';
            }
        }
        html += '</div>';

    } else if (st.tipo === 'mese') {
        var y = st.y;
        html += '<div class="cal-nav">'
              + '<span class="cal-nav-btn" data-cal="'+id+'" data-nav="-1">&#8249;</span>'
              + '<span class="cal-nav-year">'+y+'</span>'
              + '<span class="cal-nav-btn" data-cal="'+id+'" data-nav="1">&#8250;</span>'
              + '</div><div class="cal-mesi-grid">';
        for (var m=1;m<=12;m++) {
            var futuro = (y>oggi.y)||(y===oggi.y&&m>oggi.m);
            var sel    = (y===st.selY&&m===st.selM);
            if (futuro) html+='<span class="cal-btn" style="opacity:0.35;">'+MESI_IT[m]+'</span>';
            else        html+='<span class="cal-btn'+(sel?' selected':'')+'" data-cal="'+id+'" data-sel="'+y+'-'+zeroPad(m)+'">'+MESI_IT[m]+'</span>';
        }
        html += '</div>';

    } else if (st.tipo === 'anno') {
        html += '<div style="font-size:10px;margin-bottom:3px;">Seleziona anno</div><div class="cal-mesi-grid">';
        for (var y=oggi.y;y>=2001;y--) {
            html+='<span class="cal-btn'+(y===st.selY?' selected':'')+'" data-cal="'+id+'" data-sel="'+y+'">'+y+'</span>';
        }
        html += '</div>';
    }

    popup.innerHTML = html;
}

// ---- handler click dentro popup (event delegation) ----
document.addEventListener('click', function(e) {
    var el = e.target;
    if (!el.dataset || !el.dataset.cal) return;
    var id = el.dataset.cal;
    var st = CAL_STATE[id];
    if (!st) return;

    e.stopPropagation();

    if (el.dataset.nav !== undefined) {
        var delta = parseInt(el.dataset.nav);
        if (st.tipo==='giorno') {
            st.m += delta;
            if (st.m>12){st.m=1;st.y++;} else if(st.m<1){st.m=12;st.y--;}
        } else if (st.tipo==='mese') {
            st.y += delta;
        }
        renderCal(id);
        return;
    }

    if (el.dataset.sel !== undefined) {
        var val = el.dataset.sel;
        if      (st.tipo==='giorno' && st.param==='data')        navigaA({data:val});
        else if (st.tipo==='giorno' && st.param==='p10_centro')  navigaA({p10_centro:val});
        else if (st.tipo==='mese')  navigaA({mese:val});
        else if (st.tipo==='anno')  navigaA({anno:val});
    }
});
// ---- select mese/anno del calendarietto giorno ----
document.addEventListener('change', function(e) {
    var el = e.target;
    if (!el.classList || !el.classList.contains('cal-mese-anno-sel')) return;
    var id = el.dataset.cal;
    var st = CAL_STATE[id];
    if (!st) return;
    var parts = el.value.split('-');
    st.y = parseInt(parts[0]);
    st.m = parseInt(parts[1]);
    renderCal(id);
});
// ---- resize dinamico iframe ----
function sendResize() {
    window.parent.postMessage({
        action:   'resize',
        iframeId: 'stat-iframe-tab1',
        height:   document.body.scrollHeight
    }, '*');
}
window.addEventListener('load', function() {
    sendResize();
    setTimeout(sendResize, 300);
});
</script>

</body>
</html>