<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

function ensureFluturasAchitatColumns($conn) {
    $columns = [
        'total_achitat'      => "TINYINT(1) NOT NULL DEFAULT 0",
        'total_achitat_mod'  => "VARCHAR(20) NULL DEFAULT NULL",
        'total_achitat_data' => "DATE NULL DEFAULT NULL",
    ];

    foreach ($columns as $name => $definition) {
        $safe = $conn->real_escape_string($name);
        $exists = $conn->query("SHOW COLUMNS FROM salarii LIKE '$safe'");
        if (!$exists || $exists->num_rows === 0) {
            $conn->query("ALTER TABLE salarii ADD `$name` $definition");
        }
    }
}

ensureFluturasAchitatColumns($conn);

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM salarii WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$sal = $stmt->get_result()->fetch_assoc();
if (!$sal) die("Salariul nu exista.");

$soferi   = $conn->query("SELECT id, nume FROM soferi   ORDER BY nume ASC");
$angajati = $conn->query("SELECT id, nume FROM angajati ORDER BY nume ASC");

$mod_options = ['bt' => 'BT', 'banca' => 'Banca', 'numerar' => 'Numerar'];
$valid_mods  = array_keys($mod_options);
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $angajat_key = $_POST['angajat_id'] ?? '';
    $luna        = $_POST['luna'] ?? '';

    $salariu_brut     = floatval($_POST['salariu_brut']     ?? 0);
    $sporuri          = floatval($_POST['sporuri']           ?? 0);
    $salariu_net      = floatval($_POST['salariu_net']       ?? 0);
    $diurna           = 0; // camp vechi ascuns: rubrica Rest de plata a fost eliminata

    $salariu_net_mod  = $_POST['salariu_net_mod']  ?? '';
    $salariu_net_data = ($_POST['salariu_net_data'] ?? '') ?: null;
    $diurna_mod       = $_POST['diurna_mod']       ?? '';
    $diurna_data      = ($_POST['diurna_data'] ?? '') ?: null;

    $avans            = floatval($_POST['avans']    ?? 0);
    $avans_mod        = $_POST['avans_mod']         ?? '';
    $avans_data       = ($_POST['avans_data'] ?? '') ?: null;
    $avans_explicatii = trim($_POST['avans_explicatii'] ?? '');

    $rest_mod         = '';
    $rest_data        = null;

    $total_achitat      = isset($_POST['total_achitat']) ? 1 : 0;
    $total_achitat_mod  = $total_achitat ? ($_POST['total_achitat_mod'] ?? '') : '';
    $total_achitat_data = $total_achitat ? (($_POST['total_achitat_data'] ?? '') ?: null) : null;

    $total = $salariu_brut - $sporuri - $salariu_net - $avans;

    if (!$angajat_key) $errors[] = "Selecteaza angajatul.";
    if (!$luna)        $errors[] = "Selecteaza luna.";

    if ($total_achitat) {
        if (!in_array($total_achitat_mod, $valid_mods, true)) {
            $errors[] = "Selecteaza modalitatea de plata pentru Achitat.";
        }
        if (!$total_achitat_data) {
            $errors[] = "Selecteaza data platii pentru Achitat.";
        }
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            UPDATE salarii SET
                sofer_id=?, luna=?,
                salariu_brut=?, sporuri=?, salariu_net=?, diurna=?,
                salariu_net_mod=?, salariu_net_data=?,
                diurna_mod=?, diurna_data=?,
                avans=?, avans_mod=?, avans_data=?, avans_explicatii=?,
                rest_mod=?, rest_data=?, total=?,
                total_achitat=?, total_achitat_mod=?, total_achitat_data=?
            WHERE id=?
        ");
        $stmt->bind_param(
            "ssddddssssdsssssdissi",
            $angajat_key, $luna,
            $salariu_brut, $sporuri, $salariu_net, $diurna,
            $salariu_net_mod, $salariu_net_data,
            $diurna_mod, $diurna_data,
            $avans, $avans_mod, $avans_data, $avans_explicatii,
            $rest_mod, $rest_data,
            $total, $total_achitat, $total_achitat_mod, $total_achitat_data, $id
        );
        $stmt->execute();
        addLog($conn, "Salariu modificat", "ID: $id, Angajat: $angajat_key");
        header("Location: /flotatrans/Salarii/list?updated=1");
        exit();
    }
}

