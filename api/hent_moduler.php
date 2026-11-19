<?php
error_reporting(0);
ini_set('display_errors', 0);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

try {
    require_once '../config/config.php';
    
    // 1. Hent sidetitel dynamisk fra site_settings
    $siteName = 'Solarius';
    $stmtSite = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'site_name' LIMIT 1");
    $stmtSite->execute();
    $siteRow = $stmtSite->fetch(PDO::FETCH_ASSOC);
    if ($siteRow && !empty($siteRow['setting_value'])) {
        $siteName = $siteRow['setting_value'];
    }

    // 2. Hent moduler direkte fra din module_settings tabel (sorteret efter display_order)
    $stmtMods = $pdo->query("SELECT * FROM module_settings ORDER BY display_order ASC, id ASC");
    $moduler = $stmtMods->fetchAll(PDO::FETCH_ASSOC);

    // 3. Returner det samlede JSON-svar til appen og websitet
    echo json_encode([
        "site_title" => $siteName,
        "moduler" => $moduler
    ]);

} catch (\Exception $e) {
    echo json_encode(["error" => $e->getMessage()]);
}
?>