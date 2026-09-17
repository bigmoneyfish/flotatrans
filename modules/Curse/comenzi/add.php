<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

require "_setup.php";

// Dropdown data
$camioane_arr = [];
$r = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
while ($row = $r->fetch_assoc()) $camioane_arr[] = $row;

$remorci_arr = [];
$r = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");
while ($row = $r->fetch_assoc()) $remorci_arr[] = $row;

$soferi_arr = [];
$r = $conn->query("SELECT id, nume FROM angajati WHERE activ = 1 ORDER BY nume");
while ($row = $r->fetch_assoc()) $soferi_arr[] = $row;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data_comanda = date('Y-m-d');
    $data_cursa   = trim($_POST['data_cursa'] ?? '');
    $client       = trim($_POST['client'] ?? 'LIDL');
    $observatii   = trim($_POST['observatii'] ?? '');
    $userId       = (int)($_SESSION['user']['id'] ?? 0);

    if ($data_cursa === '') {
        $errors[] = "Data cursei este obligatorie.";
    }

    $camion_ids    = $_POST['linie_camion_id']     ?? [];
    $remorca_ids   = $_POST['linie_remorca_id']    ?? [];
    $sofer_ids     = $_POST['linie_sofer_id']      ?? [];
    $numar_curse   = $_POST['linie_numar_cursa']   ?? [];
    $ore_incarcare = $_POST['linie_ora_incarcare'] ?? [];
    $loc_inc_arr   = $_POST['linie_loc_incarcare'] ?? [];
    $loc_desc_arr  = $_POST['linie_loc_descarcare']?? [];
    $obs_arr       = $_POST['linie_observatii']    ?? [];

    $linii_raw = [];
    for ($i = 0; $i < count($camion_ids); $i++) {
        $camId = ($camion_ids[$i] ?? '') !== '' ? (int)$camion_ids[$i] : null;
        if (!$camId) continue;

        $camNr = '';
        foreach ($camioane_arr as $c) {
            if ((int)$c['id'] === $camId) { $camNr = $c['numar_inmatriculare']; break; }
        }

        $remId = ($remorca_ids[$i] ?? '') !== '' ? (int)$remorca_ids[$i] : null;
        $remNr = '';
        if ($remId) {
            foreach ($remorci_arr as $rv) {
                if ((int)$rv['id'] === $remId) { $remNr = $rv['numar_inmatriculare']; break; }
            }
        }

        $sofId = ($sofer_ids[$i] ?? '') !== '' ? (int)$sofer_ids[$i] : null;
        $sofNume = '';
        if ($sofId) {
            foreach ($soferi_arr as $sv) {
                if ((int)$sv['id'] === $sofId) { $sofNume = $sv['nume']; break; }
            }
        }

        $linii_raw[] = [
            'camion_id'     => $camId,
            'camion_nr'     => $camNr,
            'remorca_id'    => $remId,
            'remorca_nr'    => $remNr,
            'sofer_id'      => $sofId,
            'sofer_nume'    => $sofNume,
            'numar_cursa'   => trim($numar_curse[$i] ?? ''),
            'ora_incarcare' => trim($ore_incarcare[$i] ?? ''),
            'loc_incarcare' => trim($loc_inc_arr[$i] ?? ''),
            'loc_descarcare'=> trim($loc_desc_arr[$i] ?? ''),
            'observatii'    => trim($obs_arr[$i] ?? ''),
        ];
    }

    if (empty($linii_raw) && empty($errors)) {
        $errors[] = "Adaugă cel puțin o linie cu un camion selectat.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO comenzi (data_comanda, data_cursa, client, observatii, sursa, introdus_de)
            VALUES (?, ?, ?, ?, 'manual', ?)
        ");
        $stmt->bind_param('ssssi', $data_comanda, $data_cursa, $client, $observatii, $userId);
        $stmt->execute();
        $comanda_id = $conn->insert_id;
        $stmt->close();

        $stmtL = $conn->prepare("
            INSERT INTO comenzi_linii
              (comanda_id, numar_cursa, camion_nr, camion_id, remorca_nr, remorca_id,
               sofer_nume, sofer_id, ora_incarcare, loc_incarcare, loc_descarcare, observatii)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($linii_raw as $l) {
            $stmtL->bind_param(
                'issisissssss',
                $comanda_id,
                $l['numar_cursa'],
                $l['camion_nr'],
                $l['camion_id'],
                $l['remorca_nr'],
                $l['remorca_id'],
                $l['sofer_nume'],
                $l['sofer_id'],
                $l['ora_incarcare'],
                $l['loc_incarcare'],
                $l['loc_descarcare'],
                $l['observatii']
            );
            $stmtL->execute();
        }
        $stmtL->close();

        addLog($conn, 'comanda_add', "Comandă manuală adăugată ID=$comanda_id, linii=" . count($linii_raw));
        header("Location: view.php?id=$comanda_id&created=1");
        exit;
    }
}

