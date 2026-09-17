<?php
require __DIR__ . "/_common.php";

$id     = (int)($_GET['id'] ?? 0);
$status = $_GET['status'] ?? '';
$ajax   = isset($_GET['ajax']);

$statusuri = task_statusuri();
$task      = task_load($conn, $id);

function status_out(bool $ok, string $error = '', int $id = 0): void {
    global $ajax;
    if ($ajax) {
        header('Content-Type: application/json');
        echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'error' => $error]);
    } else {
        header("Location: " . ($id > 0 ? "/flotatrans/Tasks/view?id={$id}" : "/flotatrans/Tasks/index"));
    }
    exit();
}

if (!$task || !task_can_access($task)) status_out(false, 'Task inexistent sau fără acces');
if (!isset($statusuri[$status]))       status_out(false, 'Status invalid', $id);
if ($status === $task['status'])       status_out(true, '', $id);

$dataImpl = $status === 'implementat' ? date('Y-m-d') : null;

$stmt = $conn->prepare("UPDATE tasks SET status = ?, data_implementare = ? WHERE id = ?");
$stmt->bind_param('ssi', $status, $dataImpl, $id);
$ok = $stmt->execute();

if ($ok) {
    $detalii = "status: {$statusuri[$task['status']]['label']} → {$statusuri[$status]['label']}";
    task_istoric($conn, $id, 'status schimbat', $detalii);
    addLog($conn, 'task_status', "Task #{$id}: {$detalii}");
}

status_out($ok, $ok ? '' : 'Eroare DB', $id);
