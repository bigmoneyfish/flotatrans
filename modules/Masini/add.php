<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireAdmin();

$chkGps = $conn->query("SHOW COLUMNS FROM masini LIKE 'gps_providers'");
if ($chkGps && $chkGps->num_rows === 0) {
    $conn->query("ALTER TABLE masini ADD COLUMN gps_providers VARCHAR(50) DEFAULT NULL");
}

$GPS_OPTIONS = ['wialon' => 'Wialon', 'webeye' => 'WebEye', 'trackgps' => 'TrackGPS'];

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $numar   = trim($_POST['numar_inmatriculare'] ?? '');
    $marca   = trim($_POST['marca'] ?? '');
    $model   = trim($_POST['model'] ?? '');
    $vin     = trim($_POST['serie_sasiu'] ?? '');
    $tip     = $_POST['tip_proprietate'] ?? '';
    $data_intrare  = $_POST['data_intrare_parc'] ?: null;
    $data_exp_leasing = $_POST['data_contract_expira'] ?: null;
    $km_curenti = (int)($_POST['km_curenti'] ?? 0);

    // documente – DOAR DATA EXPIRARE
    $itp_expira        = $_POST['itp_expira'] ?: null;
    $rca_expira        = $_POST['rca_expira'] ?: null;
    $rovinieta_expira  = $_POST['rovinieta_expira'] ?: null;
    $casco_expira      = $_POST['casco_expira'] ?: null;
    $copie_conf_expira = $_POST['copie_conforma_expira'] ?: null;
    $tahograf_expira   = $_POST['tahograf_expira'] ?: null;

    // NOU – Autorizație DN1
    $autorizatie_dn1_expira = $_POST['autorizatie_dn1_expira'] ?: null;

    // GPS – unul sau mai multe sisteme selectate
    $gps_selectate = array_intersect($_POST['gps_providers'] ?? [], array_keys($GPS_OPTIONS));
    $gps_providers = $gps_selectate ? implode(',', $gps_selectate) : null;

    if (!$numar)        $errors[] = "Numărul de înmatriculare este obligatoriu.";
    if (!$tip)          $errors[] = "Selectează tipul de proprietate.";
    if (!$data_intrare) $errors[] = "Data intrării în parc este obligatorie.";

    if (in_array($tip, ['leasing','inchiriat']) && empty($data_exp_leasing)) {
        $errors[] = "Pentru Leasing / Închiriat trebuie completată data expirării contractului.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO masini (
                numar_inmatriculare,
                marca,
                model,
                vin,
                tip_proprietate,
                km_curenti,
                data_intrare_parc,
                data_contract_expira,
                itp_expira,
                rca_expira,
                rovinieta_expira,
                casco_expira,
                copie_conforma_expira,
                tahograf_expira,
                autorizatie_dn1_expira,
                gps_providers
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");

        $stmt->bind_param(
            "sssssissssssssss",
            $numar,
            $marca,
            $model,
            $vin,
            $tip,
            $km_curenti,
            $data_intrare,
            $data_exp_leasing,
            $itp_expira,
            $rca_expira,
            $rovinieta_expira,
            $casco_expira,
            $copie_conf_expira,
            $tahograf_expira,
            $autorizatie_dn1_expira,
            $gps_providers
        );

        $stmt->execute();

        addLog($conn, "Mașină adăugată", "Nr: $numar, marcă: $marca, model: $model");

        header("Location: /flotatrans/Masini/list?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă mașină</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-3xl bg-white p-6 rounded-lg shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă mașină</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block mb-1 font-semibold">Număr înmatriculare</label>
                <input type="text" name="numar_inmatriculare"
                       value="<?= htmlspecialchars($_POST['numar_inmatriculare'] ?? '') ?>"
                       class="w-full p-2 border rounded" required>
            </div>

            <div>
                <label class="block mb-1 font-semibold">Serie șasiu</label>
                <input type="text" name="serie_sasiu"
                       value="<?= htmlspecialchars($_POST['serie_sasiu'] ?? '') ?>"
                       class="w-full p-2 border rounded">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block mb-1 font-semibold">Marcă</label>
                <input type="text" name="marca"
                       value="<?= htmlspecialchars($_POST['marca'] ?? '') ?>"
                       class="w-full p-2 border rounded">
            </div>

            <div>
                <label class="block mb-1 font-semibold">Model</label>
                <input type="text" name="model"
                       value="<?= htmlspecialchars($_POST['model'] ?? '') ?>"
                       class="w-full p-2 border rounded">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <div>
                <label class="block mb-1 font-semibold">Tip proprietate</label>
                <select name="tip_proprietate" id="tip_proprietate"
                        class="w-full p-2 border rounded" required>
                    <option value="">-- alege --</option>
                    <option value="propriu"   <?= (($_POST['tip_proprietate'] ?? '')=='propriu')?'selected':'' ?>>Propriu</option>
                    <option value="leasing"   <?= (($_POST['tip_proprietate'] ?? '')=='leasing')?'selected':'' ?>>Leasing</option>
                    <option value="inchiriat" <?= (($_POST['tip_proprietate'] ?? '')=='inchiriat')?'selected':'' ?>>Închiriat</option>
                </select>
            </div>

            <div>
                <label class="block mb-1 font-semibold">Data intrare în parc</label>
                <input type="date" name="data_intrare_parc"
                       value="<?= htmlspecialchars($_POST['data_intrare_parc'] ?? '') ?>"
                       class="w-full p-2 border rounded" required>
            </div>

            <div>
                <label class="block mb-1 font-semibold">Km curenți</label>
                <input type="number" name="km_curenti"
                       value="<?= htmlspecialchars($_POST['km_curenti'] ?? '0') ?>"
                       class="w-full p-2 border rounded">
            </div>
        </div>

        <div id="contract_expira_wrap" class="mb-4">
            <label class="block mb-1 font-semibold">
                Data expirare contract (Leasing / Închiriat)
            </label>
            <input type="date" name="data_contract_expira"
                   value="<?= htmlspecialchars($_POST['data_contract_expira'] ?? '') ?>"
                   class="w-full p-2 border rounded">
        </div>

        <!-- GPS -->
        <div class="border rounded p-4 mb-4">
            <h3 class="font-semibold mb-3">GPS</h3>
            <div class="flex flex-wrap gap-4">
                <?php $gps_sel = $_POST['gps_providers'] ?? ['wialon', 'webeye']; ?>
                <?php foreach ($GPS_OPTIONS as $val => $label): ?>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="gps_providers[]" value="<?= $val ?>"
                           <?= in_array($val, $gps_sel, true) ? 'checked' : '' ?>>
                    <?= $label ?>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- DOCUMENTE AUTO -->
        <h2 class="text-xl font-bold mt-6 mb-2">Documente auto</h2>

        <!-- ITP -->
        <div class="border rounded p-4 mb-4">
            <h3 class="font-semibold mb-3">ITP</h3>
            <label class="block mb-1 text-sm">Expiră la</label>
            <input type="date" name="itp_expira"
                   value="<?= htmlspecialchars($_POST['itp_expira'] ?? '') ?>"
                   class="w-full p-2 border rounded">
        </div>

        <!-- RCA -->
        <div class="border rounded p-4 mb-4">
            <h3 class="font-semibold mb-3">RCA</h3>
            <label class="block mb-1 text-sm">Expiră la</label>
            <input type="date" name="rca_expira"
                   value="<?= htmlspecialchars($_POST['rca_expira'] ?? '') ?>"
                   class="w-full p-2 border rounded">
        </div>

        <!-- ROVINIETĂ -->
        <div class="border rounded p-4 mb-4">
            <h3 class="font-semibold mb-3">Rovinietă</h3>
            <label class="block mb-1 text-sm">Expiră la</label>
            <input type="date" name="rovinieta_expira"
                   value="<?= htmlspecialchars($_POST['rovinieta_expira'] ?? '') ?>"
                   class="w-full p-2 border rounded">
        </div>

        <!-- ALTE DOCUMENTE -->
        <div class="border rounded p-4 mb-4">
            <h3 class="font-semibold mb-3">Alte documente</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block mb-1 text-sm">CASCO expiră la</label>
                    <input type="date" name="casco_expira"
                           value="<?= htmlspecialchars($_POST['casco_expira'] ?? '') ?>"
                           class="w-full p-2 border rounded">
                </div>
                <div>
                    <label class="block mb-1 text-sm">Copie conformă expiră la</label>
                    <input type="date" name="copie_conforma_expira"
                           value="<?= htmlspecialchars($_POST['copie_conforma_expira'] ?? '') ?>"
                           class="w-full p-2 border rounded">
                </div>
                <div>
                    <label class="block mb-1 text-sm">Tahograf expiră la</label>
                    <input type="date" name="tahograf_expira"
                           value="<?= htmlspecialchars($_POST['tahograf_expira'] ?? '') ?>"
                           class="w-full p-2 border rounded">
                </div>
            </div>
        </div>

        <!-- AUTORIZAȚIE DN1 -->
        <div class="border rounded p-4 mb-6">
            <h3 class="font-semibold mb-3">Autorizație DN1</h3>
            <label class="block mb-1 text-sm">Expiră la</label>
            <input type="date" name="autorizatie_dn1_expira"
                   value="<?= htmlspecialchars($_POST['autorizatie_dn1_expira'] ?? '') ?>"
                   class="w-full p-2 border rounded">
        </div>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează
        </button>

    </form>

</div>

<script>
const tipSelect = document.getElementById('tip_proprietate');
const expWrap  = document.getElementById('contract_expira_wrap');

function toggleContract() {
    const v = tipSelect.value;
    if (v === 'leasing' || v === 'inchiriat') {
        expWrap.style.display = 'block';
    } else {
        expWrap.style.display = 'none';
    }
}
toggleContract();
tipSelect.addEventListener('change', toggleContract);
</script>

</body>
</html>
