<?php
/**
 * system/modules/el-bil/admin/settings.php
 */

include_once 'import_config.php'; 

$current_module_key = 'el-bil'; // Matcher module_key i DB
$status_msg = "";
$active_tab = $_GET['tab'] ?? 'biler';

// --- NYT: Indlæs widgets fra JSON (Ligesom de andre moduler) ---
$widgets_json_path = __DIR__ . '/../widgets/widgets.json';
$available_widgets = [];
if (file_exists($widgets_json_path)) {
    $json_content = file_get_contents($widgets_json_path);
    $widgets_data = json_decode($json_content, true);
    $available_widgets = $widgets_data['widgets'] ?? [];
}

// 1. Hent El-region (DK1/DK2) fra generelle indstillinger
$setting_query = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'el_region' LIMIT 1");
$setting_query->execute();
$res = $setting_query->fetch();
$db_region = ($res && !empty($res['setting_value'])) ? strtoupper($res['setting_value']) : 'DK1';

// --- 2. HANDLINGER (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Dashboard layout & status
    if (isset($_POST['save_dashboard_settings'])) {
        $newState   = isset($_POST['show_on_dashboard']) ? 1 : 0;
        $newSize    = $_POST['dashboard_size'];
        $newOrder   = (int)$_POST['dashboard_order'];
        $newWidget  = $_POST['dashboard_widget_type']; // Gemmer filnavnet fra JSON

        $stmt = $pdo->prepare("UPDATE modules SET show_on_dashboard = ?, dashboard_size = ?, dashboard_order = ?, dashboard_widget_type = ? WHERE module_key = ?");
        $stmt->execute([$newState, $newSize, $newOrder, $newWidget, $current_module_key]);
        $status_msg = "<div style='padding:15px; background:#dcfce7; color:#166534; border-radius:10px; margin-bottom:20px; border:1px solid #bbf7d0; font-weight: 600;'>✅ Dashboard layout og status er opdateret!</div>";
    }

    // Gem eller opdater bil
    if (isset($_POST['save_car'])) {
        $navn = $_POST['navn']; 
        $reg = $_POST['reg_nr']; 
        $bat = (float)str_replace(',', '.', $_POST['batteri_størrelse']);
        $km_l = (float)str_replace(',', '.', $_POST['gamle_bil_km_l']); 
        $b_type = $_POST['braendstof_type']; 
        $s_dato = $_POST['start_dato'];
        $e_dato = !empty($_POST['slut_dato']) ? $_POST['slut_dato'] : null;
        $car_id = $_POST['car_id'] ?? 0;

        if ($car_id > 0) {
            $stmt = $pdo->prepare("UPDATE elbiler SET navn=?, reg_nr=?, batteri_størrelse=?, braendstof_type=?, gamle_bil_km_l=?, start_dato=?, slut_dato=? WHERE id=?");
            $stmt->execute([$navn, $reg, $bat, $b_type, $km_l, $s_dato, $e_dato, $car_id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO elbiler (navn, reg_nr, batteri_størrelse, braendstof_type, gamle_bil_km_l, start_dato, slut_dato) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$navn, $reg, $bat, $b_type, $km_l, $s_dato, $e_dato]);
        }
        $status_msg = "<div style='padding:15px; background:#dcfce7; color:#166534; border-radius:10px; margin-bottom:20px; border:1px solid #bbf7d0; font-weight: 600;'>✅ Bil-konfiguration opdateret.</div>";
    }

    // Markér som solgt
    if (isset($_POST['mark_as_sold'])) {
        $stmt = $pdo->prepare("UPDATE elbiler SET slut_dato = ? WHERE id = ?");
        $stmt->execute([date('Y-m-d'), $_POST['car_id']]);
        $status_msg = "<div style='padding:15px; background:#fee2e2; color:#991b1b; border-radius:10px; margin-bottom:20px; border:1px solid #fecaca; font-weight: 600;'>🔒 Bil markeret som solgt og låst.</div>";
    }

    // Lås op
    if (isset($_POST['unlock_car'])) {
        $stmt = $pdo->prepare("UPDATE elbiler SET slut_dato = NULL WHERE id = ?");
        $stmt->execute([$_POST['car_id']]);
        $status_msg = "<div style='padding:15px; background:#eff6ff; color:#1e40af; border-radius:10px; margin-bottom:20px; border:1px solid #bfdbfe; font-weight: 600;'>🔓 Bil er nu låst op for redigering.</div>";
    }
}

