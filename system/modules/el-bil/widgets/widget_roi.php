<?php
/**
 * system/modules/el-bil/widgets/widget_roi.php
 */

// Hent data for den aktive bil og benzinpriser
$car_stmt = $pdo->query("SELECT * FROM elbiler WHERE slut_dato IS NULL LIMIT 1");
$car = $car_stmt->fetch();

$fuel_stmt = $pdo->query("SELECT benzin_pris FROM fuel_rates_history ORDER BY start_dato DESC LIMIT 1");
$fuel = $fuel_stmt->fetch();

if (!$car) {
    echo "<div style='padding:20px; color:#64748b;'>Ingen bil-data fundet.</div>";
    return;
}

$benzin_pris = $fuel['benzin_pris'] ?? 0;
?>

<div style="padding: 15px;">
    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 15px;">
        <i class="fas fa-chart-line" style="color: #16a34a;"></i>
        <h4 style="margin:0; font-size: 14px; color: #1e293b;">Elbil Økonomi (ROI)</h4>
    </div>

    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; padding: 12px; border-radius: 10px; margin-bottom: 10px;">
        <div style="font-size: 10px; color: #166534; font-weight: 700; text-transform: uppercase;">Aktuel Benzinpris</div>
        <div style="font-size: 18px; font-weight: 800; color: #166534;"><?= number_format($benzin_pris, 2, ',', '.') ?> <span style="font-size: 12px;">kr/l</span></div>
    </div>

    <div style="font-size: 11px; color: #64748b;">
        Baseret på <strong><?= $car['gamle_bil_km_l'] ?> km/l</strong> i din tidligere bil.
    </div>
</div>