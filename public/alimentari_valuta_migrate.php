<?php
require "../app/config.php";
require "../app/auth.php";
require "../app/db.php";
requireRole("admin");

$log = [];

function runSql(mysqli $conn, string $sql, string $label): string {
    if ($conn->query($sql)) {
        return "✅ $label";
    }
    $err = $conn->error;
    // Ignore "Duplicate column" errors (migration already applied)
    if (str_contains($err, 'Duplicate column')) {
        return "⏭ $label (coloană deja existentă)";
    }
    return "❌ $label — $err";
}

// ── 1. Tabel cache cursuri BNR ─────────────────────────────────────────────
$log[] = runSql($conn, "
    CREATE TABLE IF NOT EXISTS bnr_cursuri (
        data DATE PRIMARY KEY,
        eur  DECIMAL(10,4) NULL COMMENT '1 EUR in RON',
        huf  DECIMAL(10,6) NULL COMMENT '1 HUF in RON (BNR rate / 100)'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
", "Creare tabel bnr_cursuri");

// ── Helper: adaugă coloană dacă nu există ─────────────────────────────────
function addColumnIfMissing(mysqli $conn, string $table, string $col, string $def, string &$logRef): void {
    $r = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if ($r && $r->num_rows === 0) {
        $ok = $conn->query("ALTER TABLE `$table` ADD COLUMN `$col` $def");
        $logRef .= $ok ? "✅ $table.$col adăugat\n" : "❌ $table.$col — {$conn->error}\n";
    } else {
        $logRef .= "⏭ $table.$col există deja\n";
    }
}

$colLog = '';
foreach (['alimentari_carburant', 'alimentari_adblue', 'alimentari_remorci'] as $tbl) {
    addColumnIfMissing($conn, $tbl, 'valuta',    "VARCHAR(3) NOT NULL DEFAULT 'RON'",   $colLog);
    addColumnIfMissing($conn, $tbl, 'curs_bnr',  "DECIMAL(10,4) NOT NULL DEFAULT 1.0000", $colLog);
    addColumnIfMissing($conn, $tbl, 'total_ron', "DECIMAL(10,2) NULL",                  $colLog);
}
$log[] = $colLog;

// ── 2. Setează valori implicite pentru înregistrările existente ────────────

// alimentari_carburant
$log[] = runSql($conn, "
    UPDATE alimentari_carburant
    SET valuta   = 'RON',
        curs_bnr = 1.0000,
        total_ron = IF(are_tva = 1 AND total_cu_tva IS NOT NULL AND total_cu_tva > 0,
                       total_cu_tva,
                       litri * pret_litru)
    WHERE valuta IS NULL OR valuta = '' OR total_ron IS NULL
", "Actualizare alimentari_carburant (RON default)");

// alimentari_adblue
$log[] = runSql($conn, "
    UPDATE alimentari_adblue
    SET valuta   = 'RON',
        curs_bnr = 1.0000,
        total_ron = IF(are_tva = 1 AND total_cu_tva IS NOT NULL AND total_cu_tva > 0,
                       total_cu_tva,
                       litri * pret_litru)
    WHERE valuta IS NULL OR valuta = '' OR total_ron IS NULL
", "Actualizare alimentari_adblue (RON default)");

// alimentari_remorci
$log[] = runSql($conn, "
    UPDATE alimentari_remorci
    SET valuta   = 'RON',
        curs_bnr = 1.0000,
        total_ron = IF(are_tva = 1 AND total_cu_tva IS NOT NULL AND total_cu_tva > 0,
                       total_cu_tva,
                       cantitate * pret)
    WHERE valuta IS NULL OR valuta = '' OR total_ron IS NULL
", "Actualizare alimentari_remorci (RON default)");

?><!DOCTYPE html>
<html>
<head><title>Migrare Valută Alimentări</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 p-10">
<div class="max-w-2xl mx-auto bg-white rounded-lg shadow p-6">
    <h1 class="text-2xl font-bold mb-4">Migrare: Valută Alimentări</h1>
    <pre class="bg-gray-50 rounded p-4 text-sm whitespace-pre-wrap"><?= htmlspecialchars(implode("\n", $log)) ?></pre>
    <a href="/flotatrans/Alimentari/list" class="mt-4 inline-block bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        ← Înapoi la Alimentări
    </a>
</div>
</body>
</html>
