<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
$canManageDocs = in_array($role, ['admin', 'secretara'], true);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    die("ID invalid.");
}

$angajat = $conn->query("SELECT * FROM angajati WHERE id = $id")->fetch_assoc();
if (!$angajat) {
    die("Angajatul nu există.");
}

$tab = $_GET['tab'] ?? 'detalii';

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h2 class="text-2xl font-bold">Angajat: <?= htmlspecialchars($angajat['nume']) ?></h2>
    <div class="flex gap-2">
        <?php if ($isAdmin): ?>
            <a href="edit.php?id=<?= $id ?>" class="px-3 py-1.5 bg-amber-600 text-white rounded text-xs hover:bg-amber-700">
                Edit
            </a>
        <?php endif; ?>
        <a href="list.php" class="px-3 py-1.5 bg-gray-600 text-white rounded text-xs hover:bg-gray-700">
            Înapoi
        </a>
    </div>
</div>

<!-- TAB NAV -->
<div class="mb-4 border-b border-gray-200">
    <nav class="flex flex-wrap gap-2 text-sm">
        <?php
        $tabs = [
            'detalii' => 'Detalii',
            'amenzi' => 'Amenzi',
            'daune' => 'Daune',
            'concedii' => 'Concedii',
            'documente' => 'Documente',
            'incetari' => 'Încetări CIM'
        ];
        foreach ($tabs as $key => $label):
            $active = ($tab === $key);
        ?>
            <a href="view.php?id=<?= $id ?>&tab=<?= $key ?>"
               class="px-3 py-2 border-b-2 <?= $active ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-600 hover:text-gray-800' ?>">
                <?= $label ?>
            </a>
        <?php endforeach; ?>
    </nav>
</div>

