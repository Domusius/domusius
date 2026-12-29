<?php
/**
 * system/modules/el-bil/widgets/dashboard_view.php
 * Denne fil kører indeni dashboard.php's loop
 */

// Hent hurtige stats til widgetten
$q = $pdo->query("SELECT SUM(kwh_ladet) as total_kwh FROM elbil_opladning");
$res = $q->fetch();
$total_kwh = number_format($res['total_kwh'] ?? 0, 1, ',', '.');

$f = $pdo->query("SELECT benzin_pris FROM fuel_rates_history ORDER BY start_dato DESC LIMIT 1");
$fuel = $f->fetch();
$benzin = number_format($fuel['benzin_pris'] ?? 0, 2, ',', '.');
?>

<div style="display: flex; flex-direction: column; gap: 15px;">
    <div style="display: flex; justify-content: space-between; align-items: center; background: #f8fafc; padding: 15px; border-radius: 12px;">
        <div>
            <div style="font-size: 0.75em; color: #64748b; font-weight: 700; text-transform: uppercase;">Total Energi</div>
            <div style="font-size: 1.4em; font-weight: 900; color: #1e293b;"><?= $total_kwh ?> <span style="font-size: 0.6em; color: #94a3b8;">kWh</span></div>
        </div>
        <i class="fas fa-bolt" style="font-size: 1.8em; color: #eab308; opacity: 0.3;"></i>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; background: #f0fdf4; padding: 15px; border-radius: 12px; border: 1px solid #dcfce7;">
        <div>
            <div style="font-size: 0.75em; color: #166534; font-weight: 700; text-transform: uppercase;">Benzinpris (OK)</div>
            <div style="font-size: 1.4em; font-weight: 900; color: #166534;"><?= $benzin ?> <span style="font-size: 0.6em; opacity: 0.7;">kr.</span></div>
        </div>
        <i class="fas fa-gas-pump" style="font-size: 1.8em; color: #16a34a; opacity: 0.3;"></i>
    </div>
</div>