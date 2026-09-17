<?php
require __DIR__ . "/_common.php";

$isAdmin = isAdmin();
$uid     = (int)$_SESSION['user']['id'];
$base    = "/flotatrans";

$statusuri  = task_statusuri();
$prioritati = task_prioritati();
$users      = task_users($conn);

/* ─── Filtre ─────────────────────────────────────────────────── */
$f_status  = $_GET['status']     ?? 'all';
$f_prio    = $_GET['prioritate'] ?? 'all';
$f_creator = $_GET['creator']    ?? 'all';
$f_q       = trim($_GET['q'] ?? '');
$f_start   = $_GET['data_start'] ?? '';
$f_end     = $_GET['data_end']   ?? '';
$sort      = $_GET['sort']       ?? 'recent';
$viewMode  = ($_GET['view'] ?? 'list') === 'kanban' ? 'kanban' : 'list';

$where  = [];
$params = [];
$types  = '';

if (!$isAdmin) {
    $where[] = "(t.creator_id = ? OR t.responsabil_id = ?)";
    $params[] = $uid; $params[] = $uid; $types .= 'ii';
}
if (isset($statusuri[$f_status]))   { $where[] = "t.status = ?";     $params[] = $f_status; $types .= 's'; }
if (isset($prioritati[$f_prio]))    { $where[] = "t.prioritate = ?"; $params[] = $f_prio;   $types .= 's'; }
if ($isAdmin && $f_creator !== 'all' && ctype_digit((string)$f_creator)) {
    $where[] = "t.creator_id = ?"; $params[] = (int)$f_creator; $types .= 'i';
}
if ($f_q !== '') {
    $where[] = "(t.titlu LIKE ? OR t.descriere LIKE ? OR t.etichete LIKE ?)";
    $like = '%' . $f_q . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $types .= 'sss';
}
if ($f_start !== '') { $where[] = "DATE(t.created_at) >= ?"; $params[] = $f_start; $types .= 's'; }
if ($f_end   !== '') { $where[] = "DATE(t.created_at) <= ?"; $params[] = $f_end;   $types .= 's'; }

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$orderMap = [
    'recent'     => "t.updated_at DESC",
    'vechi'      => "t.created_at ASC",
    'prioritate' => "FIELD(t.prioritate,'critica','ridicata','medie','scazuta'), t.updated_at DESC",
    'status'     => "FIELD(t.status,'in_lucru','in_analiza','de_implementat','implementat','respins'), t.updated_at DESC",
];
$orderSql = $orderMap[$sort] ?? $orderMap['recent'];

$sql = "
    SELECT t.*, uc.name AS creator_nume, ur.name AS responsabil_nume,
           (SELECT COUNT(*) FROM tasks_comentarii c WHERE c.task_id = t.id) AS nr_comentarii
    FROM tasks t
    LEFT JOIN users uc ON uc.id = t.creator_id
    LEFT JOIN users ur ON ur.id = t.responsabil_id
    $whereSql
    ORDER BY $orderSql
";
$stmt = $conn->prepare($sql);
if ($types !== '') $stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$tasks = [];
$byStatus = array_fill_keys(array_keys($statusuri), []);
while ($r = $res->fetch_assoc()) {
    $tasks[] = $r;
    $byStatus[$r['status']][] = $r;
}

