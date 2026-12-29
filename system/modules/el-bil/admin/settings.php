<?php
/**
 * system/modules/el-bil/admin/settings.php
 */

$current_module_key = 'el-bil';
$status_msg = "";
$active_tab = $_GET['tab'] ?? 'biler';
if (!in_array($active_tab, ['biler', 'import', 'braendstof'], true)) {
    $active_tab = 'biler';
}

// Hent Widgets dynamisk
$widgets_json_path = __DIR__ . '/../widgets/widgets.json';
$available_widgets = [];
if (file_exists($widgets_json_path)) {
    $json_data = json_decode(file_get_contents($widgets_json_path), true);
    $available_widgets = $json_data['widgets'] ?? [];
}

// Hent El-region (DK1/DK2) uden at kræve andre moduler
$db_region = 'DK1';
try {
    $setting_query = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'el_region' LIMIT 1");
    $setting_query->execute();
    $res = $setting_query->fetch();
    if ($res && !empty($res['setting_value'])) {
        $db_region = strtoupper((string)$res['setting_value']);
    }
} catch (Throwable $e) {
    $db_region = 'DK1';
}

// Hjælpefunktion til at hente modul-indstilling fra site_settings
$get_setting = function (string $key, string $default = '') use ($pdo): string {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && isset($row['setting_value'])) {
            return (string)$row['setting_value'];
        }
    } catch (Throwable $e) {
        // Ignorer fejl hvis tabel/nøgle ikke findes
    }
    return $default;
};

// Hjælpefunktion til at gemme modul-indstilling i site_settings
$save_setting = function (string $key, string $value) use ($pdo): void {
    $stmt = $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $stmt->execute([$key, $value]);
};

