<?php
/**
 * Token Wialon — mutat din cod (era hardcodat în 6 fișiere) într-un rând de
 * configurare în DB, ca sursa să nu mai conțină secretul în clar (git etc.).
 * Tabela e deja seed-uită pe server cu tokenul funcțional; dacă rândul lipsește
 * vreodată, generează unul nou din Meniu → GPS → Wialon ("Genereaza token nou").
 */
function wialonGetToken(mysqli $conn): string {
    $conn->query("CREATE TABLE IF NOT EXISTS wialon_config (
        id         INT PRIMARY KEY DEFAULT 1,
        token      VARCHAR(200) NOT NULL DEFAULT '',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $conn->query("INSERT IGNORE INTO wialon_config (id, token) VALUES (1, '')");

    $row = $conn->query("SELECT token FROM wialon_config WHERE id=1")->fetch_assoc();
    return $row['token'] ?? '';
}

function wialonSetToken(mysqli $conn, string $token): void {
    $conn->query("CREATE TABLE IF NOT EXISTS wialon_config (
        id         INT PRIMARY KEY DEFAULT 1,
        token      VARCHAR(200) NOT NULL DEFAULT '',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $stmt = $conn->prepare("INSERT INTO wialon_config (id, token) VALUES (1, ?) ON DUPLICATE KEY UPDATE token=VALUES(token)");
    $stmt->bind_param("s", $token);
    $stmt->execute();
}