// --- 3. DATA TIL VISNING ---
$modStmt = $pdo->prepare("SELECT show_on_dashboard, dashboard_size, dashboard_order, dashboard_widget_type FROM modules WHERE module_key = ?");
$modStmt->execute([$current_module_key]);
$module = $modStmt->fetch();

$showOnDash  = $module['show_on_dashboard'] ?? 0;
$dashSize    = $module['dashboard_size'] ?? 'small';
$dashOrder   = $module['dashboard_order'] ?? 0;
$dashWidget  = $module['dashboard_widget_type'] ?? '';

// Brændstofpriser
$fuel_query = $pdo->query("SELECT start_dato, benzin_pris FROM fuel_rates_history ORDER BY start_dato DESC LIMIT 1");
$fuel_stats = $fuel_query->fetch();
$sidste_pris_dato = $fuel_stats['start_dato'] ? date('d.m.y', strtotime($fuel_stats['start_dato'])) : '--';
$seneste_benzin = number_format($fuel_stats['benzin_pris'] ?? 0, 2, ',', '.');

$active_cars = $pdo->query("SELECT * FROM elbiler WHERE slut_dato IS NULL OR slut_dato > CURDATE() ORDER BY navn ASC")->fetchAll();

$edit_car = null;
$is_locked = false;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM elbiler WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_car = $stmt->fetch();
    if ($edit_car && !empty($edit_car['slut_dato']) && $edit_car['slut_dato'] <= date('Y-m-d')) {
        $is_locked = true;
    }
}

$base_url = "index.php?side=" . ($_GET['side'] ?? 'admin') . "&page=" . ($_GET['page'] ?? 'el-bil');
?>