// Hjælpefunktion til at indsætte en normaliseret opladning med dublet-tjek
$insert_charge = function (array $row, string $fallback_source) use ($pdo): bool {
    $tx_id      = trim((string)($row['transaction_id'] ?? ''));
    $dato_start = $row['dato_start'] ?? null;
    $dato_slut  = $row['dato_slut'] ?? null;
    $kwh_ladet  = (float)($row['kwh_ladet'] ?? 0);

    if (empty($dato_start) || $kwh_ladet <= 0) {
        return false;
    }

    // Dublet-tjek: på transaction_id (hvis angivet) eller på dato_start + kwh_ladet
    if ($tx_id !== '') {
        $chk = $pdo->prepare("SELECT id FROM elbil_opladning WHERE transaction_id = ? LIMIT 1");
        $chk->execute([$tx_id]);
        if ($chk->fetchColumn()) {
            return false;
        }
    } else {
        $chk = $pdo->prepare("SELECT id FROM elbil_opladning WHERE dato_start = ? AND ABS(kwh_ladet - ?) < 0.001 LIMIT 1");
        $chk->execute([$dato_start, $kwh_ladet]);
        if ($chk->fetchColumn()) {
            return false;
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO elbil_opladning
            (bruger_id, bil_id, transaction_id, dato_start, dato_slut, kwh_ladet, kilde, pris_betalt, valuta, lokation_navn, lokation_type)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    return $stmt->execute([
        (int)($row['bruger_id'] ?? 1),
        (int)($row['bil_id'] ?? 1),
        $tx_id !== '' ? $tx_id : null,
        $dato_start,
        $dato_slut,
        $kwh_ladet,
        $row['kilde'] ?? $fallback_source,
        (float)($row['pris_betalt'] ?? 0),
        $row['valuta'] ?? 'DKK',
        $row['lokation_navn'] ?? null,
        $row['lokation_type'] ?? null,
    ]);
};

// --- HANDLINGER (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Dashboard Layout
    if (isset($_POST['save_dashboard_toggle'])) {
        $newState = isset($_POST['show_on_dashboard']) ? 1 : 0;
        $newWidget = $_POST['dashboard_widget_type'] ?? '';
        $newSize = $_POST['dashboard_size'] ?? 'medium';
        $newOrder = (int)($_POST['dashboard_order'] ?? 0);

        $stmt = $pdo->prepare("UPDATE modules SET show_on_dashboard = ?, dashboard_widget_type = ?, dashboard_size = ?, dashboard_order = ? WHERE module_key = ?");
        $stmt->execute([$newState, $newWidget, $newSize, $newOrder, $current_module_key]);
        $status_msg = "<div style='padding:15px; background:#d4edda; color:#155724; border-radius:8px; margin-bottom:20px; border:1px solid #c3e6cb;'>✅ Dashboard layout gemt!</div>";
    }

    // 2. Gem/Opdater bil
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
        $status_msg = "<div style='padding:15px; background:#d4edda; color:#155724; border-radius:8px; margin-bottom:20px; border:1px solid #c3e6cb;'>✅ Bil opdateret.</div>";
        $active_tab = 'biler';
    }

    // 3. CSV IMPORT LOGIK VIA MOTORER (Venstre side under IMPORT & DATA)
    if (isset($_POST['import_loooad'])) {
        $active_tab = 'import';
        $provider = $_POST['charging_provider'] ?? 'looad_csv';
        $engine_file = __DIR__ . "/engines/{$provider}.php";
        if (!file_exists($engine_file) && $provider === 'looad_csv' && file_exists(__DIR__ . "/engines/looad.php")) {
            $engine_file = __DIR__ . "/engines/looad.php";
        }

        if (file_exists($engine_file)) {
            require_once $engine_file;
            $engine_function = function_exists("engine_" . $provider) ? "engine_" . $provider : "engine_looad";

            if (function_exists($engine_function)) {
                if (isset($_FILES['loooad_file']) && $_FILES['loooad_file']['error'] === 0) {
                    $file = fopen($_FILES['loooad_file']['tmp_name'], 'r');
                    fgetcsv($file, 1000, ";"); // Skip header
                    $count = 0;

                    while (($data = fgetcsv($file, 1000, ";")) !== FALSE) {
                        $row = $engine_function($data, $pdo);
                        if ($row && $insert_charge($row, $provider)) {
                            $count++;
                        }
                    }
                    fclose($file);
                    $status_msg = "<div style='padding:15px; background:#d4edda; color:#155724; border-radius:8px; margin-bottom:20px;'>✅ CSV-import færdig: $count nye linjer indlæst via $provider.</div>";
                }
            } else {
                $status_msg = "<div style='padding:15px; background:#f8d7da; color:#721c24; border-radius:8px; margin-bottom:20px;'>❌ Fejl: Motor-funktion findes ikke.</div>";
            }
        } else {
            $status_msg = "<div style='padding:15px; background:#f8d7da; color:#721c24; border-radius:8px; margin-bottom:20px;'>❌ Fejl: Motor-fil for $provider blev ikke fundet.</div>";
        }
    }

    // 3b. GEM API-INDSTILLINGER & HENT VIA API (Højre side under IMPORT & DATA)
    if (isset($_POST['save_api_settings']) || isset($_POST['fetch_api_charges'])) {
        $active_tab = 'import';
        $api_company = trim((string)($_POST['api_company'] ?? 'looad_api'));
        $api_url     = trim((string)($_POST['api_url'] ?? ''));
        $api_token   = trim((string)($_POST['api_token'] ?? ''));

        $save_setting('elbil_api_company', $api_company);
        $save_setting('elbil_api_url', $api_url);
        $save_setting('elbil_api_token', $api_token);

        if (isset($_POST['save_api_settings']) && !isset($_POST['fetch_api_charges'])) {
            $status_msg = "<div style='padding:15px; background:#d4edda; color:#155724; border-radius:8px; margin-bottom:20px;'>✅ API-indstillinger gemt for " . htmlspecialchars($api_company) . ".</div>";
        }

        if (isset($_POST['fetch_api_charges'])) {
            $engine_file = __DIR__ . "/engines/{$api_company}.php";
            if (!file_exists($engine_file)) {
                $status_msg = "<div style='padding:15px; background:#f8d7da; color:#721c24; border-radius:8px; margin-bottom:20px;'>❌ Fejl: API-motorfilen <code>engines/{$api_company}.php</code> blev ikke fundet.</div>";
            } else {
                require_once $engine_file;
                if (!function_exists('fetch_looad_api_charges') || !function_exists('engine_looad_api')) {
                    $status_msg = "<div style='padding:15px; background:#f8d7da; color:#721c24; border-radius:8px; margin-bottom:20px;'>❌ Fejl: API-funktioner mangler i <code>engines/{$api_company}.php</code>.</div>";
                } else {
                    $api_res = fetch_looad_api_charges($api_url, $api_token);
                    if (!$api_res['ok']) {
                        $status_msg = "<div style='padding:15px; background:#f8d7da; color:#721c24; border-radius:8px; margin-bottom:20px;'>❌ API-fejl: " . htmlspecialchars((string)$api_res['error']) . "</div>";
                    } else {
                        $imported = 0;
                        foreach ($api_res['items'] as $session) {
                            if (is_array($session)) {
                                $row = engine_looad_api($session, $pdo);
                                if ($row && $insert_charge($row, $api_company)) {
                                    $imported++;
                                }
                            }
                        }
                        $status_msg = "<div style='padding:15px; background:#d4edda; color:#155724; border-radius:8px; margin-bottom:20px;'>✅ API-hentning fuldført: $imported nye opladninger gemt.</div>";
                    }
                }
            }
        }
    }

    // 4. BRÆNDSTOFPRISER (Under BRÆNDSTOF-fanen)
    if (isset($_POST['update_fuel'])) {
        $active_tab = 'braendstof';
        if (isset($_FILES['fuel_file']) && $_FILES['fuel_file']['error'] === 0) {
            $file = fopen($_FILES['fuel_file']['tmp_name'], 'r');
            fgetcsv($file, 1000, ";"); // Skip header
            $count = 0;
            while (($data = fgetcsv($file, 1000, ";")) !== FALSE) {
                $f_dato = date('Y-m-d', strtotime($data[0]));
                $benzin = (float)str_replace(',', '.', $data[1]);
                $diesel = (float)str_replace(',', '.', $data[2]);

                $stmt = $pdo->prepare("INSERT INTO fuel_rates_history (start_dato, benzin_pris, diesel_pris) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE benzin_pris = VALUES(benzin_pris), diesel_pris = VALUES(diesel_pris)");
                if ($stmt->execute([$f_dato, $benzin, $diesel])) $count++;
            }
            fclose($file);
            $status_msg = "<div style='padding:15px; background:#d4edda; color:#155724; border-radius:8px; margin-bottom:20px;'>✅ $count priser opdateret fra OK.dk.</div>";
        }
    }

    // Bil-status handlinger
    if (isset($_POST['mark_as_sold'])) {
        $stmt = $pdo->prepare("UPDATE elbiler SET slut_dato = ? WHERE id = ?");
        $stmt->execute([date('Y-m-d'), $_POST['car_id']]);
    }
    if (isset($_POST['make_active'])) {
        $stmt = $pdo->prepare("UPDATE elbiler SET slut_dato = NULL WHERE id = ?");
        $stmt->execute([$_POST['car_id']]);
    }
}

