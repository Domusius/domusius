<?php
/**
 * inc/permissions.php
 * Rettigheder: grupper med rettigheder pr. modul.
 *
 * Brug i et modul:
 *   if (!user_can('opskrifter.create')) { exit('Du har ikke adgang.'); }
 *
 * Reglerne:
 *  - Administratorer (role = admin) må altid alt.
 *  - Alle godkendte brugere er med i den indbyggede gruppe "Alle brugere".
 *    Andre grupper oprettes under Admin -> Grupper.
 *  - En bruger har summen af rettighederne i alle sine grupper.
 *  - Et modul fortæller selv, hvilke rettigheder det har, i module.json under "permissions":
 *      "permissions": { "view": "Se opskrifter", "create": "Oprette opskrifter" }
 *    En rettighed hedder <modulnøgle>.<rettighed>, fx opskrifter.create.
 *  - "view" bestemmer, om modulet vises i menuen og kan åbnes. Når et modul får "view" første gang,
 *    gives den til gruppen "Alle brugere", så ingen mister adgangen af sig selv.
 *  - Et modul uden "permissions" er åbent for alle godkendte brugere, som før.
 *  - Mangler tabellerne (et ældre system, der ikke er opdateret endnu), opfører systemet sig som før.
 */

/** Navnet på den indbyggede gruppe, som alle godkendte brugere er med i. */
const PERM_EVERYONE = 'Alle brugere';

/**
 * Findes tabellerne til grupper og rettigheder? Svaret gemmes under kaldet.
 */
function perm_ready(PDO $pdo, bool $recheck = false): bool
{
    if ($recheck) {
        perm_cache_clear();
    }
    if (!isset($GLOBALS['_perm']['ready'])) {
        $ready = true;
        foreach (['user_groups', 'user_group_members', 'module_permissions', 'group_permissions'] as $table) {
            try {
                if ($pdo->query("SELECT 1 FROM `$table` LIMIT 1") === false) {
                    $ready = false;
                }
            } catch (Throwable $e) {
                $ready = false;
            }
        }
        $GLOBALS['_perm']['ready'] = $ready;
    }
    return $GLOBALS['_perm']['ready'];
}

/**
 * Rydder det, der er husket under kaldet. Bruges, når grupper eller rettigheder er ændret.
 */
function perm_cache_clear(): void
{
    unset($GLOBALS['_perm']);
}

/**
 * Opretter tabellerne, hvis de mangler, og den indbyggede gruppe. Kan køres igen uden skade.
 */
