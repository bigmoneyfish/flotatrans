<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();
require_once __DIR__ . "/../Tahograf/_angajati_status.php";

/**
 * Culoare rând în funcție de zile rămase
 */
function rowColor($days) {
    if ($days <= 0)  return "bg-red-300";     // expirat / azi
    if ($days <= 7)  return "bg-red-200";     // sub 7 zile
    if ($days <= 30) return "bg-yellow-200";  // sub 30 de zile
    return "";
}

/* ---------------------------------
   1) MAȘINI – expirări
----------------------------------*/
$masini = $conn->query("
    SELECT 
        id,
        numar_inmatriculare,
        rca_expira,
        itp_expira,
        rovinieta_expira,
        casco_expira,
        copie_conforma_expira,
        tahograf_expira,
        data_contract_expira,
        autorizatie_dn1_expira
    FROM masini
");

/* ---------------------------------
   2) REMORCI – expirări
----------------------------------*/
$remorci = $conn->query("
    SELECT 
        id,
        numar_inmatriculare,
        rca_expira,
        itp_expira,
        rovinieta_expira,
        data_expirare_contract
    FROM remorci
");

/* ---------------------------------
   3) DOCUMENTE GENERALE
----------------------------------*/
$documente = $conn->query("
    SELECT d.*,
           COALESCE(m.numar_inmatriculare, r.numar_inmatriculare) AS vehicul
    FROM documente d
    LEFT JOIN masini m  ON d.masina_id  = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    WHERE d.data_expirare IS NOT NULL
      AND d.data_expirare >= CURDATE()
    ORDER BY d.data_expirare ASC
");
$documente_tipuri = $conn->query("
    SELECT DISTINCT tip FROM documente
    WHERE data_expirare IS NOT NULL AND data_expirare >= CURDATE() AND tip IS NOT NULL AND tip <> ''
    ORDER BY tip
");

/* ---------------------------------
   4) ÎNTREȚINERE AUTO – revizii
----------------------------------*/
$intretinere = $conn->query("
    SELECT ia.*, 
           m.numar_inmatriculare,
           DATEDIFF(ia.data_urmatoare_revizie, CURDATE()) AS zile
    FROM intretinere_auto ia
    JOIN masini m ON ia.masina_id = m.id
    ORDER BY ia.data_urmatoare_revizie ASC
");

/* ---------------------------------
   5) TAHOGRAF – carduri și camioane
----------------------------------*/

// Carduri tahograf (șoferi) – șoferii dezactivați apar la final și sunt marcați (dezactivat)
$carduriRes = $conn->query("
    SELECT c.*,
           DATEDIFF(c.urmatoare_desc, CURDATE()) AS zile
    FROM carduri_tahograf c
    WHERE DATEDIFF(c.urmatoare_desc, CURDATE()) <= 90
    ORDER BY c.urmatoare_desc ASC, c.nume_sofer ASC
");
$angajatiIndex = tahograf_build_angajati_index($conn);
$carduri = [];
while ($carduriRes && ($row = $carduriRes->fetch_assoc())) {
    $status = tahograf_get_angajat_status_for_card((string)$row['nume_sofer'], $angajatiIndex);
    $row['activ_angajat'] = $status['matched'] ? (int)$status['activ'] : 1;
    $carduri[] = $row;
}
tahograf_sort_cards_with_inactive_last($carduri);

// Tahografe camioane
$tahografe = $conn->query("
    SELECT t.*, 
           m.numar_inmatriculare AS camion_nr,
           DATEDIFF(t.urmatoare_desc, CURDATE()) AS zile
    FROM tahograf_camion t
    LEFT JOIN masini m ON t.camion_id = m.id
    WHERE DATEDIFF(t.urmatoare_desc, CURDATE()) <= 90
    ORDER BY t.urmatoare_desc ASC
");

/* ---------------------------------
   6) MENTENANȚĂ – amortizări intervenții
----------------------------------*/
$mentenanta = $conn->query("
    SELECT f.*, 
           COALESCE(m.numar_inmatriculare, r.numar_inmatriculare) AS vehicul,
           DATEDIFF(f.data_amortizare, CURDATE()) AS zile
    FROM mentenanta f
    LEFT JOIN masini  m ON f.masina_id  = m.id
    LEFT JOIN remorci r ON f.remorca_id = r.id
    WHERE f.data_amortizare IS NOT NULL
    ORDER BY f.data_amortizare ASC
");


/* ---------------------------------
   7) ANGAJAȚI – documente expirabile
----------------------------------*/
$angajati_docs = false;
$angajati_docs_tipuri = false;
$checkCol = $conn->query("SHOW COLUMNS FROM angajati_documente LIKE 'data_expirare'");
if ($checkCol && $checkCol->num_rows > 0) {
    $angajati_docs = $conn->query("        SELECT ad.*, a.nume AS angajat_nume,
               DATEDIFF(ad.data_expirare, CURDATE()) AS zile
        FROM angajati_documente ad
        JOIN angajati a ON a.id = ad.angajat_id
        WHERE ad.data_expirare IS NOT NULL
          AND DATEDIFF(ad.data_expirare, CURDATE()) <= 90
        ORDER BY ad.data_expirare ASC
    ");
    $angajati_docs_tipuri = $conn->query("
        SELECT DISTINCT tip_document FROM angajati_documente
        WHERE data_expirare IS NOT NULL AND DATEDIFF(data_expirare, CURDATE()) <= 90
          AND tip_document IS NOT NULL AND tip_document <> ''
        ORDER BY tip_document
    ");
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Remindere</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        html { scroll-behavior: smooth; }
    </style>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 mb-10 max-w-6xl">

    <h1 class="text-3xl font-bold mb-6">Remindere Expirări</h1>

    <!-- TAB-uri -->
    <div class="flex flex-wrap gap-3 mb-8">
        <a href="#masini" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">🚚 Mașini</a>
        <a href="#remorci" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">🛞 Remorci</a>
        <a href="#documente" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">📄 Documente</a>
        <a href="#angajati" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">👷 Angajați</a>
        <a href="#intretinere" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">🛠️ Întreținere auto</a>
        <a href="#tahograf" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">⏱️ Tahograf</a>
        <a href="#mentenanta" class="px-3 py-2 rounded bg-white shadow text-sm hover:bg-blue-50">⚙️ Mentenanță</a>
    </div>

    <!-- ======================
         1) MAȘINI
    ======================= -->
    <h2 id="masini" class="text-2xl font-bold mb-3">🚚 Mașini – Documente expirabile</h2>
    <div class="flex items-center gap-2 mb-2">
        <label class="text-sm font-semibold text-gray-600">Filtrează după tip:</label>
        <select class="filterTip border rounded px-2 py-1 text-sm" data-target="tbl-masini" onchange="filterByTip(this)">
            <option value="">Toate</option>
            <?php foreach (['RCA','ITP','Rovinietă','CASCO','Copie conformă','Tahograf','Autorizație DN1','Leasing/Chirie'] as $tipOpt): ?>
                <option value="<?= htmlspecialchars($tipOpt) ?>"><?= htmlspecialchars($tipOpt) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
        <table class="min-w-full text-sm" id="tbl-masini">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Mașină</th>
                    <th class="p-2 text-left">Tip</th>
                    <th class="p-2 text-left">Expiră la</th>
                    <th class="p-2 text-left">Zile rămase</th>
                    <th class="p-2 text-left">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">

            <?php
            // ✅ colectăm toate rândurile (toate documentele tuturor mașinilor),
            // apoi sortăm: colorate (<=30 zile) sus, apoi restul, ambele după zile ASC
            $rows_masini = [];

            while ($m = $masini->fetch_assoc()):
                $items = [
                    ["label" => "RCA",            "date" => $m['rca_expira']],
                    ["label" => "ITP",            "date" => $m['itp_expira']],
                    ["label" => "Rovinietă",      "date" => $m['rovinieta_expira']],
                    ["label" => "CASCO",          "date" => $m['casco_expira']],
                    ["label" => "Copie conformă", "date" => $m['copie_conforma_expira']],
                    ["label" => "Tahograf",       "date" => $m['tahograf_expira']],
                    ["label" => "Autorizație DN1","date" => $m['autorizatie_dn1_expira']],
                    ["label" => "Leasing/Chirie", "date" => $m['data_contract_expira']],
                ];

                foreach ($items as $it):
                    if (!$it["date"]) continue;

                    $days  = ceil((strtotime($it["date"]) - time()) / 86400);
                    $color = rowColor($days);

                    $rows_masini[] = [
                        "alert" => ($days <= 30) ? 0 : 1, // 0 = sus
                        "days"  => $days,
                        "color" => $color,
                        "m"     => $m,
                        "it"    => $it,
                    ];
                endforeach;
            endwhile;

            usort($rows_masini, function($a, $b) {
                // 1) alert (0 înainte de 1)
                // 2) zile (asc)
                if ($a["alert"] !== $b["alert"]) return $a["alert"] <=> $b["alert"];
                return $a["days"] <=> $b["days"];
            });

            foreach ($rows_masini as $row):
            ?>
                <tr class="hover:bg-gray-50 <?= $row['color'] ?>" data-tip="<?= htmlspecialchars($row['it']['label']) ?>">
                    <td class="p-2 font-semibold"><?= $row["m"]["numar_inmatriculare"] ?></td>
                    <td class="p-2"><?= $row["it"]["label"] ?></td>
                    <td class="p-2"><?= $row["it"]["date"] ?></td>
                    <td class="p-2 font-bold"><?= $row["days"] ?> zile</td>
                    <td class="p-2">
                        <a href="/flotatrans/Masini/edit?id=<?= $row['m']['id'] ?>" class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Files/index?type=masini&id=<?= $row['m']['id'] ?>" class="text-purple-700 hover:underline">Documente</a>
                    </td>
                </tr>
            <?php endforeach; ?>

            </tbody>
        </table>
    </div>



    <!-- ======================
         2) REMORCI
    ======================= -->
    <h2 id="remorci" class="text-2xl font-bold mb-3">🛞 Remorci – Documente expirabile</h2>
    <div class="flex items-center gap-2 mb-2">
        <label class="text-sm font-semibold text-gray-600">Filtrează după tip:</label>
        <select class="filterTip border rounded px-2 py-1 text-sm" data-target="tbl-remorci" onchange="filterByTip(this)">
            <option value="">Toate</option>
            <?php foreach (['RCA','ITP','Rovinietă','Contract'] as $tipOpt): ?>
                <option value="<?= htmlspecialchars($tipOpt) ?>"><?= htmlspecialchars($tipOpt) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
        <table class="min-w-full text-sm" id="tbl-remorci">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Remorcă</th>
                    <th class="p-2 text-left">Tip</th>
                    <th class="p-2 text-left">Expiră la</th>
                    <th class="p-2 text-left">Zile rămase</th>
                    <th class="p-2 text-left">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php
            // ✅ aceeași logică pentru remorci
            $rows_remorci = [];

            while ($r = $remorci->fetch_assoc()):
                $items = [
                    ["label" => "RCA",       "date" => $r['rca_expira']],
                    ["label" => "ITP",       "date" => $r['itp_expira']],
                    ["label" => "Rovinietă", "date" => $r['rovinieta_expira']],
                    ["label" => "Contract",  "date" => $r['data_expirare_contract']],
                ];

                foreach ($items as $it):
                    if (!$it["date"]) continue;

                    $days  = ceil((strtotime($it["date"]) - time()) / 86400);
                    $color = rowColor($days);

                    $rows_remorci[] = [
                        "alert" => ($days <= 30) ? 0 : 1,
                        "days"  => $days,
                        "color" => $color,
                        "r"     => $r,
                        "it"    => $it,
                    ];
                endforeach;
            endwhile;

            usort($rows_remorci, function($a, $b) {
                if ($a["alert"] !== $b["alert"]) return $a["alert"] <=> $b["alert"];
                return $a["days"] <=> $b["days"];
            });

            foreach ($rows_remorci as $row):
            ?>
                <tr class="hover:bg-gray-50 <?= $row['color'] ?>" data-tip="<?= htmlspecialchars($row['it']['label']) ?>">
                    <td class="p-2 font-semibold"><?= $row["r"]["numar_inmatriculare"] ?></td>
                    <td class="p-2"><?= $row["it"]["label"] ?></td>
                    <td class="p-2"><?= $row["it"]["date"] ?></td>
                    <td class="p-2 font-bold"><?= $row["days"] ?> zile</td>
                    <td class="p-2">
                        <a href="/flotatrans/Remorci/edit?id=<?= $row['r']['id'] ?>" class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Files/index?type=remorci&id=<?= $row['r']['id'] ?>" class="text-purple-700 hover:underline">Documente</a>
                    </td>
                </tr>
            <?php endforeach; ?>

            </tbody>
        </table>
    </div>

    <!-- ======================
         3) DOCUMENTE GENERALE
    ======================= -->
    <h2 id="documente" class="text-2xl font-bold mb-3">📄 Documente suplimentare</h2>
    <div class="flex items-center gap-2 mb-2">
        <label class="text-sm font-semibold text-gray-600">Filtrează după tip:</label>
        <select class="filterTip border rounded px-2 py-1 text-sm" data-target="tbl-documente" onchange="filterByTip(this)">
            <option value="">Toate</option>
            <?php while ($dt = $documente_tipuri->fetch_assoc()): ?>
                <option value="<?= htmlspecialchars(strtoupper($dt['tip'])) ?>"><?= htmlspecialchars(strtoupper($dt['tip'])) ?></option>
            <?php endwhile; ?>
        </select>
    </div>
    <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
        <table class="min-w-full text-sm" id="tbl-documente">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Vehicul</th>
                    <th class="p-2 text-left">Tip</th>
                    <th class="p-2 text-left">Număr</th>
                    <th class="p-2 text-left">Expiră</th>
                    <th class="p-2 text-left">Zile</th>
                    <th class="p-2 text-left">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($d = $documente->fetch_assoc()): ?>
                <?php
                $days = ceil((strtotime($d["data_expirare"]) - time()) / 86400);
                $color = rowColor($days);
                ?>
                <tr class="hover:bg-gray-50 <?= $color ?>" data-tip="<?= htmlspecialchars(strtoupper($d['tip'])) ?>">
                    <td class="p-2 font-semibold"><?= $d["vehicul"] ?></td>
                    <td class="p-2"><?= strtoupper($d["tip"]) ?></td>
                    <td class="p-2"><?= $d["numar_document"] ?: "-" ?></td>
                    <td class="p-2"><?= $d["data_expirare"] ?></td>
                    <td class="p-2 font-bold"><?= $days ?> zile</td>
                    <td class="p-2">
                        <a href="/flotatrans/Documente/edit?id=<?= $d['id'] ?>" class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Files/index?type=documente&id=<?= $d['id'] ?>" class="text-purple-700 hover:underline">Documente</a>
                    </td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>
    </div>

    

    <!-- ======================
         3B) ANGAJAȚI – documente expirabile
    ======================= -->
    <h2 id="angajati" class="text-2xl font-bold mb-3">👷 Angajați – Documente expirabile</h2>

    <?php if (!$angajati_docs): ?>
        <div class="bg-white rounded-lg shadow mb-10 p-4 text-sm">
            <p class="text-gray-700">Nu pot afișa documentele angajaților deoarece lipsesc coloanele necesare în <b>angajati_documente</b>.</p>
            <p class="text-gray-700 mt-2">Rulează <b>Angajati_patch.sql</b> (coloane: <code>tip_document</code>, <code>data_expirare</code>) și reîncarcă pagina.</p>
        </div>
    <?php else: ?>
        <div class="flex items-center gap-2 mb-2">
            <label class="text-sm font-semibold text-gray-600">Filtrează după tip:</label>
            <select class="filterTip border rounded px-2 py-1 text-sm" data-target="tbl-angajati" onchange="filterByTip(this)">
                <option value="">Toate</option>
                <?php while ($at = $angajati_docs_tipuri->fetch_assoc()): ?>
                    <option value="<?= htmlspecialchars($at['tip_document']) ?>"><?= htmlspecialchars($at['tip_document']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
            <table class="min-w-full text-sm" id="tbl-angajati">
                <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                    <tr>
                        <th class="p-2 text-left">Angajat</th>
                        <th class="p-2 text-left">Tip document</th>
                        <th class="p-2 text-left">Expiră la</th>
                        <th class="p-2 text-left">Zile rămase</th>
                        <th class="p-2 text-left">Acțiuni</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">

                <?php while ($ad = $angajati_docs->fetch_assoc()): ?>
                    <?php
                        $days = (int)$ad['zile'];
                        $color = rowColor($days);
                        $tip = $ad['tip_document'] ?? '';
                    ?>
                    <tr class="hover:bg-gray-50 <?= $color ?>" data-tip="<?= htmlspecialchars($tip) ?>">
                        <td class="p-2 font-semibold"><?= htmlspecialchars($ad['angajat_nume'] ?? '-') ?></td>
                        <td class="p-2"><?= htmlspecialchars($tip ?: 'Document') ?></td>
                        <td class="p-2"><?= htmlspecialchars($ad['data_expirare'] ?? '-') ?></td>
                        <td class="p-2 font-bold"><?= $days ?> zile</td>
                        <td class="p-2">
                            <a href="/flotatrans/Angajati/view?id=<?= (int)$ad['angajat_id'] ?>" class="text-blue-600 hover:underline mr-3">Vezi angajat</a>
                            <?php if (!empty($ad['cale'])): ?>
                                <a href="<?= htmlspecialchars($ad['cale']) ?>" target="_blank" class="text-purple-700 hover:underline">Deschide</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>

                </tbody>
            </table>
        </div>
    <?php endif; ?>
<!-- ======================
         4) REVIZII / ÎNTREȚINERE
    ======================= -->
    <h2 id="intretinere" class="text-2xl font-bold mb-3">🛠️ Revizii tehnice</h2>
    <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Mașină</th>
                    <th class="p-2 text-left">Km actuali</th>
                    <th class="p-2 text-left">Km următoare</th>
                    <th class="p-2 text-left">Revizie la</th>
                    <th class="p-2 text-left">Zile</th>
                    <th class="p-2 text-left">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($ia = $intretinere->fetch_assoc()): ?>
                <?php
                $days = (int)$ia["zile"];
                $color = rowColor($days);
                ?>
                <tr class="hover:bg-gray-50 <?= $color ?>">
                    <td class="p-2 font-semibold"><?= $ia["numar_inmatriculare"] ?></td>
                    <td class="p-2"><?= $ia["km_actuali"] ?> km</td>
                    <td class="p-2"><?= $ia["km_urmator_revizie"] ?> km</td>
                    <td class="p-2"><?= $ia["data_urmatoare_revizie"] ?></td>
                    <td class="p-2 font-bold"><?= $days ?> zile</td>
                    <td class="p-2">
                        <a href="/flotatrans/Intretinere/edit?id=<?= $ia['id'] ?>" class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Files/index?type=intretinere_auto&id=<?= $ia['id'] ?>" class="text-purple-700 hover:underline">Documente</a>
                    </td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>
    </div>

    <!-- ======================
         5) TAHOGRAF – carduri și camioane
    ======================= -->
    <h2 id="tahograf" class="text-2xl font-bold mb-3">⏱️ Tahograf – carduri & dispozitive</h2>

    <!-- Carduri tahograf -->
    <h3 class="text-xl font-semibold mb-2 mt-4">Carduri șoferi</h3>
    <div class="bg-white rounded-lg shadow mb-6 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Șofer</th>
                    <th class="p-2 text-left">Ultima descărcare</th>
                    <th class="p-2 text-left">Următoarea</th>
                    <th class="p-2 text-left">Zile</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">

            <?php foreach ($carduri as $c): ?>
                <?php $dezactivat = ((int)$c["activ_angajat"] === 0); $color = $dezactivat ? "bg-gray-100 text-gray-500" : rowColor($c["zile"]); $soferLabel = $c["nume_sofer"] . ($dezactivat ? " (dezactivat)" : ""); ?>
                <tr class="hover:bg-gray-50 <?= $color ?>">
                    <td class="p-2 font-semibold"><?= htmlspecialchars($soferLabel) ?></td>
                    <td class="p-2"><?= $c["data_ultima_desc"] ?></td>
                    <td class="p-2"><?= $c["urmatoare_desc"] ?></td>
                    <td class="p-2 font-bold"><?= $c["zile"] ?> zile</td>
                </tr>
            <?php endforeach; ?>

            </tbody>
        </table>
    </div>

    <!-- Tahografe camioane -->
    <h3 class="text-xl font-semibold mb-2 mt-6">Tahografe camioane</h3>
    <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Camion</th>
                    <th class="p-2 text-left">Ultima descărcare</th>
                    <th class="p-2 text-left">Următoarea</th>
                    <th class="p-2 text-left">Zile</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($t = $tahografe->fetch_assoc()): ?>
                <?php $color = rowColor($t["zile"]); ?>
                <tr class="hover:bg-gray-50 <?= $color ?>">
                    <td class="p-2 font-semibold"><?= $t["camion_nr"] ?></td>
                    <td class="p-2"><?= $t["data_ultima_desc"] ?></td>
                    <td class="p-2"><?= $t["urmatoare_desc"] ?></td>
                    <td class="p-2 font-bold"><?= $t["zile"] ?> zile</td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>
    </div>

    <!-- ======================
         6) MENTENANȚĂ – amortizări
    ======================= -->
    <h2 id="mentenanta" class="text-2xl font-bold mb-3">⚙️ Mentenanță – amortizări intervenții</h2>
    <div class="bg-white rounded-lg shadow mb-10 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-2 text-left">Vehicul</th>
                    <th class="p-2 text-left">Descriere</th>
                    <th class="p-2 text-left">Data intervenției</th>
                    <th class="p-2 text-left">Amortizare la</th>
                    <th class="p-2 text-left">Zile</th>
                    <th class="p-2 text-left">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($f = $mentenanta->fetch_assoc()): ?>
                <?php $color = rowColor($f["zile"]); ?>
                <tr class="hover:bg-gray-50 <?= $color ?>">
                    <td class="p-2 font-semibold"><?= $f["vehicul"] ?></td>
                    <td class="p-2"><?= nl2br($f["descriere"]) ?></td>
                    <td class="p-2"><?= $f["data"] ?></td>
                    <td class="p-2"><?= $f["data_amortizare"] ?></td>
                    <td class="p-2 font-bold"><?= $f["zile"] ?> zile</td>
                    <td class="p-2">
                        <a href="/flotatrans/Mentenanta/edit_fisa?id=<?= $f['id'] ?>" class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Files/index?type=mentenanta&id=<?= $f['id'] ?>" class="text-purple-700 hover:underline">Documente</a>
                    </td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>
    </div>

</div>

<script>
function filterByTip(select) {
    const val   = select.value;
    const table = document.getElementById(select.dataset.target);
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(tr => {
        tr.style.display = (!val || tr.dataset.tip === val) ? '' : 'none';
    });
}
</script>

</body>
</html>
