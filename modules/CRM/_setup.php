<?php
/**
 * Adaugă coloanele CRM pe tabela comenzi (safe, idempotent).
 * Se include la fiecare cerere a modulului CRM.
 */

function _crm_col($conn, string $col, string $def): void
{
    $r = $conn->query(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME   = 'comenzi'
           AND COLUMN_NAME  = '" . $conn->real_escape_string($col) . "'"
    );
    if ($r && $r->num_rows === 0) {
        $conn->query("ALTER TABLE `comenzi` ADD COLUMN `{$col}` {$def}");
    }
}

// Extinde enum-ul sursa să includă 'email'
$conn->query("ALTER TABLE `comenzi`
    MODIFY COLUMN `sursa` ENUM('manual','excel','email') NOT NULL DEFAULT 'manual'");

// Câmpuri email metadata
_crm_col($conn, 'email_uid',       "VARCHAR(255) DEFAULT NULL");
_crm_col($conn, 'email_from',      "VARCHAR(255) DEFAULT NULL");
_crm_col($conn, 'email_from_name', "VARCHAR(255) DEFAULT NULL");
_crm_col($conn, 'email_subject',  "TEXT DEFAULT NULL");
_crm_col($conn, 'email_body',     "MEDIUMTEXT DEFAULT NULL");
_crm_col($conn, 'attachment_path',"VARCHAR(500) DEFAULT NULL");
_crm_col($conn, 'email_date',     "DATETIME DEFAULT NULL");

// Câmpuri extrase de AI
_crm_col($conn, 'nr_comanda_client',  "VARCHAR(150) DEFAULT NULL");
_crm_col($conn, 'crm_loc_incarcare',  "VARCHAR(255) DEFAULT NULL");
_crm_col($conn, 'crm_loc_descarcare', "VARCHAR(255) DEFAULT NULL");
_crm_col($conn, 'crm_ora_incarcare',  "VARCHAR(50)  DEFAULT NULL");
_crm_col($conn, 'marfa',              "TEXT DEFAULT NULL");
_crm_col($conn, 'pret',               "DECIMAL(10,2) DEFAULT NULL");
_crm_col($conn, 'moneda',             "VARCHAR(10) DEFAULT NULL");

_crm_col($conn, 'cu_tva', "TINYINT(1) DEFAULT 0");

// Workflow CRM
_crm_col($conn, 'status_crm',             "ENUM('in_asteptare','confirmat','respins') DEFAULT 'in_asteptare'");
_crm_col($conn, 'confirmat_de',           "INT DEFAULT NULL");
_crm_col($conn, 'confirmat_la',           "DATETIME DEFAULT NULL");
_crm_col($conn, 'email_confirmare_trimis', "TINYINT(1) DEFAULT 0");
_crm_col($conn, 'respins_motiv',          "TEXT DEFAULT NULL");

// Director upload
if (!is_dir(CRM_UPLOAD_DIR)) {
    mkdir(CRM_UPLOAD_DIR, 0755, true);
}
