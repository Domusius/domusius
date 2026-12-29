<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

error_reporting(0);
ini_set('display_errors', 0);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            "status" => "error",
            "message" => "Kun POST er tilladt."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }

    require_once '../../../../config/config.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new \RuntimeException("Databaseforbindelse (\$pdo) mangler i config.php.");
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    if (!is_array($input) || empty($input)) {
        $input = $_POST;
    }

    $vals = (isset($input['values']) && is_array($input['values'])) ? $input['values'] : $input;
    $fieldsMeta = (isset($input['fields_meta']) && is_array($input['fields_meta'])) ? $input['fields_meta'] : [];
    $activeFieldCount = isset($input['active_field_count']) ? (int)$input['active_field_count'] : count($fieldsMeta);
    $activeFields = (isset($input['active_fields']) && is_array($input['active_fields'])) ? $input['active_fields'] : array_keys($vals);

    $findVal = function (array $names, array $labels, $default = '') use ($vals, $fieldsMeta) {
        foreach ($names as $n) {
            if (array_key_exists($n, $vals) && $vals[$n] !== '') {
                return $vals[$n];
            }
        }
        foreach ($fieldsMeta as $meta) {
            if (!is_array($meta)) continue;
            $mLabel = mb_strtolower(trim((string)($meta['label'] ?? '')));
            $mName = (string)($meta['name'] ?? '');
            foreach ($labels as $lbl) {
                if ($mLabel !== '' && $mLabel === mb_strtolower(trim($lbl))) {
                    if ($mName !== '' && array_key_exists($mName, $vals) && $vals[$mName] !== '') {
                        return $vals[$mName];
                    }
                    if (isset($meta['value']) && $meta['value'] !== '') {
                        return $meta['value'];
                    }
                }
            }
        }
        return $default;
    };

    $kwhRaw = str_replace(',', '.', (string)$findVal(['kwh_ladet', 'felt_1', 'kwh'], ['kwh ladet', 'kwh'], '0'));
    $prisRaw = str_replace(',', '.', (string)$findVal(['pris_betalt', 'pris'], ['pris (dkk)', 'pris betalt (dkk)', 'pris'], '0'));
    $datoRaw = trim((string)$findVal(['dato_start', 'felt_3', 'dato'], ['dato', 'start (yyyy-mm-dd hh:mm)'], date('Y-m-d H:i:s')));
    $datoSlutRaw = trim((string)$findVal(['dato_slut'], ['dato slut'], ''));
    $kmRaw = trim((string)$findVal(['km_stand'], ['km-stand', 'km'], ''));
    $lokValgtRaw = mb_strtolower(trim((string)$findVal(['lokation_type', 'lokation'], ['lokation'], 'hjemme')));

    $kwh = (float)$kwhRaw;
    $prisBetalt = (float)$prisRaw;
    $kilde = 'APP';
    $valuta = 'DKK';
    $kmStand = ($kmRaw !== '' && is_numeric(str_replace([' ', ','], ['', '.'], $kmRaw)))
        ? (int)round((float)str_replace([' ', ','], ['', '.'], $kmRaw))
        : null;

    if ($kwh <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Indtast venligst et gyldigt tal over 0 i kWh-feltet (modtog: '$kwhRaw').",
            "active_field_count" => $activeFieldCount,
            "active_fields" => $activeFields
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $brugerId = isset($input['bruger_id']) ? (int)$input['bruger_id'] : (int)($vals['bruger_id'] ?? 0);
    if ($brugerId <= 0 && isset($_SESSION['bruger_id'])) {
        $brugerId = (int)$_SESSION['bruger_id'];
    }
    if ($brugerId <= 0 && isset($_SESSION['user_id'])) {
        $brugerId = (int)$_SESSION['user_id'];
    }
    if ($brugerId <= 0) {
        $brugerId = 1;
    }

    $bilId = isset($input['bil_id']) ? (int)$input['bil_id'] : (int)($vals['bil_id'] ?? 0);
    if ($bilId > 0) {
        $checkStmt = $pdo->prepare("SELECT id FROM elbiler WHERE id = ? AND slut_dato IS NULL LIMIT 1");
        $checkStmt->execute([$bilId]);
        $foundId = $checkStmt->fetchColumn();
        $bilId = $foundId ? (int)$foundId : 0;
    }

    if ($bilId <= 0) {
        $carStmt = $pdo->query("SELECT id FROM elbiler WHERE slut_dato IS NULL ORDER BY id ASC LIMIT 1");
        $bilId = (int)($carStmt ? $carStmt->fetchColumn() : 0);
    }

    if ($bilId <= 0) {
        echo json_encode(["status" => "error", "message" => "Ingen aktiv bil fundet i databasen."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datoRaw)) {
        $datoStart = $datoRaw . ' ' . date('H:i:s');
    } else {
        $ts = strtotime($datoRaw);
        $datoStart = $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
    }

    $datoKun = substr($datoStart, 0, 10);

    $datoSlut = null;
    if ($datoSlutRaw !== '') {
        $tsSlut = strtotime($datoSlutRaw);
        if ($tsSlut) {
            $datoSlut = date('Y-m-d H:i:s', $tsSlut);
        }
    }

    $lokNavn = null;
    if (in_array($lokValgtRaw, ['ude', 'out'], true)) {
        $lokType = 'Out';
    } else {
        $lokType = 'Home';
    }

    $insert = $pdo->prepare("
        INSERT INTO elbil_opladning (
            bruger_id, bil_id, dato, dato_start, dato_slut,
            kwh_ladet, km_stand, kilde, pris_betalt, valuta,
            lokation_navn, lokation_type
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $brugerId,
        $bilId,
        $datoKun,
        $datoStart,
        $datoSlut,
        $kwh,
        $kmStand,
        $kilde,
        $prisBetalt,
        $valuta,
        $lokNavn,
        $lokType
    ]);
    $newId = (int)$pdo->lastInsertId();

    echo json_encode([
        "status" => "success",
        "message" => "Opladning #$newId gemt i elbil_opladning.",
        "id" => $newId,
        "bruger_id" => $brugerId,
        "bil_id" => $bilId,
        "dato" => $datoKun,
        "dato_start" => $datoStart,
        "kwh_ladet" => $kwh,
        "km_stand" => $kmStand,
        "pris_betalt" => $prisBetalt,
        "kilde" => $kilde,
        "lokation_navn" => $lokNavn,
        "lokation_type" => $lokType
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "DB/PHP fejl: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>