function renderModGroupEdit($title, $amount_name, $mod_prefix, $opts, $sal, $bg = "bg-gray-50") {
    $cur_val  = $sal[$amount_name]          ?? 0;
    $cur_mod  = $sal[$mod_prefix . '_mod']  ?? '';
    $cur_data = $sal[$mod_prefix . '_data'] ?? '';
    $show     = $cur_mod ? 'block' : 'none';

    $html = "<div class='border rounded p-4 mb-5 $bg'>";
    $html .= "<label class='font-semibold block mb-2'>$title</label>";
    $html .= "<input type='number' step='0.01' name='$amount_name' value='" . htmlspecialchars($cur_val) . "' class='w-full border p-2 rounded mb-3' oninput='calcTotal()'>";
    $html .= "<div class='flex flex-wrap gap-2 mb-3'>";
    foreach ($opts as $val => $lbl) {
        $chk = ($cur_mod === $val) ? 'checked' : '';
        $html .= "<label class='mod-label'><input type='checkbox' name='{$mod_prefix}_mod' value='$val' class='mod-check' $chk onclick=\"toggleMod(this)\"> <span class='mod-btn'>$lbl</span></label>";
    }
    $html .= "</div>";
    $html .= "<div id='{$mod_prefix}_data_wrap' style='display:$show'>";
    $html .= "<label class='text-xs text-gray-500 block mb-1'>Data efectuarii platii</label>";
    $html .= "<input type='date' name='{$mod_prefix}_data' value='" . htmlspecialchars($cur_data) . "' class='border p-2 rounded text-sm w-full'>";
    $html .= "</div></div>";
    return $html;
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Editare salariu</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>
<div class="mx-auto max-w-2xl bg-white p-6 mt-10 shadow rounded">
<h1 class="text-2xl font-bold mb-6">Editare salariu</h1>
<?php if ($errors): ?>
<div class="bg-red-100 text-red-800 p-3 rounded mb-4"><?php foreach ($errors as $e) echo "- " . htmlspecialchars($e) . "<br>"; ?></div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold block mb-1">Angajat</label>
<select name="angajat_id" class="w-full border p-2 rounded mb-5" required>
    <option value="">Selecteaza...</option>
    <optgroup label="Soferi">
        <?php while ($s = $soferi->fetch_assoc()): $val = "SOF-".$s['id']; ?>
        <option value="<?= $val ?>" <?= $sal['sofer_id'] == $val ? 'selected' : '' ?>><?= htmlspecialchars($s['nume']) ?></option>
        <?php endwhile; ?>
    </optgroup>
    <optgroup label="Angajati">
        <?php while ($a = $angajati->fetch_assoc()): $val = "ANG-".$a['id']; ?>
        <option value="<?= $val ?>" <?= $sal['sofer_id'] == $val ? 'selected' : '' ?>><?= htmlspecialchars($a['nume']) ?></option>
        <?php endwhile; ?>
    </optgroup>
</select>

<label class="font-semibold block mb-1">Luna</label>
<input type="month" name="luna" value="<?= htmlspecialchars($sal['luna']) ?>" class="w-full border p-2 rounded mb-5" required>

<!-- SALARIU TOTAL -->
<label class="font-semibold block mb-1">Salariu total</label>
<input type="number" step="0.01" name="salariu_brut" value="<?= htmlspecialchars($sal['salariu_brut']) ?>" class="w-full border p-2 rounded mb-5" oninput="calcTotal()">

<!-- SALARIU NET -->
<?php echo renderModGroupEdit("Salariu net", "sporuri", "salariu_net", $mod_options, $sal); ?>

<!-- DIURNA -->
<?php echo renderModGroupEdit("Diurna", "salariu_net", "diurna", $mod_options, $sal); ?>

<!-- AVANS -->
<?php
$avans_show = ($sal['avans_mod'] ?? '') ? 'block' : 'none';
?>
<div class="border rounded p-4 mb-5 bg-amber-50">
    <label class="font-semibold block mb-2">Avans <span class="text-gray-400 font-normal text-sm">(optional)</span></label>
    <input type="number" step="0.01" name="avans" value="<?= htmlspecialchars($sal['avans'] ?? 0) ?>" class="w-full border p-2 rounded mb-3" oninput="calcTotal()">
    <div class="flex flex-wrap gap-2 mb-3">
        <?php foreach ($mod_options as $val => $lbl): ?>
        <label class="mod-label"><input type="checkbox" name="avans_mod" value="<?= $val ?>" class="mod-check" <?= ($sal['avans_mod'] ?? '') === $val ? 'checked' : '' ?> onclick="toggleMod(this)"> <span class="mod-btn"><?= $lbl ?></span></label>
        <?php endforeach; ?>
    </div>
    <div id="avans_data_wrap" style="display:<?= $avans_show ?>;" class="mb-3">
        <label class="text-xs text-gray-500 block mb-1">Data efectuarii platii</label>
        <input type="date" name="avans_data" value="<?= htmlspecialchars($sal['avans_data'] ?? '') ?>" class="border p-2 rounded text-sm w-full">
    </div>
    <input type="text" name="avans_explicatii" value="<?= htmlspecialchars($sal['avans_explicatii'] ?? '') ?>" placeholder="Explicatii avans (optional)" class="w-full border p-2 rounded text-sm">
</div>


<!-- TOTAL CALCULAT -->
<div class="bg-blue-50 border border-blue-200 rounded p-4 mb-4">
    <div class="flex justify-between items-center">
        <span class="font-bold text-lg">Rest de plata</span>
        <span id="total_display" class="text-2xl font-bold text-blue-700"><?= !empty($sal['total_achitat']) ? 'Platit' : number_format($sal['total'], 2) . ' lei' ?></span>
    </div>
    <p class="text-xs text-gray-500 mt-1">= Salariu total - Salariu net - Diurna - Avans</p>
</div>

<!-- ACHITAT REST DE PLATA -->
<?php
$achitat_checked = !empty($sal['total_achitat']);
$achitat_show = $achitat_checked ? 'block' : 'none';
?>
<div class="border border-emerald-200 rounded p-4 mb-6 bg-emerald-50">
    <div class="flex items-center justify-between gap-3">
        <div>
            <label class="font-semibold block">Achitat rest de plata</label>
            <p class="text-xs text-gray-500">Bifeaza doar daca restul de plata este achitat.</p>
        </div>
        <label class="inline-flex items-center gap-2 cursor-pointer font-semibold text-emerald-800">
            <input type="checkbox" name="total_achitat" id="total_achitat" value="1" class="w-5 h-5" <?= $achitat_checked ? 'checked' : '' ?> onclick="toggleAchitat(this)">
            Da
        </label>
    </div>

    <div id="total_achitat_details" style="display:<?= $achitat_show ?>" class="mt-4 border-t border-emerald-200 pt-4">
        <label class="font-semibold block mb-2">Modalitate plata</label>
        <div class="flex flex-wrap gap-2 mb-3">
            <?php foreach ($mod_options as $val => $lbl): ?>
            <label class="mod-label"><input type="checkbox" name="total_achitat_mod" value="<?= $val ?>" class="mod-check" <?= ($sal['total_achitat_mod'] ?? '') === $val ? 'checked' : '' ?> onclick="toggleMod(this)"> <span class="mod-btn"><?= $lbl ?></span></label>
            <?php endforeach; ?>
        </div>
        <div id="total_achitat_data_wrap" data-always-visible="1" style="display:block" class="mt-3">
            <label class="text-xs text-gray-500 block mb-1">Data platii</label>
            <input type="date" name="total_achitat_data" value="<?= htmlspecialchars($sal['total_achitat_data'] ?? '') ?>" class="border p-2 rounded text-sm w-full">
        </div>
    </div>
</div>

<div class="flex gap-3">
    <button class="bg-blue-600 text-white px-5 py-2 rounded hover:bg-blue-700">Salveaza</button>
    <a href="/flotatrans/Salarii/list" class="bg-gray-400 text-white px-5 py-2 rounded hover:bg-gray-500">Anuleaza</a>
</div>
</form>
</div>

<style>
.mod-label { cursor: pointer; display: flex; align-items: center; gap: 6px; }
.mod-check { display: none; }
.mod-btn { display: inline-block; padding: 4px 14px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; transition: all 0.15s; user-select: none; background: white; }
.mod-btn.active { background: #2563eb; color: white; border-color: #2563eb; }
</style>
<script>
function toggleMod(checkbox) {
    const group   = checkbox.closest('.flex.flex-wrap');
    const btn     = checkbox.nextElementSibling;
    const wasActive = btn.classList.contains('active');

    group.querySelectorAll('.mod-check').forEach(cb => {
        cb.checked = false;
        cb.nextElementSibling.classList.remove('active');
    });

    const wrap = group.closest('[class*=border]').querySelector('[id$=_data_wrap]');

    if (!wasActive) {
        checkbox.checked = true;
        btn.classList.add('active');
        if (wrap && wrap.dataset.alwaysVisible !== '1') wrap.style.display = 'block';
    } else {
        if (wrap && wrap.dataset.alwaysVisible !== '1') {
            wrap.style.display = 'none';
            const dateInput = wrap.querySelector('input[type=date]');
            if (dateInput) dateInput.value = '';
        }
    }
}

function toggleAchitat(checkbox) {
    const details = document.getElementById('total_achitat_details');
    if (!details) return;

    if (checkbox.checked) {
        details.style.display = 'block';
        const dateWrap = document.getElementById('total_achitat_data_wrap');
        if (dateWrap) dateWrap.style.display = 'block';
        calcTotal();
        return;
    }

    details.style.display = 'none';
    details.querySelectorAll('input').forEach(input => {
        if (input.type === 'checkbox') input.checked = false;
        else input.value = '';
    });
    details.querySelectorAll('.mod-btn').forEach(btn => btn.classList.remove('active'));
    const dateWrap = document.getElementById('total_achitat_data_wrap');
    if (dateWrap) dateWrap.style.display = 'block';
    calcTotal();
}

function initActiveButtons() {
    document.querySelectorAll('.mod-check:checked').forEach(cb => {
        if (cb.nextElementSibling) cb.nextElementSibling.classList.add('active');
    });
}

function calcTotal() {
    const display = document.getElementById('total_display');
    const achitat = document.getElementById('total_achitat');
    if (achitat && achitat.checked) {
        display.textContent = 'Platit';
        return;
    }

    const brut   = parseFloat(document.querySelector('[name=salariu_brut]')?.value) || 0;
    const net    = parseFloat(document.querySelector('[name=sporuri]')?.value)       || 0;
    const diurna = parseFloat(document.querySelector('[name=salariu_net]')?.value)  || 0;
    const avans  = parseFloat(document.querySelector('[name=avans]')?.value)         || 0;
    const total  = brut - net - diurna - avans;
    display.textContent = total.toFixed(2) + ' lei';
}

document.addEventListener('DOMContentLoaded', initActiveButtons);
</script>
</body>
</html>
