<?php
require "../../app/config.php";
require "../../app/auth.php";
requireRole("admin");
require "../../app/db.php";
require_once "../../app/logs.php";

$id = $_GET['id'] ?? 0;
$id = intval($id);

// Nu permite ștergerea contului propriu
if ($id == $_SESSION['user']['id']) {
    header("Location: /flotatrans/modules/Admin/settings?error=Nu poți șterge propriul cont");
    exit();
}

// Verificăm dacă userul există
$stmt = $conn->prepare("SELECT id, name, role FROM users WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    header("Location: /flotatrans/modules/Admin/settings?error=Utilizator inexistent");
    exit();
}

// Dacă userul este admin, verificăm dacă există minim încă un admin
if ($user['role'] === 'admin') {

    $chk = $conn->query("SELECT COUNT(*) AS nr FROM users WHERE role='admin' AND active=1");
    $admins = $chk->fetch_assoc()['nr'];

    if ($admins <= 1) {
        header("Location: /flotatrans/modules/Admin/settings?error=Nu poți șterge ultimul admin activ");
        exit();
    }
}

// Ștergere utilizator
$stmt = $conn->prepare("DELETE FROM users WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

// Log acțiune
addLog($conn, "user_delete", "Adminul a șters utilizatorul '{$user['name']}' (ID: $id).");

header("Location: /flotatrans/modules/Admin/settings?success=Utilizator șters");
exit();
