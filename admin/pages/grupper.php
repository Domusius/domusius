<?php
// admin/pages/grupper.php
// Grupper og rettigheder: opret grupper, vælg medlemmer og sæt kryds ved, hvad hver gruppe må i modulerne.

if (!isset($user) || $user['role'] !== 'admin') {
    http_response_code(403);
    exit('Adgang nægtet');
}

require_once __DIR__ . '/../../inc/csrf.php';
require_once __DIR__ . '/../../inc/permissions.php';
require_once __DIR__ . '/log_admin_action.php';

$message = '';
$error = '';
$csrf = csrf_token();

// Tabellerne oprettes her første gang (på et ældre system), og modulernes rettigheder opdateres
try {
    perm_sync_from_modules($pdo, __DIR__ . '/../../system/modules');
} catch (Throwable $e) {
    error_log('Grupper: kunne ikke opdatere rettighederne: ' . $e->getMessage());
    $error = 'Kunne ikke opdatere rettighederne fra modulerne.';
}

// Alle formularer sender sikkerhedstokenet med. Uden et gyldigt token sker der ingenting.
$isPost  = $_SERVER['REQUEST_METHOD'] === 'POST';
$tokenOk = !$isPost || csrf_check($_POST['csrf'] ?? '');
if ($isPost && !$tokenOk) {
    $error = 'Handlingen blev afvist, fordi sikkerhedstokenet manglede eller var forkert. Prøv igen fra denne side.';
}

if ($isPost && $tokenOk) {
    $res = null;
    $logText = '';
    $gid = (int)($_POST['group_id'] ?? 0);
    $uid = (int)($_POST['user_id'] ?? 0);

    if (isset($_POST['create_group'])) {
        $res = perm_group_create($pdo, (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''));
        $logText = 'Oprettede gruppen: ' . trim((string)($_POST['name'] ?? ''));
    } elseif (isset($_POST['delete_group'])) {
        $res = perm_group_delete($pdo, $gid);
        $logText = 'Slettede gruppe med id ' . $gid;
    } elseif (isset($_POST['add_member'])) {
        $res = perm_member_add($pdo, $gid, $uid);
        $logText = 'Tilføjede bruger ' . $uid . ' til gruppe ' . $gid;
    } elseif (isset($_POST['remove_member'])) {
        $res = perm_member_remove($pdo, $gid, $uid);
        $logText = 'Fjernede bruger ' . $uid . ' fra gruppe ' . $gid;
    } elseif (isset($_POST['save_perms'])) {
        $res = perm_group_set_perms($pdo, $gid, (array)($_POST['perm'] ?? []));
        $logText = 'Ændrede rettigheder for gruppe ' . $gid;
    }

    if ($res !== null) {
        if ($res[0]) {
            $message = $res[1];
            if (function_exists('log_admin_action')) {
                log_admin_action($pdo, 'GROUP_UPDATE', $logText);
            }
        } else {
            $error = $res[1];
        }
    }
}

// Data til visning
$groups = $pdo->query("SELECT id, name, description, is_system FROM user_groups ORDER BY is_system DESC, name ASC")->fetchAll(PDO::FETCH_ASSOC);

$members = [];
foreach ($pdo->query("SELECT m.group_id, u.id AS user_id, u.username FROM user_group_members m JOIN users u ON u.id = m.user_id ORDER BY u.username")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $members[(int)$r['group_id']][] = $r;
}

$granted = [];
foreach ($pdo->query("SELECT group_id, module_key, perm_key FROM group_permissions")->fetchAll(PDO::FETCH_NUM) as [$g, $m, $p]) {
    $granted[(int)$g][$m . '.' . $p] = true;
}

