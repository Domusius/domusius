<?php
error_reporting(0);
ini_set('display_errors', 0);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once '../../../../config/config.php';

    $table = 'produktion';
    $dateCol = 'dato';
    $valCol = 'system_production';

    $days = isset($_GET['days']) ? intval($_GET['days']) : 7;
    if (!in_array($days, [1, 7, 14, 30], true)) {
        $days = 7;
    }

    $mode = (isset($_GET['mode']) && $_GET['mode'] === 'comparison') ? 'comparison' : 'days';

    // Tilgængelige år i tabellen
    $stmtYears = $pdo->query("SELECT DISTINCT YEAR({$dateCol}) AS yr FROM {$table} WHERE {$dateCol} IS NOT NULL ORDER BY yr DESC");
    $availableYears = [];
    if ($stmtYears) {
        foreach ($stmtYears->fetchAll(PDO::FETCH_COLUMN) as $yr) {
            $yInt = intval($yr);
            if ($yInt > 0) {
                $availableYears[] = $yInt;
            }
        }
    }
    if (empty($availableYears)) {
        $availableYears = [intval(date('Y'))];
    }

    $selectedYears = $availableYears;
    if (isset($_GET['years']) && trim((string)$_GET['years']) !== '') {
        $parsed = [];
        foreach (explode(',', (string)$_GET['years']) as $part) {
            $yInt = intval(trim($part));
            if (in_array($yInt, $availableYears, true) && !in_array($yInt, $parsed, true)) {
                $parsed[] = $yInt;
            }
        }
        if (!empty($parsed)) {
            $selectedYears = $parsed;
        }
    }

    $seneste = '-';
    $iAar = '-';
    $periodeGns = '-';
    $sidste30 = '-';

    $stmtLatest = $pdo->query("SELECT {$valCol} FROM {$table} ORDER BY {$dateCol} DESC LIMIT 1");
    $latestVal = $stmtLatest ? $stmtLatest->fetchColumn() : false;
    if ($latestVal !== false && $latestVal !== null) {
        $seneste = number_format((float)$latestVal, 2, ',', '.') . ' kWh';
    }

    $year = intval(date('Y'));
    $stmtYear = $pdo->prepare("SELECT SUM({$valCol}) FROM {$table} WHERE YEAR({$dateCol}) = ?");
    $stmtYear->execute([$year]);
    $yearSum = $stmtYear->fetchColumn();
    if ($yearSum !== false && $yearSum !== null) {
        $iAar = number_format((float)$yearSum, 1, ',', '.') . ' kWh';
    }

    $stmt30 = $pdo->query("SELECT AVG({$valCol}) FROM {$table} WHERE {$dateCol} > DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
    $avg30 = $stmt30 ? $stmt30->fetchColumn() : false;
    if ($avg30 !== false && $avg30 !== null) {
        $sidste30 = number_format((float)$avg30, 2, ',', '.') . ' kWh';
    }

    if ($days === 1) {
        $periodeGns = $seneste;
    } else {
        $stmtP = $pdo->prepare("SELECT AVG({$valCol}) FROM {$table} WHERE {$dateCol} > DATE_SUB(CURDATE(), INTERVAL ? DAY)");
        $stmtP->execute([$days]);
        $avgP = $stmtP->fetchColumn();
        if ($avgP !== false && $avgP !== null) {
            $periodeGns = number_format((float)$avgP, 2, ',', '.') . ' kWh';
        }
    }

    $components = [
        [
            "type" => "mode_switcher",
            "selected_mode" => $mode,
            "options" => [
                ["label" => "Dage", "value" => "days"],
                ["label" => "Sammenlign", "value" => "comparison"]
            ]
        ],
        [
            "type" => "stats_cards",
            "cards" => [
                ["title" => "SENESTE DØGN", "value" => $seneste, "highlight" => false],
                ["title" => "TOTAL I $year", "value" => $iAar, "highlight" => false],
                ["title" => "GNS. PERIODE", "value" => $periodeGns, "highlight" => true],
                ["title" => "GNS. 30 DAGE", "value" => $sidste30, "highlight" => false]
            ]
        ]
    ];

    if ($mode === 'comparison') {
        $placeholders = implode(',', array_fill(0, count($selectedYears), '?'));
        $stmtComp = $pdo->prepare("
            SELECT YEAR({$dateCol}) AS yr, MONTH({$dateCol}) AS mo, SUM({$valCol}) AS total_kwh
            FROM {$table}
            WHERE YEAR({$dateCol}) IN ({$placeholders})
            GROUP BY YEAR({$dateCol}), MONTH({$dateCol})
        ");
        $stmtComp->execute($selectedYears);
        $compRows = $stmtComp ? $stmtComp->fetchAll(PDO::FETCH_ASSOC) : [];

        $map = [];
        foreach ($compRows as $r) {
            $y = intval($r['yr']);
            $m = intval($r['mo']);
            $map[$y][$m] = round((float)$r['total_kwh'], 1);
        }

        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dec'];
        $series = [];
        foreach ($selectedYears as $y) {
            $vals = [];
            for ($m = 1; $m <= 12; $m++) {
                $vals[] = isset($map[$y][$m]) ? $map[$y][$m] : null;
            }
            $series[] = [
                "label" => "År $y",
                "values" => $vals
            ];
        }

        $components[] = [
            "type" => "comparison_filter",
            "available_years" => $availableYears,
            "selected_years" => $selectedYears
        ];
        $components[] = [
            "type" => "text_block",
            "text" => "Årssammenligning (kWh)",
            "is_title" => true
        ];
        $components[] = [
            "type" => "chart_comparison_bar",
            "title" => "Månedsproduktion pr. år (kWh)",
            "labels" => $months,
            "series" => $series
        ];
    } else {
        if ($days === 1) {
            $stmtPts = $pdo->query("SELECT {$dateCol} AS d, {$valCol} AS v FROM {$table} ORDER BY {$dateCol} DESC LIMIT 1");
            $rows = $stmtPts ? $stmtPts->fetchAll(PDO::FETCH_ASSOC) : [];
        } else {
            $stmtPts = $pdo->prepare("SELECT {$dateCol} AS d, SUM({$valCol}) AS v FROM {$table} WHERE {$dateCol} > DATE_SUB(CURDATE(), INTERVAL ? DAY) GROUP BY {$dateCol} ORDER BY {$dateCol} ASC LIMIT 50");
            $stmtPts->execute([$days]);
            $rows = $stmtPts ? $stmtPts->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        $chartPoints = [];
        foreach ($rows as $r) {
            $chartPoints[] = [
                "label" => isset($r['d']) ? date('d/m', strtotime((string)$r['d'])) : '-',
                "value" => isset($r['v']) ? round((float)$r['v'], 2) : 0.0
            ];
        }
        if (empty($chartPoints)) {
            $chartPoints[] = ["label" => "Ingen data", "value" => 0.0];
        }

        $periodeTekst = ($days === 1) ? "seneste dag" : "de seneste $days dage";

        $components[] = [
            "type" => "filter_buttons",
            "selected_days" => $days,
            "options" => [
                ["label" => "I dag", "value" => 1],
                ["label" => "7 dage", "value" => 7],
                ["label" => "14 dage", "value" => 14],
                ["label" => "30 dage", "value" => 30]
            ]
        ];
        $components[] = [
            "type" => "text_block",
            "text" => "Solproduktion for $periodeTekst",
            "is_title" => true
        ];
        $components[] = [
            "type" => "chart_bar",
            "title" => "Produktion (kWh)",
            "points" => $chartPoints
        ];
    }

    echo json_encode([
        "status" => "success",
        "components" => $components
    ], JSON_UNESCAPED_UNICODE);

} catch (\Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
?>