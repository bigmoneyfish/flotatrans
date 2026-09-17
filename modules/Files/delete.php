<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$userRole    = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($userRole === 'admin');
$isSecretary = ($userRole === 'secretar');

// Doar admin și secretar pot șterge
if (!$isAdmin && !$isSecretary) {
    http_response_code(403);
    exit('Acces interzis');
}

$id          = intval($_GET['id']);
$type        = $_GET['type'];
$entitate_id = intval($_GET['entitate_id']);

$st = $conn->prepare("SELECT * FROM files_uploads WHERE id=? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$file = $st->get_result()->fetch_assoc();

if (!$file) die("Fișier inexistent.");

// Secretarul poate șterge doar documente din ultimele 7 zile
if ($isSecretary && !$isAdmin) {
    $upload_ts = strtotime($file['upload_at']);
    $days_old  = (time() - $upload_ts) / 86400;
    if ($days_old > 7) {
        http_response_code(403);
        exit('Acces interzis: poți șterge doar documente din ultimele 7 zile.');
    }
}

$path = "../../uploads/$type/" . $file['fisier'];
if (file_exists($path)) unlink($path);

$conn->query("DELETE FROM files_uploads WHERE id=$id");

addLog($conn, "Fișier șters", "ID: $id, Entitate: $type, Rol: $userRole");

$cat = $_GET['cat'] ?? '';
$catUrl = $cat !== '' ? "&cat=" . urlencode($cat) : '';
header("Location: /flotatrans/Files?type=$type&id=$entitate_id{$catUrl}&deleted=1");
exit();
