<?php
/**
 * system/modules/core/upgrades/DB_0.01.php
 * Kerne 0.01: grupper og rettigheder.
 *
 * Opretter tabellerne user_groups, user_group_members, module_permissions og group_permissions,
 * den indbyggede gruppe "Alle brugere", og melder de installerede modulers rettigheder fra module.json.
 *
 * Kører automatisk, første gang en side vises efter opgraderingen (se inc/module_loader.php).
 * Kan køres flere gange uden skade. Fejler noget, ændres versionen ikke, og den prøves igen.
 */

// Filen må kun køres af kernen, aldrig åbnes direkte i browseren.
if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(403);
    exit('Adgang nægtet');
}

require_once __DIR__ . '/../../../../inc/permissions.php';

perm_ensure_tables($pdo);
perm_sync_from_modules($pdo, __DIR__ . '/../../');
