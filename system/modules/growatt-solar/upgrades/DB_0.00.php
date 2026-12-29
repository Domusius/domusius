<?php
/**
 * Database Upgrade 0.00 - Opretter produktion tabellen til Solar data
 */

try {
    $sql = "CREATE TABLE IF NOT EXISTS `produktion` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) NOT NULL,
      `Year` year(4) NOT NULL,
      `Month` int(2) NOT NULL,
      `Day` tinyint(2) NOT NULL,
      `dato` date NOT NULL,
      `system_production` decimal(6,2) NOT NULL,
      `self_consumption` decimal(6,2) NOT NULL,
      `load_consumption` decimal(6,2) NOT NULL,
      `bat_charging` decimal(5,2) NOT NULL,
      `bat_discharging` decimal(5,2) NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    $pdo->exec($sql);
} catch (PDOException $e) {
    error_log("Fejl ved oprettelse af produktion tabel: " . $e->getMessage());
}