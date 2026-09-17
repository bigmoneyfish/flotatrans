<?php
require __DIR__ . "/_common.php";

$task_id    = (int)($_POST['task_id'] ?? 0);
$comentariu = trim($_POST['comentariu'] ?? '');
$task       = task_load($conn, $task_id);

if (!$task || !task_can_access($task) || $comentariu === '') {
    header("Location: /flotatrans/Tasks/index");
    exit();
}

$uid  = (int)$_SESSION['user']['id'];
$stmt = $conn->prepare("INSERT INTO tasks_comentarii (task_id, user_id, comentariu) VALUES (?, ?, ?)");
$stmt->bind_param('iis', $task_id, $uid, $comentariu);
$stmt->execute();

// Comentariul contează ca activitate → actualizăm updated_at al taskului
$conn->query("UPDATE tasks SET updated_at = NOW() WHERE id = " . $task_id);

task_istoric($conn, $task_id, 'comentariu adăugat', mb_substr($comentariu, 0, 200));

header("Location: /flotatrans/Tasks/view?id={$task_id}");
exit();
