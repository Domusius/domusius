<?
/**
 * system/modules/el-bil/admin/engines/looad.php
 */

function engine_looad($data, $pdo) {
    if (!isset($data[8]) || !isset($data[2])) return false;

    $raw_start = trim($data[8]);
    if ($raw_start == 'Started At (UTC time)' || empty($raw_start)) return false;

    $transaction_id = trim($data[0] ?? '');
    $clean_kwh      = (float)str_replace(',', '.', $data[2] ?? 0);
    $clean_pris     = (float)str_replace(',', '.', $data[3] ?? 0); // Pris fra CSV kolonne D
    $valuta         = trim($data[4] ?? 'DKK');
    $lokation_navn  = trim($data[6] ?? '');
    $lokation_type  = trim($data[7] ?? '');
    $raw_slut       = trim($data[9] ?? '');

    if ($clean_kwh <= 0) return false;

    $clean_start = date('Y-m-d H:i:s', strtotime($raw_start));
    $clean_slut  = !empty($raw_slut) ? date('Y-m-d H:i:s', strtotime($raw_slut)) : null;

    return [
        'bruger_id'      => 1,
        'bil_id'         => 1,
        'transaction_id' => $transaction_id,
        'dato_start'     => $clean_start,
        'dato_slut'      => $clean_slut,
        'kwh_ladet'      => $clean_kwh,
        'kilde'          => 'looad',
        'pris_betalt'    => $clean_pris,
        'valuta'         => $valuta,
        'lokation_navn'  => $lokation_navn,
        'lokation_type'  => $lokation_type
    ];
}