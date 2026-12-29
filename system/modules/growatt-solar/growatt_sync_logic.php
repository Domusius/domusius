<?php
/**
 * growatt_sync_logic.php - Central motor (Opdateret)
 */

function sync_growatt_data($pdo, $userId, $forceDebug = false) {
    // 1. Hent indstillinger
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('growatt_debug_mode', 'google_sheet_url', 'installeret_dato')");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $debugMode = $forceDebug ?: ($settings['growatt_debug_mode'] === '1');
    $csvUrl = $settings['google_sheet_url'] ?? '';
    $limit = 30; 

    if (!$csvUrl) return "Ingen URL fundet.";

    // 2. Find seneste dato i DB
    $stmt = $pdo->prepare("SELECT MAX(dato) FROM produktion WHERE user_id = ?");
    $stmt->execute([$userId]);
    $lastDbDate = $stmt->fetchColumn() ?: ($settings['installeret_dato'] ?? '2023-07-01');

    $lastDateObj = new DateTime($lastDbDate);
    
    // Vi sætter 'today' og nulstiller tiden, så vi er sikre på at få hele 'i går' med.
    $today = new DateTime('today'); 

    // 3. Hent CSV
    $csvUrl = str_replace('/edit#gid=', '/export?format=csv&gid=', $csvUrl);
    $csvData = @file_get_contents($csvUrl);
    if ($csvData === false) return "Kunne ikke hente ark.";

    $rows = explode("\n", str_replace("\r", "", $csvData));
    $rows = array_reverse($rows); 

    if ($debugMode) {
        echo "<div style='background:#1a1a1a; color:#00ff00; padding:20px; font-family:monospace; border-left:5px solid #28a745; margin:10px;'>";
        echo "<h3>--- GROWATT SYNC LOG ---</h3>";
        echo "Tjekker data nyere end: " . $lastDateObj->format('d-m-Y') . "<br>";
    }

    $save = $pdo->prepare("
        INSERT INTO produktion (user_id, Year, Month, Day, dato, system_production, self_consumption, load_consumption, bat_charging, bat_discharging) 
        VALUES (:uid, :yr, :mo, :da, :dt, :prod, :self, :load, :bcha, :bdis)
        ON DUPLICATE KEY UPDATE 
            system_production = VALUES(system_production), 
            self_consumption = VALUES(self_consumption),
            load_consumption = VALUES(load_consumption),
            bat_charging = VALUES(bat_charging), 
            bat_discharging = VALUES(bat_discharging)
    ");

    $count = 0;
    foreach ($rows as $rowString) {
        if (empty(trim($rowString)) || $count >= $limit) continue;
        
        $col = str_getcsv($rowString, ",");
        $dateStr = trim($col[1] ?? '');
        $dateObj = date_create_from_format('d-m-Y', $dateStr);

        if ($dateObj) {
            // Nulstil tid for præcis sammenligning
            $dateObj->setTime(0,0,0);

            // STOP-LOGIK: Stop hvis vi rammer noget vi allerede har (og har indlæst mindst én ny)
            if ($dateObj <= $lastDateObj && $count > 0) break; 

            // HENT-LOGIK: Tag alt der er fra FØR i dag (dvs. til og med i går)
            if ($dateObj < $today) {
                $n = function($val) {
                    $val = str_replace(['%', ' ', 'kr', ','], ['', '', '', '.'], (string)$val);
                    return is_numeric($val) ? (float)$val : 0.00;
                };
                
// Spring rækken over, hvis der slet ingen produktion eller forbrug er (tomme dage)
if ($n($col[3]) == 0 && $n($col[14]) == 0) {
    continue; 
}

                $save->execute([
                    ':uid'  => $userId, 
                    ':yr'   => $dateObj->format('Y'), 
                    ':mo'   => $dateObj->format('n'), 
                    ':da'   => $dateObj->format('j'),
                    ':dt'   => $dateObj->format('Y-m-d'), 
                    ':prod' => $n($col[4]  ?? 0), // Kolonne E: System production
                    ':self' => $n($col[5]  ?? 0), // Kolonne F: Self-consumption
                    ':load' => $n($col[14] ?? 0), // Kolonne O: Load consumption
                    ':bcha' => (float)str_replace(',', '.', $col[7] ?? 0), // Kolonne H: Bat_Charge
                    ':bdis' => (float)str_replace(',', '.', $col[8] ?? 0)  // Kolonne I: Bat_Discharge
                ]);
                
                $count++;
                if ($debugMode) echo "Indlæser: " . $dateObj->format('d-m-Y') . " (Prod: " . $n($col[4]) . ")<br>";
            }
        }
    }

    if ($debugMode) {
        echo "<h4>Sync færdig. $count rækker behandlet.</h4></div>";
    }
    return $count;
}