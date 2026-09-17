<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

function ni_is_admin() {
    return (($_SESSION['user']['role'] ?? '') === 'admin');
}

function ni_require_admin() {
    if (!ni_is_admin()) {
        http_response_code(403);
        die("Acces permis doar administratorului.");
    }
}

ni_require_admin();

function ni_h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function ni_url($file = 'index.php', $params = []) {
    $cleanFile = preg_replace('/\.php$/', '', (string)$file);
    $url = "/flotatrans/NumereInregistrare/" . $cleanFile;
    if ($params) {
        $url .= '?' . http_build_query($params);
    }
    return $url;
}

function ni_ranges() {
    return [
        'personal' => [
            'label' => 'PERSONAL',
            'title' => 'Numere personal',
            'intrare' => ['label' => 'Intrare', 'title' => 'Numere intrare "personal"', 'start' => 1, 'end' => 200],
            'iesire'  => ['label' => 'Ieșire',  'title' => 'Numere ieșire "personal"',  'start' => 201, 'end' => 500],
        ],
        'normal' => [
            'label' => 'NORMAL',
            'title' => 'Numere normale',
            'intrare' => ['label' => 'Intrare', 'title' => 'Numere intrare', 'start' => 501, 'end' => 700],
            'iesire'  => ['label' => 'Ieșire',  'title' => 'Numere ieșire',  'start' => 701, 'end' => 900],
        ],
    ];
}

function ni_sheet_label($foaie) {
    $ranges = ni_ranges();
    return $ranges[$foaie]['label'] ?? strtoupper($foaie);
}

function ni_direction_label($directie) {
    return $directie === 'iesire' ? 'Ieșire' : 'Intrare';
}

function ni_range_for($foaie, $directie) {
    $ranges = ni_ranges();
    if (!isset($ranges[$foaie][$directie])) {
        return null;
    }
    return $ranges[$foaie][$directie];
}

function ni_valid_number($foaie, $directie, $numar) {
    $range = ni_range_for($foaie, $directie);
    if (!$range) {
        return false;
    }
    return $numar >= $range['start'] && $numar <= $range['end'];
}

function ni_format_date($date) {
    if (!$date || $date === '0000-00-00') {
        return '';
    }
    $ts = strtotime($date);
    return $ts ? date('d.m.Y', $ts) : $date;
}

function ni_ensure_schema($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS numere_inregistrare_ani (
        an INT NOT NULL PRIMARY KEY,
        creat_de INT NULL,
        creat_la DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS numere_inregistrare (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $res = $conn->query("SELECT COUNT(*) AS c FROM numere_inregistrare_ani");
    $row = $res ? $res->fetch_assoc() : ['c' => 0];
    if ((int)($row['c'] ?? 0) === 0) {
        $uid = (int)($_SESSION['user']['id'] ?? 0);
        $stmt = $conn->prepare("INSERT IGNORE INTO numere_inregistrare_ani (an, creat_de) VALUES (?, ?)");
        $an = 2026;
        $stmt->bind_param('ii', $an, $uid);
        $stmt->execute();
    }
}

function ni_get_years($conn) {
    $years = [];
    $res = $conn->query("SELECT an FROM numere_inregistrare_ani ORDER BY an DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $years[] = (int)$row['an'];
        }
    }
    return $years;
}

function ni_default_year($conn) {
    $years = ni_get_years($conn);
    if ($years) {
        return max($years);
    }
    return 2026;
}

function ni_selected_year($conn) {
    $year = isset($_GET['an']) ? (int)$_GET['an'] : ni_default_year($conn);
    if ($year < 2000 || $year > 2100) {
        $year = ni_default_year($conn);
    }
    return $year;
}

function ni_insert_year_if_missing($conn, $year) {
    $uid = (int)($_SESSION['user']['id'] ?? 0);
    $stmt = $conn->prepare("INSERT IGNORE INTO numere_inregistrare_ani (an, creat_de) VALUES (?, ?)");
    $stmt->bind_param('ii', $year, $uid);
    return $stmt->execute();
}

ni_ensure_schema($conn);
?>
