<?php
/**
 * system/modules/growatt-solar/widgets/dashboard_view.php
 * Forbedret dashboard-visning med energiflow og dato
 */

// 1. Hent den seneste logning fra databasen
$data = $pdo->query("SELECT * FROM produktion ORDER BY dato DESC LIMIT 1")->fetch();

if (!$data) {
    echo "<p style='padding:10px; font-size:12px; color:#64748b;'>Ingen data fundet...</p>";
    return;
}

// 2. Klargør værdier
$dato_formateret = date('d. M Y', strtotime($data['dato']));
$prod = (float)($data['system_production'] ?? 0);
$self = (float)($data['self_consumption'] ?? 0);
$load = (float)($data['load_consumption'] ?? 0);

// Beregn eksport og import
$export = max(0, $prod - $self);
$import = max(0, $load - $self);

// Beregn procenter til barerne (sikrer vi ikke dividerer med 0)
$self_pct = ($prod > 0) ? ($self / $prod) * 100 : 0;
$export_pct = ($prod > 0) ? ($export / $prod) * 100 : 0;

$solar_of_load_pct = ($load > 0) ? (min($self, $load) / $load) * 100 : 0;
$import_pct = ($load > 0) ? ($import / $load) * 100 : 0;
?>

<div style="font-family: 'Segoe UI', system-ui, sans-serif;">
    <div style="text-align: right; margin-bottom: 12px;">
        <span style="font-size: 10px; color: #94a3b8; font-weight: 700; background: #f8fafc; padding: 3px 8px; border-radius: 10px; border: 1px solid #f1f5f9;">
            DATA FRA: <?= $dato_formateret ?>
        </span>
    </div>

    <div style="display: flex; flex-direction: column; gap: 18px;">
        
        <div>
            <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 6px;">
                <span style="font-size: 12px; font-weight: 700; color: #475569;">Produktion</span>
                <span style="font-size: 14px; font-weight: 800; color: #1e293b;"><?= number_format($prod, 1, ',', '.') ?> <small>kWh</small></span>
            </div>
            
            <div style="height: 14px; background: #f1f5f9; border-radius: 7px; overflow: hidden; display: flex; box-shadow: inset 0 1px 2px rgba(0,0,0,0.05);">
                <div style="width: <?= $self_pct ?>%; background: #06b6d4; height: 100%; transition: width 0.5s;" title="Egetforbrug"></div>
                <div style="width: <?= $export_pct ?>%; background: #22c55e; height: 100%; transition: width 0.5s;" title="Eksport"></div>
            </div>

            <div style="display: flex; justify-content: space-between; margin-top: 5px; font-size: 10px; font-weight: 600;">
                <span style="color: #0891b2;"><i class="fas fa-house-user"></i> Eget: <?= number_format($self, 1, ',', '.') ?></span>
                <span style="color: #16a34a;"><i class="fas fa-paper-plane"></i> Eksport: <?= number_format($export, 1, ',', '.') ?></span>
            </div>
        </div>

        <div>
            <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 6px;">
                <span style="font-size: 12px; font-weight: 700; color: #475569;">Forbrug</span>
                <span style="font-size: 14px; font-weight: 800; color: #1e293b;"><?= number_format($load, 1, ',', '.') ?> <small>kWh</small></span>
            </div>
            
            <div style="height: 14px; background: #f1f5f9; border-radius: 7px; overflow: hidden; display: flex; box-shadow: inset 0 1px 2px rgba(0,0,0,0.05);">
                <div style="width: <?= $solar_of_load_pct ?>%; background: #06b6d4; height: 100%; transition: width 0.5s;" title="Fra Sol"></div>
                <div style="width: <?= $import_pct ?>%; background: #eab308; height: 100%; transition: width 0.5s;" title="Fra Net"></div>
            </div>

            <div style="display: flex; justify-content: space-between; margin-top: 5px; font-size: 10px; font-weight: 600;">
                <span style="color: #0891b2;"><i class="fas fa-bolt"></i> Sol: <?= number_format($self, 1, ',', '.') ?></span>
                <span style="color: #ca8a04;"><i class="fas fa-plug"></i> Net: <?= number_format($import, 1, ',', '.') ?></span>
            </div>
        </div>

    </div>
</div>