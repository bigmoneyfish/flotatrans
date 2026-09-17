CREATE TABLE IF NOT EXISTS numere_inregistrare_ani (
    an INT NOT NULL PRIMARY KEY,
    creat_de INT NULL,
    creat_la DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS numere_inregistrare (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    an INT NOT NULL,
    tip_registru VARCHAR(20) NOT NULL,
    directie VARCHAR(20) NOT NULL,
    numar INT NOT NULL,
    data_inregistrarii DATE NULL,
    descriere TEXT NULL,
    catre VARCHAR(255) NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_numere_inregistrare (an, tip_registru, directie, numar),
    KEY idx_numere_inregistrare_an (an),
    KEY idx_numere_inregistrare_tip (tip_registru, directie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO numere_inregistrare_ani (an) VALUES (2026);
