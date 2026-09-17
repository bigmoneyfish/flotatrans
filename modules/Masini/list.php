<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/wialon_config.php";
requireLogin();

$isAdmin = isAdmin();

$result = $conn->query("SELECT * FROM masini ORDER BY numar_inmatriculare ASC");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Mașini</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">🚛 Mașini</h1>

        <div class="flex gap-2">
            <a href="/flotatrans/Masini/webeye_sync"
               class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 text-sm font-semibold">
                Sync km Webeye
            </a>
            <a href="/flotatrans/Masini/sync_km_gps"
               class="bg-gray-500 text-white px-4 py-2 rounded hover:bg-gray-600 text-sm"
               title="Actualizare km din fișier XLS exportat manual">
                Sync km XLS
            </a>
            <?php if ($isAdmin): ?>
            <a href="/flotatrans/Masini/add"
               class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
                + Adaugă camion
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Wialon live status bar -->
    <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-2 mb-4 flex flex-wrap items-center gap-3 text-sm">
        <span class="text-blue-700 font-semibold">🛰️ Wialon KM live</span>
        <span id="wln_status" class="text-gray-500 text-xs">Se încarcă...</span>
        <span class="text-gray-300">|</span>
        <span class="text-xs text-gray-500">Ultima sync: <b id="wln_last_sync">—</b></span>
        <span class="text-gray-300">|</span>
        <span class="text-xs text-gray-400">Auto-refresh la 15 min</span>
        <button onclick="syncWialonKm()"
                id="wln_btn"
                class="ml-auto px-3 py-1 bg-blue-600 text-white rounded text-xs hover:bg-blue-700 disabled:opacity-50">
            🔄 Sync acum
        </button>
    </div>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm text-center">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3">Număr</th>
                    <th class="p-3">Marcă</th>
                    <th class="p-3">Model</th>
                    <th class="p-3">Serie șasiu</th>
                    <th class="p-3">Tip proprietate</th>
                    <th class="p-3">Leasing până la</th>
                    <th class="p-3">Km curenți</th>
                    <th class="p-3 text-blue-700 bg-blue-50">KM GPS 🛰️</th>

                    <th class="p-3">ITP exp.</th>
                    <th class="p-3">RCA exp.</th>
                    <th class="p-3">Rovinietă exp.</th>
                    <th class="p-3">CASCO exp.</th>
                    <th class="p-3">Copie conf. exp.</th>
                    <th class="p-3">Tahograf exp.</th>

                    <th class="p-3">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
            <?php while ($m = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50" data-plate="<?= htmlspecialchars($m['numar_inmatriculare']) ?>" data-km-db="<?= (int)$m['km_curenti'] ?>">

                    <td class="p-3 font-semibold text-left">
                        <?= htmlspecialchars($m['numar_inmatriculare']) ?>
                    </td>

                    <td class="p-3 text-left">
                        <?= htmlspecialchars($m['marca'] ?: '-') ?>
                    </td>

                    <td class="p-3 text-left">
                        <?= htmlspecialchars($m['model'] ?: '-') ?>
                    </td>

                    <td class="p-3 text-left">
                        <?= htmlspecialchars($m['vin'] ?: '-') ?>
                    </td>

                    <td class="p-3">
                        <?= htmlspecialchars($m['tip_proprietate'] ?: '-') ?>
                    </td>

                    <td class="p-3">
                        <?php if ($m['tip_proprietate'] === 'leasing' || $m['tip_proprietate'] === 'inchiriat'): ?>
                            <?= htmlspecialchars($m['data_contract_expira'] ?: '-') ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>

                    <td class="p-3">
                        <?= number_format((int)$m['km_curenti']) ?>
                    </td>

                    <td class="p-3 bg-blue-50">
                        <span class="wln-km text-gray-400 text-xs">—</span>
                    </td>

                    <td class="p-3"><?= $m['itp_expira'] ?: '-' ?></td>
                    <td class="p-3"><?= $m['rca_expira'] ?: '-' ?></td>
                    <td class="p-3"><?= $m['rovinieta_expira'] ?: '-' ?></td>
                    <td class="p-3"><?= $m['casco_expira'] ?? '-' ?></td>
                    <td class="p-3"><?= $m['copie_conforma_expira'] ?? '-' ?></td>
                    <td class="p-3"><?= $m['tahograf_expira'] ?? '-' ?></td>

                    <td class="p-3 space-x-2">
                        <a href="/flotatrans/Masini/view?id=<?= $m['id'] ?>"
                           class="text-blue-600 hover:underline">Detalii</a>

                        <?php if ($isAdmin): ?>
                        <a href="/flotatrans/Masini/edit?id=<?= $m['id'] ?>"
                           class="text-indigo-600 hover:underline">Editează</a>
                        <a href="/flotatrans/Masini/delete?id=<?= $m['id'] ?>"
                           onclick="return confirm('Ștergi această mașină?')"
                           class="text-red-600 hover:underline">Șterge</a>
                        <?php endif; ?>
                    </td>

                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

</div>

<!-- Modal debug Wialon -->
<div id="wln_dbg_modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl flex flex-col gap-3 p-4">
        <div class="flex justify-between items-center">
            <span class="font-bold text-gray-700">🛰️ Wialon debug parametri</span>
            <button id="wln_dbg_close" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <pre id="wln_dbg_content" class="bg-gray-900 text-green-400 text-xs font-mono rounded p-3 overflow-auto max-h-96 whitespace-pre-wrap"></pre>
        <button id="wln_dbg_copy" class="self-start px-4 py-1.5 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">📋 Copiază</button>
    </div>
</div>

<script>
const TOKEN = '<?= addslashes(wialonGetToken($conn)) ?>';
const PROXY = '/flotatrans/Wialon/api_proxy';

async function proxy(svc, params, sid) {
    const body = { svc, params };
    if (sid) body.sid = sid;
    const r = await fetch(PROXY, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    });
    return r.json();
}

