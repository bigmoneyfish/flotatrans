<?php
require __DIR__ . "/_common.php";

$id   = (int)($_GET['id'] ?? 0);
$task = task_load($conn, $id);

if (!$task || !task_can_access($task)) {
    header("Location: /flotatrans/Tasks/index");
    exit();
}

$statusuri  = task_statusuri();
$prioritati = task_prioritati();
$uid        = (int)$_SESSION['user']['id'];
$done       = $task['status'] === 'implementat';

/* Comentarii */
$stmt = $conn->prepare("
    SELECT c.*, u.name AS user_nume
    FROM tasks_comentarii c
    LEFT JOIN users u ON u.id = c.user_id
    WHERE c.task_id = ?
    ORDER BY c.created_at ASC
");
$stmt->bind_param('i', $id);
$stmt->execute();
$comentarii = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* Istoric */
$stmt = $conn->prepare("
    SELECT h.*, u.name AS user_nume
    FROM tasks_istoric h
    LEFT JOIN users u ON u.id = h.user_id
    WHERE h.task_id = ?
    ORDER BY h.created_at DESC
");
$stmt->bind_param('i', $id);
$stmt->execute();
$istoric = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task #<?= (int)$task['id'] ?> — Flotă Transport</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 max-w-4xl px-4" style="color:var(--text);">

    <a href="<?= $base ?>/Tasks/index" style="font-size:0.83rem;color:var(--text-muted);">← Înapoi la listă</a>

    <!-- Card principal -->
    <div class="mt-3 p-6 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);border-left:6px solid <?= $statusuri[$task['status']]['bg'] ?>;">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <h1 style="font-size:1.35rem;font-weight:700;line-height:1.3;margin:0;">
                    <?php if ($done): ?><span style="color:#16A34A;">✔</span><?php endif; ?>
                    #<?= (int)$task['id'] ?> · <?= htmlspecialchars($task['titlu']) ?>
                </h1>
                <div class="mt-2 flex items-center gap-2 flex-wrap">
                    <?= task_status_badge($task['status']) ?>
                    <?= task_prio_badge($task['prioritate']) ?>
                    <?= task_tags_html($task['etichete']) ?>
                </div>
            </div>
            <div class="flex gap-2 flex-shrink-0">
                <?php if (!$done): ?>
                <a href="<?= $base ?>/Tasks/status?id=<?= $id ?>&status=implementat"
                   onclick="return confirm('Marchezi acest task ca Implementat?')"
                   style="padding:8px 14px;border-radius:8px;background:#16A34A;color:#fff;font-weight:700;font-size:0.83rem;">✔ Implementat</a>
                <?php endif; ?>
                <a href="<?= $base ?>/Tasks/edit?id=<?= $id ?>"
                   style="padding:8px 14px;border-radius:8px;background:var(--accent);color:var(--btn-text);font-weight:700;font-size:0.83rem;">✏ Editează</a>
                <a href="<?= $base ?>/Tasks/delete?id=<?= $id ?>" onclick="return confirm('Sigur ștergi acest task?')"
                   style="padding:8px 14px;border-radius:8px;background:rgba(220,38,38,0.1);border:1px solid rgba(220,38,38,0.3);color:#DC2626;font-weight:700;font-size:0.83rem;">🗑</a>
            </div>
        </div>

        <?php if (trim((string)$task['descriere']) !== ''): ?>
        <div class="mt-4 p-4 rounded-lg" style="background:var(--body-bg);border:1px solid var(--card-border);font-size:0.9rem;white-space:pre-wrap;line-height:1.6;"><?= htmlspecialchars($task['descriere']) ?></div>
        <?php endif; ?>

        <div class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3" style="font-size:0.8rem;">
            <div><span style="color:var(--text-muted);">Creator</span><br><strong><?= htmlspecialchars($task['creator_nume'] ?? '—') ?></strong></div>
            <div><span style="color:var(--text-muted);">Responsabil</span><br><strong><?= htmlspecialchars($task['responsabil_nume'] ?? '—') ?></strong></div>
            <div><span style="color:var(--text-muted);">Creat</span><br><strong><?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></strong></div>
            <div><span style="color:var(--text-muted);">Actualizat</span><br><strong><?= date('d.m.Y H:i', strtotime($task['updated_at'])) ?></strong></div>
            <?php if ($task['data_implementare']): ?>
            <div><span style="color:var(--text-muted);">Implementat la</span><br><strong style="color:#16A34A;"><?= date('d.m.Y', strtotime($task['data_implementare'])) ?></strong></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Schimbare rapidă status -->
    <div class="mt-4 p-4 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);">
        <span style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Schimbă status:</span>
        <div class="mt-2 flex gap-2 flex-wrap">
            <?php foreach ($statusuri as $k => $s): if ($k === $task['status']) continue; ?>
            <a href="<?= $base ?>/Tasks/status?id=<?= $id ?>&status=<?= $k ?>"
               style="padding:5px 13px;border-radius:999px;font-size:0.78rem;font-weight:700;color:#fff;background:<?= $s['bg'] ?>;"><?= $s['label'] ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="mt-4 grid grid-cols-1 lg:grid-cols-2 gap-4">

        <!-- Comentarii -->
        <div class="p-5 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);">
            <h2 style="font-weight:700;font-size:1rem;margin-bottom:12px;">💬 Comentarii (<?= count($comentarii) ?>)</h2>

            <div class="space-y-3 mb-4" style="max-height:400px;overflow-y:auto;">
                <?php if (!$comentarii): ?>
                    <p style="font-size:0.83rem;color:var(--text-muted);">Niciun comentariu încă.</p>
                <?php endif; ?>
                <?php foreach ($comentarii as $c): ?>
                <div class="p-3 rounded-lg" style="background:var(--body-bg);border:1px solid var(--card-border);">
                    <div style="font-size:0.75rem;color:var(--text-muted);margin-bottom:3px;">
                        <strong style="color:var(--accent);"><?= htmlspecialchars($c['user_nume'] ?? '—') ?></strong>
                        · <?= date('d.m.Y H:i', strtotime($c['created_at'])) ?>
                    </div>
                    <div style="font-size:0.87rem;white-space:pre-wrap;line-height:1.5;"><?= htmlspecialchars($c['comentariu']) ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <form method="POST" action="<?= $base ?>/Tasks/comment_add">
                <input type="hidden" name="task_id" value="<?= $id ?>">
                <textarea name="comentariu" rows="3" required placeholder="Adaugă un comentariu sau o actualizare…"
                          class="w-full p-2.5 rounded mb-2" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.87rem;"></textarea>
                <button style="padding:8px 18px;border-radius:8px;background:var(--accent);color:var(--btn-text);font-weight:700;font-size:0.83rem;">Trimite</button>
            </form>
        </div>

        <!-- Istoric -->
        <div class="p-5 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);">
            <h2 style="font-weight:700;font-size:1rem;margin-bottom:12px;">🕓 Istoric modificări</h2>
            <div class="space-y-2" style="max-height:480px;overflow-y:auto;">
                <?php if (!$istoric): ?>
                    <p style="font-size:0.83rem;color:var(--text-muted);">Fără istoric.</p>
                <?php endif; ?>
                <?php foreach ($istoric as $h): ?>
                <div style="padding:8px 10px;border-left:3px solid var(--accent);background:var(--body-bg);border-radius:0 8px 8px 0;">
                    <div style="font-size:0.72rem;color:var(--text-muted);">
                        <?= date('d.m.Y H:i', strtotime($h['created_at'])) ?> · <?= htmlspecialchars($h['user_nume'] ?? '—') ?>
                    </div>
                    <div style="font-size:0.82rem;"><strong><?= htmlspecialchars($h['actiune']) ?></strong><?= $h['detalii'] ? ': ' . htmlspecialchars($h['detalii']) : '' ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php include "../../layout/footer.php"; ?>
</body>
</html>
