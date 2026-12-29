<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

error_reporting(0);
ini_set('display_errors', 0);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode([
            "status" => "error",
            "message" => "Kun GET er tilladt."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_once '../../../../config/config.php';

    $moduleFolder = basename(dirname(__DIR__));
    $days = isset($_GET['days']) ? max(1, (int)$_GET['days']) : 7;
    $requestedBilId = isset($_GET['bil_id']) ? (int)$_GET['bil_id'] : 0;

    // Hent aktive biler og tæl dem
    $carsStmt = $pdo->query("
        SELECT id, navn, reg_nr
        FROM elbiler
        WHERE slut_dato IS NULL
          AND (status IS NULL OR status = '' OR status = 'aktiv')
        ORDER BY id ASC
    ");
    $activeCars = $carsStmt ? $carsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $activeCarsCount = count($activeCars);

    // Bestem standard bil_id til formularen
    $bilId = 0;
    if ($activeCarsCount === 1) {
        $bilId = (int)$activeCars[0]['id'];
    } elseif ($activeCarsCount > 1) {
        $bilId = (int)$activeCars[0]['id'];
        if ($requestedBilId > 0) {
            foreach ($activeCars as $car) {
                if ((int)$car['id'] === $requestedBilId) {
                    $bilId = $requestedBilId;
                    break;
                }
            }
        }
    }

    $statsSql = "
        SELECT
            COALESCE(SUM(kwh_ladet), 0) AS total_kwh,
            COALESCE(SUM(CASE WHEN kilde = 'sol' THEN kwh_ladet ELSE 0 END), 0) AS sol_kwh,
            COALESCE(SUM(CASE WHEN kilde <> 'sol' THEN kwh_ladet ELSE 0 END), 0) AS net_kwh,
            COALESCE(SUM(pris_betalt), 0) AS total_pris,
            COALESCE(MAX(km_stand), 0) AS max_km,
            COALESCE(MIN(NULLIF(km_stand, 0)), 0) AS min_km
        FROM elbil_opladning
        WHERE dato_start >= DATE_SUB(NOW(), INTERVAL :days DAY)
    ";
    $params = ['days' => $days];

    $stmtStats = $pdo->prepare($statsSql);
    $stmtStats->execute($params);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC) ?: [
        'total_kwh' => 0,
        'sol_kwh' => 0,
        'net_kwh' => 0,
        'total_pris' => 0,
        'max_km' => 0,
        'min_km' => 0,
    ];

    $totalKwh = (float)$stats['total_kwh'];
    $solKwh = (float)$stats['sol_kwh'];
    $netKwh = (float)$stats['net_kwh'];
    $totalPris = (float)$stats['total_pris'];
    $maxKm = (int)$stats['max_km'];
    $minKm = (int)$stats['min_km'];
    $diffKm = ($maxKm > 0 && $minKm > 0 && $maxKm >= $minKm) ? ($maxKm - $minKm) : 0;

    $rowsSql = "
        SELECT o.id, o.dato_start, o.kwh_ladet, o.pris_betalt, o.valuta, o.km_stand, o.kilde, o.lokation_navn, o.lokation_type, b.navn AS bil_navn
        FROM elbil_opladning o
        LEFT JOIN elbiler b ON b.id = o.bil_id
        ORDER BY o.id DESC
        LIMIT 25
    ";

    $stmtRows = $pdo->query($rowsSql);
    $dbRows = $stmtRows ? $stmtRows->fetchAll(PDO::FETCH_ASSOC) : [];

    $tableRows = [];
    foreach ($dbRows as $r) {
        $kmVal = (int)($r['km_stand'] ?? 0);
        $prisVal = (float)($r['pris_betalt'] ?? 0);
        $valuta = trim((string)($r['valuta'] ?? 'DKK'));
        $lokNavn = trim((string)($r['lokation_navn'] ?? ''));
        $lokType = trim((string)($r['lokation_type'] ?? ''));
        $lokTekst = $lokNavn !== '' ? ($lokType !== '' ? "$lokNavn ($lokType)" : $lokNavn) : ($lokType !== '' ? $lokType : '-');

        $tableRows[] = [
            (string)$r['dato_start'],
            (string)($r['bil_navn'] ?? '-'),
            number_format((float)$r['kwh_ladet'], 2, ',', '.') . ' kWh',
            number_format($prisVal, 2, ',', '.') . ' ' . $valuta,
            $kmVal > 0 ? number_format($kmVal, 0, ',', '.') . ' km' : '-',
            (string)($r['kilde'] ?? '-'),
            $lokTekst,
        ];
    }

    $hiddenFields = [];
    $formFields = [];

    if ($activeCarsCount > 1) {
        $carOptions = [];
        foreach ($activeCars as $car) {
            $cId = (string)$car['id'];
            $cNavn = trim((string)($car['navn'] ?? 'Bil ' . $cId));
            $cReg = trim((string)($car['reg_nr'] ?? ''));
            $label = $cReg !== '' ? "$cNavn ($cReg)" : $cNavn;
            $carOptions[] = [
                'value' => $cId,
                'label' => $label,
            ];
        }

        $formFields[] = [
            'slot' => 1,
            'name' => 'bil_id',
            'label' => 'Elbil',
            'input_type' => 'select',
            'default' => (string)$bilId,
            'options' => $carOptions,
            'enabled' => true,
        ];
    } elseif ($activeCarsCount === 1 && $bilId > 0) {
        $hiddenFields['bil_id'] = $bilId;
    }

    $formFields[] = [
        'slot' => 2,
        'name' => 'kwh_ladet',
        'label' => 'kWh ladet',
        'input_type' => 'number',
        'placeholder' => 'f.eks. 18,5',
        'enabled' => true,
    ];
    $formFields[] = [
        'slot' => 3,
        'name' => 'pris_betalt',
        'label' => 'Pris (DKK)',
        'input_type' => 'number',
        'placeholder' => 'f.eks. 42,50',
        'enabled' => true,
    ];
    $formFields[] = [
        'slot' => 4,
        'name' => 'dato_start',
        'label' => 'Dato',
        'input_type' => 'text',
        'default' => date('Y-m-d H:i'),
        'enabled' => true,
    ];
    $formFields[] = [
        'slot' => 5,
        'name' => 'kilde',
        'label' => 'Kilde',
        'input_type' => 'select',
        'default' => 'net',
        'options' => [
            ['value' => 'net', 'label' => 'Net'],
            ['value' => 'sol', 'label' => 'Sol'],
            ['value' => 'looad', 'label' => 'Looad'],
        ],
        'enabled' => true,
    ];
    $formFields[] = [
        'slot' => 6,
        'name' => 'lokation_type',
        'label' => 'Lokation',
        'input_type' => 'select',
        'default' => 'hjemme',
        'options' => [
            ['value' => 'hjemme', 'label' => 'Hjemme'],
            ['value' => 'ude', 'label' => 'Ude'],
        ],
        'enabled' => true,
    ];
    $formFields[] = [
        'slot' => 7,
        'name' => 'km_stand',
        'label' => 'Km-stand',
        'input_type' => 'number',
        'placeholder' => 'f.eks. 48250',
        'enabled' => true,
    ];

    $components = [
        [
            'type' => 'filter_buttons',
            'selected_days' => $days,
            'options' => [
                ['label' => '7 dage', 'value' => 7],
                ['label' => '14 dage', 'value' => 14],
                ['label' => '30 dage', 'value' => 30],
            ],
        ],
        [
            'type' => 'stats_cards',
            'cards' => [
                [
                    'title' => "LADET ($days DAGE)",
                    'value' => number_format($totalKwh, 2, ',', '.') . ' kWh',
                    'highlight' => true,
                ],
                [
                    'title' => "PRIS ($days DAGE)",
                    'value' => number_format($totalPris, 2, ',', '.') . ' DKK',
                    'highlight' => false,
                ],
                [
                    'title' => 'SOL / NET',
                    'value' => number_format($solKwh, 1, ',', '.') . ' / ' . number_format($netKwh, 1, ',', '.') . ' kWh',
                    'highlight' => false,
                ],
                [
                    'title' => "PERIODE-DELTA ($days DAGE)",
                    'value' => $diffKm > 0 ? number_format($diffKm, 0, ',', '.') . ' km' : '-',
                    'highlight' => false,
                ],
            ],
        ],
        [
            'type' => 'input_form',
            'title' => 'Registrer opladning',
            'submit_label' => 'Gem opladning',
            'endpoint' => "system/modules/$moduleFolder/api/save_charge.php",
            'hidden_fields' => $hiddenFields,
            'fields' => $formFields,
        ],
        [
            'type' => 'data_table',
            'title' => 'Seneste opladninger',
            'headers' => ['Dato start', 'Bil', 'kWh ladet', 'Pris', 'Km-stand', 'Kilde', 'Lokation'],
            'rows' => $tableRows,
        ],
    ];

    echo json_encode([
        'status' => 'success',
        'module_key' => $moduleFolder,
        'bil_id' => $bilId,
        'active_cars_count' => $activeCarsCount,
        'components' => $components,
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}