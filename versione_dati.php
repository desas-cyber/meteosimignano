<?php
/**
 * ============================================================================
 * VERSIONE DATI - api/versione_dati.php
 * Versione: 1.0 - 07/12/2026
 *   1.0 (07/12/2026) Prima versione: canali live, giornaliero, pluvio.
 * ============================================================================
 *
 * SCOPO:
 *   Risposta minuscola (~200 byte) che dice "a che punto sono i dati".
 *   aggiorna_dati_meteo.js la chiede periodicamente e ricarica un iframe
 *   SOLO se la stringa del suo canale e' cambiata. Il JS non legge i
 *   valori: confronta solo le stringhe (sono opache).
 *
 * FORMATO:
 *   {
 *     "v": 1,                                   formato del JSON
 *     "generato": "2026-12-07 00:50:12",        solo debug
 *     "oggi": "2026-12-07",                     se cambia -> reload pagina
 *     "canali": {
 *       "live":        "2026-12-07 00:49:00",   MAX(data_ora) dati al minuto
 *       "giornaliero": "2026-12-06|9f2c1a7e",   ultimo giorno + impronta riga
 *       "pluvio":      "2026-12-06|41d0b3c8"    ultimo giorno + impronta riga
 *     }
 *   }
 *   Un canale che va in errore vale null (il JS lo tratta come "invariato").
 *
 * IMPRONTA:
 *   Le tabelle giornaliere sono scritte con INSERT ... ON DUPLICATE KEY
 *   UPDATE: la riga dell'ultimo giorno puo' cambiare senza che cambi la
 *   data. Le prime 8 cifre di md5 sui valori di quella riga lo rivelano.
 *   Limite noto: una correzione a una riga VECCHIA non viene vista.
 *
 * COSTO: 3 query, ognuna legge una riga (MAX su colonna indicizzata o
 *   ORDER BY chiave primaria DESC LIMIT 1).
 *
 * DIPENDENZE: envelop_lettura.php ($pdo_lettura), env_tables_helper.php
 *   (table_name, modalita' test), datetime_helper.php (get_now).
 * ============================================================================
 */

// Header PRIMA degli include: un helper che emette anche solo una riga
// vuota prima di <?php impedirebbe di inviarli dopo.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

// Eventuale output spurio degli include viene scartato (JSON pulito).
ob_start();
require_once __DIR__ . '/../../envelop_lettura.php';
require_once __DIR__ . '/../env_tables_helper.php';
require_once __DIR__ . '/../datetime_helper.php';
ob_end_clean();

const VD_FORMATO = 1;

/**
 * Impronta dell'ultima riga di una tabella giornaliera.
 * @return string|null "AAAA-MM-GG|xxxxxxxx" oppure null se errore/vuota
 */
function vdImprontaUltimaRiga(PDO $pdo, string $tabella, string $col_data): ?string {
    try {
        $tab = table_name($tabella);
        $row = $pdo->query("SELECT * FROM $tab ORDER BY $col_data DESC LIMIT 1")
                   ->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $valori = array_map(function ($v) { return $v === null ? 'N' : (string)$v; }, $row);
        return $row[$col_data] . '|' . substr(md5(implode('|', $valori)), 0, 8);
    } catch (Throwable $e) {
        error_log('versione_dati.php: ' . $tabella . ' - ' . $e->getMessage());
        return null;
    }
}

$canali = ['live' => null, 'giornaliero' => null, 'pluvio' => null];

if (isset($pdo_lettura) && $pdo_lettura instanceof PDO) {
    try {
        $tab = table_name('dati_meteo_simignano');
        $canali['live'] = $pdo_lettura->query("SELECT MAX(data_ora) FROM $tab")->fetchColumn() ?: null;
    } catch (Throwable $e) {
        error_log('versione_dati.php: live - ' . $e->getMessage());
    }
    $canali['giornaliero'] = vdImprontaUltimaRiga($pdo_lettura, 'dati_meteo_giornaliero_simignano', 'data_giorno');
    $canali['pluvio']      = vdImprontaUltimaRiga($pdo_lettura, 'pluvio_giornaliero', 'data');
}

echo json_encode([
    'v'        => VD_FORMATO,
    'generato' => get_now('Y-m-d H:i:s'),
    'oggi'     => get_now('Y-m-d'),
    'canali'   => $canali,
]);
