<?php
require __DIR__ . "/_common.php";

$uid        = (int)$_SESSION['user']['id'];
$statusuri  = task_statusuri();
$prioritati = task_prioritati();
$users      = task_users($conn);
$err        = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $titlu      = trim($_POST['titlu'] ?? '');
    $descriere  = trim($_POST['descriere'] ?? '');
    $prioritate = $_POST['prioritate'] ?? 'medie';
    $status     = $_POST['status'] ?? 'de_implementat';
    $etichete   = trim($_POST['etichete'] ?? '');
    $resp       = (int)($_POST['responsabil_id'] ?? 0);
    $respId     = ($resp > 0 && isset($users[$resp])) ? $resp : null;

    if ($titlu === '')                        $err = "Titlul este obligatoriu.";
    if (!isset($prioritati[$prioritate]))     $prioritate = 'medie';
    if (!isset($statusuri[$status]))          $status = 'de_implementat';

    if (!$err) {
        $dataImpl = $status === 'implementat' ? date('Y-m-d') : null;
        $stmt = $conn->prepare("
            INSERT INTO tasks (titlu, descriere, status, prioritate, creator_id, responsabil_id, etichete, data_implementare)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('ssssiiss', $titlu, $descriere, $status, $prioritate, $uid, $respId, $etichete, $dataImpl);
        $stmt->execute();
        $newId = $conn->insert_id;

        task_istoric($conn, $newId, 'creat', 'Task creat: ' . $titlu);
        addLog($conn, 'task_creat', "Task #{$newId}: {$titlu}");

        header("Location: /flotatrans/Tasks/index?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task nou — Flotă Transport</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-8 max-w-2xl px-4" style="color:var(--text);">

    <div class="p-6 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);">
        <h1 style="font-size:1.3rem;font-weight:700;margin-bottom:18px;">➕ Task / Propunere nouă</h1>

        <?php if ($err): ?>
            <div class="mb-4 p-3 rounded" style="background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);color:#DC2626;font-size:0.87rem;"><?= htmlspecialchars($err) ?></div>
        <?php endif; ?>

        <form method="POST">
            <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Titlu *</label>
            <input type="text" name="titlu" required maxlength="255" value="<?= htmlspecialchars($_POST['titlu'] ?? '') ?>"
                   class="w-full p-2.5 rounded mb-4" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">

            <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Descriere</label>
            <textarea name="descriere" rows="5"
                      class="w-full p-2.5 rounded mb-4" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);"><?= htmlspecialchars($_POST['descriere'] ?? '') ?></textarea>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Prioritate</label>
                    <select name="prioritate" class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                        <?php foreach ($prioritati as $k => $p): ?>
                            <option value="<?= $k ?>" <?= ($_POST['prioritate'] ?? 'medie') === $k ? 'selected' : '' ?>><?= $p['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Status inițial</label>
                    <select name="status" class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                        <?php foreach ($statusuri as $k => $s): ?>
                            <option value="<?= $k ?>" <?= ($_POST['status'] ?? 'de_implementat') === $k ? 'selected' : '' ?>><?= $s['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Responsabil (opțional)</label>
                    <select name="responsabil_id" class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                        <option value="0">— fără —</option>
                        <?php foreach ($users as $id => $nume): ?>
                            <option value="<?= $id ?>" <?= (int)($_POST['responsabil_id'] ?? 0) === $id ? 'selected' : '' ?>><?= htmlspecialchars($nume) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Etichete (separate prin virgulă)</label>
                    <input type="text" name="etichete" placeholder="ex: raport, urgent, UI" value="<?= htmlspecialchars($_POST['etichete'] ?? '') ?>"
                           class="w-full p-2.5 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);">
                </div>
            </div>

            <div class="flex gap-2">
                <button style="padding:10px 22px;border-radius:9px;background:var(--accent);color:var(--btn-text);font-weight:700;">Salvează</button>
                <a href="<?= $base ?>/Tasks/index" style="padding:10px 22px;border-radius:9px;border:1px solid var(--card-border);color:var(--text-muted);">Renunță</a>
            </div>
        </form>
    </div>
</div>

<?php include "../../layout/footer.php"; ?>
</body>
</html>
