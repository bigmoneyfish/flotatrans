<?php
// app/logs.php

// Dacă nu avem $conn, încărcăm conexiunea
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . "/db.php";
}

/**
 * addLog
 *  - $conn   = conexiune mysqli
 *  - $action = denumire acțiune ("Remorca adaugata", "User creat" etc.)
 *  - $details = detalii text
 */
if (!function_exists('addLog')) {
    function addLog($conn, $action, $details)
    {
        if (!isset($_SESSION)) {
            session_start();
        }

        $user_id = $_SESSION['user']['id'] ?? null;

        if (!$conn || !($conn instanceof mysqli)) {
            error_log("addLog ERROR: conexiune DB invalidă.");
            return false;
        }

        $stmt = $conn->prepare("
            INSERT INTO logs (user_id, actiune, detalii)
            VALUES (?, ?, ?)
        ");

        if (!$stmt) {
            error_log("addLog prepare error: " . $conn->error);
            return false;
        }

        $stmt->bind_param("iss", $user_id, $action, $details);
        return $stmt->execute();
    }
}