/* Query string fără parametrul view (pt. comutare listă/kanban) */
$qsBase = $_GET; unset($qsBase['view']);
$qsList   = http_build_query(array_merge($qsBase, ['view' => 'list']));
$qsKanban = http_build_query(array_merge($qsBase, ['view' => 'kanban']));
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task-uri — Flotă Transport</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 max-w-7xl px-4 sm:px-6" style="color:var(--text);">

    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 style="font-size:1.5rem;font-weight:700;margin:0;">✅ Task-uri &amp; Propuneri</h1>
            <p style="font-size:0.82rem;color:var(--text-muted);margin:2px 0 0;">
                <?= $isAdmin ? 'Toate task-urile din sistem' : 'Task-urile tale (create de tine sau unde ești responsabil)' ?>
            </p>
        </div>
        <div class="flex gap-2">
            <a href="?<?= htmlspecialchars($qsList) ?>"
               style="padding:8px 14px;border-radius:8px;font-size:0.85rem;font-weight:600;<?= $viewMode==='list' ? 'background:var(--accent);color:var(--btn-text);' : 'background:var(--card-bg);border:1px solid var(--card-border);color:var(--text);' ?>">☰ Listă</a>
            <a href="?<?= htmlspecialchars($qsKanban) ?>"
               style="padding:8px 14px;border-radius:8px;font-size:0.85rem;font-weight:600;<?= $viewMode==='kanban' ? 'background:var(--accent);color:var(--btn-text);' : 'background:var(--card-bg);border:1px solid var(--card-border);color:var(--text);' ?>">▦ Kanban</a>
            <a href="<?= $base ?>/Tasks/add"
               style="padding:8px 16px;border-radius:8px;font-size:0.85rem;font-weight:700;background:var(--accent);color:var(--btn-text);">+ Task nou</a>
        </div>
    </div>

    <?php if (isset($_GET['added'])): ?>
        <div class="mb-4 p-3 rounded" style="background:rgba(22,163,74,0.1);border:1px solid rgba(22,163,74,0.3);color:#16A34A;font-size:0.87rem;">✓ Task creat cu succes.</div>
    <?php elseif (isset($_GET['deleted'])): ?>
        <div class="mb-4 p-3 rounded" style="background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);color:#DC2626;font-size:0.87rem;">Task șters.</div>
    <?php endif; ?>

    <!-- Filtre -->
    <form method="GET" class="mb-5 p-4 rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);">
        <input type="hidden" name="view" value="<?= $viewMode ?>">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="col-span-2">
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Căutare</label>
                <input type="text" name="q" value="<?= htmlspecialchars($f_q) ?>" placeholder="titlu, descriere, etichetă…"
                       class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
            </div>
            <div>
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Status</label>
                <select name="status" class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
                    <option value="all">Toate</option>
                    <?php foreach ($statusuri as $k => $s): ?>
                        <option value="<?= $k ?>" <?= $f_status === $k ? 'selected' : '' ?>><?= $s['label'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Prioritate</label>
                <select name="prioritate" class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
                    <option value="all">Toate</option>
                    <?php foreach ($prioritati as $k => $p): ?>
                        <option value="<?= $k ?>" <?= $f_prio === $k ? 'selected' : '' ?>><?= $p['label'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($isAdmin): ?>
            <div>
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Creator</label>
                <select name="creator" class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
                    <option value="all">Toți</option>
                    <?php foreach ($users as $id => $nume): ?>
                        <option value="<?= $id ?>" <?= (string)$f_creator === (string)$id ? 'selected' : '' ?>><?= htmlspecialchars($nume) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div>
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Sortare</label>
                <select name="sort" class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
                    <option value="recent"     <?= $sort==='recent' ? 'selected':'' ?>>Recente</option>
                    <option value="vechi"      <?= $sort==='vechi' ? 'selected':'' ?>>Vechi</option>
                    <option value="prioritate" <?= $sort==='prioritate' ? 'selected':'' ?>>Prioritate</option>
                    <option value="status"     <?= $sort==='status' ? 'selected':'' ?>>Status</option>
                </select>
            </div>
            <div>
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">De la</label>
                <input type="date" name="data_start" value="<?= htmlspecialchars($f_start) ?>"
                       class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
            </div>
            <div>
                <label style="font-size:0.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Până la</label>
                <input type="date" name="data_end" value="<?= htmlspecialchars($f_end) ?>"
                       class="w-full p-2 rounded" style="background:var(--body-bg);border:1px solid var(--card-border);color:var(--text);font-size:0.85rem;">
            </div>
        </div>
        <div class="mt-3 flex gap-2">
            <button style="padding:7px 16px;border-radius:8px;background:var(--accent);color:var(--btn-text);font-weight:700;font-size:0.83rem;">Filtrează</button>
            <a href="<?= $base ?>/Tasks/index?view=<?= $viewMode ?>" style="padding:7px 16px;border-radius:8px;border:1px solid var(--card-border);color:var(--text-muted);font-size:0.83rem;">Resetează</a>
        </div>
    </form>

<?php if ($viewMode === 'list'): ?>

    <!-- ═══ LISTĂ ═══ -->
    <?php if (!$tasks): ?>
        <div class="p-10 text-center rounded-xl" style="background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-muted);">
            Niciun task găsit. <a href="<?= $base ?>/Tasks/add" style="color:var(--accent);font-weight:700;">Creează primul task →</a>
        </div>
    <?php endif; ?>

    <div class="space-y-3">
        <?php foreach ($tasks as $t):
            $done     = $t['status'] === 'implementat';
            $rejected = $t['status'] === 'respins';
            $borderCol = $statusuri[$t['status']]['bg'] ?? 'var(--card-border)';
        ?>
        <a href="<?= $base ?>/Tasks/view?id=<?= (int)$t['id'] ?>" class="block p-4 rounded-xl transition hover:shadow-md"
           style="background:var(--card-bg);border:1px solid var(--card-border);border-left:5px solid <?= $borderCol ?>;<?= $done ? 'opacity:0.75;' : '' ?><?= $rejected ? 'opacity:0.55;' : '' ?>">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <?php if ($done): ?><span style="color:#16A34A;font-size:1.05rem;">✔</span><?php endif; ?>
                        <span style="font-weight:700;font-size:1rem;<?= $rejected ? 'text-decoration:line-through;' : '' ?>">
                            #<?= (int)$t['id'] ?> · <?= htmlspecialchars($t['titlu']) ?>
                        </span>
                        <?= task_status_badge($t['status']) ?>
                        <?= task_prio_badge($t['prioritate']) ?>
                    </div>
                    <?php if (trim((string)$t['descriere']) !== ''): ?>
                    <div style="font-size:0.83rem;color:var(--text-muted);margin-top:4px;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;">
                        <?= htmlspecialchars(mb_substr($t['descriere'], 0, 220)) ?><?= mb_strlen($t['descriere']) > 220 ? '…' : '' ?>
                    </div>
                    <?php endif; ?>
                    <div class="mt-2"><?= task_tags_html($t['etichete']) ?></div>
                </div>
                <div style="text-align:right;font-size:0.75rem;color:var(--text-muted);flex-shrink:0;">
                    <div>👤 <?= htmlspecialchars($t['creator_nume'] ?? '—') ?></div>
                    <?php if ($t['responsabil_nume']): ?><div>🎯 <?= htmlspecialchars($t['responsabil_nume']) ?></div><?php endif; ?>
                    <div>🕓 <?= date('d.m.Y H:i', strtotime($t['updated_at'])) ?></div>
                    <?php if ($t['nr_comentarii'] > 0): ?><div>💬 <?= (int)$t['nr_comentarii'] ?> comentarii</div><?php endif; ?>
                    <?php if ($done && $t['data_implementare']): ?><div style="color:#16A34A;font-weight:700;">Implementat: <?= date('d.m.Y', strtotime($t['data_implementare'])) ?></div><?php endif; ?>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

<?php else: ?>

    <!-- ═══ KANBAN ═══ -->
    <div class="overflow-x-auto pb-4">
        <div class="flex gap-4" style="min-width:1100px;">
            <?php foreach ($statusuri as $sk => $sm): ?>
            <div class="flex-1 rounded-xl kanban-col" data-status="<?= $sk ?>"
                 style="background:var(--card-bg);border:1px solid var(--card-border);min-width:210px;display:flex;flex-direction:column;max-height:75vh;">
                <div style="padding:10px 12px;border-bottom:3px solid <?= $sm['bg'] ?>;display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-weight:700;font-size:0.82rem;text-transform:uppercase;letter-spacing:0.04em;"><?= $sm['label'] ?></span>
                    <span style="font-size:0.75rem;font-weight:700;background:<?= $sm['bg'] ?>;color:#fff;border-radius:999px;padding:1px 8px;"><?= count($byStatus[$sk]) ?></span>
                </div>
                <div class="kanban-drop" style="padding:10px;overflow-y:auto;flex:1;min-height:80px;">
                    <?php foreach ($byStatus[$sk] as $t): ?>
                    <div class="kanban-card" draggable="true" data-id="<?= (int)$t['id'] ?>"
                         onclick="location.href='<?= $base ?>/Tasks/view?id=<?= (int)$t['id'] ?>'"
                         style="cursor:grab;background:var(--body-bg);border:1px solid var(--card-border);border-radius:10px;padding:10px;margin-bottom:8px;<?= $sk==='implementat' ? 'border-left:4px solid #16A34A;' : '' ?>">
                        <div style="font-weight:600;font-size:0.85rem;line-height:1.3;">#<?= (int)$t['id'] ?> <?= htmlspecialchars($t['titlu']) ?></div>
                        <div class="mt-1 flex items-center gap-1 flex-wrap">
                            <?= task_prio_badge($t['prioritate']) ?>
                            <?php if ($t['nr_comentarii'] > 0): ?><span style="font-size:0.7rem;color:var(--text-muted);">💬<?= (int)$t['nr_comentarii'] ?></span><?php endif; ?>
                        </div>
                        <div style="font-size:0.68rem;color:var(--text-muted);margin-top:5px;">
                            👤 <?= htmlspecialchars($t['creator_nume'] ?? '—') ?> · <?= date('d.m', strtotime($t['created_at'])) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
    // Drag & drop între coloane → actualizează statusul via status.php
    let dragged = null;
    document.querySelectorAll('.kanban-card').forEach(card => {
        card.addEventListener('dragstart', () => { dragged = card; card.style.opacity = '0.4'; });
        card.addEventListener('dragend',   () => { card.style.opacity = ''; });
    });
    document.querySelectorAll('.kanban-col').forEach(col => {
        col.addEventListener('dragover', e => { e.preventDefault(); col.style.outline = '2px dashed var(--accent)'; });
        col.addEventListener('dragleave', () => { col.style.outline = ''; });
        col.addEventListener('drop', e => {
            e.preventDefault();
            col.style.outline = '';
            if (!dragged) return;
            const id = dragged.dataset.id, status = col.dataset.status;
            fetch('<?= $base ?>/Tasks/status?id=' + id + '&status=' + status + '&ajax=1')
                .then(r => r.json())
                .then(j => { if (j.ok) location.reload(); else alert(j.error || 'Eroare la actualizare'); })
                .catch(() => alert('Eroare de rețea'));
        });
    });
    </script>

<?php endif; ?>

</div>

<?php include "../../layout/footer.php"; ?>
</body>
</html>
