<?php
require __DIR__ . "/_common.php";

$id   = (int)($_GET['id'] ?? 0);
$task = task_load($conn, $id);

// Ștergerea e permisă doar creatorului sau adminului (responsabilul nu poate șterge)
$uid = (int)$_SESSION['user']['id'];
if (!$task || (!isAdmin() && (int)$task['creator_id'] !== $uid)) {
    header("Location: /flotatrans/Tasks/index");
    exit();
}

$stmt = $conn->prepare("DELETE FROM tasks_comentarii WHERE task_id = ?");
$stmt->bind_param('i', $id); $stmt->execute();

$stmt = $conn->prepare("DELETE FROM tasks_istoric WHERE task_id = ?");
$stmt->bind_param('i', $id); $stmt->execute();

$stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
$stmt->bind_param('i', $id); $stmt->execute();

addLog($conn, 'task_sters', "Task #{$id}: {$task['titlu']}");

header("Location: /flotatrans/Tasks/index?deleted=1");
exit();
