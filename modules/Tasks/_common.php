<?php
/**
 * Tasks / To-Do — bootstrap comun: auth, schema (idempotent) și helpere.
 * Se include la începutul fiecărei pagini din modul.
 */
require_once __DIR__ . "/../../app/config.php";
require_once __DIR__ . "/../../app/auth.php";
require_once __DIR__ . "/../../app/db.php";
require_once __DIR__ . "/../../app/logs.php";
requireLogin();

$conn->set_charset('utf8mb4');

/* ─── Schema (safe, idempotent) ──────────────────────────────── */
$conn->query("CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titlu VARCHAR(255) NOT NULL,
    descriere TEXT NULL,
    status ENUM('de_implementat','in_analiza','in_lucru','implementat','respins') NOT NULL DEFAULT 'de_implementat',
    prioritate ENUM('scazuta','medie','ridicata','critica') NOT NULL DEFAULT 'medie',
    creator_id INT NOT NULL,
    responsabil_id INT NULL DEFAULT NULL,
    etichete VARCHAR(255) NULL DEFAULT NULL,
    data_implementare DATE NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_creator (creator_id),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS tasks_comentarii (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    user_id INT NOT NULL,
    comentariu TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_task (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS tasks_istoric (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    user_id INT NOT NULL,
    actiune VARCHAR(100) NOT NULL,
    detalii TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_task (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* ─── Constante de afișare ───────────────────────────────────── */

function task_statusuri(): array {
    return [
        'de_implementat' => ['label' => 'De implementat', 'bg' => '#64748B'],
        'in_analiza'     => ['label' => 'În analiză',     'bg' => '#2563EB'],
        'in_lucru'       => ['label' => 'În lucru',       'bg' => '#D97706'],
        'implementat'    => ['label' => 'Implementat',    'bg' => '#16A34A'],
        'respins'        => ['label' => 'Respins',        'bg' => '#DC2626'],
    ];
}

function task_prioritati(): array {
    return [
        'scazuta'  => ['label' => 'Scăzută',  'bg' => '#16A34A'],
        'medie'    => ['label' => 'Medie',    'bg' => '#2563EB'],
        'ridicata' => ['label' => 'Ridicată', 'bg' => '#D97706'],
        'critica'  => ['label' => 'Critică',  'bg' => '#DC2626'],
    ];
}

function task_badge(string $label, string $bg): string {
    return '<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:0.72rem;'
         . 'font-weight:700;letter-spacing:0.03em;color:#fff;background:' . $bg . ';white-space:nowrap;">'
         . htmlspecialchars($label) . '</span>';
}

function task_status_badge(?string $status): string {
    $s = task_statusuri()[$status] ?? ['label' => (string)$status, 'bg' => '#64748B'];
    return task_badge($s['label'], $s['bg']);
}

function task_prio_badge(?string $prio): string {
    $p = task_prioritati()[$prio] ?? ['label' => (string)$prio, 'bg' => '#64748B'];
    return task_badge($p['label'], $p['bg']);
}

function task_tags_html(?string $etichete): string {
    $out = '';
    foreach (array_filter(array_map('trim', explode(',', (string)$etichete))) as $tag) {
        $out .= '<span style="display:inline-block;padding:1px 8px;border-radius:6px;font-size:0.7rem;'
              . 'font-weight:600;background:var(--accent-faint);color:var(--accent);border:1px solid var(--accent-glow);'
              . 'margin:1px 2px 1px 0;">#' . htmlspecialchars($tag) . '</span>';
    }
    return $out;
}

/* ─── Permisiuni & date ──────────────────────────────────────── */

/** Task vizibil/gestionabil de userul curent: admin — toate; altfel doar create de el sau unde e responsabil. */
function task_can_access(array $task): bool {
    if (isAdmin()) return true;
    $uid = (int)($_SESSION['user']['id'] ?? 0);
    return (int)$task['creator_id'] === $uid || (int)($task['responsabil_id'] ?? 0) === $uid;
}

/** Încarcă un task cu numele creatorului/responsabilului sau null. */
function task_load(mysqli $conn, int $id): ?array {
    $stmt = $conn->prepare("
        SELECT t.*, uc.name AS creator_nume, ur.name AS responsabil_nume
        FROM tasks t
        LEFT JOIN users uc ON uc.id = t.creator_id
        LEFT JOIN users ur ON ur.id = t.responsabil_id
        WHERE t.id = ? LIMIT 1
    ");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $task = $stmt->get_result()->fetch_assoc();
    return $task ?: null;
}

/** Scrie o intrare în istoricul taskului. */
function task_istoric(mysqli $conn, int $task_id, string $actiune, string $detalii = ''): void {
    $uid = (int)($_SESSION['user']['id'] ?? 0);
    $stmt = $conn->prepare("INSERT INTO tasks_istoric (task_id, user_id, actiune, detalii) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('iiss', $task_id, $uid, $actiune, $detalii);
    $stmt->execute();
}

/** Utilizatorii activi (pentru dropdown-ul Responsabil / filtrul Creator). */
function task_users(mysqli $conn): array {
    $out = [];
    $res = $conn->query("SELECT id, name FROM users WHERE active = 1 ORDER BY name");
    while ($res && ($r = $res->fetch_assoc())) $out[(int)$r['id']] = $r['name'];
    return $out;
}
