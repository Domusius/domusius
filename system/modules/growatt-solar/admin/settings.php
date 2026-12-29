<?php
/**
 * system/modules/growatt-solar/admin/settings.php
 */

$current_module_key = 'growatt-solar'; 
$current_user_id = $_SESSION['user_id'] ?? 1;

// Hent hooks og hjælpefunktioner
$hooksFile = __DIR__ . '/../growatt_hooks.php';
if (file_exists($hooksFile)) { require_once $hooksFile; }

// Hent tilgængelige widgets dynamisk
$widgets_folder = __DIR__ . '/../widgets/';
$available_widgets = [];
if (file_exists($widgets_folder . 'widgets.json')) {
    $json_content = file_get_contents($widgets_folder . 'widgets.json');
    $data = json_decode($json_content, true);
    $available_widgets = $data['widgets'] ?? [];
}

if (!function_exists('getGrowattSetting')) {
    function getGrowattSetting($pdo, $key) {
        $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        return $stmt->fetchColumn() ?: '';
    }
}

$status_msg = "";

// POST HANDLING
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_dashboard_toggle'])) {
        $newState  = isset($_POST['show_on_dashboard']) ? 1 : 0;
        $newWidget = $_POST['dashboard_widget_type'] ?? '';
        $newSize   = $_POST['dashboard_size'];
        $newOrder  = (int)$_POST['dashboard_order'];

        $stmt = $pdo->prepare("UPDATE modules SET show_on_dashboard = ?, dashboard_widget_type = ?, dashboard_size = ?, dashboard_order = ? WHERE module_key = ?");
        $stmt->execute([$newState, $newWidget, $newSize, $newOrder, $current_module_key]);
        $status_msg = "✅ Dashboard layout opdateret!";
    }

    if (isset($_POST['save_growatt_settings'])) { 
        $settingsToSave = [
            'growatt_method' => $_POST['growatt_method'],
            'google_sheet_url' => $_POST['google_sheet_url'],
            'solceller_install' => $_POST['solceller_install'],
            'growatt_auto_fetch' => isset($_POST['growatt_auto_fetch']) ? '1' : '0'
        ];
        foreach ($settingsToSave as $key => $value) {
            $stmt = $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }
        $status_msg = "✅ Growatt indstillinger gemt!";
    }

    if (isset($_POST['sync_production'])) {
        $url = getGrowattSetting($pdo, 'google_sheet_url');
        if (function_exists('syncGrowattData')) {
            $result = syncGrowattData($pdo, $url, $current_user_id); 
            $added = $result['added'] ?? 0;
            $status_msg = "ℹ️ Synkronisering færdig! Hentet $added nye rækker.";
        }
    }
}

// Hent aktuelle data fra DB
$modStmt = $pdo->prepare("SELECT show_on_dashboard, dashboard_widget_type, dashboard_size, dashboard_order FROM modules WHERE module_key = ?");
$modStmt->execute([$current_module_key]);
$module = $modStmt->fetch();

$showOnDash    = $module['show_on_dashboard'] ?? 0;
$currentWidget = $module['dashboard_widget_type'] ?? '';
$dashSize      = $module['dashboard_size'] ?? 'medium';
$dashOrder     = $module['dashboard_order'] ?? 0;

$gMethod = getGrowattSetting($pdo, 'growatt_method');
$gSheet  = getGrowattSetting($pdo, 'google_sheet_url');
$gAuto   = getGrowattSetting($pdo, 'growatt_auto_fetch');
$iDate   = getGrowattSetting($pdo, 'solceller_install');
?>

