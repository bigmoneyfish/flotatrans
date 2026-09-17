<?php
require __DIR__ . "/_common.php";

$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$task = task_load($conn, $id);

if (!$task || !task_can_access($task)) {
    header("Location: /flotatrans/Tasks/index");
    exit();
}

$statusuri  = task_statusuri();
$prioritati = task_prioritati();
$users      = task_users($conn);
$err        = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $titlu      = trim($_POST['titlu'] ?? '');
    $descriere  = trim($_POST['descriere'] ?? '');
    $prioritate = $_POST['prioritate'] ?? $task['prioritate'];
    $status     = $_POST['status'] ?? $task['status'];
    $etichete   = trim($_POST['etichete'] ?? '');
    $resp       = (int)($_POST['responsabil_id'] ?? 0);
    $respId     = ($resp > 0 && isset($users[$resp])) ? $resp : null;

    if ($titlu === '')                    $err = "Titlul este obligatoriu.";
    if (!isset($prioritati[$prioritate])) $prioritate = $task['prioritate'];
    if (!isset($statusuri[$status]))      $status = $task['status'];

    if (!$err) {
        // Data implementării: setată automat la trecerea în "implementat", golită la ieșire
        $dataImpl = $task['data_implementare'];
        if ($status === 'implementat' && $task['status'] !== 'implementat') $dataImpl = date('Y-m-d');
        if ($status !== 'implementat') $dataImpl = null;

        // Istoric: consemnăm doar câmpurile care s-au schimbat efectiv
        $schimbari = [];
        if ($titlu !== $task['titlu'])                    $schimbari[] = "titlu: „{$task['titlu']}” → „{$titlu}”";
        if ($descriere !== (string)$task['descriere'])    $schimbari[] = "descriere actualizată";
        if ($status !== $task['status'])                  $schimbari[] = "status: {$statusuri[$task['status']]['label']} → {$statusuri[$status]['label']}";
        if ($prioritate !== $task['prioritate'])          $schimbari[] = "prioritate: {$prioritati[$task['prioritate']]['label']} → {$prioritati[$prioritate]['label']}";
        if ($etichete !== (string)$task['etichete'])      $schimbari[] = "etichete: „{$task['etichete']}” → „{$etichete}”";
        if ($respId !== ($task['responsabil_id'] !== null ? (int)$task['responsabil_id'] : null)) {
            $vechi = $task['responsabil_nume'] ?? '—';
            $nou   = $respId ? ($users[$respId] ?? '—') : '—';
            $schimbari[] = "responsabil: {$vechi} → {$nou}";
        }

        $stmt = $conn->prepare("
            UPDATE tasks
            SET titlu = ?, descriere = ?, status = ?, prioritate = ?, responsabil_id = ?, etichete = ?, data_implementare = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ssssissi', $titlu, $descriere, $status, $prioritate, $respId, $etichete, $dataImpl, $id);
        $stmt->execute();

        if ($schimbari) {
            task_istoric($conn, $id, 'modificat', implode('; ', $schimbari));
            addLog($conn, 'task_modificat', "Task #{$id}: " . implode('; ', $schimbari));
        }

        header("Location: /flotatrans/Tasks/view?id={$id}");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editare task #<?= (int)$task['id'] ?> — Flotă Transport</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-8 max-w-2xl px-4" style="color:var(--text);">

    <div class="p-6 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);">
        <h1 style="font-size:1.3rem;font-weight:700;margin-bottom:18px;">✏ Editare task #<?= (int)$task['id'] ?></h1>

        <?php if ($err): ?>
            <div class="mb-4 p-3 rounded" style="background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);color:#DC2626;font-size:0.87rem;"><?= htmlspecialchars($err) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="id" value="<?= (int)$task['id'] ?>">

            <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Titlu *</label>
            <input type="text" name="titlu" required maxlength="255" value="<?= htmlspecialchars($_POST['titlu'] ?? $task['titlu']) ?>"
                   class="w-full p-2.5 rounded mb-4" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">

            <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Descriere</label>
            <textarea name="descriere" rows="5"
                      class="w-full p-2.5 rounded mb-4" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);"><?= htmlspecialchars($_POST['descriere'] ?? $task['descriere']) ?></textarea>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Status</label>
                    <select name="status" class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                        <?php foreach ($statusuri as $k => $s): ?>
                            <option value="<?= $k ?>" <?= ($_POST['status'] ?? $task['status']) === $k ? 'selected' : '' ?>><?= $s['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Prioritate</label>
                    <select name="prioritate" class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                        <?php foreach ($prioritati as $k => $p): ?>
                            <option value="<?= $k ?>" <?= ($_POST['prioritate'] ?? $task['prioritate']) === $k ? 'selected' : '' ?>><?= $p['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Responsabil (opțional)</label>
                    <select name="responsabil_id" class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                        <option value="0">— fără —</option>
                        <?php $selResp = (int)($_POST['responsabil_id'] ?? $task['responsabil_id'] ?? 0); ?>
                        <?php foreach ($users as $uid2 => $nume): ?>
                            <option value="<?= $uid2 ?>" <?= $selResp === $uid2 ? 'selected' : '' ?>><?= htmlspecialchars($nume) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Etichete (separate prin virgulă)</label>
                    <input type="text" name="etichete" value="<?= htmlspecialchars($_POST['etichete'] ?? $task['etichete'] ?? '') ?>"
                           class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                </div>
            </div>

            <div class="flex gap-2">
                <button style="padding:10px 22px;border-radius:9px;background:var(--accent);color:var(--btn-text);font-weight:700;">Salvează modificările</button>
                <a href="<?= $base ?>/Tasks/view?id=<?= (int)$task['id'] ?>" style="padding:10px 22px;border-radius:9px;border:1px solid var(--card-border);color:var(--text-muted);">Renunță</a>
            </div>
        </form>
    </div>
</div>

<?php include "../../layout/footer.php"; ?>
</body>
</html>