<div style="padding: 20px; font-family: 'Segoe UI', system-ui, sans-serif; color: #1e293b;">
    
    <?= $status_msg ?>

    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fas fa-car" style="color: #475569; font-size: 1.4em;"></i>
            <h3 style="margin:0; font-size: 1.25em; font-weight: 700; color: #1e293b;">Elbil Administration</h3>
        </div>
        <div style="font-size: 10px; font-weight: 800; background: #f1f5f9; color: #64748b; padding: 4px 12px; border-radius: 6px; border: 1px solid #e2e8f0; text-transform: uppercase; letter-spacing: 0.5px;">
            Region: <?= $db_region ?>
        </div>
    </div>

    <div style="background: white; padding: 15px 20px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 25px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <form method="post" style="display: flex; align-items: center; justify-content: space-between; gap: 15px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <input type="checkbox" name="show_on_dashboard" value="1" <?= $showOnDash ? 'checked' : '' ?> style="width: 18px; height: 18px; cursor: pointer;">
                <span style="font-weight: 700; color: #334155;">Vis på dashboard</span>
            </div>

            <div style="display: flex; align-items: center; gap: 15px;">
                <div style="font-size: 11px; font-weight: 700; color: #64748b;">WIDGET:
                    <select name="dashboard_widget_type" style="padding: 6px; border-radius: 6px; border: 1px solid #cbd5e1; margin-left: 5px; font-weight: 600; color: #1e293b;">
                        <option value="">-- Vælg Widget --</option>
                        <?php foreach ($available_widgets as $w): ?>
                            <option value="<?= htmlspecialchars($w['file']) ?>" <?= $dashWidget == $w['file'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($w['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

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

                <button type="submit" name="save_dashboard_settings" style="background: #1e293b; color: white; border: none; padding: 8px 15px; border-radius: 6px; font-weight: 700; cursor: pointer; font-size: 12px;">Gem Layout</button>
            </div>
        </form>
    </div>

    <div style="display: flex; gap: 5px; margin-bottom: 25px; border-bottom: 2px solid #f1f5f9;">
        <a href="<?= $base_url ?>&tab=biler" style="padding: 12px 25px; text-decoration: none; color: <?= $active_tab == 'biler' ? '#3b82f6' : '#64748b' ?>; font-weight: 700; border-bottom: 3px solid <?= $active_tab == 'biler' ? '#3b82f6' : 'transparent' ?>; transition: 0.2s; font-size: 13px;">KØRETØJER</a>
        <a href="<?= $base_url ?>&tab=import" style="padding: 12px 25px; text-decoration: none; color: <?= $active_tab == 'import' ? '#3b82f6' : '#64748b' ?>; font-weight: 700; border-bottom: 3px solid <?= $active_tab == 'import' ? '#3b82f6' : 'transparent' ?>; transition: 0.2s; font-size: 13px;">IMPORT & DATA</a>
    </div>

    <?php if ($active_tab == 'biler'): ?>
        <div style="display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 24px;">
            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="padding: 15px 20px; background: #fafafa; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center;">
                    <h3 style="margin:0; font-size: 14px; color: #475569; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-edit" style="color: #94a3b8;"></i>
                        <?= $edit_car ? 'Redigér: ' . htmlspecialchars($edit_car['navn']) : 'Tilføj nyt køretøj' ?>
                    </h3>
                </div>
                <div style="padding: 25px;">
                    <form method="post">
                        <?php if($edit_car): ?><input type="hidden" name="car_id" value="<?= $edit_car['id'] ?>"><?php endif; ?>
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Bilens Navn</label>
                                <input type="text" name="navn" value="<?= htmlspecialchars($edit_car['navn'] ?? '') ?>" <?= $is_locked ? 'disabled' : '' ?> required style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Reg nr.</label>
                                <input type="text" name="reg_nr" value="<?= htmlspecialchars($edit_car['reg_nr'] ?? '') ?>" <?= $is_locked ? 'disabled' : '' ?> style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Batteri (kWh)</label>
                                <input type="text" name="batteri_størrelse" value="<?= $edit_car['batteri_størrelse'] ?? '' ?>" <?= $is_locked ? 'disabled' : '' ?> style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Km/l (Gammel bil)</label>
                                <input type="text" name="gamle_bil_km_l" value="<?= $edit_car['gamle_bil_km_l'] ?? '' ?>" <?= $is_locked ? 'disabled' : '' ?> style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Brændstoftype</label>
                                <select name="braendstof_type" <?= $is_locked ? 'disabled' : '' ?> style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; background: white; font-size: 13px;">
                                    <option value="benzin" <?= ($edit_car['braendstof_type'] ?? '') == 'benzin' ? 'selected' : '' ?>>Benzin</option>
                                    <option value="diesel" <?= ($edit_car['braendstof_type'] ?? '') == 'diesel' ? 'selected' : '' ?>>Diesel</option>
                                </select>
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 8px;">Startdato (ROI)</label>
                                <input type="date" name="start_dato" value="<?= $edit_car['start_dato'] ?? date('Y-m-d') ?>" <?= $is_locked ? 'disabled' : '' ?> style="width:100%; padding:10px; border:1px solid #e2e8f0; border-radius:8px; font-size: 13px;">
                            </div>
                        </div>

                        <div style="display: flex; justify-content: flex-end;">
                            <button type="submit" name="save_car" style="background:#3b82f6; color:white; border:none; padding: 10px 25px; border-radius: 8px; font-weight: 700; cursor: pointer;"><?= $edit_car ? 'OPDATER' : 'TILFØJ' ?></button>
                        </div>
                    </form>
                </div>
            </div>

            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="padding: 15px 20px; background: #fafafa; border-bottom: 1px solid #f1f5f9;">
                    <h3 style="margin:0; font-size: 14px; color: #475569;">Dine Biler</h3>
                </div>
                <table style="width:100%; border-collapse: collapse;">
                    <?php foreach($active_cars as $c): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 15px 20px;">
                            <div style="font-weight: 700; color: #1e293b; font-size: 13px;"><?= htmlspecialchars($c['navn']) ?></div>
                        </td>
                        <td style="padding: 15px 20px; text-align: right;">
                            <a href="<?= $base_url ?>&tab=biler&edit=<?= $c['id'] ?>" style="color: #3b82f6; text-decoration: none;"><i class="fas fa-edit"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>