<div style="padding: 20px; font-family: 'Segoe UI', system-ui, sans-serif; color: #1e293b;">
    
    <?php if($status_msg): ?>
        <div style="background: #dcfce7; color: #166534; padding: 15px; border-radius: 10px; margin-bottom: 20px; border: 1px solid #bbf7d0; font-weight: 600;">
            <?= $status_msg ?>
        </div>
    <?php endif; ?>

    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px;">
        <i class="fas fa-sun" style="color: #f6ad55; font-size: 1.4em;"></i>
        <h3 style="margin:0; font-size: 1.25em; font-weight: 700; color: #1e293b;">Growatt Administration</h3>
    </div>

    <div style="background: white; padding: 15px 20px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 25px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <form method="post" style="display: flex; align-items: center; justify-content: space-between; gap: 15px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <input type="checkbox" name="show_on_dashboard" value="1" <?= $showOnDash ? 'checked' : '' ?> style="width: 18px; height: 18px; cursor: pointer;">
                <span style="font-weight: 700; color: #334155;">Vis på dashboard</span>
                <span style="background: <?= $showOnDash ? '#dcfce7' : '#fee2e2' ?>; color: <?= $showOnDash ? '#166534' : '#991b1b' ?>; padding: 2px 8px; border-radius: 4px; font-size: 10px; font-weight: 800;">
                    <?= $showOnDash ? 'SYNLIG' : 'SKJULT' ?>
                </span>
            </div>

            <div style="display: flex; align-items: center; gap: 15px;">
                <select name="dashboard_widget_type" style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 13px;">
                    <option value="">-- Vælg Widget --</option>
                    <?php foreach ($available_widgets as $widget): ?>
                        <option value="<?= $widget['file'] ?>" <?= ($currentWidget == $widget['file']) ? 'selected' : '' ?>>
                            <?= $widget['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div style="font-size: 11px; font-weight: 700; color: #64748b;">STØRRELSE:
                    <select name="dashboard_size" style="padding: 6px; border-radius: 6px; border: 1px solid #cbd5e1; margin-left: 5px;">
                        <option value="small" <?= $dashSize == 'small' ? 'selected' : '' ?>>Lille (1/4)</option>
                        <option value="medium" <?= $dashSize == 'medium' ? 'selected' : '' ?>>Mellem (1/2)</option>
                        <option value="large" <?= $dashSize == 'large' ? 'selected' : '' ?>>Stor (3/4)</option>
                        <option value="full" <?= $dashSize == 'full' ? 'selected' : '' ?>>Fuld bredde</option>
                    </select>
                </div>

                <div style="font-size: 11px; font-weight: 700; color: #64748b;">NR:
                    <input type="number" name="dashboard_order" value="<?= $dashOrder ?>" style="width: 45px; padding: 5px; border: 1px solid #cbd5e1; border-radius: 6px; margin-left: 5px;">
                </div>

                <button type="submit" name="save_dashboard_toggle" style="background: #1e293b; color: white; border: none; padding: 8px 15px; border-radius: 6px; font-weight: 700; cursor: pointer; font-size: 12px;">Gem Layout</button>
            </div>
        </form>
    </div>

    <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <div style="padding: 15px 20px; border-bottom: 1px solid #f1f5f9; background: #fafafa;">
             <h3 style="margin:0; font-size: 14px; color: #475569; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-link" style="color: #94a3b8;"></i> Forbindelse & Opsætning
             </h3>
        </div>
        
        <form method="post" style="padding: 25px;">
            <div style="display: flex; gap: 20px; margin-bottom: 25px;">
                
                <div style="flex: 1;">
                    <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Metode:</label>
                    <select name="growatt_method" style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; font-weight: 600; color: #1e293b;">
                        <option value="manual" <?= $gMethod == 'manual' ? 'selected' : '' ?>>Google Sheets</option>
                        <option value="api" <?= $gMethod == 'api' ? 'selected' : '' ?>>Growatt API</option>
                    </select>
                </div>

                <div style="flex: 2;">
                    <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Google Sheets CSV Link:</label>
                    <input type="text" name="google_sheet_url" value="<?= htmlspecialchars($gSheet) ?>" placeholder="Indsæt link her..." style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 13px;">
                </div>

                <div style="flex: 1;">
                    <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Installationsdato:</label>
                    <input type="date" name="solceller_install" value="<?= htmlspecialchars($iDate) ?>" style="width: 100%; padding: 9px; border-radius: 8px; border: 1px solid #e2e8f0; color: #1e293b; font-weight: 600;">
                </div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 20px; border-top: 1px dashed #e2e8f0;">
                <div style="display: flex; align-items: center; gap: 20px;">
                    <a href="system/modules/growatt-solar/admin/guide.php" target="_blank" style="font-size: 12px; color: #3b82f6; text-decoration: none; font-weight: 700; text-transform: uppercase;">
                        <i class="fas fa-file-csv" style="margin-right: 5px;"></i> Se guide til ark
                    </a>
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #475569; cursor: pointer;">
                        <input type="checkbox" name="growatt_auto_fetch" value="1" <?= $gAuto == '1' ? 'checked' : '' ?> style="width: 16px; height: 16px;">
                        Auto-opdater ved login
                    </label>
                </div>

                <div style="display: flex; gap: 12px;">
                    <button type="submit" name="sync_production" style="background: #64748b; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 12px;">KØR MANUEL SYNK</button>
                    <button type="submit" name="save_growatt_settings" style="background: #3b82f6; color: white; border: none; padding: 10px 25px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 12px; box-shadow: 0 2px 4px rgba(59, 130, 246, 0.3);">GEM INDSTILLINGER</button>
                </div>
            </div>
        </form>
    </div>

    <div style="margin-top: 25px; background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
        <div style="padding: 15px 20px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-database" style="color: #94a3b8;"></i>
            <span style="font-weight: 700; color: #475569; font-size: 14px;">Seneste 10 dage i databasen</span>
        </div>
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr style="text-align: left; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                    <th style="padding: 12px 20px; font-size: 12px; color: #64748b;">Dato</th>
                    <th style="padding: 12px 20px; font-size: 12px; color: #64748b;">Produktion</th>
                    <th style="padding: 12px 20px; font-size: 12px; color: #64748b;">Egetforbrug</th>
                    <th style="padding: 12px 20px; font-size: 12px; color: #64748b; text-align: right;">Bruger ID</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $stmt = $pdo->query("SELECT * FROM produktion ORDER BY dato DESC LIMIT 10");
                $rows = $stmt->fetchAll();
                if ($rows):
                    foreach($rows as $row): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 12px 20px; font-size: 13px; font-weight: 500;"><?= date('d. M Y', strtotime($row['dato'])) ?></td>
                        <td style="padding: 12px 20px; font-size: 13px; font-weight: 700; color: #1e293b;"><?= number_format($row['system_production'], 2, ',', '.') ?> kWh</td>
                        <td style="padding: 12px 20px; font-size: 13px; color: #10b981; font-weight: 600;"><?= number_format($row['self_consumption'], 2, ',', '.') ?> kWh</td>
                        <td style="padding: 12px 20px; font-size: 11px; text-align: right; color: #94a3b8; font-weight: 800;"><?= $row['user_id'] ?: '1' ?></td>
                    </tr>
                <?php endforeach; 
                else: ?>
                    <tr><td colspan="4" style="padding:30px; text-align:center; color:#94a3b8; font-style: italic;">Ingen data fundet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>