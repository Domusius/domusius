<?php
/**
 * system/modules/growatt-solar/growatt_hooks.php
 */

require_once __DIR__ . '/growatt_api.php';

function syncGrowattData($pdo, $url = null, $user_id = 0) {
    // 1. Hent indstillinger
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $method  = $settings['growatt_method'] ?? 'manual';
    $yesterday = date('Y-m-d', strtotime("-1 day")); 
    $added   = 0;

    // 2. Find seneste dato i hele databasen (uanset bruger)
    $lastDateStmt = $pdo->query("SELECT MAX(dato) FROM produktion");
    $lastStoredDate = $lastDateStmt->fetchColumn() ?: '1970-01-01';

    if ($method === 'manual') {
        $csvUrl = $url ?: ($settings['google_sheet_url'] ?? '');
        if (!$csvUrl) return ['added' => 0];

        $csvData = @file_get_contents($csvUrl);
        if ($csvData === false) return ['added' => 0];

        $rows = explode("\n", str_replace("\r", "", $csvData));
        
        foreach ($rows as $index => $row) {
            if ($index < 4) continue; 
            
            $col = str_getcsv($row, ",");
            $rawDate = isset($col[1]) ? trim($col[1]) : '';
            $dateObj = date_create_from_format('d-m-Y', $rawDate);
            if (!$dateObj) continue;
            
            $dato = date_format($dateObj, 'Y-m-d');

            // --- FILTRERING PÅ DATO ---
            if ($dato > $yesterday) continue;
            if ($dato <= $lastStoredDate) continue; 

            $clean = function($val) {
                $val = str_replace('.', '', $val);
                $val = str_replace(',', '.', $val);
                return (float)$val;
            };

            // Hent produktionen først for at tjekke værdien
            $production = $clean($col[4] ?? 0);

            // --- FILTRERING PÅ VÆRDI ---
            // Hvis produktionen er 0 eller mindre, spring rækken over
            if ($production <= 0) {
                continue;
            }

            $dataArray = [
                'system_production' => $production,
                'self_consumption'  => $clean($col[5] ?? 0),
                'load_consumption'  => $clean($col[14] ?? 0),
                'user_id'           => $user_id
            ];

            $stmtSave = $pdo->prepare("INSERT INTO produktion 
                (user_id, Year, Month, Day, dato, system_production, self_consumption, load_consumption) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                system_production = VALUES(system_production), 
                self_consumption = VALUES(self_consumption),
                load_consumption = VALUES(load_consumption),
                user_id = VALUES(user_id)");
            
            $stmtSave->execute([
                $user_id, date('Y', strtotime($dato)), date('m', strtotime($dato)), date('d', strtotime($dato)),
                $dato, $dataArray['system_production'], $dataArray['self_consumption'], $dataArray['load_consumption']
            ]);
            $added++;
        }
    } 
    return ['added' => $added];
}