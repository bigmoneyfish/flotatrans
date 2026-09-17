<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

// Șoferi (angajați activi)
$soferi = $conn->query("
    SELECT id, nume
    FROM angajati
    WHERE activ = 1
    ORDER BY nume
");

// Camioane
$camioane = $conn->query("
    SELECT id, numar_inmatriculare
    FROM masini
    ORDER BY numar_inmatriculare
");

// Remorci
$remorci = $conn->query("
    SELECT id, numar_inmatriculare
    FROM remorci
    ORDER BY numar_inmatriculare
");

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $camion_id   = (int)($_POST['camion_id'] ?? 0);
    $remorca_id  = ($_POST['remorca_id'] ?? '') !== '' ? (int)$_POST['remorca_id'] : null;
    $sofer_id    = ($_POST['sofer_id'] ?? '') !== '' ? (int)$_POST['sofer_id'] : null;
    $sofer_manual= trim($_POST['sofer_manual'] ?? '');
    $client      = trim($_POST['client'] ?? '');
    $loc_inc     = trim($_POST['loc_incarcare'] ?? '');
    $loc_desc    = trim($_POST['loc_descarcare'] ?? '');

    $data_ora_incarcare = (($_POST['data_ora_incarcare'] ?? '') !== '') ? $_POST['data_ora_incarcare'] : null;
    $ora_incarcare_stabilita = (($_POST['ora_incarcare_stabilita'] ?? '') !== '') ? $_POST['ora_incarcare_stabilita'] : null;
    // Auto-calculăm ziua săptămânii din data_ora_incarcare dacă nu e selectată manual
    $zi_incarcare_post = ($_POST['zi_incarcare'] ?? '');
    if ($zi_incarcare_post !== '') {
        $zi_incarcare = $zi_incarcare_post;
    } elseif ($data_ora_incarcare) {
        $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
        $zi_incarcare = $zile_ro[(int)date('w', strtotime($data_ora_incarcare))];
    } else {
        $zi_incarcare = null;
    }
    $data_ora_descarcare = (($_POST['data_ora_descarcare'] ?? '') !== '') ? $_POST['data_ora_descarcare'] : null;

    $numar_cursa = trim($_POST['numar_cursa'] ?? '');
    $data        = $_POST['data'] ?? '';

    // Default: Brașov (ca să economisească timp la introducere)
    $tip_cursa   = $_POST['tip_cursa'] ?? 'Brasov';
    $km_local    = ($_POST['km_local'] ?? '') !== '' ? (float)$_POST['km_local'] : 0.0;
    $km_brasov   = ($_POST['km_brasov'] ?? '') !== '' ? (float)$_POST['km_brasov'] : 0.0;
    $km_grila    = ($_POST['km_grila'] ?? '') !== '' ? (float)$_POST['km_grila'] : 0.0;

    if ($tip_cursa === 'Locala') {
        $km = round($km_local, 2);
        $km_brasov = 0.0;
        $km_grila  = 0.0;
    } else {
        $km = round($km_brasov + $km_grila, 2);
    }

    $km_gps = ($_POST['km_gps'] ?? '') !== '' ? (float)$_POST['km_gps'] : null;

    $metoda_pret = $_POST['metoda_pret'] ?? 'fix';
    $tarif_km    = (float)($_POST['tarif_km'] ?? 0);
    $chelt_supl  = (float)($_POST['cheltuieli_suplimentare'] ?? 0);
    $observatii  = trim($_POST['observatii'] ?? '');
    $consum_litri= (float)($_POST['consum_litri'] ?? 0);
    $consum_procent = ($_POST['consum_procent'] ?? '') !== '' ? (float)$_POST['consum_procent'] : null;
    $pret_carburant = (float)($_POST['pret_carburant'] ?? 0);
    $tura_noua   = isset($_POST['tura_noua']) ? 1 : 0;
    $cursa_extra = isset($_POST['cursa_extra']) ? 1 : 0;
    $retur_ambalaje = isset($_POST['retur_ambalaje']) ? 1 : 0;

    $discount_procent = (float)($_POST['discount_procent'] ?? 0);

    // Validări
    if ($camion_id <= 0) $errors[] = "Selectează camionul.";
    if ($data === '')   $errors[] = "Data este obligatorie.";
    if ($km <= 0)       $errors[] = "KM trebuie să fie mai mare decât 0.";
    if (!$sofer_id && $sofer_manual === '') $errors[] = "Selectează un șofer sau completează manual.";

    // Calcul încasare (fără discount)
    $incasare = 0.0;
    if ($metoda_pret === 'km' && $km > 0 && $tarif_km > 0) {
        $incasare = $km * $tarif_km;
    } elseif ($metoda_pret === 'fix' && $tarif_km > 0) {
        $incasare = $tarif_km;
    }

    // Discount + încasare totală
    $discount_tip = null;
    $discount_valoare = null;
    $discount_suma = 0.0;
    $incasare_totala = $incasare;

    if ($incasare > 0 && $discount_procent > 0) {
        $discount_tip = 'procent';
        $discount_valoare = $discount_procent;
        $discount_suma = round($incasare * $discount_procent / 100, 2);
        $incasare_totala = round($incasare - $discount_suma, 2);
        if ($incasare_totala < 0) $incasare_totala = 0;
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO curse
            (camion_id, remorca_id, sofer_id, sofer_manual, client, loc_incarcare, loc_descarcare,
             data_ora_incarcare, ora_incarcare_stabilita, zi_incarcare, data_ora_descarcare,
             numar_cursa, data, tura_noua, km, km_brasov, km_grila, km_gps,
             metoda_pret, tarif_km, cheltuieli_suplimentare, observatii, incasare,
             discount_tip, discount_valoare, consum_litri, pret_carburant,
             retur_ambalaje, tip_cursa, discount_procent, discount_suma, incasare_totala,
             cursa_extra, introdus_de, consum_procent)
            VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $userId = (int)($_SESSION['user']['id'] ?? 0);

        $stmt->bind_param(
            'iiissssssssssiddddsddsdsdddisdddiid',
            $camion_id,
            $remorca_id,
            $sofer_id,
            $sofer_manual,
            $client,
            $loc_inc,
            $loc_desc,
            $data_ora_incarcare,
            $ora_incarcare_stabilita,
            $zi_incarcare,
            $data_ora_descarcare,
            $numar_cursa,
            $data,
            $tura_noua,
            $km,
            $km_brasov,
            $km_grila,
            $km_gps,
            $metoda_pret,
            $tarif_km,
            $chelt_supl,
            $observatii,
            $incasare,
            $discount_tip,
            $discount_valoare,
            $consum_litri,
            $pret_carburant,
            $retur_ambalaje,
            $tip_cursa,
            $discount_procent,
            $discount_suma,
            $incasare_totala,
            $cursa_extra,
            $userId,
            $consum_procent
        );

        if (!$stmt->execute()) {
            $errors[] = "Eroare DB: " . $stmt->error;
        } else {
            $cursa_id = $conn->insert_id;
            addLog($conn, 'cursa_add', 'Cursă adăugată ID=' . $cursa_id . ', camion_id=' . $camion_id);
            header('Location: list.php');
            exit;
        }
        $stmt->close();
    }
}
?>

<?php include "../../layout/header.php"; ?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Adaugă cursă</h1>
    <a href="import_gps.php"
       class="flex items-center gap-2 bg-emerald-600 text-white px-4 py-2 rounded hover:bg-emerald-700 text-sm font-semibold">
        🛰️ Import din GPS (WebEye)
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 mb-6 text-sm space-y-4">

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Camion *</label>
            <select name="camion_id" class="w-full border rounded px-2 py-1" required>
                <option value="">Alege...</option>
                <?php
                $camioane->data_seek(0);
                while ($c = $camioane->fetch_assoc()): ?>
                    <option value="<?= $c['id'] ?>"
                        <?= (isset($_POST['camion_id']) && $_POST['camion_id'] == $c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Remorcă</label>
            <select name="remorca_id" class="w-full border rounded px-2 py-1">
                <option value="">-</option>
                <?php
                $remorci->data_seek(0);
                while ($r = $remorci->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>"
                        <?= (isset($_POST['remorca_id']) && $_POST['remorca_id'] == $r['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data *</label>
            <input type="date" name="data"
                   value="<?= htmlspecialchars($_POST['data'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1" required>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Șofer (angajat)</label>
            <select name="sofer_id" class="w-full border rounded px-2 py-1">
                <option value="">-</option>
                <?php
                $soferi->data_seek(0);
                while ($s = $soferi->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>"
                        <?= (isset($_POST['sofer_id']) && $_POST['sofer_id'] == $s['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Șofer manual (dacă nu este în listă)</label>
            <input type="text" name="sofer_manual"
                   value="<?= htmlspecialchars($_POST['sofer_manual'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Client</label>
            <input type="text" name="client"
                   value="<?= htmlspecialchars($_POST['client'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Loc încărcare</label>
            <input type="text" name="loc_incarcare"
                   value="<?= htmlspecialchars($_POST['loc_incarcare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Loc descărcare</label>
            <input type="text" name="loc_descarcare"
                   value="<?= htmlspecialchars($_POST['loc_descarcare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>


        <!-- [NOU] Zi și ore încărcare -->
        <div>
            <label class="block text-xs font-semibold mb-1">Zi încărcare (auto din dată)</label>
            <select name="zi_incarcare" id="zi_incarcare" class="w-full border rounded px-2 py-1">
                <option value="">-</option>
                <?php foreach (['Luni','Marti','Miercuri','Joi','Vineri','Sambata','Duminica'] as $z): ?>
                    <option value="<?= $z ?>" <?= (!empty($_POST['zi_incarcare']) && $_POST['zi_incarcare']===$z) ? 'selected' : '' ?>>
                        <?= $z ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Ora încărcare stabilită (24h)</label>
            <input type="text" name="ora_incarcare_stabilita"
                   value="<?= htmlspecialchars($_POST['ora_incarcare_stabilita'] ?? '') ?>"
                   placeholder="HH:MM"
                   pattern="^([01]\d|2[0-3]):[0-5]\d$"
                   class="w-full border rounded px-2 py-1">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Data și ora încărcare</label>
            <input type="datetime-local" name="data_ora_incarcare" id="data_ora_incarcare" lang="en-GB"
                   value="<?= htmlspecialchars($_POST['data_ora_incarcare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1"
                   onchange="autoZiIncarcare(this.value, 'zi_incarcare')">
        </div>

        <!-- [ADĂUGAT] -->
        <div>
            <label class="block text-xs font-semibold mb-1">Data și ora descărcare</label>
            <input type="datetime-local" name="data_ora_descarcare" lang="en-GB"
                   value="<?= htmlspecialchars($_POST['data_ora_descarcare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Număr cursă / CMR</label>
            <input type="text" name="numar_cursa"
                   value="<?= htmlspecialchars($_POST['numar_cursa'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">KM Total *</label>
            <input type="number"
                   id="km_total"
                   name="km"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 bg-gray-100"
                   readonly>
        </div>
        <div id="km_local_wrap">
            <label class="block text-xs font-semibold mb-1">KM Locală</label>
            <input type="number"
                   id="km_local"
                   name="km_local"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_local'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">KM Brașov</label>
            <input type="number"
                   id="km_brasov"
                   name="km_brasov"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_brasov'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">KM Grilă</label>
            <input type="number"
                   id="km_grila"
                   name="km_grila"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_grila'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Kilometri GPS</label>
            <input type="number"
                   name="km_gps"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_gps'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

            <?php if ($isAdmin): ?>
        <div>
            <label class="block text-xs font-semibold mb-1">Metodă preț</label>
            <select name="metoda_pret" id="metoda_pret" class="w-full border rounded px-2 py-1">
                <option value="fix"   <?= (($_POST['metoda_pret'] ?? '') === 'km') ? '' : 'selected' ?>>Fix</option>
                <option value="km"    <?= (($_POST['metoda_pret'] ?? '') === 'km') ? 'selected' : '' ?>>Pe km</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tarif / km sau fix</label>
            <input type="number" step="0.01" name="tarif_km" id="tarif_km"
                   value="<?= htmlspecialchars($_POST['tarif_km'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
                <div>
            <label class="block text-xs font-semibold mb-1">Preț carburant (opțional)</label>
            <input type="number" step="0.01" name="pret_carburant"
                   value="<?= htmlspecialchars($_POST['pret_carburant'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
            <?php endif; ?>
    </div>



    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Cheltuieli suplimentare</label>
            <input type="number" step="0.01" name="cheltuieli_suplimentare"
                   value="<?= htmlspecialchars($_POST['cheltuieli_suplimentare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Consum</label>
            <input type="number" step="0.01" name="consum_litri"
                   value="<?= htmlspecialchars($_POST['consum_litri'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
        <div class="flex items-center gap-2">
            <input type="checkbox" id="tura_noua" name="tura_noua"
                   <?= !empty($_POST['tura_noua']) ? 'checked' : '' ?>>
            <label for="tura_noua" class="text-xs font-semibold">TURĂ nouă</label>
        </div>
        <div class="flex items-center gap-2">
            <input type="checkbox" id="cursa_extra" name="cursa_extra"
                   <?= !empty($_POST['cursa_extra']) ? 'checked' : '' ?>>
            <label for="cursa_extra" class="text-xs font-semibold">Cursa extra</label>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tip cursă</label>
            <select id="tip_cursa" name="tip_cursa" class="w-full border rounded px-2 py-1">
                <option value="Brasov" <?= (($_POST['tip_cursa'] ?? 'Brasov') === 'Brasov') ? 'selected' : '' ?>>Brașov</option>
                <option value="Locala" <?= (($_POST['tip_cursa'] ?? '') === 'Locala') ? 'selected' : '' ?>>Locală</option>
                <option value="Grila"  <?= (($_POST['tip_cursa'] ?? '') === 'Grila') ? 'selected' : '' ?>>Grilă</option>
            </select>
        </div>
    </div>

    <?php if ($isAdmin): ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-4">
        <div>
            <label class="block text-xs font-semibold mb-1">Încasare (fără discount)</label>
            <input type="number" step="0.01" name="incasare" id="incasare"
                   value="<?= htmlspecialchars($_POST['incasare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 bg-gray-100" readonly>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Discount (%)</label>
            <input type="number" step="0.01" name="discount_procent" id="discount_procent"
                   value="<?= htmlspecialchars($_POST['discount_procent'] ?? '0') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Încasare totală</label>
            <input type="number" step="0.01" name="incasare_totala" id="incasare_totala"
                   value="<?= htmlspecialchars($_POST['incasare_totala'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 bg-gray-100" readonly>
        </div>
    </div>
    <?php endif; ?>

    <div>
        <label class="block text-xs font-semibold mb-1">Observații</label>
        <textarea name="observatii" rows="3"
                  class="w-full border rounded px-2 py-1"><?= htmlspecialchars($_POST['observatii'] ?? '') ?></textarea>
    </div>

    <div class="flex gap-2">
        <button type="submit"
                class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează
        </button>
        <a href="list.php"
           class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<script>
function recalcIncasare() {
    const kmEl = document.querySelector('input[name="km"]');
    const tarifEl = document.getElementById('tarif_km');
    const metodaEl = document.getElementById('metoda_pret');
    const incasareEl = document.getElementById('incasare');
    const discPctEl = document.getElementById('discount_procent');
    const incTotEl = document.getElementById('incasare_totala');

    if (!kmEl || !tarifEl || !metodaEl || !incasareEl || !discPctEl || !incTotEl) return;

    const km = parseFloat(kmEl.value) || 0;
    const tarif = parseFloat(tarifEl.value) || 0;
    const metoda = metodaEl.value || 'fix';
    let inc = 0;

    if (metoda === 'km' && km > 0 && tarif > 0) {
        inc = km * tarif;
    } else if (metoda === 'fix' && tarif > 0) {
        inc = tarif;
    }

    incasareEl.value = inc > 0 ? inc.toFixed(2) : '';

    const pct = parseFloat(discPctEl.value) || 0;
    let incTot = inc;
    if (inc > 0 && pct > 0) {
        const discSuma = inc * pct / 100;
        incTot = inc - discSuma;
    }
    incTotEl.value = incTot > 0 ? incTot.toFixed(2) : '';
}

document.addEventListener('DOMContentLoaded', () => {
    const kmEl = document.querySelector('input[name="km"]');
    const tarifEl = document.getElementById('tarif_km');
    const metodaEl = document.getElementById('metoda_pret');
    const discPctEl = document.getElementById('discount_procent');

    [kmEl, tarifEl, metodaEl, discPctEl].forEach(el => {
        if (el) el.addEventListener('input', recalcIncasare);
        if (el && el.tagName === 'SELECT') el.addEventListener('change', recalcIncasare);
    });

    recalcIncasare();
});
</script>

<?php include "../../layout/footer.php"; ?>

<script>
(function () {
    const tip = document.getElementById('tip_cursa');
    const kmLocalWrap = document.getElementById('km_local_wrap');
    const kmLocal = document.getElementById('km_local');
    const kmBrasov = document.getElementById('km_brasov');
    const kmGrila  = document.getElementById('km_grila');
    const kmTotal  = document.getElementById('km_total');

    function toNum(v){ const n = parseFloat(v); return isNaN(n) ? 0 : n; }

    function setDisabled(el, disabled){
        if(!el) return;
        el.disabled = disabled;
        if(disabled){
            el.classList.add('bg-gray-100');
        } else {
            el.classList.remove('bg-gray-100');
        }
    }

    function updateKmTotal(){
        if(!kmTotal) return;
        const t = tip ? tip.value : 'Locala';
        if(t === 'Locala'){
            if(kmLocalWrap) kmLocalWrap.style.display = '';
            setDisabled(kmLocal, false);
            setDisabled(kmBrasov, true);
            setDisabled(kmGrila, true);
            if(kmBrasov) kmBrasov.value = '';
            if(kmGrila) kmGrila.value = '';
            kmTotal.value = toNum(kmLocal ? kmLocal.value : 0).toFixed(2);
        } else {
            if(kmLocalWrap) kmLocalWrap.style.display = 'none';
            setDisabled(kmLocal, true);
            if(kmLocal) kmLocal.value = '';
            setDisabled(kmBrasov, false);
            setDisabled(kmGrila, false);
            kmTotal.value = (toNum(kmBrasov ? kmBrasov.value : 0) + toNum(kmGrila ? kmGrila.value : 0)).toFixed(2);
        }
    }

    if(tip) tip.addEventListener('change', updateKmTotal);
    [kmLocal, kmBrasov, kmGrila].forEach(el => el && el.addEventListener('input', updateKmTotal));
    updateKmTotal();

    // Focus rapid pe KM Brașov când tipul implicit este "Brașov"
    if (tip && tip.value === 'Brasov' && kmBrasov && !kmBrasov.disabled) {
        kmBrasov.focus();
    }
})();

// Auto-completare zi săptămână din data_ora_incarcare
const ZILE_RO = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
function autoZiIncarcare(val, selectId) {
    if (!val) return;
    const d = new Date(val);
    if (isNaN(d)) return;
    const sel = document.getElementById(selectId);
    if (!sel) return;
    const zi = ZILE_RO[d.getDay()];
    // setăm doar dacă userul nu a ales manual ceva diferit
    sel.value = zi;
}
// La load, dacă există deja dată pusă (repost după eroare)
(function() {
    const inc = document.getElementById('data_ora_incarcare');
    if (inc && inc.value) autoZiIncarcare(inc.value, 'zi_incarcare');
})();
</script>
