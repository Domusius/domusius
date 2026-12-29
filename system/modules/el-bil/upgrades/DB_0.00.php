<?php
/**
 * Database Upgrade 0.00 - Opretter tabeller til Elbil & Transport ROI
 */

try {
    // 1. TABEL: fuel_rates_history (Til OK priser)
    // Vi bruger UNIQUE på start_dato, så vi ikke får dubletter ved import
    $sql1 = "CREATE TABLE IF NOT EXISTS `fuel_rates_history` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `start_dato` date NOT NULL,
      `benzin_pris` decimal(10,2) NOT NULL,
      `diesel_pris` decimal(10,2) NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `unique_date` (`start_dato`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql1);

    // 2. TABEL: elbiler (Med batteri_størrelse og ROI data)
    $sql2 = "CREATE TABLE IF NOT EXISTS `elbiler` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `navn` varchar(100) NOT NULL,
      `batteri_størrelse` decimal(10,2) DEFAULT NULL,
      `start_dato` date NOT NULL,
      `slut_dato` date DEFAULT NULL,
      `braendstof_type` enum('benzin','diesel') NOT NULL DEFAULT 'benzin',
      `gamle_bil_km_l` decimal(10,2) NOT NULL DEFAULT '15.00',
      `registreringsnummer` varchar(20) DEFAULT NULL,
      `status` enum('aktiv','arkiveret') NOT NULL DEFAULT 'aktiv',
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4; ";
    $pdo->exec($sql2);

    // 3. TABEL: elbil_opladning (Log af strøm og km)
    $sql3 = "CREATE TABLE IF NOT EXISTS `elbil_opladning` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `bil_id` int(11) NOT NULL,
      `dato` date NOT NULL,
      `kwh_ladet` decimal(10,2) NOT NULL DEFAULT '0.00',
      `km_stand` int(11) DEFAULT NULL,
      `kilde` enum('sol','net','batteri','mix') NOT NULL DEFAULT 'mix',
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `bil_id` (`bil_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql3);

} catch (PDOException $e) {
    error_log("Fejl ved oprettelse af el-bil tabeller: " . $e->getMessage());
}