include "../../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Comandă nouă (manual)</h1>
    <a href="index.php" class="px-3 py-1.5 bg-gray-500 text-white text-xs rounded hover:bg-gray-600">
        ← Înapoi
    </a>
</div>

<?php if (!empty($errors)): ?>
<div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
    <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
</div>
<?php endif; ?>

<form method="post" class="space-y-4">

    <div class="bg-white border rounded-lg p-4 text-sm">
        <h2 class="font-semibold mb-3 text-gray-700">Detalii comandă</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-semibold mb-1">
                    Data cursei *
                    <span class="text-gray-400 font-normal">(pentru care zi sunt planificate cursele)</span>
                </label>
                <input type="date" name="data_cursa"
                       value="<?= htmlspecialchars($_POST['data_cursa'] ?? date('Y-m-d', strtotime('+1 day'))) ?>"
                       class="w-full border rounded px-2 py-1" required>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1">Client</label>
                <input type="text" name="client"
                       value="<?= htmlspecialchars($_POST['client'] ?? 'LIDL') ?>"
                       class="w-full border rounded px-2 py-1">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1">Observații</label>
                <input type="text" name="observatii"
                       value="<?= htmlspecialchars($_POST['observatii'] ?? '') ?>"
                       class="w-full border rounded px-2 py-1">
            </div>
        </div>
    </div>

    <div class="bg-white border rounded-lg p-4 text-sm">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-gray-700">Curse planificate</h2>
            <button type="button" onclick="adaugaLinie()"
                    class="px-3 py-1 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
                + Adaugă linie
            </button>
        </div>
        <div id="linii-container" class="space-y-3"></div>
        <p class="text-xs text-gray-400 mt-2">Câmpul <strong>Camion</strong> este obligatoriu pentru fiecare linie.</p>
    </div>

    <div class="flex gap-2">
        <button type="submit"
                class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează comanda
        </button>
        <a href="index.php" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Anulează
        </a>
    </div>
</form>

<script>
const CAMIOANE = <?= json_encode($camioane_arr) ?>;
const REMORCI  = <?= json_encode($remorci_arr) ?>;
const SOFERI   = <?= json_encode($soferi_arr) ?>;

let lineCount = 0;

function buildOpts(items, valKey, labelKey, placeholder) {
    let h = `<option value="">${placeholder}</option>`;
    items.forEach(it => { h += `<option value="${it[valKey]}">${it[labelKey]}</option>`; });
    return h;
}

function adaugaLinie() {
    const idx = lineCount++;
    const div = document.createElement('div');
    div.className = 'border rounded p-3 bg-gray-50 relative';
    div.setAttribute('data-idx', idx);
    div.innerHTML = `
        <button type="button" onclick="this.closest('[data-idx]').remove()"
                class="absolute top-2 right-2 text-red-500 hover:text-red-700 text-xs font-bold">✕ elimină</button>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-2">
            <div>
                <label class="block text-[10px] font-semibold mb-0.5">Camion *</label>
                <select name="linie_camion_id[]" class="w-full border rounded px-2 py-1 text-xs">
                    ${buildOpts(CAMIOANE, 'id', 'numar_inmatriculare', '-- Camion --')}
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-semibold mb-0.5">Remorcă</label>
                <select name="linie_remorca_id[]" class="w-full border rounded px-2 py-1 text-xs">
                    ${buildOpts(REMORCI, 'id', 'numar_inmatriculare', '-- Remorcă --')}
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-semibold mb-0.5">Șofer</label>
                <select name="linie_sofer_id[]" class="w-full border rounded px-2 py-1 text-xs">
                    ${buildOpts(SOFERI, 'id', 'nume', '-- Șofer --')}
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-semibold mb-0.5">Ora încărcare</label>
                <input type="text" name="linie_ora_incarcare[]" placeholder="ex: joi 12:30"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
            <div class="md:col-span-2">
                <label class="block text-[10px] font-semibold mb-0.5">Rute / Număr cursă</label>
                <input type="text" name="linie_numar_cursa[]"
                       placeholder="ex: 355-Brasov, 102-Brasov"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-semibold mb-0.5">Loc încărcare</label>
                <input type="text" name="linie_loc_incarcare[]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-semibold mb-0.5">Loc descărcare</label>
                <input type="text" name="linie_loc_descarcare[]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
        </div>

        <div class="mt-2">
            <label class="block text-[10px] font-semibold mb-0.5">Observații linie</label>
            <input type="text" name="linie_observatii[]"
                   class="w-full border rounded px-2 py-1 text-xs">
        </div>
    `;
    document.getElementById('linii-container').appendChild(div);
}

// Start cu 3 linii goale
adaugaLinie(); adaugaLinie(); adaugaLinie();
</script>

<?php include "../../../layout/footer.php"; ?>