function norm(s) {
    return String(s).replace(/[^A-Z0-9]/gi, '').toUpperCase();
}

async function syncWialonKm() {
    const statusEl   = document.getElementById('wln_status');
    const lastSyncEl = document.getElementById('wln_last_sync');
    const btn        = document.getElementById('wln_btn');

    btn.disabled = true;
    statusEl.textContent = '⏳ Se sincronizează...';
    document.querySelectorAll('.wln-km').forEach(el => {
        el.textContent = '⏳';
        el.className = 'wln-km text-gray-400 text-xs';
    });

    try {
        // 1. Login
        const login = await proxy('token/login', { token: TOKEN, fl: 1 });
        if (login.error || !login.eid) {
            statusEl.textContent = '❌ Eroare login Wialon (cod ' + (login.error ?? '?') + ')';
            document.querySelectorAll('.wln-km').forEach(el => {
                el.textContent = '❌';
                el.className = 'wln-km text-red-400 text-xs';
            });
            return;
        }
        const sid = login.eid;

        // 2. Fetch toate unitățile cu flag 0x1 (base) + 0x800 (counters)
        const search = await proxy('core/search_items', {
            spec: {
                itemsType: 'avl_unit',
                propName:  'sys_name',
                propValueMask: '*',
                sortType:  'sys_name',
                propType:  'property'
            },
            force: 1,
            flags: 0x601,   // 1=base, 0x200=lmsg, 0x400=sensors
            from: 0,
            to: 0
        }, sid);

        // Logout în background
        proxy('core/logout', {}, sid).catch(() => {});

        if (!search.items || !Array.isArray(search.items)) {
            statusEl.textContent = '❌ Răspuns invalid de la Wialon';
            document.querySelectorAll('.wln-km').forEach(el => {
                el.textContent = '?';
                el.className = 'wln-km text-gray-400 text-xs';
            });
            return;
        }

        const units = search.items;

        let matched = 0;
        const rows = document.querySelectorAll('tr[data-plate]');

        rows.forEach(row => {
            const plate = row.dataset.plate;
            const cell  = row.querySelector('.wln-km');
            if (!cell) return;

            const normPlate = norm(plate);
            const unit = units.find(u => {
                const mainName = String(u.nm).split('&')[0];
                const n = norm(mainName);
                return n === normPlate || n.includes(normPlate) || normPlate.includes(n);
            });

            if (!unit) {
                cell.textContent = '—';
                cell.className   = 'wln-km text-gray-400 text-xs';
                cell.title       = 'Nu găsit în Wialon';
                return;
            }

            const p = unit.lmsg?.p || {};
            const dbKm = parseInt(row.dataset.kmDb) || 0;
            let km = null, usedKey = null;

            // Construim candidați: fiecare param numeric testat cu /1000 (metri) și /200 (J1939 5m/unit)
            const candidates = [];
            for (const [key, val] of Object.entries(p)) {
                if (typeof val !== 'number' || val <= 0) continue;
                for (const div of [1000, 200]) {
                    const asKm = Math.round(val / div);
                    if (asKm < 100 || asKm > 5000000) continue;
                    candidates.push({ key, div, km: asKm });
                }
            }

            if (dbKm > 0 && candidates.length > 0) {
                // Câștigă candidatul cel mai apropiat de km-ul din DB
                candidates.sort((a, b) => Math.abs(a.km - dbKm) - Math.abs(b.km - dbKm));
                km = candidates[0].km;
                usedKey = candidates[0].key + '/' + candidates[0].div;
            }

            // Fallback: fără km în DB → prima cheie cunoscută cu /1000
            if (km === null) {
                for (const key of ['odometer', 'can_mileage', 'mileage', 'total_odometer', 'vehicle_odometer']) {
                    if (p[key] > 0) {
                        const k = Math.round(p[key] / 1000);
                        if (k >= 100 && k <= 5000000) { km = k; usedKey = key + '/1000'; break; }
                    }
                }
            }

            const lastTs = unit.lmsg?.t;
            const lastTime = lastTs ? new Date(lastTs * 1000).toLocaleString('ro-RO') : '';
            const allParams = Object.entries(p)
                .map(([k, v]) => k + '=' + v)
                .join(', ') || 'niciun parametru';

            // Stochează datele brute pe celulă pentru debug la click
            cell.dataset.debug = JSON.stringify({
                unit: unit.nm.trim(),
                usedKey,
                km_calculat: km,
                lmsg_p: p,
                lmsg_t: lastTime
            }, null, 2);

            if (km !== null) {
                cell.textContent = km.toLocaleString('ro-RO') + ' km';
                cell.className   = 'wln-km text-green-700 font-semibold text-xs cursor-pointer underline decoration-dotted';
                matched++;
            } else {
                cell.textContent = '—';
                cell.className   = 'wln-km text-gray-400 text-xs cursor-pointer';
            }
        });

        statusEl.textContent = '✅ ' + matched + ' / ' + rows.length + ' vehicule cu date GPS';
        lastSyncEl.textContent = new Date().toLocaleTimeString('ro-RO');

    } catch (err) {
        statusEl.textContent = '❌ ' + err.message;
        document.querySelectorAll('.wln-km').forEach(el => {
            el.textContent = '!';
            el.className = 'wln-km text-red-400 text-xs';
        });
    } finally {
        btn.disabled = false;
    }
}

// Click pe orice celulă KM GPS → deschide panel debug copy-abil
document.addEventListener('click', function(e) {
    const cell = e.target.closest('.wln-km');
    if (!cell || !cell.dataset.debug) return;
    document.getElementById('wln_dbg_content').textContent = cell.dataset.debug;
    document.getElementById('wln_dbg_modal').classList.remove('hidden');
});
document.getElementById('wln_dbg_close').addEventListener('click', function() {
    document.getElementById('wln_dbg_modal').classList.add('hidden');
});
document.getElementById('wln_dbg_copy').addEventListener('click', function() {
    navigator.clipboard.writeText(document.getElementById('wln_dbg_content').textContent);
    this.textContent = '✅ Copiat!';
    setTimeout(() => this.textContent = '📋 Copiază', 1500);
});

// Auto-sync dezactivat temporar — doar manual
</script>

</body>
</html>