$permsByModule = [];
foreach ($pdo->query("
    SELECT mp.module_key, mp.perm_key, mp.label, COALESCE(m.name, mp.module_key) AS module_name
    FROM module_permissions mp
    LEFT JOIN modules m ON m.module_key = mp.module_key
    ORDER BY module_name ASC, (mp.perm_key = 'view') DESC, mp.perm_key ASC
")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $permsByModule[$r['module_key']]['name'] = $r['module_name'];
    $permsByModule[$r['module_key']]['perms'][] = $r;
}

$activeUsers = $pdo->query("SELECT id, username, role FROM users WHERE status = 'active' ORDER BY username ASC")->fetchAll(PDO::FETCH_ASSOC);

$box = 'padding: 20px; border: 1px solid #eee; border-radius: 8px;';
$inp = 'width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box;';
?>

<div class="admin-header">
    <h1><i class="fas fa-users-cog"></i> Grupper og rettigheder</h1>
    <p>Giv brugere adgang til bestemte ting i modulerne uden at gøre dem til administratorer. En bruger får summen af rettighederne i alle sine grupper.</p>
</div>

<?php if ($error): ?>
    <div class="alert error" style="margin-bottom: 20px; background: #f8d7da; color: #721c24; padding: 12px 15px; border-radius: 8px;"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
    <div class="alert success" style="margin-bottom: 20px;"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="grid-container" style="display: grid; grid-template-columns: 1fr; gap: 25px;">

    <div class="content-card">
        <h3><i class="fas fa-plus-circle"></i> Opret gruppe</h3>
        <form method="post">
            <?= csrf_field() ?>
            <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px; margin-top: 15px;">
                <div>
                    <label>Navn:</label>
                    <input type="text" name="name" maxlength="60" required placeholder="fx Opskrift-redaktører" style="<?= $inp ?>">
                </div>
                <div>
                    <label>Beskrivelse (valgfri):</label>
                    <input type="text" name="description" maxlength="255" style="<?= $inp ?>">
                </div>
            </div>
            <button type="submit" name="create_group" class="btn btn-primary" style="width: 100%; margin-top: 20px;">
                <i class="fas fa-plus"></i> Opret gruppe
            </button>
        </form>
    </div>

    <?php foreach ($groups as $g): $gid = (int)$g['id']; $isSystem = (int)$g['is_system'] === 1; ?>
        <div class="content-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 15px;">
                <div>
                    <h3 style="margin: 0;"><i class="fas fa-users"></i> <?= htmlspecialchars($g['name']) ?>
                        <?php if ($isSystem): ?><span style="background: #e0e7ff; color: #3730a3; padding: 2px 8px; border-radius: 4px; font-size: 10px; font-weight: 800; vertical-align: middle;">INDBYGGET</span><?php endif; ?>
                    </h3>
                    <?php if (!empty($g['description'])): ?>
                        <p style="font-size: 0.9rem; color: #666; margin: 5px 0 0;"><?= htmlspecialchars($g['description']) ?></p>
                    <?php endif; ?>
                </div>
                <?php if (!$isSystem): ?>
                    <form method="post" style="margin: 0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="group_id" value="<?= $gid ?>">
                        <button type="submit" name="delete_group" class="btn btn-reject" style="width: auto;" onclick="return confirm('Slet gruppen? Medlemmerne mister de rettigheder, gruppen gav dem.')">
                            <i class="fas fa-trash"></i> Slet gruppe
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px; margin-top: 15px;">

                <div style="<?= $box ?>">
                    <h4 style="margin-top: 0;">Medlemmer</h4>
                    <?php if ($isSystem): ?>
                        <p style="font-size: 0.9rem; color: #666;">Alle godkendte brugere er med automatisk. Her vælger du, hvad alle må.</p>
                    <?php else: ?>
                        <?php if (empty($members[$gid])): ?>
                            <p style="font-size: 0.9rem; color: #666;">Ingen medlemmer endnu.</p>
                        <?php else: ?>
                            <?php foreach ($members[$gid] as $mem): ?>
                                <form method="post" style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 6px 0; border-bottom: 1px solid #eee; margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="group_id" value="<?= $gid ?>">
                                    <input type="hidden" name="user_id" value="<?= (int)$mem['user_id'] ?>">
                                    <span><?= htmlspecialchars($mem['username']) ?></span>
                                    <button type="submit" name="remove_member" class="btn btn-reject" style="width: auto; padding: 3px 10px;" title="Fjern fra gruppen"><i class="fas fa-times"></i></button>
                                </form>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <form method="post" style="margin-top: 15px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="group_id" value="<?= $gid ?>">
                            <select name="user_id" required style="<?= $inp ?> margin-bottom: 10px;">
                                <option value="">Vælg bruger...</option>
                                <?php foreach ($activeUsers as $au): ?>
                                    <option value="<?= (int)$au['id'] ?>"><?= htmlspecialchars($au['username']) ?><?= $au['role'] === 'admin' ? ' (admin)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="add_member" class="btn btn-primary" style="width: 100%;"><i class="fas fa-user-plus"></i> Tilføj</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div style="<?= $box ?>">
                    <h4 style="margin-top: 0;">Rettigheder</h4>
                    <?php if (empty($permsByModule)): ?>
                        <p style="font-size: 0.9rem; color: #666;">Ingen moduler har meldt rettigheder endnu. Et modul gør det under <code>permissions</code> i sin module.json. Moduler uden rettigheder er åbne for alle godkendte brugere.</p>
                    <?php else: ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="group_id" value="<?= $gid ?>">
                            <?php foreach ($permsByModule as $modKey => $mod): ?>
                                <div style="margin-bottom: 15px;">
                                    <div style="font-weight: 700; color: #334155; margin-bottom: 6px;"><?= htmlspecialchars($mod['name']) ?></div>
                                    <?php foreach ($mod['perms'] as $pr): $full = $modKey . '.' . $pr['perm_key']; ?>
                                        <label style="display: block; cursor: pointer; padding: 2px 0;">
                                            <input type="checkbox" name="perm[]" value="<?= htmlspecialchars($full) ?>" <?= !empty($granted[$gid][$full]) ? 'checked' : '' ?>>
                                            <?= htmlspecialchars($pr['label']) ?>
                                            <?php if ($pr['perm_key'] === 'view'): ?><small style="color: #888;">(modulet vises i menuen)</small><?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                            <button type="submit" name="save_perms" class="btn btn-primary" style="width: 100%;"><i class="fas fa-save"></i> Gem rettigheder</button>
                        </form>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    <?php endforeach; ?>

    <div class="content-card">
        <small style="color: #888;">Administratorer må altid alt og behøver ikke være med i en gruppe.</small>
    </div>

</div>
