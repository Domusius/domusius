<?php
/**
 * system/modules/el-bil/index.php
 * Rettet til at bruge de nye kolonnenavne i databasen
 */

// --- 1. HENT ALLE BILER ---
$stmtCars = $pdo->query("SELECT id, navn, gamle_bil_km_l, braendstof_type, start_dato FROM elbiler WHERE slut_dato IS NULL ORDER BY id ASC");
$allCars = $stmtCars->fetchAll();
$carCount = count($allCars);

if ($carCount === 0) {
    echo "<div style='padding:20px; background:#fff3e0; color:#e65100; border-radius:12px; margin:20px;'>⚠️ Konfigurer venligst din bil under indstillinger.</div>";
    return;
}

// Bestem hvilken bil vi kigger på. 
$currentCarId = isset($_GET['bil_id']) ? (int)$_GET['bil_id'] : $allCars[0]['id'];
$car = null;

foreach($allCars as $c) {
    if($c['id'] == $currentCarId) { 
        $car = $c; 
        break; 
    }
}

if(!$car) $car = $allCars[0];

// Fane i logs-panelet: 'opladninger' (standard) eller 'brandstof'
$fane = (($_GET['fane'] ?? '') === 'brandstof') ? 'brandstof' : 'opladninger';

// --- 2. GEM DATA ---
if (isset($_POST['log_data'])) {
    $dato    = $_POST['dato'];
    $kwh     = (float)str_replace(',', '.', $_POST['kwh']);
    $km      = (int)$_POST['km_stand'];
    $kilde   = $_POST['kilde']; 
    $bil_id  = $_POST['bil_id'];

    if ($kwh > 0) {
        // RETTET: Bruger nu 'dato_start' i stedet for 'dato'
        $insert = $pdo->prepare("INSERT INTO elbil_opladning (bil_id, dato_start, kwh_ladet, km_stand, kilde) VALUES (?, ?, ?, ?, ?)");
        $insert->execute([$bil_id, $dato, $kwh, $km, $kilde]);
        
        echo "<script>window.location.href='?side=el-bil&bil_id=".$bil_id."';</script>"; 
        exit;
    }
}

// --- 3. HENT STATISTIK ---
$totalStats = $pdo->prepare("SELECT SUM(kwh_ladet) as total_kwh, MAX(km_stand) as max_km, MIN(km_stand) as min_km FROM elbil_opladning WHERE bil_id = ?");
$totalStats->execute([$car['id']]);
$stats = $totalStats->fetch();

$totalKwh = (float)($stats['total_kwh'] ?? 0);
$totalKm  = ($stats['max_km'] > 0 && $stats['min_km'] > 0) ? ($stats['max_km'] - $stats['min_km']) : 0;

// Besparelse beregnes som i ROI-modulet: hvad samme strøm ville have kostet i brændstof
// (kWh x km pr. kWh / gammel bils km pr. liter x brændstofprisen på ladedagen), minus hvad strømmen kostede.
$evEffSetting = (float)$pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'roi_ev_km_per_kwh'")->fetchColumn();
$evEff    = $evEffSetting > 0 ? $evEffSetting : 6.7;
$fuelCol  = (($car['braendstof_type'] ?? '') === 'diesel') ? 'diesel_pris' : 'benzin_pris';

$fuelCostSaved = 0.0;   // hvad brændstoffet ville have kostet
$elCostPaid    = 0.0;   // hvad strømmen kostede
$kwhCounted    = 0.0;

