<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";
require_once "../../app/wialon_config.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');

// ID bursă
$id = intval($_GET['id']);

// ------------------------
// 1. BURSĂ GENERALĂ
// ------------------------
$stmt = $conn->prepare("SELECT * FROM bursa WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$bursa = $stmt->get_result()->fetch_assoc();

if (!$bursa) {
    die("Bursa nu a fost găsită.");
}

// ------------------------
// 2. LOCAȚII EXISTENTE
// ------------------------
$locatiiQ = $conn->prepare("SELECT * FROM bursa_locatii WHERE bursa_id = ? ORDER BY id ASC");
$locatiiQ->bind_param("i", $id);
$locatiiQ->execute();
$locatii = $locatiiQ->get_result();

// Dropdown-uri
$soferi = $conn->query("
    SELECT id, nume
    FROM angajati
    WHERE activ = 1
    ORDER BY nume
");

$camioane = $conn->query("SELECT id, numar_inmatriculare, gps_providers FROM masini ORDER BY numar_inmatriculare");
$remorci = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

include "../../layout/header.php";

function fmtDtLocal($v) {
    if (!$v || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') return '';
    $v = trim($v);
    if (strlen($v) === 10) return $v . 'T00:00';
    return str_replace(' ', 'T', substr($v, 0, 16));
}
?>


<h2 class="text-2xl font-bold mb-4">Editează bursă / tură</h2>

<form method="POST" action="/flotatrans/modules/Bursa/update.php" class="space-y-6">
    <input type="hidden" name="id" value="<?= $id ?>">

    <!-- Detalii generale -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-white p-4 rounded-lg border">
        <div>
            <label class="block text-xs font-semibold mb-1">Șofer</label>
            <select name="sofer_id" class="w-full border rounded px-2 py-1 text-sm" required>
                <?php while($s = $soferi->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>" <?= $s['id']==$bursa['sofer_id'] ? 'selected':'' ?>>
                        <?= htmlspecialchars($s['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Camion</label>
            <select name="camion_id" class="w-full border rounded px-2 py-1 text-sm" required>
                <?php while($c = $camioane->fetch_assoc()): ?>
                    <option value="<?= $c['id'] ?>" data-gps="<?= htmlspecialchars($c['gps_providers'] ?? '') ?>" <?= $c['id']==$bursa['camion_id'] ? 'selected':'' ?>>
                        <?= htmlspecialchars($c['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Remorcă</label>
            <select name="remorca_id" class="w-full border rounded px-2 py-1 text-sm">
                <option value="">- nu are -</option>
                <?php while($r = $remorci->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>" <?= $r['id']==$bursa['remorca_id'] ? 'selected':'' ?>>
                        <?= htmlspecialchars($r['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Tip cursă</label>
            <select name="tip_cursa" class="w-full border rounded px-2 py-1 text-sm">
                <option value="TUR" <?= $bursa['tip_cursa']=='TUR' ? 'selected':'' ?>>TUR</option>
                <option value="RETUR" <?= $bursa['tip_cursa']=='RETUR' ? 'selected':'' ?>>RETUR</option>
                <option value="AMBELE" <?= $bursa['tip_cursa']=='AMBELE' ? 'selected':'' ?>>AMBELE</option>
            </select>
        </div>

        <div class="md:col-span-2">
            <label class="block text-xs font-semibold mb-1">Observații generale</label>
            <textarea name="observatii_generale" rows="2" class="w-full border rounded px-2 py-1 text-sm">
<?= htmlspecialchars($bursa['observatii_generale']) ?>
            </textarea>
        </div>

        <!-- ✅ FIX: era $row (inexistent). Corect: $bursa -->
        <div class="md:col-span-3 flex items-center gap-2">
            <input type="checkbox" name="facturat" value="1" id="facturat"
                   <?= (int)$bursa['facturat'] === 1 ? 'checked' : '' ?>>
            <label for="facturat" class="text-sm font-semibold">Facturat</label>
        </div>
    </div>

    
    <div class="flex items-center justify-between">
        <h3 class="text-xl font-bold">Locații (curse din tură)</h3>
        <button type="button" onclick="addLocatie()" 
                class="px-3 py-1.5 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            + Adaugă locație
        </button>
    </div>

    <div id="locatii-container" class="space-y-4">
        <?php 
        $existingIndex = 0;
        while ($loc = $locatii->fetch_assoc()): 
            $idx = $existingIndex++;
        ?>
        <div class="bg-white border rounded-lg p-3" id="loc-<?= $idx ?>">
            <input type="hidden" name="locatii[<?= $idx ?>][id]" value="<?= $loc['id'] ?>">

            <div class="flex justify-between items-center mb-2">
                <span class="loc-nr text-xs font-semibold text-gray-500"></span>
                <button type="button" onclick="deleteLocatie(<?= $idx ?>)" 
                        class="text-xs text-red-600 hover:underline">Șterge</button>
            </div>


            <div class="mb-2 p-2 border border-dashed rounded">
                <div class="text-[11px] font-semibold text-gray-600 mb-1">KM mers pe gol (înainte de încărcare)</div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold">De la</label>
                        <input type="text" name="locatii[<?= $idx ?>][gol1_de_la]" value="<?= htmlspecialchars($loc['gol1_de_la'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold">Până la</label>
                        <input type="text" name="locatii[<?= $idx ?>][gol1_pana_la]" value="<?= htmlspecialchars($loc['gol1_pana_la'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold">KM</label>
                        <input type="number" step="0.1" name="locatii[<?= $idx ?>][gol1_km]" value="<?= htmlspecialchars($loc['gol1_km'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold">Consum</label>
                        <input type="number" step="0.01" name="locatii[<?= $idx ?>][gol1_consum]" value="<?= htmlspecialchars($loc['gol1_consum'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
                <div>
                    <label class="block text-[11px] font-semibold">Data și ora încărcare</label>
                    <input type="datetime-local" name="locatii[<?= $idx ?>][data_incarcare]"
                           value="<?= htmlspecialchars(fmtDtLocal($loc['data_incarcare'])) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>

                <div class="md:col-span-3">
                    <label class="block text-[11px] font-semibold">Loc încărcare</label>
                    <input type="text" name="locatii[<?= $idx ?>][loc_incarcare]"
                           value="<?= htmlspecialchars($loc['loc_incarcare']) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
                <div>
                    <label class="block text-[11px] font-semibold">Data și ora descărcare</label>
                    <input type="datetime-local" name="locatii[<?= $idx ?>][data_descarcare]"
                           value="<?= htmlspecialchars(fmtDtLocal($loc['data_descarcare'])) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>

                <div class="md:col-span-3 relative">
                    <label class="block text-[11px] font-semibold">Loc descărcare</label>
                    <input type="hidden" name="locatii[<?= $idx ?>][loc_descarcare]" class="loc-desc-hidden"
                           value="<?= htmlspecialchars($loc['loc_descarcare']) ?>">
                    <div class="loc-desc-box border rounded px-2 py-1 flex flex-wrap gap-1 min-h-[28px] cursor-text bg-white"
                         onclick="this.querySelector('.loc-desc-input').focus()">
                        <input type="text" class="loc-desc-input flex-1 outline-none text-xs min-w-[80px]"
                               placeholder="Caută sau adaugă (Enter)..." autocomplete="off">
                    </div>
                    <div class="loc-desc-dropdown absolute z-50 bg-white border rounded shadow-lg max-h-40 overflow-y-auto w-full hidden" style="top:100%;left:0"></div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
                <div>
                    <label class="block text-[11px] font-semibold">Comanda nr.</label>
                    <input type="text" name="locatii[<?= $idx ?>][comanda_nr]"
                           value="<?= htmlspecialchars($loc['comanda_nr']) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>

                <div class="md:col-span-3">
                    <label class="block text-[11px] font-semibold">Observații (galben din Excel)</label>
                    <input type="text" name="locatii[<?= $idx ?>][observatii]"
                           value="<?= htmlspecialchars($loc['observatii']) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                <div>
                    <label class="block text-[11px] font-semibold">KM</label>
                    <input type="number" step="0.1" name="locatii[<?= $idx ?>][km]"
                           value="<?= $loc['km'] ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>

                <div>
                    <label class="block text-[11px] font-semibold">Consum</label>
                    <input type="number" step="0.01" name="locatii[<?= $idx ?>][consum]"
                           value="<?= $loc['consum'] ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>

                <?php if ($isAdmin): ?>
                <div>
                    <label class="block text-[11px] font-semibold">Încasare</label>
                    <input type="number" step="0.01" min="0" name="locatii[<?= $idx ?>][incasare]"
                           value="<?= htmlspecialchars($loc['incasare'] ?? '') ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>

                <div>
                    <label class="block text-[11px] font-semibold mb-1">TVA</label>
                    <label class="inline-flex items-center gap-1 text-xs cursor-pointer">
                        <input type="checkbox" name="locatii[<?= $idx ?>][are_tva]" value="1"
                               <?= !empty($loc['are_tva']) ? 'checked' : '' ?>>
                        <span>Cu TVA
                            <select name="locatii[<?= $idx ?>][tva_procent]" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal">
                                <?php foreach([5,10,15,19,21] as $p): ?>
                                <option value="<?= $p ?>" <?= (($loc['tva_procent'] ?? 21) == $p) ? 'selected' : '' ?>><?= $p ?>%</option>
                                <?php endforeach; ?>
                            </select>
                        </span>
                    </label>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold">Alte comentarii</label>
                    <input type="text" name="locatii[<?= $idx ?>][alte_comentarii]"
                           value="<?= htmlspecialchars($loc['alte_comentarii']) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
                <?php else: ?>
                <div class="md:col-span-2">
                    <label class="block text-[11px] font-semibold">Alte comentarii</label>
                    <input type="text" name="locatii[<?= $idx ?>][alte_comentarii]"
                           value="<?= htmlspecialchars($loc['alte_comentarii']) ?>"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
                <?php endif; ?>
            </div>

            <div class="mt-1 flex items-center gap-2 flex-wrap">
                <select class="gps-provider-select hidden border rounded text-[11px] px-1 py-0.5"
                        onchange="updateGpsButtonLabel(this.closest('[id^=loc-]'))"></select>
                <button type="button"
                        class="gps-preia-btn bg-blue-600 text-white px-2 py-0.5 rounded text-[11px] hover:bg-blue-700 disabled:opacity-50"
                        onclick="preiaGpsForLoc(document.getElementById('loc-<?= $idx ?>'), this)">
                    🛰️ Preia km din GPS
                </button>
                <span class="wialon-status text-[11px] text-gray-500 ml-1"></span>
            </div>
        </div>
        <?php endwhile; ?>
    </div>

    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700">
        Salvează modificările
    </button>

</form>

<script>
let locIndex = <?= $existingIndex ?>;

/* Recalculează numerotare vizuală */
function renumberLocations() {
    document.querySelectorAll('#locatii-container > div').forEach((el, i) => {
        const nrSpan = el.querySelector(".loc-nr");
        if (nrSpan) nrSpan.textContent = "Locație #" + (i + 1);
    });
}

function deleteLocatie(idx) {
    const el = document.getElementById("loc-" + idx);
    if (el) el.remove();
    renumberLocations();
}

function addLocatie(data = {}) {
    const idx = locIndex++;
    const tpl = `
    <div class="bg-white border rounded-lg p-3" id="loc-${idx}">
        <div class="flex justify-between items-center mb-2">
            <span class="loc-nr text-xs font-semibold text-gray-500"></span>
            <button type="button" onclick="deleteLocatie(${idx})" 
                    class="text-xs text-red-600 hover:underline">Șterge</button>
        </div>


        <div class="mb-2 p-2 border border-dashed rounded">
            <div class="text-[11px] font-semibold text-gray-600 mb-1">KM mers pe gol (înainte de încărcare)</div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                <div>
                    <label class="block text-[11px] font-semibold">De la</label>
                    <input type="text" name="locatii[${idx}][gol1_de_la]" value="${data.gol1_de_la || ''}"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold">Până la</label>
                    <input type="text" name="locatii[${idx}][gol1_pana_la]" value="${data.gol1_pana_la || ''}"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold">KM</label>
                    <input type="number" step="0.1" name="locatii[${idx}][gol1_km]" value="${data.gol1_km || ''}"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold">Consum</label>
                    <input type="number" step="0.01" name="locatii[${idx}][gol1_consum]" value="${data.gol1_consum || ''}"
                           class="w-full border rounded px-2 py-1 text-xs">
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
            <div>
                <label class="block text-[11px] font-semibold">Data și ora încărcare</label>
                <input type="datetime-local" name="locatii[${idx}][data_incarcare]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>

            <div class="md:col-span-3">
                <label class="block text-[11px] font-semibold">Loc încărcare</label>
                <input type="text" name="locatii[${idx}][loc_incarcare]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
            <div>
                <label class="block text-[11px] font-semibold">Data și ora descărcare</label>
                <input type="datetime-local" name="locatii[${idx}][data_descarcare]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>

            <div class="md:col-span-3 relative">
                <label class="block text-[11px] font-semibold">Loc descărcare</label>
                <input type="hidden" name="locatii[${idx}][loc_descarcare]" class="loc-desc-hidden" value="">
                <div class="loc-desc-box border rounded px-2 py-1 flex flex-wrap gap-1 min-h-[28px] cursor-text bg-white" onclick="this.querySelector('.loc-desc-input').focus()">
                    <input type="text" class="loc-desc-input flex-1 outline-none text-xs min-w-[80px]" placeholder="Caută sau adaugă (Enter)..." autocomplete="off">
                </div>
                <div class="loc-desc-dropdown absolute z-50 bg-white border rounded shadow-lg max-h-40 overflow-y-auto w-full hidden" style="top:100%;left:0"></div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
            <div>
                <label class="block text-[11px] font-semibold">Comanda nr.</label>
                <input type="text" name="locatii[${idx}][comanda_nr]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>

            <div class="md:col-span-3">
                <label class="block text-[11px] font-semibold">Observații (galben din Excel)</label>
                <input type="text" name="locatii[${idx}][observatii]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
            <div>
                <label class="block text-[11px] font-semibold">KM</label>
                <input type="number" step="0.1" name="locatii[${idx}][km]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>

            <div>
                <label class="block text-[11px] font-semibold">Consum</label>
                <input type="number" step="0.01" name="locatii[${idx}][consum]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>

            <?php if ($isAdmin): ?>
            <div>
                <label class="block text-[11px] font-semibold">Încasare</label>
                <input type="number" step="0.01" min="0" name="locatii[${idx}][incasare]"
                       value="${data.incasare || ''}"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>

            <div>
                <label class="block text-[11px] font-semibold mb-1">TVA</label>
                <label class="inline-flex items-center gap-1 text-xs cursor-pointer">
                    <input type="checkbox" name="locatii[${idx}][are_tva]" value="1" ${data.are_tva == 1 ? "checked" : ""}>
                    <span>Cu TVA
                        <select name="locatii[${idx}][tva_procent]" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal"><option value="5">5%</option><option value="10">10%</option><option value="15">15%</option><option value="19">19%</option><option value="21" selected>21%</option></select>
                    </span>
                </label>
            </div>

            <div>
                <label class="block text-[11px] font-semibold">Alte comentarii</label>
                <input type="text" name="locatii[${idx}][alte_comentarii]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
            <?php else: ?>
            <div class="md:col-span-2">
                <label class="block text-[11px] font-semibold">Alte comentarii</label>
                <input type="text" name="locatii[${idx}][alte_comentarii]"
                       class="w-full border rounded px-2 py-1 text-xs">
            </div>
            <?php endif; ?>
        </div>

        <div class="mt-1 flex items-center gap-2 flex-wrap">
            <select class="gps-provider-select hidden border rounded text-[11px] px-1 py-0.5"
                    onchange="updateGpsButtonLabel(this.closest('[id^=loc-]'))"></select>
            <button type="button"
                    class="gps-preia-btn bg-blue-600 text-white px-2 py-0.5 rounded text-[11px] hover:bg-blue-700 disabled:opacity-50"
                    onclick="preiaGpsForLoc(document.getElementById('loc-${idx}'), this)">
                🛰️ Preia km din GPS
            </button>
            <span class="wialon-status text-[11px] text-gray-500 ml-1"></span>
        </div>
    </div>`;

    document.querySelector("#locatii-container").insertAdjacentHTML("beforeend", tpl);
    renumberLocations();
    initLocDescWidget(document.getElementById('loc-' + idx));
    buildGpsWidget(document.getElementById('loc-' + idx));
}

renumberLocations();
// Init widget pentru locațiile PHP-rendered existente
document.querySelectorAll('#locatii-container > div').forEach(card => { initLocDescWidget(card); buildGpsWidget(card); });

/* ── Helpers ──────────────────────────────────────────────────────── */
function escVal(s) {
    return String(s||'').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

/* ── Loc descărcare multi-select ──────────────────────────────────── */
function initLocDescWidget(cardEl) {
    const hiddenInput = cardEl.querySelector('.loc-desc-hidden');
    const box         = cardEl.querySelector('.loc-desc-box');
    const textInput   = cardEl.querySelector('.loc-desc-input');
    const dropdown    = cardEl.querySelector('.loc-desc-dropdown');
    if (!hiddenInput || !box || !textInput || !dropdown) return;

    let tags = [];

    function escHtml(s) { return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

    function renderTags() {
        box.querySelectorAll('.loc-tag').forEach(el => el.remove());
        tags.forEach((tag, i) => {
            const span = document.createElement('span');
            span.className = 'loc-tag inline-flex items-center gap-1 bg-blue-100 text-blue-800 text-xs px-2 py-0.5 rounded';
            span.innerHTML = escHtml(tag) + ' <button type="button" data-i="' + i + '" class="text-blue-500 hover:text-red-600 leading-none font-bold">&times;</button>';
            span.querySelector('button').addEventListener('click', function(e) {
                e.stopPropagation();
                tags.splice(parseInt(this.dataset.i), 1);
                renderTags();
            });
            box.insertBefore(span, textInput);
        });
        hiddenInput.value = tags.join(' / ');
    }

    function addTag(val) {
        val = val.trim();
        if (!val || tags.includes(val)) { textInput.value = ''; closeDropdown(); return; }
        tags.push(val);
        textInput.value = '';
        renderTags();
        closeDropdown();
    }

    function closeDropdown() {
        dropdown.classList.add('hidden');
        dropdown.innerHTML = '';
    }

    function navigate(dir) {
        const items = dropdown.querySelectorAll('[data-val]');
        if (!items.length) return;
        let cur = dropdown.querySelector('.loc-active');
        let idx = -1;
        items.forEach((el, i) => { if (el === cur) idx = i; });
        if (cur) cur.classList.remove('loc-active','bg-blue-100');
        idx = (idx + dir + items.length) % items.length;
        items[idx].classList.add('loc-active','bg-blue-100');
        items[idx].scrollIntoView({ block: 'nearest' });
    }

    let debounceTimer;
    textInput.addEventListener('input', function() {
        clearTimeout(debounceTimer);
        const q = this.value.trim();
        if (!q) { closeDropdown(); return; }
        debounceTimer = setTimeout(() => {
            fetch('/flotatrans/Bursa/loc_desc_suggest?q=' + encodeURIComponent(q))
                .then(r => r.json()).then(items => showDropdown(items, q)).catch(() => {});
        }, 200);
    });

    textInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const active = dropdown.querySelector('.loc-active');
            addTag(active ? active.dataset.val : this.value);
        } else if (e.key === 'Backspace' && !this.value && tags.length) {
            tags.pop(); renderTags();
        } else if (e.key === 'ArrowDown') { e.preventDefault(); navigate(1); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); navigate(-1); }
        else if (e.key === 'Escape')    { closeDropdown(); }
    });

    function showDropdown(items, q) {
        dropdown.innerHTML = '';
        items = items.filter(i => !tags.includes(i));
        const qTrim = q.trim();
        const hasExact = items.some(i => i.toLowerCase() === qTrim.toLowerCase());
        if (qTrim && !hasExact && !tags.includes(qTrim)) {
            const d = document.createElement('div');
            d.className = 'px-3 py-2 cursor-pointer hover:bg-green-50 text-green-700 text-xs border-b';
            d.dataset.val = qTrim;
            d.textContent = '+ Adaugă "' + qTrim + '"';
            d.addEventListener('mousedown', e => { e.preventDefault(); addTag(qTrim); });
            dropdown.appendChild(d);
        }
        items.forEach(item => {
            const d = document.createElement('div');
            d.className = 'px-3 py-2 cursor-pointer hover:bg-blue-50 text-xs';
            d.dataset.val = item;
            d.textContent = item;
            d.addEventListener('mousedown', e => { e.preventDefault(); addTag(item); });
            dropdown.appendChild(d);
        });
        dropdown.classList.toggle('hidden', !dropdown.children.length);
    }

    document.addEventListener('click', e => {
        if (!box.contains(e.target) && !dropdown.contains(e.target)) closeDropdown();
    });

    const init = hiddenInput.value.trim();
    if (init) {
        tags = init.split('/').map(t => t.trim()).filter(t => t);
        renderTags();
    }
}

/* ── GPS: detectare provider(i) configurat(i) pe mașina selectată ──── */
const GPS_LABELS = { wialon: 'Wialon', webeye: 'WebEye', trackgps: 'TrackGPS' };

function camionProviders() {
    const sel = document.querySelector('select[name="camion_id"]');
    const opt = sel?.options[sel.selectedIndex];
    const raw = opt?.getAttribute('data-gps') || '';
    return raw.split(',').map(s => s.trim()).filter(Boolean);
}

function buildGpsWidget(cardEl) {
    if (!cardEl) return;
    const select = cardEl.querySelector('.gps-provider-select');
    const btn    = cardEl.querySelector('.gps-preia-btn');
    if (!select || !btn) return;

    const providers = camionProviders();
    const camionSel = document.querySelector('select[name="camion_id"]');

    if (providers.length === 0) {
        select.classList.add('hidden');
        select.innerHTML = '';
        btn.disabled = true;
        btn.textContent = camionSel?.value
            ? '🛰️ Mașina nu are GPS configurat'
            : '🛰️ Preia km din GPS';
        return;
    }

    btn.disabled = false;

    if (providers.length > 1) {
        select.innerHTML = providers.map(p => `<option value="${p}">${GPS_LABELS[p] || p}</option>`).join('');
        select.classList.remove('hidden');
    } else {
        select.innerHTML = '';
        select.classList.add('hidden');
    }
    updateGpsButtonLabel(cardEl);
}

function updateGpsButtonLabel(cardEl) {
    if (!cardEl) return;
    const select = cardEl.querySelector('.gps-provider-select');
    const btn    = cardEl.querySelector('.gps-preia-btn');
    const providers = camionProviders();
    if (!btn || providers.length === 0) return;
    const provider = providers.length > 1 ? select.value : providers[0];
    btn.textContent = '🛰️ Preia km din GPS (' + (GPS_LABELS[provider] || provider) + ')';
}

function refreshAllGpsWidgets() {
    document.querySelectorAll('#locatii-container > div[id^="loc-"]').forEach(buildGpsWidget);
}

window.preiaGpsForLoc = function (cardEl, btn) {
    const select    = cardEl.querySelector('.gps-provider-select');
    const statusEl  = cardEl.querySelector('.wialon-status');
    const providers = camionProviders();

    if (providers.length === 0) { alert('Mașina nu are niciun GPS configurat (Mașini → Editează → GPS).'); return; }
    const provider = providers.length > 1 ? select.value : providers[0];

    if (provider === 'wialon')   return importWialonForLoc(cardEl, btn);
    if (provider === 'trackgps') return importTrackGPSForLoc(cardEl, btn);
    if (provider === 'webeye' && statusEl) {
        statusEl.textContent = 'Pentru WebEye, folosește exportul de fișier (Curse → Import GPS).';
    }
};

async function importTrackGPSForLoc(cardEl, btn) {
    const camionSel  = document.querySelector('select[name="camion_id"]');
    const dataIncEl  = cardEl.querySelector('input[name$="[data_incarcare]"]');
    const dataDescEl = cardEl.querySelector('input[name$="[data_descarcare]"]');
    const statusEl   = cardEl.querySelector('.wialon-status');

    if (!camionSel?.value) { alert('Selectează camionul!'); return; }
    if (!dataIncEl?.value) { alert('Completează data încărcare!'); return; }

    const plate = camionSel.options[camionSel.selectedIndex].text.trim();
    const from  = dataIncEl.value;
    const to    = dataDescEl?.value || dataIncEl.value;

    btn.disabled = true;
    if (statusEl) statusEl.textContent = '⏳ Se preiau datele din TrackGPS (poate dura ~30s la prima cerere)…';

    try {
        const r = await fetch('/flotatrans/Bursa/gps_pull_trackgps', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ numar_inmatriculare: plate, from, to })
        });
        const d = await r.json();
        if (!d.ok) { if (statusEl) statusEl.textContent = '❌ ' + d.error; return; }

        const kmEl     = cardEl.querySelector('input[name$="[km]"]');
        const consumEl = cardEl.querySelector('input[name$="[consum]"]');
        if (d.km !== null && kmEl) kmEl.value = d.km.toFixed(2);
        if (d.consum_litri !== null && consumEl) consumEl.value = d.consum_litri.toFixed(2);

        if (statusEl) statusEl.textContent = '✅ ' + d.matched_name +
            (d.km !== null ? ' · ' + d.km.toFixed(1) + ' km' : '') +
            (d.consum_litri !== null ? ' · ' + d.consum_litri.toFixed(1) + ' L' : '');
    } catch (e) {
        if (statusEl) statusEl.textContent = '❌ ' + e.message;
    } finally {
        btn.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelector('select[name="camion_id"]')?.addEventListener('change', refreshAllGpsWidgets);
});

/* ── Wialon GPS per locație ──────────────────────────────────────── */
(function () {
    const TOKEN = '<?= addslashes(wialonGetToken($conn)) ?>';
    const PROXY = '/flotatrans/Wialon/api_proxy';
    let sid = null, units = null;

    async function proxy(svc, params) {
        const body = { svc, params };
        if (sid) body.sid = sid;
        const r = await fetch(PROXY, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        return r.json();
    }

    async function login() {
        if (sid) return;
        const d = await proxy('token/login', { token: TOKEN, fl: 1 });
        if (d.error) throw new Error('Login Wialon eșuat (cod ' + d.error + ')');
        sid = d.eid;
    }

    async function loadUnits() {
        if (units) return units;
        await login();
        const d = await proxy('core/search_items', {
            spec: { itemsType: 'avl_unit', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
            force: 1, flags: 1, from: 0, to: 0
        });
        units = d.items || [];
        return units;
    }

    function norm(s) { return String(s).replace(/[^A-Z0-9]/gi,'').toUpperCase(); }

    function findUnit(plate, list) {
        const p = norm(plate);
        return list.find(u => { const m = norm(u.nm.split('&')[0]); return m === p || m.includes(p) || p.includes(m); });
    }

    window.importWialonForLoc = async function (cardEl, btn) {
        const camionSel  = document.querySelector('select[name="camion_id"]');
        const dataIncEl  = cardEl.querySelector('input[name$="[data_incarcare]"]');
        const dataDescEl = cardEl.querySelector('input[name$="[data_descarcare]"]');
        const statusEl   = cardEl.querySelector('.wialon-status');

        if (!camionSel?.value) { alert('Selectează camionul!'); return; }
        if (!dataIncEl?.value) { alert('Completează data încărcare!'); return; }

        const dataInc  = dataIncEl.value;
        const dataDesc = dataDescEl?.value || dataInc;
        function dtTs(v, end) {
            if (!v) return null;
            if (v.includes('T')) return Math.floor(new Date(v.length <= 16 ? v + ':00' : v).getTime() / 1000);
            return Math.floor(new Date(v + (end ? 'T23:59:59' : 'T00:00:00')).getTime() / 1000);
        }
        const fromTs = dtTs(dataInc, false);
        const toTs   = dtTs(dataDesc || dataInc, true);
        const plate  = camionSel.options[camionSel.selectedIndex].text.trim();

        btn.disabled = true;
        if (statusEl) statusEl.textContent = '⏳ Se obține raportul...';

        try {
            const list = await loadUnits();
            let unit = findUnit(plate, list);

            if (!unit) {
                const wrap = statusEl ? statusEl.parentElement : cardEl;
                const picker = document.createElement('span');
                picker.className = 'flex items-center gap-1 ml-2';
                const sel = document.createElement('select');
                sel.className = 'border rounded text-xs px-1 py-0.5';
                list.forEach((u, i) => { const o = document.createElement('option'); o.value = i; o.textContent = u.nm; sel.appendChild(o); });
                const ok = document.createElement('button');
                ok.type = 'button'; ok.textContent = 'OK';
                ok.className = 'bg-orange-500 text-white text-xs px-2 py-0.5 rounded ml-1';
                picker.innerHTML = '<span class="text-[11px] text-orange-600">Alege vehicul:</span> ';
                picker.appendChild(sel); picker.appendChild(ok);
                wrap.appendChild(picker);
                ok.addEventListener('click', () => { unit = list[parseInt(sel.value)]; picker.remove(); importWialonForLoc(cardEl, btn); });
                if (statusEl) statusEl.textContent = '⚠️ "' + plate + '" negăsit';
                btn.disabled = false;
                return;
            }

            let km = null, fuel = null, consumMediu = null;

            try {
                async function execTmpl(tmpl) {
                    const exec = await proxy('report/exec_report', {
                        reportResourceId: tmpl.resId, reportTemplateId: tmpl.tmplId,
                        reportObjectId: unit.id, reportObjectSecId: 0,
                        interval: { from: fromTs, to: toTs, flags: 0, tm: 10800 }
                    });
                    if (exec.error) { proxy('report/cleanup_result', {}).catch(()=>{}); return null; }
                    let kmR = null, fuelR = null, consumR = null;
                    for (const e of (exec?.reportResult?.stats || [])) {
                        if (!Array.isArray(e) || e.length < 2) continue;
                        const lbl = String(e[0]).toLowerCase();
                        const v = parseFloat(String(e[1]).replace(',','.').match(/[\d.]+/)?.[0]||'');
                        if (isNaN(v) || v <= 0) continue;
                        if (lbl.includes('kilometraj')) kmR = v;
                        else if (lbl.includes('consumat')) fuelR = v;
                        else if (lbl.includes('consum') && lbl.includes('100')) consumR = v;
                    }
                    await proxy('report/cleanup_result', {}).catch(()=>{});
                    return kmR !== null ? { km: kmR, fuel: fuelR, consumMediu: consumR } : null;
                }

                let cached = null;
                try { cached = JSON.parse(localStorage.getItem('wln_fuel_tmpl')); } catch {}
                let reportData = cached ? await execTmpl(cached) : null;
                if (cached && !reportData) localStorage.removeItem('wln_fuel_tmpl');

                if (!reportData) {
                    const resData = await proxy('core/search_items', {
                        spec: { itemsType: 'avl_resource', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
                        force: 1, flags: 1 | 8192, from: 0, to: 0
                    });
                    outer: for (const res of (resData.items || [])) {
                        for (const t of Object.values(res.rep || {})) {
                            const tmpl = { resId: res.id, tmplId: t.id };
                            reportData = await execTmpl(tmpl);
                            if (reportData) { try { localStorage.setItem('wln_fuel_tmpl', JSON.stringify(tmpl)); } catch {} break outer; }
                        }
                    }
                }
                if (reportData) { km = reportData.km; fuel = reportData.fuel; consumMediu = reportData.consumMediu; }
            } catch(e) {}

            if (km === null) {
                if (statusEl) statusEl.textContent = '⏳ Preia mesaje...';
                const msgData = await proxy('messages/load_interval', {
                    itemId: unit.id, timeFrom: fromTs, timeTo: toTs,
                    flags: 0, flagsMask: 0, loadCount: 0xffffffff
                });
                if (!(msgData.count || 0)) {
                    if (statusEl) statusEl.textContent = '⚠️ Niciun mesaj GPS în interval';
                    return;
                }
                try {
                    const td = await proxy('unit/get_trips', { itemId: unit.id, msgsSource: '1', timeFrom: fromTs, timeTo: toTs });
                    const trips = Array.isArray(td) ? td.filter(t => t && 'm' in t)
                        : Object.values(td||{}).filter(v => v && typeof v==='object' && 'm' in v);
                    if (trips.length) {
                        km = trips.reduce((s,t) => s + (t.m||0), 0) / 1000;
                        const fc = trips.reduce((s,t) => s + (t.fc||0), 0);
                        if (fc > 0) fuel = fc;
                    }
                } catch(e) {}
            }

            const kmEl    = cardEl.querySelector('input[name$="[km]"]');
            const consumEl = cardEl.querySelector('input[name$="[consum]"]');
            if (km   !== null && kmEl)    kmEl.value    = km.toFixed(2);
            if (fuel !== null && consumEl) consumEl.value = fuel.toFixed(2);

            if (statusEl) statusEl.textContent = '✅ ' + unit.nm +
                (km   !== null ? ' · ' + km.toFixed(1) + ' km' : '') +
                (fuel !== null ? ' · ' + fuel.toFixed(1) + ' L' : '');

        } catch(e) {
            if (statusEl) statusEl.textContent = '❌ ' + e.message;
        } finally {
            btn.disabled = false;
        }
    };
})();
</script>

<?php include "../../layout/footer.php"; ?>
