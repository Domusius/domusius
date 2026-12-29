<?php
/**
 * system/modules/roi/widget.php
 * ROI Oversigt baseret på faktiske DB-værdier og vinter-regel
 */

// 1. Hent investering fra site_settings (hentet i dashboard.php)
$investering = isset($site_settings['roi_total_investment']) ? (float)$site_settings['roi_total_investment'] : 0;

// 2. Beregn Sol og Batteri data (produktion tabel)
// Vi bruger din vinter-regel: Nov (11) til April (4) tælles batteri-opladning som udgift
$queryProduktion = "
    SELECT 
        SUM(self_consumption) as total_selvforbrug,
        SUM(CASE WHEN MONTH(dato) IN (11, 12, 1, 2, 3, 4) THEN bat_charging ELSE 0 END) as vinter_batteri_import
    FROM produktion
";
$prodData = $pdo->query($queryProduktion)->fetch();

// 3. Hent indtægter fra salg (roi_export_payouts tabel)
$payoutQuery = $pdo->query("SELECT SUM(amount) as total_payout FROM roi_export_payouts");
$totalSalg = $payoutQuery->fetchColumn() ?: 0;

// 4. Hent Elbil data (opsparings-logik)
$elbilQuery = $pdo->query("
    SELECT SUM(kwh_ladet) as total_kwh, 
           (MAX(km_stand) - MIN(km_stand)) as total_km 
    FROM elbil_opladning
");
$elbilData = $elbilQuery->fetch();

// --- BEREGNING AF REELLE TAL ---
// Vi bruger et estimat for elpris og brændstof indtil vi udbygger time-priser
$gennemsnit_elpris = 2.25; 
$km_per_liter = 18;
$benzinpris = 14.50;

$benzin_sparet = ($elbilData['total_km'] / $km_per_liter) * $benzinpris;
$vinter_batteri_omkostning = $prodData['vinter_batteri_import'] * $gennemsnit_elpris;

// Samlet gevinst formel
$samlet_gevinst = ($prodData['total_selvforbrug'] * $gennemsnit_elpris) 
                  + $totalSalg 
                  + $benzin_sparet 
                  - $vinter_batteri_omkostning;

$procent = ($investering > 0) ? ($samlet_gevinst / $investering) * 100 : 0;
$mangler = $investering - $samlet_gevinst;
?>

<div style="text-align: center;">
    <div style="font-size: 2.2em; font-weight: 900; color: #16a34a; line-height: 1;">
        <?= number_format($samlet_gevinst, 0, ',', '.') ?> <span style="font-size: 0.4em; color: #64748b;">kr.</span>
    </div>
    <div style="font-size: 0.75em; color: #94a3b8; font-weight: 800; text-transform: uppercase; margin-top: 5px;">Total Besparelse</div>

    <div style="margin: 20px 0;">
        <div style="height: 10px; background: #f1f5f9; border-radius: 10px; overflow: hidden;">
            <div style="width: <?= min($procent, 100) ?>%; height: 100%; background: linear-gradient(90deg, #10b981, #34d399);"></div>
        </div>
        <div style="display: flex; justify-content: space-between; margin-top: 8px; font-size: 0.7em; font-weight: 700;">
            <span style="color: #64748b;"><?= number_format($procent, 1) ?>% AF <?= number_format($investering, 0, ',', '.') ?> KR.</span>
            <span style="color: #ef4444;">MANGLER: <?= number_format($mangler, 0, ',', '.') ?> KR.</span>
        </div>
    </div>
</div>