// Hent gemte API-indstillinger
$saved_api_company = $get_setting('elbil_api_company', 'looad_api');
$saved_api_url     = $get_setting('elbil_api_url', '');
$saved_api_token   = $get_setting('elbil_api_token', '');

// Data til lister
$modData = $pdo->prepare("SELECT * FROM modules WHERE module_key = ?");
$modData->execute([$current_module_key]);
$mod = $modData->fetch();

$active_cars = $pdo->query("SELECT * FROM elbiler WHERE slut_dato IS NULL OR slut_dato > CURDATE() ORDER BY navn ASC")->fetchAll();
$sold_cars = $pdo->query("SELECT * FROM elbiler WHERE slut_dato IS NOT NULL AND slut_dato <= CURDATE() ORDER BY slut_dato DESC")->fetchAll();

$edit_car = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM elbiler WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_car = $stmt->fetch();
}

$base_url = "index.php?side=admin&page=el-bil";
?>

<div style="padding: 20px; font-family: sans-serif; color: #1e293b;">

    <?= $status_msg ?>

    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
        <h2 style="margin:0; font-weight: 600; color: #2d3748; font-size: 1.5em;">
            <i class="fas fa-car" style="margin-right: 8px; color: #4a5568;"></i>Elbil Administration
        </h2>
        <div style="font-size: 11px; font-weight: 800; background: #f1f5f9; color: #64748b; padding: 4px 12px; border-radius: 6px; border: 1px solid #e2e8f0;">
            REGION: <?= htmlspecialchars($db_region) ?>
        </div>
    </div>

    <div style="background: #f8fafc; padding: 15px 25px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 25px;">
        <form method="post" style="display: flex; align-items: center; justify-content: space-between; gap: 20px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <input type="checkbox" name="show_on_dashboard" id="show_dash" value="1" <?= !empty($mod['show_on_dashboard']) ? 'checked' : '' ?> style="width: 18px; height: 18px; cursor: pointer;">
                <label for="show_dash" style="font-weight: 600; color: #1e293b; cursor: pointer;">Vis på dashboard</label>

                <select name="dashboard_widget_type" style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; background: white;">
                    <option value="">-- Vælg Widget --</option>
                    <?php foreach ($available_widgets as $w): ?>
                        <option value="<?= htmlspecialchars($w['file']) ?>" <?= (($mod['dashboard_widget_type'] ?? '') == $w['file']) ? 'selected' : '' ?>><?= htmlspecialchars($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>

                <div style="font-size: 11px; font-weight: 700; color: #64748b;">STØRRELSE:
                    <select name="dashboard_size" style="padding: 4px; border-radius: 4px; border: 1px solid #cbd5e1;">
                        <option value="medium" <?= (($mod['dashboard_size'] ?? 'medium') == 'medium') ? 'selected' : '' ?>>Mellem</option>
                        <option value="full" <?= (($mod['dashboard_size'] ?? 'medium') == 'full') ? 'selected' : '' ?>>Fuld</option>
                    </select>
                </div>
            </div>
            <button type="submit" name="save_dashboard_toggle" style="background: #1e293b; color: white; border: none; padding: 8px 25px; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 0.85em;">Gem Layout</button>
        </form>
    </div>

    <div style="display: flex; gap: 5px; margin-bottom: 25px; border-bottom: 2px solid #e2e8f0;">
        <a href="<?= $base_url ?>&tab=biler" style="padding: 12px 25px; text-decoration: none; color: <?= $active_tab == 'biler' ? '#3b82f6' : '#64748b' ?>; font-weight: 700; border-bottom: 3px solid <?= $active_tab == 'biler' ? '#3b82f6' : 'transparent' ?>;">KØRETØJER</a>
        <a href="<?= $base_url ?>&tab=import" style="padding: 12px 25px; text-decoration: none; color: <?= $active_tab == 'import' ? '#3b82f6' : '#64748b' ?>; font-weight: 700; border-bottom: 3px solid <?= $active_tab == 'import' ? '#3b82f6' : 'transparent' ?>;">IMPORT & DATA</a>
        <a href="<?= $base_url ?>&tab=braendstof" style="padding: 12px 25px; text-decoration: none; color: <?= $active_tab == 'braendstof' ? '#3b82f6' : '#64748b' ?>; font-weight: 700; border-bottom: 3px solid <?= $active_tab == 'braendstof' ? '#3b82f6' : 'transparent' ?>;">BRÆNDSTOF</a>
    </div>

    <?php if ($active_tab == 'biler'): ?>
        <div style="display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 24px;">
            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 16px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">Bil Detaljer</div>
                <div style="padding: 20px;">
                    <form method="post">
                        <?php if($edit_car): ?><input type="hidden" name="car_id" value="<?= $edit_car['id'] ?>"><?php endif; ?>
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px;">BILENS NAVN</label>
                                <input type="text" name="navn" value="<?= htmlspecialchars($edit_car['navn'] ?? '') ?>" required style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px;">REG NR.</label>
                                <input type="text" name="reg_nr" value="<?= htmlspecialchars($edit_car['reg_nr'] ?? '') ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px;">BATTERI (KWH)</label>
                                <input type="text" name="batteri_størrelse" value="<?= htmlspecialchars((string)($edit_car['batteri_størrelse'] ?? '')) ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px;">KM/L (GAMMEL BIL)</label>
                                <input type="text" name="gamle_bil_km_l" value="<?= htmlspecialchars((string)($edit_car['gamle_bil_km_l'] ?? '')) ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px;">BRÆNDSTOFTYPE</label>
                                <select name="braendstof_type" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; background:white;">
                                    <option value="benzin" <?= ($edit_car['braendstof_type'] ?? '') == 'benzin' ? 'selected' : '' ?>>Benzin</option>
                                    <option value="diesel" <?= ($edit_car['braendstof_type'] ?? '') == 'diesel' ? 'selected' : '' ?>>Diesel</option>
                                </select>
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px;">STARTDATO</label>
                                <input type="date" name="start_dato" value="<?= htmlspecialchars($edit_car['start_dato'] ?? date('Y-m-d')) ?>" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                            </div>
                        </div>
                        <button type="submit" name="save_car" style="background:#3b82f6; color:white; border:none; width: 100%; padding: 12px; border-radius: 8px; font-weight: bold; cursor: pointer;"><?= $edit_car ? 'OPDATER BIL' : 'TILFØJ BIL' ?></button>
                    </form>
                </div>
            </div>

            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 16px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">Dine Biler</div>
                <table style="width:100%; border-collapse: collapse;">
                    <?php foreach($active_cars as $c): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 15px;">
                            <div style="font-weight: bold;"><?= htmlspecialchars($c['navn']) ?></div>
                            <div style="font-size: 12px; color: #64748b;"><?= htmlspecialchars($c['reg_nr']) ?></div>
                        </td>
                        <td style="padding: 15px; text-align: right;">
                            <a href="<?= $base_url ?>&tab=biler&edit=<?= $c['id'] ?>" style="color: #3b82f6;"><i class="fas fa-edit"></i></a>
                            <form method="post" style="display:inline; margin-left:10px;">
                                <input type="hidden" name="car_id" value="<?= $c['id'] ?>">
                                <button type="submit" name="mark_as_sold" style="background:none; border:none; color:#ef4444; cursor:pointer;"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <?php if($sold_cars): ?>
                <div style="padding: 10px 20px; background:#f8fafc; border-top:1px solid #e2e8f0; font-size:11px; font-weight:bold; color:#64748b;">SOLGTE BILER</div>
                <table style="width:100%; border-collapse: collapse;">
                    <?php foreach($sold_cars as $sc): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9; background:#fcfcfc;">
                        <td style="padding: 10px 20px; color:#94a3b8; font-size:13px;"><?= htmlspecialchars($sc['navn']) ?></td>
                        <td style="padding: 10px 20px; text-align:right;">
                            <form method="post">
                                <input type="hidden" name="car_id" value="<?= $sc['id'] ?>">
                                <button type="submit" name="make_active" style="background:#f1f5f9; border:1px solid #cbd5e1; padding:4px 8px; border-radius:4px; font-size:11px; cursor:pointer;">Gør Aktiv</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($active_tab == 'import'): ?>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
            <!-- VENSTRE SIDE: CSV IMPORT -->
            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 16px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">CSV Import (Ladninger)</div>
                <div style="padding: 20px;">
                    <form method="post" enctype="multipart/form-data">
                        <label style="display:block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom:5px;">VÆLG UDBYDER</label>
                        <select name="charging_provider" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; margin-bottom:15px; background:white;">
                            <option value="looad_csv">Looad (CSV)</option>
                            <option value="looad">Looad (Klassisk CSV)</option>
                        </select>
                        <input type="file" name="loooad_file" accept=".csv" required style="width:100%; margin-bottom:20px;">
                        <button type="submit" name="import_loooad" style="background:#1e293b; color:white; border:none; width: 100%; padding: 12px; border-radius: 8px; font-weight: bold; cursor: pointer;">START CSV IMPORT</button>
                    </form>
                </div>
            </div>

            <!-- HØJRE SIDE: API FIRMA & OPSÆTNING -->
            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 16px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">API Datahentning</div>
                <div style="padding: 20px;">
                    <form method="post">
                        <label style="display:block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom:5px;">VÆLG API FIRMA</label>
                        <select name="api_company" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; margin-bottom:15px; background:white;">
                            <option value="looad_api" <?= $saved_api_company === 'looad_api' ? 'selected' : '' ?>>Looad API</option>
                        </select>

                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; margin-bottom: 18px;">
                            <label style="display:block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom:5px;">API ENDPOINT URL</label>
                            <input type="url" name="api_url" value="<?= htmlspecialchars($saved_api_url) ?>" placeholder="https://..." style="width:100%; padding:9px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:12px; background:white;">

                            <label style="display:block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom:5px;">API TOKEN / NØGLE</label>
                            <input type="password" name="api_token" value="<?= htmlspecialchars($saved_api_token) ?>" placeholder="Indtast Bearer token eller API-nøgle" style="width:100%; padding:9px; border:1px solid #cbd5e1; border-radius:6px; background:white;">
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                            <button type="submit" name="save_api_settings" style="background:#f1f5f9; color:#1e293b; border:1px solid #cbd5e1; padding: 11px; border-radius: 8px; font-weight: bold; cursor: pointer;">GEM API-INFO</button>
                            <button type="submit" name="fetch_api_charges" style="background:#3b82f6; color:white; border:none; padding: 11px; border-radius: 8px; font-weight: bold; cursor: pointer;">HENT VIA API</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div style="margin-top: 24px;">
            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 12px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">Seneste lade-log</div>
                <table style="width:100%; border-collapse: collapse; font-size: 13px;">
                    <thead style="background: #f8fafc; color: #64748b;">
                        <tr><td style="padding: 10px;">Dato</td><td style="padding: 10px;">kWh</td><td style="padding: 10px;">Pris</td></tr>
                    </thead>
                    <tbody>
                        <?php
                        $logs = $pdo->query("SELECT * FROM elbil_opladning ORDER BY dato_start DESC LIMIT 5")->fetchAll();
                        foreach($logs as $log): ?>
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 10px;">
                                <?= (!empty($log['dato_start'])) ? date('d.m.y', strtotime($log['dato_start'])) : '-' ?>
                            </td>
                            <td style="padding: 10px;"><?= number_format((float)$log['kwh_ladet'], 2, ',', '.') ?></td>
                            <td style="padding: 10px;"><?= number_format((float)$log['pris_betalt'], 2, ',', '.') ?> kr.</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($active_tab == 'braendstof'): ?>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 16px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">Brændstofpriser</div>
                <div style="padding: 20px;">
                    <form method="post" enctype="multipart/form-data">
                        <label style="display:block; font-size: 11px; font-weight: 700; color: #64748b; margin-bottom:5px;">KILDE</label>
                        <select name="fuel_provider" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; margin-bottom:15px; background:white;">
                            <option value="ok">OK.dk</option>
                        </select>
                        <input type="file" name="fuel_file" accept=".csv" required style="width:100%; margin-bottom:20px;">
                        <button type="submit" name="update_fuel" style="background:#1e293b; color:white; border:none; width: 100%; padding: 12px; border-radius: 8px; font-weight: bold; cursor: pointer;">INDLÆS PRISER</button>
                    </form>
                </div>
            </div>

            <div style="background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
                <div style="padding: 12px 20px; background: #fcfcfc; border-bottom: 1px solid #e2e8f0; font-weight: 700;">Brændstof historik</div>
                <table style="width:100%; border-collapse: collapse; font-size: 13px;">
                    <thead style="background: #f8fafc; color: #64748b;">
                        <tr><td style="padding: 10px;">Dato</td><td style="padding: 10px;">Benzin</td><td style="padding: 10px;">Diesel</td></tr>
                    </thead>
                    <tbody>
                        <?php
                        $fuels = $pdo->query("SELECT * FROM fuel_rates_history ORDER BY start_dato DESC LIMIT 5")->fetchAll();
                        foreach($fuels as $f): ?>
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 10px;"><?= (!empty($f['start_dato'])) ? date('d.m.y', strtotime($f['start_dato'])) : '-' ?></td>
                            <td style="padding: 10px;"><?= number_format((float)$f['benzin_pris'], 2, ',', '.') ?></td>
                            <td style="padding: 10px;"><?= number_format((float)$f['diesel_pris'], 2, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>