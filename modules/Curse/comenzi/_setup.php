<?php
// Auto-create tables if not exist
$conn->query("
    CREATE TABLE IF NOT EXISTS `comenzi` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `data_comanda` date NOT NULL,
      `data_cursa` date NOT NULL,
      `client` varchar(150) DEFAULT 'LIDL',
      `observatii` text DEFAULT NULL,
      `status` enum('deschisa','partiala','completata') NOT NULL DEFAULT 'deschisa',
      `sursa` enum('manual','excel') NOT NULL DEFAULT 'manual',
      `fisier_original` varchar(255) DEFAULT NULL,
      `introdus_de` int(11) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS `comenzi_linii` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `comanda_id` int(11) NOT NULL,
      `numar_cursa` varchar(255) DEFAULT NULL,
      `camion_nr` varchar(50) DEFAULT NULL,
      `camion_id` int(11) DEFAULT NULL,
      `remorca_nr` varchar(50) DEFAULT NULL,
      `remorca_id` int(11) DEFAULT NULL,
      `sofer_nume` varchar(100) DEFAULT NULL,
      `sofer_id` int(11) DEFAULT NULL,
      `ora_incarcare` varchar(50) DEFAULT NULL,
      `loc_incarcare` varchar(150) DEFAULT NULL,
      `loc_descarcare` varchar(150) DEFAULT NULL,
      `observatii` text DEFAULT NULL,
      `cursa_id` int(11) DEFAULT NULL,
      `status` enum('nealocata','alocata') NOT NULL DEFAULT 'nealocata',
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`),
      KEY `comanda_id` (`comanda_id`),
      KEY `cursa_id` (`cursa_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