function perm_ensure_tables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS `user_groups` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(60) NOT NULL,
        `description` VARCHAR(255) DEFAULT NULL,
        `is_system` TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_group_name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `user_group_members` (
        `group_id` INT NOT NULL,
        `user_id` INT NOT NULL,
        PRIMARY KEY (`group_id`, `user_id`),
        CONSTRAINT `fk_ugm_group` FOREIGN KEY (`group_id`) REFERENCES `user_groups` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_ugm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `module_permissions` (
        `module_key` VARCHAR(50) NOT NULL,
        `perm_key` VARCHAR(40) NOT NULL,
        `label` VARCHAR(120) NOT NULL,
        PRIMARY KEY (`module_key`, `perm_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `group_permissions` (
        `group_id` INT NOT NULL,
        `module_key` VARCHAR(50) NOT NULL,
        `perm_key` VARCHAR(40) NOT NULL,
        PRIMARY KEY (`group_id`, `module_key`, `perm_key`),
        CONSTRAINT `fk_gp_group` FOREIGN KEY (`group_id`) REFERENCES `user_groups` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmt = $pdo->prepare("INSERT IGNORE INTO `user_groups` (`name`, `description`, `is_system`) VALUES (?, ?, 1)");
    $stmt->execute([PERM_EVERYONE, 'Alle godkendte brugere er automatisk med i denne gruppe.']);

    perm_ready($pdo, true);
}

/**
 * Id på den indbyggede gruppe "Alle brugere" (0 hvis den ikke findes).
 */
function perm_everyone_id(PDO $pdo): int
{
    $stmt = $pdo->prepare("SELECT id FROM user_groups WHERE is_system = 1 AND name = ? LIMIT 1");
    $stmt->execute([PERM_EVERYONE]);
    return (int)$stmt->fetchColumn();
}

/**
 * Alle rettigheder, modulerne har meldt: [modulnøgle med små bogstaver => [rettighed => true]].
 */
function perm_declared_map(PDO $pdo): array
{
    if (!isset($GLOBALS['_perm']['declared'])) {
        $map = [];
        foreach ($pdo->query("SELECT module_key, perm_key FROM module_permissions")->fetchAll(PDO::FETCH_NUM) as [$m, $p]) {
            $map[strtolower($m)][$p] = true;
        }
        $GLOBALS['_perm']['declared'] = $map;
    }
    return $GLOBALS['_perm']['declared'];
}

/**
 * Brugerens rettigheder: ['modul.rettighed' => true] (modulnøglen med små bogstaver).
 * Det er summen af "Alle brugere" og de grupper, brugeren er medlem af.
 */
function perm_user_grants(PDO $pdo, int $userId): array
{
    if (!isset($GLOBALS['_perm']['grants'][$userId])) {
        $stmt = $pdo->prepare("
            SELECT DISTINCT gp.module_key, gp.perm_key
            FROM group_permissions gp
            WHERE gp.group_id IN (SELECT id FROM user_groups WHERE is_system = 1 AND name = ?)
               OR gp.group_id IN (SELECT group_id FROM user_group_members WHERE user_id = ?)
        ");
        $stmt->execute([PERM_EVERYONE, $userId]);
        $grants = [];
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$m, $p]) {
            $grants[strtolower($m) . '.' . $p] = true;
        }
        $GLOBALS['_perm']['grants'][$userId] = $grants;
    }
    return $GLOBALS['_perm']['grants'][$userId];
}

/**
 * Må brugeren det her? Fx user_can('opskrifter.create').
 * Uden de to sidste argumenter bruges den aktuelle bruger ($user) og databasen ($pdo) fra siden.
 */
function user_can(string $perm, ?array $user = null, ?PDO $pdo = null): bool
{
    $user = $user ?? ($GLOBALS['user'] ?? null);
    $pdo  = $pdo ?? ($GLOBALS['pdo'] ?? null);
    if (!is_array($user) || !($pdo instanceof PDO) || empty($user['id'])) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    if (!preg_match('/^([A-Za-z0-9_-]{1,50})\.([a-z][a-z0-9_]{0,39})$/', $perm, $m)) {
        return false;
    }
    $module = strtolower($m[1]);
    $right  = $m[2];

    // Et ældre system uden tabellerne, eller et modul uden rettigheder: som før (alle må se, ingen andre rettigheder)
    if (!perm_ready($pdo)) {
        return $right === 'view';
    }
    $declared = perm_declared_map($pdo);
    if (!isset($declared[$module])) {
        return $right === 'view';
    }
    // Melder et modul ikke "view", er modulet åbent for alle
    if ($right === 'view' && !isset($declared[$module]['view'])) {
        return true;
    }
    if (!isset($declared[$module][$right])) {
        return false;
    }
    return isset(perm_user_grants($pdo, (int)$user['id'])[$module . '.' . $right]);
}

/**
 * Må brugeren se og åbne modulet?
 */
function module_visible_to(PDO $pdo, array $user, string $moduleKey): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]{1,50}$/', $moduleKey)) {
        return false;
    }
    return user_can($moduleKey . '.view', $user, $pdo);
}

/**
 * Læser "permissions" fra module.json i alle installerede moduler og opdaterer tabellen module_permissions.
 * Nye "view"-rettigheder gives til "Alle brugere", så ingen mister adgangen. Rettigheder, et modul ikke
 * melder mere, og moduler der ikke er installeret længere, fjernes (også fra grupperne).
 * Giver ['added' => antal, 'removed' => antal].
 */
function perm_sync_from_modules(PDO $pdo, string $modulesDir): array
{
    perm_ensure_tables($pdo);
    $everyone = perm_everyone_id($pdo);
    $added = $removed = 0;

    $installed = $pdo->query("SELECT module_key FROM modules WHERE is_installed = 1")->fetchAll(PDO::FETCH_COLUMN);
    $keepModules = [];

    foreach ($installed as $key) {
        if (!preg_match('/^[A-Za-z0-9_-]{1,50}$/', (string)$key)) {
            continue;
        }
        $keepModules[] = $key;

        $declared = [];
        $file = rtrim($modulesDir, '/\\') . '/' . $key . '/module.json';
        if (is_file($file)) {
            $json = json_decode((string)file_get_contents($file), true);
            if (is_array($json) && is_array($json['permissions'] ?? null)) {
                foreach ($json['permissions'] as $perm => $label) {
                    if (is_string($perm) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $perm) && is_string($label) && trim($label) !== '') {
                        $declared[$perm] = substr(trim($label), 0, 120);
                    }
                }
            }
        }

        $stmt = $pdo->prepare("SELECT perm_key FROM module_permissions WHERE module_key = ?");
        $stmt->execute([$key]);
        $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($declared as $perm => $label) {
            if (!in_array($perm, $existing, true)) {
                $pdo->prepare("INSERT INTO module_permissions (module_key, perm_key, label) VALUES (?, ?, ?)")->execute([$key, $perm, $label]);
                $added++;
                if ($perm === 'view' && $everyone > 0) {
                    $pdo->prepare("INSERT IGNORE INTO group_permissions (group_id, module_key, perm_key) VALUES (?, ?, 'view')")->execute([$everyone, $key]);
                }
            } else {
                $pdo->prepare("UPDATE module_permissions SET label = ? WHERE module_key = ? AND perm_key = ?")->execute([$label, $key, $perm]);
            }
        }
        foreach (array_diff($existing, array_keys($declared)) as $perm) {
            $pdo->prepare("DELETE FROM group_permissions WHERE module_key = ? AND perm_key = ?")->execute([$key, $perm]);
            $pdo->prepare("DELETE FROM module_permissions WHERE module_key = ? AND perm_key = ?")->execute([$key, $perm]);
            $removed++;
        }
    }

    // Moduler, der ikke er installeret længere
    foreach ($pdo->query("SELECT DISTINCT module_key FROM module_permissions")->fetchAll(PDO::FETCH_COLUMN) as $key) {
        if (!in_array($key, $keepModules, true)) {
            $pdo->prepare("DELETE FROM group_permissions WHERE module_key = ?")->execute([$key]);
            $pdo->prepare("DELETE FROM module_permissions WHERE module_key = ?")->execute([$key]);
            $removed++;
        }
    }
    return ['added' => $added, 'removed' => $removed];
}

/**
 * Opretter en gruppe. Giver [ok, besked].
 */
function perm_group_create(PDO $pdo, string $name, string $description = ''): array
{
    $name = trim(preg_replace('/\s+/', ' ', $name));
    $description = trim($description);
    if (!preg_match('/^[\p{L}\p{N} _.-]{2,60}$/u', $name)) {
        return [false, 'Gruppens navn skal være på 2 til 60 tegn: bogstaver, tal, mellemrum, punktum, bindestreg og understreg.'];
    }
    if (strlen($description) > 255) {
        return [false, 'Beskrivelsen må højst være på 255 tegn.'];
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_groups WHERE LOWER(name) = LOWER(?)");
    $stmt->execute([$name]);
    if ((int)$stmt->fetchColumn() > 0) {
        return [false, 'Der findes allerede en gruppe med det navn.'];
    }
    $pdo->prepare("INSERT INTO user_groups (name, description, is_system) VALUES (?, ?, 0)")->execute([$name, $description !== '' ? $description : null]);
    return [true, 'Gruppen "' . $name . '" er oprettet.'];
}

/**
 * Sletter en gruppe (ikke den indbyggede). Medlemmer og rettigheder følger med. Giver [ok, besked].
 */
function perm_group_delete(PDO $pdo, int $groupId): array
{
    $stmt = $pdo->prepare("SELECT name, is_system FROM user_groups WHERE id = ?");
    $stmt->execute([$groupId]);
    $g = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$g) {
        return [false, 'Gruppen findes ikke.'];
    }
    if ((int)$g['is_system'] === 1) {
        return [false, 'Den indbyggede gruppe kan ikke slettes.'];
    }
    $pdo->prepare("DELETE FROM user_groups WHERE id = ?")->execute([$groupId]);
    return [true, 'Gruppen "' . $g['name'] . '" er slettet.'];
}

/**
 * Tilføjer en aktiv bruger til en gruppe (ikke den indbyggede, som alle allerede er med i). Giver [ok, besked].
 */
function perm_member_add(PDO $pdo, int $groupId, int $userId): array
{
    $stmt = $pdo->prepare("SELECT is_system FROM user_groups WHERE id = ?");
    $stmt->execute([$groupId]);
    $sys = $stmt->fetchColumn();
    if ($sys === false) {
        return [false, 'Gruppen findes ikke.'];
    }
    if ((int)$sys === 1) {
        return [false, 'Alle godkendte brugere er allerede med i den indbyggede gruppe.'];
    }
    $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ? AND status = 'active'");
    $stmt->execute([$userId]);
    $username = $stmt->fetchColumn();
    if ($username === false) {
        return [false, 'Brugeren findes ikke eller er ikke aktiv.'];
    }
    $pdo->prepare("INSERT IGNORE INTO user_group_members (group_id, user_id) VALUES (?, ?)")->execute([$groupId, $userId]);
    return [true, $username . ' er tilføjet til gruppen.'];
}

/**
 * Fjerner en bruger fra en gruppe. Giver [ok, besked].
 */
function perm_member_remove(PDO $pdo, int $groupId, int $userId): array
{
    $stmt = $pdo->prepare("DELETE FROM user_group_members WHERE group_id = ? AND user_id = ?");
    $stmt->execute([$groupId, $userId]);
    return [true, 'Brugeren er fjernet fra gruppen.'];
}

/**
 * Gemmer en gruppes rettigheder. $perms er en liste af 'modul.rettighed'. Kun rettigheder, modulerne har
 * meldt, tages med. Giver [ok, besked].
 */
function perm_group_set_perms(PDO $pdo, int $groupId, array $perms): array
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_groups WHERE id = ?");
    $stmt->execute([$groupId]);
    if ((int)$stmt->fetchColumn() === 0) {
        return [false, 'Gruppen findes ikke.'];
    }
    $valid = [];
    foreach ($pdo->query("SELECT module_key, perm_key FROM module_permissions")->fetchAll(PDO::FETCH_NUM) as [$m, $p]) {
        $valid[$m . '.' . $p] = [$m, $p];
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM group_permissions WHERE group_id = ?")->execute([$groupId]);
        $ins = $pdo->prepare("INSERT IGNORE INTO group_permissions (group_id, module_key, perm_key) VALUES (?, ?, ?)");
        $n = 0;
        foreach ($perms as $p) {
            if (is_string($p) && isset($valid[$p])) {
                $ins->execute([$groupId, $valid[$p][0], $valid[$p][1]]);
                $n++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return [false, 'Rettighederne kunne ikke gemmes.'];
    }
    return [true, 'Rettighederne er gemt (' . $n . ' valgt).'];
}