if ($car['gamle_bil_km_l'] > 0) {
    $params = [$car['id']];
    $sinceSql = '';
    if (!empty($car['start_dato']) && $car['start_dato'] !== '0000-00-00') {
        $sinceSql = ' AND l.dato_start >= ?';
        $params[] = $car['start_dato'];
    }
    $savStmt = $pdo->prepare("
        SELECT l.kwh_ladet, l.pris_betalt,
        (SELECT f.$fuelCol FROM fuel_rates_history f WHERE f.start_dato <= DATE(l.dato_start) ORDER BY f.start_dato DESC LIMIT 1) AS fuel_rate
        FROM elbil_opladning l
        WHERE l.bil_id = ?$sinceSql");
    $savStmt->execute($params);
    foreach ($savStmt->fetchAll() as $l) {
        $kwhCounted    += (float)$l['kwh_ladet'];
        $fuelCostSaved += ((float)$l['kwh_ladet'] * $evEff / $car['gamle_bil_km_l']) * (float)($l['fuel_rate'] ?? 14.00);
        $elCostPaid    += (float)$l['pris_betalt'];
    }
}
$estSpar = $fuelCostSaved - $elCostPaid;
$estKm   = $kwhCounted * $evEff;
?>

<div class="elbil-container" style="padding: 20px; font-family: 'Segoe UI', sans-serif;">
    
    <?php if ($carCount > 1): ?>
    <div style="margin-bottom: 20px;">
        <form method="get" id="carSelectorForm">
            <input type="hidden" name="side" value="el-bil">
            <input type="hidden" name="fane" value="<?= htmlspecialchars($fane) ?>">
            <label style="font-size: 0.85em; color: #64748b; font-weight: 800;">SKIFT BIL:</label>
            <select name="bil_id" onchange="document.getElementById('carSelectorForm').submit();" style="padding: 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-weight: 600;">
                <?php foreach($allCars as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= ($c['id'] == $car['id'] ? 'selected' : '') ?>>
                        <?= htmlspecialchars($c['navn']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php endif; ?>

    <div style="background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); margin-bottom: 30px; border: 1px solid #f0f0f0;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <h2 style="margin:0; font-weight: 700; color: #1e293b;">
                <i class="fas fa-charging-station" style="color: #007bff; margin-right: 10px;"></i> 
                <?= htmlspecialchars($car['navn']) ?> Dashboard
            </h2>
            <span style="background: #f1f5f9; padding: 6px 18px; border-radius: 25px; font-size: 0.85em; font-weight: 700; color: #64748b;">
                ROI START: <?= ($car['start_dato'] && $car['start_dato'] !== '0000-00-00') ? date('d. M Y', strtotime($car['start_dato'])) : '-' ?>
            </span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
            <div style="text-align: center; padding: 20px; border-radius: 12px; background: #f8fafc; border: 1px solid #e2e8f0;">
                <div style="color: #64748b; font-size: 0.75em; text-transform: uppercase; font-weight: 800; margin-bottom: 5px;">Sparet i brændstof</div>
                <div style="font-size: 1.8em; font-weight: 800; color: #16a34a;"><?= number_format($estSpar, 2, ',', '.') ?> kr.</div>
                <div style="font-size: 0.7em; color: #94a3b8; margin-top: 6px;">
                    Brændstof <?= number_format($fuelCostSaved, 0, ',', '.') ?> kr. &minus; strøm <?= number_format($elCostPaid, 0, ',', '.') ?> kr.
                </div>
            </div>
            <div style="text-align: center; padding: 20px; border-radius: 12px; background: #f8fafc; border: 1px solid #e2e8f0;">
                <div style="color: #64748b; font-size: 0.75em; text-transform: uppercase; font-weight: 800; margin-bottom: 5px;">Logget forbrug</div>
                <div style="font-size: 1.8em; font-weight: 800; color: #2563eb;"><?= number_format($totalKwh, 1, ',', '.') ?> kWh</div>
            </div>
            <div style="text-align: center; padding: 20px; border-radius: 12px; background: #f8fafc; border: 1px solid #e2e8f0;">
                <div style="color: #64748b; font-size: 0.75em; text-transform: uppercase; font-weight: 800; margin-bottom: 5px;">Km kørt (logget)</div>
                <div style="font-size: 1.8em; font-weight: 800; color: #ca8a04;"><?= number_format($totalKm, 0, ',', '.') ?> km</div>
                <div style="font-size: 0.7em; color: #94a3b8; margin-top: 6px;">
                    Beregnet ud fra kWh: &asymp; <?= number_format($estKm, 0, ',', '.') ?> km
                </div>
            </div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 25px;">
        <div style="background: white; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #f0f0f0;">
            <div style="padding: 18px 25px; border-bottom: 1px solid #f0f0f0; font-weight: 800; color: #1e293b;">
                <i class="fas fa-plus-circle" style="margin-right: 10px; color: #16a34a;"></i>REGISTRER OPLADNING
            </div>
            <div style="padding: 25px;">
                <form method="post">
                    <input type="hidden" name="bil_id" value="<?= $car['id'] ?>">
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-size: 0.75em; color: #64748b; font-weight: 800; margin-bottom: 5px;">DATO</label>
                        <input type="date" name="dato" value="<?= date('Y-m-d') ?>" style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px;">
                    </div>
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-size: 0.75em; color: #64748b; font-weight: 800; margin-bottom: 5px;">kWh LADET</label>
                        <input type="number" step="0.01" name="kwh" required style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px;">
                    </div>
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-size: 0.75em; color: #64748b; font-weight: 800; margin-bottom: 5px;">KM-STAND</label>
                        <input type="number" name="km_stand" style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px;">
                    </div>
                    <div style="margin-bottom: 20px;">
                        <label style="display:block; font-size: 0.75em; color: #64748b; font-weight: 800; margin-bottom: 5px;">KILDE</label>
                        <select name="kilde" style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; background: white;">
                            <option value="net">El-nettet</option>
                            <option value="sol">Egen Sol</option>
                        </select>
                    </div>
                    <button type="submit" name="log_data" style="width:100%; background: #1e293b; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 800; cursor: pointer;">GEM DATA</button>
                </form>
            </div>
        </div>

        <div style="background: white; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #f0f0f0; overflow: hidden;">
            <div style="padding: 18px 25px; border-bottom: 1px solid #f0f0f0; font-weight: 800; color: #1e293b;">
                <?php if ($fane === 'brandstof'): ?>
                    <i class="fas fa-gas-pump" style="margin-right: 12px; color: #64748b;"></i>BRÆNDSTOFPRISER
                <?php else: ?>
                    <i class="fas fa-list" style="margin-right: 12px; color: #64748b;"></i>LOGS FOR <?= strtoupper(htmlspecialchars($car['navn'])) ?>
                <?php endif; ?>
            </div>

            <?php
            $tabBase  = '?side=el-bil&bil_id=' . (int)$car['id'];
            $tabStyle = function (bool $aktiv): string {
                return 'display:inline-block; padding: 8px 16px; border-radius: 8px; font-size: 0.8em; font-weight: 800; text-decoration: none; '
                     . ($aktiv ? 'background: #1e293b; color: #fff;' : 'background: #f1f5f9; color: #64748b;');
            };
            ?>
            <div style="padding: 12px 25px; border-bottom: 1px solid #f0f0f0; display: flex; gap: 8px;">
                <a href="<?= $tabBase ?>&fane=opladninger" style="<?= $tabStyle($fane === 'opladninger') ?>">Opladninger</a>
                <a href="<?= $tabBase ?>&fane=brandstof" style="<?= $tabStyle($fane === 'brandstof') ?>">Brændstofpriser</a>
            </div>

            <?php if ($fane === 'opladninger'): ?>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f8fafc; color: #64748b; font-size: 0.75em; text-transform: uppercase; font-weight: 800;">
                        <th style="padding: 15px 25px; text-align: left;">Dato</th>
                        <th style="padding: 15px 25px; text-align: left;">kWh</th>
                        <th style="padding: 15px 25px; text-align: left;">Km-stand</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // RETTET: Sorterer og henter på 'dato_start' i stedet for det gamle 'dato'-felt
                    $logs = $pdo->prepare("SELECT * FROM elbil_opladning WHERE bil_id = ? ORDER BY dato_start DESC LIMIT 10");
                    $logs->execute([$car['id']]);
                    foreach ($logs->fetchAll() as $log): 
                        $km_val = ($log['km_stand'] !== null) ? (float)$log['km_stand'] : 0.0;
                        $dato_val = !empty($log['dato_start']) ? date('d.m.y', strtotime($log['dato_start'])) : '-';
                    ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 15px 25px; font-weight: 700;"><?= $dato_val ?></td>
                        <td style="padding: 15px 25px; font-weight: 600;"><?= number_format((float)$log['kwh_ladet'], 1, ',', '.') ?></td>
                        <td style="padding: 15px 25px; color: #64748b;"><?= $km_val > 0 ? number_format($km_val, 0, ',', '.') : '-' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php else: ?>
            <?php
            // --- Brændstofpriser (fyldes af Node-RED-flowet i fuel_rates_history) ---
            $perSide = 30;
            $sideNr  = max(1, (int)($_GET['p'] ?? 1));
            $fuelTotal = (int)$pdo->query("SELECT COUNT(*) FROM fuel_rates_history")->fetchColumn();
            $sideAntal = max(1, (int)ceil($fuelTotal / $perSide));
            $sideNr    = min($sideNr, $sideAntal);
            $offset    = ($sideNr - 1) * $perSide;

            // Henter én række mere, så den sidste række også kan sammenlignes med den foregående pris
            $fuelStmt = $pdo->prepare("SELECT start_dato, benzin_pris, diesel_pris FROM fuel_rates_history ORDER BY start_dato DESC LIMIT ? OFFSET ?");
            $fuelStmt->bindValue(1, $perSide + 1, PDO::PARAM_INT);
            $fuelStmt->bindValue(2, $offset, PDO::PARAM_INT);
            $fuelStmt->execute();
            $fuelRows = $fuelStmt->fetchAll();

            // Lille hjælper: viser ændringen i forhold til forrige pris
            $delta = function ($nu, $foer) {
                if ($foer === null || $nu === null) return '';
                $d = round((float)$nu - (float)$foer, 2);
                if ($d == 0) return '<span style="color:#94a3b8; font-size:0.8em; margin-left:6px;">–</span>';
                $farve = $d > 0 ? '#dc2626' : '#16a34a';
                $pil   = $d > 0 ? '▲' : '▼';
                return '<span style="color:' . $farve . '; font-size:0.8em; margin-left:6px;">' . $pil . ' ' . number_format(abs($d), 2, ',', '.') . '</span>';
            };
            $pageBase = $tabBase . '&fane=brandstof';
            ?>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f8fafc; color: #64748b; font-size: 0.75em; text-transform: uppercase; font-weight: 800;">
                        <th style="padding: 15px 25px; text-align: left;">Dato</th>
                        <th style="padding: 15px 25px; text-align: left;">Benzin (kr./l)</th>
                        <th style="padding: 15px 25px; text-align: left;">Diesel (kr./l)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$fuelRows): ?>
                    <tr><td colspan="3" style="padding: 25px; color: #64748b;">Ingen brændstofpriser er gemt endnu.</td></tr>
                    <?php endif; ?>
                    <?php foreach (array_slice($fuelRows, 0, $perSide) as $i => $row):
                        $forrige = $fuelRows[$i + 1] ?? null;
                        $datoTxt = !empty($row['start_dato']) ? date('d.m.y', strtotime($row['start_dato'])) : '-';
                    ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 15px 25px; font-weight: 700;"><?= $datoTxt ?></td>
                        <td style="padding: 15px 25px; font-weight: 600;">
                            <?= $row['benzin_pris'] !== null ? number_format((float)$row['benzin_pris'], 2, ',', '.') : '-' ?>
                            <?= $delta($row['benzin_pris'], $forrige['benzin_pris'] ?? null) ?>
                        </td>
                        <td style="padding: 15px 25px; font-weight: 600;">
                            <?= $row['diesel_pris'] !== null ? number_format((float)$row['diesel_pris'], 2, ',', '.') : '-' ?>
                            <?= $delta($row['diesel_pris'], $forrige['diesel_pris'] ?? null) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($sideAntal > 1): ?>
            <div style="padding: 15px 25px; display: flex; justify-content: space-between; align-items: center; font-size: 0.85em; color: #64748b;">
                <span>
                    <?php if ($sideNr > 1): ?>
                        <a href="<?= $pageBase ?>&p=<?= $sideNr - 1 ?>" style="color:#2563eb; font-weight:700; text-decoration:none;">← Nyere</a>
                    <?php endif; ?>
                </span>
                <span>Side <?= $sideNr ?> af <?= $sideAntal ?></span>
                <span>
                    <?php if ($sideNr < $sideAntal): ?>
                        <a href="<?= $pageBase ?>&p=<?= $sideNr + 1 ?>" style="color:#2563eb; font-weight:700; text-decoration:none;">Ældre →</a>
                    <?php endif; ?>
                </span>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>