<?php if ($tab === 'detalii'): ?>

    <div class="bg-white border rounded-lg p-4 mb-6 text-sm">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div><span class="font-semibold">Nume:</span> <?= htmlspecialchars($angajat['nume']) ?></div>
            <div><span class="font-semibold">Funcție:</span> <?= htmlspecialchars($angajat['functie']) ?></div>
            <div><span class="font-semibold">CNP:</span> <?= htmlspecialchars($angajat['cnp']) ?></div>
            <div><span class="font-semibold">Telefon:</span> <?= htmlspecialchars($angajat['telefon']) ?></div>
            <div class="md:col-span-2">
                <span class="font-semibold">Adresă:</span> <?= htmlspecialchars($angajat['adresa']) ?>
            </div>
            <div><span class="font-semibold">Data angajării:</span> <?= htmlspecialchars($angajat['data_angajarii']) ?></div>
            <div><span class="font-semibold">Data încetării:</span> <?= $angajat['data_incetare'] ?: '-' ?></div>
            <div>
                <span class="font-semibold">Status:</span>
                <?php if ($angajat['activ']): ?>
                    <span class="inline-block ml-1 px-2 py-0.5 text-[10px] rounded bg-green-100 text-green-700">Activ</span>
                <?php else: ?>
                    <span class="inline-block ml-1 px-2 py-0.5 text-[10px] rounded bg-red-100 text-red-700">Inactiv</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php elseif ($tab === 'amenzi'): ?>

    <?php
    $amenzi = $conn->query("SELECT * FROM angajati_amenzi WHERE angajat_id = $id ORDER BY data DESC, id DESC");
    ?>
    <div class="flex justify-between items-center mb-2">
        <h3 class="text-lg font-bold">Amenzi</h3>
        <?php if ($isAdmin): ?>
            <a href="amenzi_add.php?angajat_id=<?= $id ?>" class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                + Adaugă amendă
            </a>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-lg overflow-x-auto mb-6 text-xs">
        <table class="w-full">
            <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
                <tr>
                    <th class="px-2 py-1 border text-left">Data</th>
                    <th class="px-2 py-1 border text-left">Tip</th>
                    <th class="px-2 py-1 border text-right">Sumă</th>
                    <th class="px-2 py-1 border text-left">Descriere</th>
                    <th class="px-2 py-1 border text-left">Status</th>
                    <?php if ($isAdmin): ?>
                        <th class="px-2 py-1 border text-right">Acțiuni</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if ($amenzi->num_rows === 0): ?>
                <tr><td colspan="<?= $isAdmin ? 6 : 5 ?>" class="px-2 py-2 text-center text-gray-500">Nu există amenzi.</td></tr>
            <?php else: ?>
                <?php while($a = $amenzi->fetch_assoc()): ?>
                    <tr class="border-t">
                        <td class="px-2 py-1 border"><?= htmlspecialchars($a['data']) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($a['tip']) ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format((float)$a['suma'], 2) ?></td>
                        <td class="px-2 py-1 border"><?= nl2br(htmlspecialchars($a['descriere'])) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($a['status']) ?></td>
                        <?php if ($isAdmin): ?>
                            <td class="px-2 py-1 border text-right">
                                <a href="amenzi_delete.php?id=<?= $a['id'] ?>&angajat_id=<?= $id ?>"
                                   onclick="return confirm('Ștergi această amendă?');"
                                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700 text-[11px]">
                                    Del
                                </a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'daune'): ?>

    <?php
    $daune = $conn->query("SELECT * FROM angajati_daune WHERE angajat_id = $id ORDER BY data DESC, id DESC");
    ?>
    <div class="flex justify-between items-center mb-2">
        <h3 class="text-lg font-bold">Daune</h3>
        <?php if ($isAdmin): ?>
            <a href="daune_add.php?angajat_id=<?= $id ?>" class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                + Adaugă daună
            </a>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-lg overflow-x-auto mb-6 text-xs">
        <table class="w-full">
            <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
                <tr>
                    <th class="px-2 py-1 border text-left">Data</th>
                    <th class="px-2 py-1 border text-left">Tip</th>
                    <th class="px-2 py-1 border text-right">Sumă</th>
                    <th class="px-2 py-1 border text-left">Descriere</th>
                    <th class="px-2 py-1 border text-left">Status</th>
                    <?php if ($isAdmin): ?>
                        <th class="px-2 py-1 border text-right">Acțiuni</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if ($daune->num_rows === 0): ?>
                <tr><td colspan="<?= $isAdmin ? 6 : 5 ?>" class="px-2 py-2 text-center text-gray-500">Nu există daune.</td></tr>
            <?php else: ?>
                <?php while($d = $daune->fetch_assoc()): ?>
                    <tr class="border-t">
                        <td class="px-2 py-1 border"><?= htmlspecialchars($d['data']) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($d['tip']) ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format((float)$d['suma'], 2) ?></td>
                        <td class="px-2 py-1 border"><?= nl2br(htmlspecialchars($d['descriere'])) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($d['status']) ?></td>
                        <?php if ($isAdmin): ?>
                            <td class="px-2 py-1 border text-right">
                                <a href="daune_delete.php?id=<?= $d['id'] ?>&angajat_id=<?= $id ?>"
                                   onclick="return confirm('Ștergi această daună?');"
                                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700 text-[11px]">
                                    Del
                                </a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'concedii'): ?>

    <?php
    $concedii = $conn->query("SELECT * FROM angajati_concedii WHERE angajat_id = $id ORDER BY data_start DESC, id DESC");
    ?>
    <div class="flex justify-between items-center mb-2">
        <h3 class="text-lg font-bold">Concedii</h3>
        <?php if ($isAdmin): ?>
            <a href="concedii_add.php?angajat_id=<?= $id ?>" class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                + Adaugă concediu
            </a>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-lg overflow-x-auto mb-6 text-xs">
        <table class="w-full">
            <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
                <tr>
                    <th class="px-2 py-1 border text-left">Tip</th>
                    <th class="px-2 py-1 border text-left">Data start</th>
                    <th class="px-2 py-1 border text-left">Data sfârșit</th>
                    <th class="px-2 py-1 border text-right">Zile</th>
                    <th class="px-2 py-1 border text-left">Motiv</th>
                    <th class="px-2 py-1 border text-left">Fișier</th>
                    <?php if ($isAdmin): ?>
                        <th class="px-2 py-1 border text-right">Acțiuni</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if ($concedii->num_rows === 0): ?>
                <tr><td colspan="<?= $isAdmin ? 7 : 6 ?>" class="px-2 py-2 text-center text-gray-500">Nu există concedii.</td></tr>
            <?php else: ?>
                <?php while($c = $concedii->fetch_assoc()): ?>
                    <tr class="border-t">
                        <td class="px-2 py-1 border"><?= htmlspecialchars($c['tip']) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($c['data_start']) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($c['data_end']) ?></td>
                        <td class="px-2 py-1 border text-right"><?= (int)$c['zile'] ?></td>
                        <td class="px-2 py-1 border"><?= nl2br(htmlspecialchars($c['motiv'])) ?></td>
                        <td class="px-2 py-1 border">
                            <?php if (!empty($c['fisier'])): ?>
                                <a href="/uploads/concedii/<?= htmlspecialchars($c['fisier']) ?>" target="_blank"
                                   class="text-blue-600 underline">Deschide</a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <?php if ($isAdmin): ?>
                            <td class="px-2 py-1 border text-right">
                                <a href="concedii_delete.php?id=<?= $c['id'] ?>&angajat_id=<?= $id ?>"
                                   onclick="return confirm('Ștergi acest concediu?');"
                                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700 text-[11px]">
                                    Del
                                </a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'documente'): ?>

    <?php
    // Documente angajat
    $stmt = $conn->prepare("SELECT id, tip_document, nume_fisier, cale, data_expirare, incarcat_la FROM angajati_documente WHERE angajat_id = ? ORDER BY (data_expirare IS NULL) ASC, data_expirare ASC, incarcat_la DESC");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $docs = $stmt->get_result();

    $tipLabel = [
        'ci' => 'C.I.',
        'permis' => 'Permis',
        'card_tahograf' => 'Card tahograf',
        'atestat' => 'Atestat',
        'fisa_medicala' => 'Fișă medicală',
        'cazier' => 'Cazier'
    ];
    $today = new DateTime(date('Y-m-d'));
    ?>

    <div class="flex justify-between items-center mb-2">
        <h3 class="text-lg font-bold">Documente</h3>
    </div>

    <?php if ($canManageDocs): ?>
        <div class="bg-white border rounded-lg p-4 mb-4 text-sm">
            <form method="post" action="upload_doc.php" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                <input type="hidden" name="angajat_id" value="<?= $id ?>">
                <div>
                    <label class="block text-xs font-semibold mb-1">Tip document</label>
                    <select name="tip_document" id="tip_document" class="border rounded px-2 py-1 text-sm w-full" required>
                        <?php foreach ($tipLabel as $k => $lbl): ?>
                            <option value="<?= $k ?>"><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="wrap_exp">
                    <label class="block text-xs font-semibold mb-1">Data expirare (opțional)</label>
                    <input type="date" name="data_expirare" id="data_expirare" class="border rounded px-2 py-1 text-sm w-full">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold mb-1">Fișier</label>
                    <input type="file" name="document" class="border rounded px-2 py-1 text-sm w-full" required>
                    <div class="text-[11px] text-gray-500 mt-1">PDF/JPG/PNG/DOC/DOCX/XLS/XLSX</div>
                </div>
                <div>
                    <button type="submit" class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700 w-full">Încarcă</button>
                </div>
            </form>
        </div>
        <script>
        (function(){
            var sel = document.getElementById('tip_document');
            var exp = document.getElementById('wrap_exp');
            function sync(){
                if (!sel || !exp) return;
                // La "cazier" expirarea e de obicei goală; lăsăm opțional.
                if (sel.value === 'cazier') {
                    exp.style.opacity = '0.6';
                } else {
                    exp.style.opacity = '1';
                }
            }
            sel && sel.addEventListener('change', sync);
            sync();
        })();
        </script>
    <?php endif; ?>

    <div class="bg-white border rounded-lg overflow-x-auto mb-6 text-xs">
        <table class="w-full">
            <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
                <tr>
                    <th class="px-2 py-1 border text-left">Tip</th>
                    <th class="px-2 py-1 border text-left">Fișier</th>
                    <th class="px-2 py-1 border text-left">Expirare</th>
                    <th class="px-2 py-1 border text-right">Zile</th>
                    <th class="px-2 py-1 border text-left">Încărcat</th>
                    <?php if ($canManageDocs): ?>
                        <th class="px-2 py-1 border text-right">Acțiuni</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if ($docs->num_rows === 0): ?>
                <tr><td colspan="<?= $canManageDocs ? 6 : 5 ?>" class="px-2 py-2 text-center text-gray-500">Nu există documente.</td></tr>
            <?php else: ?>
                <?php while($d = $docs->fetch_assoc()): ?>
                    <?php
                        $rowClass = '';
                        $daysText = '-';
                        $expText = $d['data_expirare'] ? htmlspecialchars($d['data_expirare']) : '-';
                        if (!empty($d['data_expirare'])) {
                            $exp = new DateTime($d['data_expirare']);
                            $diff = (int)$today->diff($exp)->format('%r%a');
                            $daysText = $diff;
                            if ($diff < 0) {
                                $rowClass = 'bg-red-50';
                            } elseif ($diff <= 30) {
                                $rowClass = 'bg-amber-50';
                            }
                        }
                    ?>
                    <tr class="border-t <?= $rowClass ?>">
                        <td class="px-2 py-1 border"><?= htmlspecialchars($tipLabel[$d['tip_document']] ?? $d['tip_document']) ?></td>
                        <td class="px-2 py-1 border">
                            <a class="text-blue-600 underline" target="_blank" href="/flotatrans/<?= htmlspecialchars($d['cale']) ?>">
                                <?= htmlspecialchars($d['nume_fisier']) ?>
                            </a>
                        </td>
                        <td class="px-2 py-1 border"><?= $expText ?></td>
                        <td class="px-2 py-1 border text-right"><?= htmlspecialchars((string)$daysText) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($d['incarcat_la']) ?></td>
                        <?php if ($canManageDocs): ?>
                            <td class="px-2 py-1 border text-right">
                                <a href="delete_doc.php?id=<?= (int)$d['id'] ?>&angajat_id=<?= $id ?>"
                                   onclick="return confirm('Ștergi acest document?');"
                                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700 text-[11px]">Del</a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'incetari'): ?>

    <?php
    $incetari = $conn->query("SELECT * FROM angajati_incetari WHERE angajat_id = $id ORDER BY data_incetare DESC, id DESC");
    ?>
    <div class="flex justify-between items-center mb-2">
        <h3 class="text-lg font-bold">Încetări contract</h3>
        <?php if ($isAdmin): ?>
            <a href="incetari_add.php?angajat_id=<?= $id ?>" class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                + Adaugă încetare
            </a>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-lg overflow-x-auto mb-6 text-xs">
        <table class="w-full">
            <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
                <tr>
                    <th class="px-2 py-1 border text-left">Data încetării</th>
                    <th class="px-2 py-1 border text-left">Motiv</th>
                    <th class="px-2 py-1 border text-left">Fișier</th>
                    <?php if ($isAdmin): ?>
                        <th class="px-2 py-1 border text-right">Acțiuni</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if ($incetari->num_rows === 0): ?>
                <tr><td colspan="<?= $isAdmin ? 4 : 3 ?>" class="px-2 py-2 text-center text-gray-500">Nu există încetări.</td></tr>
            <?php else: ?>
                <?php while($irow = $incetari->fetch_assoc()): ?>
                    <tr class="border-t">
                        <td class="px-2 py-1 border"><?= htmlspecialchars($irow['data_incetare']) ?></td>
                        <td class="px-2 py-1 border"><?= nl2br(htmlspecialchars($irow['motiv'])) ?></td>
                        <td class="px-2 py-1 border">
                            <?php if (!empty($irow['fisier'])): ?>
                                <a href="/uploads/incetari/<?= htmlspecialchars($irow['fisier']) ?>" target="_blank"
                                   class="text-blue-600 underline">Deschide</a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <?php if ($isAdmin): ?>
                            <td class="px-2 py-1 border text-right">
                                <a href="incetari_delete.php?id=<?= $irow['id'] ?>&angajat_id=<?= $id ?>"
                                   onclick="return confirm('Ștergi această înregistrare?');"
                                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700 text-[11px]">
                                    Del
                                </a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php endif; ?>

<?php include "../../layout/footer.php"; ?>
