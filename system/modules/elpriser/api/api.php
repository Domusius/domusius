<?php
error_reporting(0);
ini_set('display_errors', 0);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

try {
    require_once '../../../../config/config.php'; 

    $days = isset($_GET['days']) ? intval($_GET['days']) : 1;
    if ($days <= 0) $days = 1;

    // 1. Hent rigtige statistikker fra databasen
    $senestePris = '-';
    $gnsAar = '-';
    $gnsPeriode = '-';
    $sidste30Dage = '-';

    try {
        // Seneste pris
        $stmtStat = $pdo->query("SELECT * FROM electricity_prices ORDER BY dato DESC LIMIT 1");
        if ($statRow = $stmtStat->fetch(PDO::FETCH_ASSOC)) {
            $val = $statRow['price_gns'] ?? $statRow['spot_price_raw'] ?? null;
            if ($val !== null) {
                $senestePris = number_format($val, 2, ',', '.') . ' kr.';
            }
        }

        // Gennemsnit for hele 2026 (eller det aktuelle år)
        $stmtAar = $pdo->query("SELECT AVG(price_gns) as gns FROM electricity_prices WHERE YEAR(dato) = 2026");
        if ($rowAar = $stmtAar->fetch(PDO::FETCH_ASSOC)) {
            if ($rowAar['gns'] !== null) {
                $gnsAar = number_format($rowAar['gns'], 2, ',', '.') . ' kr.';
            }
        }

        // Gennemsnit for den VALGTE periode (f.eks. 1, 7, 14 eller 30 dage ud fra knapperne)
        $stmtPeriode = $pdo->prepare("SELECT AVG(price_gns) as gns FROM electricity_prices WHERE dato >= DATE_SUB(CURDATE(), INTERVAL :days DAY)");
        $stmtPeriode->bindValue(':days', $days, PDO::PARAM_INT);
        $stmtPeriode->execute();
        if ($rowPeriode = $stmtPeriode->fetch(PDO::FETCH_ASSOC)) {
            if ($rowPeriode['gns'] !== null) {
                $gnsPeriode = number_format($rowPeriode['gns'], 2, ',', '.') . ' kr.';
            }
        }

        // Gennemsnit for de sidste 30 dage fast
        $stmt30 = $pdo->query("SELECT AVG(price_gns) as gns FROM electricity_prices WHERE dato >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
        if ($row30 = $stmt30->fetch(PDO::FETCH_ASSOC)) {
            if ($row30['gns'] !== null) {
                $sidste30Dage = number_format($row30['gns'], 2, ',', '.') . ' kr.';
            }
        }
    } catch (\Exception $ex) {}

    // 2. Hent priser til grafen baseret på valgte dage
    $chartPoints = [];
    try {
        $stmtTimer = $pdo->prepare("SELECT dato, price_gns FROM electricity_prices WHERE dato >= DATE_SUB(CURDATE(), INTERVAL :days DAY) ORDER BY dato ASC LIMIT 50");
        $stmtTimer->bindValue(':days', $days, PDO::PARAM_INT);
        $stmtTimer->execute();
        $rows = $stmtTimer->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $dato = isset($row['dato']) ? date('d/m', strtotime($row['dato'])) : '-';
            $pris = isset($row['price_gns']) ? floatval($row['price_gns']) : 0.0;
            
            $chartPoints[] = [
                "label" => $dato,
                "value" => $pris
            ];
        }
    } catch (\Exception $ex) {}

    if (empty($chartPoints)) {
        $chartPoints[] = ["label" => "I dag", "value" => 0.0];
    }

    echo json_encode([
        "status" => "success",
        "components" => [
            [
                "type" => "stats_cards",
                "cards" => [
                    ["title" => "SENESTE PRIS", "value" => $senestePris, "highlight" => false],
                    ["title" => "GNS. FOR 2026", "value" => $gnsAar, "highlight" => false],
                    ["title" => "GNS. PERIODE", "value" => $gnsPeriode, "highlight" => true],
                    ["title" => "SIDSTE 30 DAGE", "value" => $sidste30Dage, "highlight" => false]
                ]
            ],
            [
                "type" => "filter_buttons",
                "selected_days" => $days,
                "options" => [
                    ["label" => "I dag", "value" => 1],
                    ["label" => "7 dage", "value" => 7],
                    ["label" => "14 dage", "value" => 14],
                    ["label" => "30 dage", "value" => 30]
                ]
            ],
            [
                "type" => "text_block",
                "text" => "Prisudvikling for de valgte dage ($days dage)",
                "is_title" => true
            ],
            [
                "type" => "chart_bar",
                "title" => "Prisgraf (kr./kWh)",
                "points" => $chartPoints
            ]
        ]
    ]);

} catch (\Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>