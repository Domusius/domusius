<?php
/**
 * system/modules/el-bil/admin/settings.php
 */
$current_user_id = $_SESSION['user_id'] ?? 1;

$status_msg = "";

// Her vil vi senere indsætte logikken til at gemme biler og importere brændstofpriser
if (isset($_POST['save_car'])) {
    // Logik til at gemme bil-indstillinger
    $status_msg = "<div style='padding:15px; background:#e8f5e9; color:#2e7d32; border-radius:8px; margin-bottom:20px;'>✅ Bil-indstillinger gemt!</div>";
}

// Hent eksisterende bil-data (Vi antager ID 1 for din primære bil lige nu)
$stmt = $pdo->query("SELECT * FROM elbiler WHERE id = 1");
$car = $stmt->fetch() ?: [
    'navn' => 'Min Elbil',
    'braendstof_type' => 'benzin',
    'gamle_bil_km_l' => '15.00',
    'start_dato' => date('Y-m-d')
];
?>

<div style="max-width: 1000px; font-family: sans-serif; margin: 20px auto;">
    <h2 style="color: #2c3e50;">🚗 Elbil & Transport Opsætning</h2>
    
    <?= $status_msg ?>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
        <div style="background: #f8fafc; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0;">
            <h4 style="margin-top:0;"><i class="fa fa-car"></i> Stamdata for køretøj</h4>
            <form method="post">
                <input type="hidden" name="save_car" value="1">
                
                <label style="display:block; font-size: 0.9em; margin-bottom:5px; font-weight:bold;">Navn på bil:</label>
                <input type="text" name="navn" value="<?= htmlspecialchars($car['navn']) ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:15px;">

                <label style="display:block; font-size: 0.9em; margin-bottom:5px; font-weight:bold;">Hvad kørte din gamle bil på?</label>
                <select name="braendstof_type" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:15px;">
                    <option value="benzin" <?= $car['braendstof_type'] == 'benzin' ? 'selected' : '' ?>>Benzin</option>
                    <option value="diesel" <?= $car['braendstof_type'] == 'diesel' ? 'selected' : '' ?>>Diesel</option>
                </select>

                <label style="display:block; font-size: 0.9em; margin-bottom:5px; font-weight:bold;">Gamle bil km/l:</label>
                <input type="number" step="0.01" name="gamle_bil_km_l" value="<?= $car['gamle_bil_km_l'] ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:15px;">

                <label style="display:block; font-size: 0.9em; margin-bottom:5px; font-weight:bold;">Dato for skifte (ROI start):</label>
                <input type="date" name="start_dato" value="<?= $car['start_dato'] ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:15px;">

                <button type="submit" style="background:#007bff; color:white; border:none; padding:12px; border-radius:6px; width:100%; cursor:pointer; font-weight:bold;">GEM BIL-DATA</button>
            </form>
        </div>

        <div style="background: #fff; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0;">
            <h4 style="margin-top:0;"><i class="fa fa-gas-pump"></i> Brændstofpriser (OK.dk)</h4>
            <div style="background: #eef2f7; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <small style="display:block; margin-bottom:10px;">For at få en præcis ROI skal vi bruge de historiske listepriser.</small>
                <a href="https://www.ok.dk/privat/produkter/ok-kort/prisudvikling" target="_blank" style="font-size: 13px; color: #007bff; text-decoration: none; font-weight: bold;">ߓ栓E HENT EXCEL FRA OK HER</a>
            </div>
            
            <form method="post" enctype="multipart/form-data">
                <label style="display:block; font-size: 0.85em; margin-bottom:5px; font-weight:bold;">Upload OK Excel/CSV:</label>
                <input type="file" name="ok_file" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:15px;">
                <button type="submit" name="import_prices" style="background:#6c757d; color:white; border:none; padding:12px; width:100%; border-radius:6px; cursor:pointer; font-weight:bold;">START IMPORT</button>
            </form>
        </div>
    </div>

    <div style="background: #fff; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0;">
        <h4 style="margin:0 0 20px 0;"><i class="fa fa-history"></i> Gemte priser i databasen</h4>
        <table style="width:100%; border-collapse:collapse; font-size: 0.9em;">
            <thead style="background:#f8fafc; text-align:left;">
                <tr>
                    <th style="padding:12px; border-bottom:2px solid #e2e8f0;">Dato</th>
                    <th style="padding:12px; border-bottom:2px solid #e2e8f0;">Benzin (Gns)</th>
                    <th style="padding:12px; border-bottom:2px solid #e2e8f0;">Diesel (Gns)</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $stmt = $pdo->query("SELECT * FROM fuel_rates_history ORDER BY start_dato DESC LIMIT 10");
                $rates = $stmt->fetchAll();
                if (count($rates) > 0):
                    foreach($rates as $rate): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding:10px;"><?= $rate['start_dato'] ?></td>
                        <td style="padding:10px;"><?= number_format($rate['benzin_pris'], 2, ',', '.') ?> kr.</td>
                        <td style="padding:10px;"><?= number_format($rate['diesel_pris'], 2, ',', '.') ?> kr.</td>
                    </tr>
                    <?php endforeach; 
                else: ?>
                    <tr><td colspan="3" style="padding:20px; text-align:center; color:gray;">Ingen priser fundet. Brug importen ovenfor.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>