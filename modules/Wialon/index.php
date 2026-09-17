<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/wialon_config.php";
requireLogin();
$base = "/flotatrans";

$tokenSaved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_wialon_token'])) {
    wialonSetToken($conn, trim($_POST['wialon_token'] ?? ''));
    $tokenSaved = true;
}
$currentWialonToken = wialonGetToken($conn);
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<title>Wialon Explorer</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
.tab-btn { cursor:pointer; padding:8px 20px; border-radius:8px 8px 0 0; font-weight:600; transition:.15s; }
.tab-btn.active { background:#1d4ed8; color:#fff; }
.tab-btn:not(.active) { background:#e5e7eb; color:#374151; }
.tab-btn:not(.active):hover { background:#cbd5e1; }
.tab-pane { display:none; }
.tab-pane.active { display:block; }
.badge { display:inline-block; font-size:11px; padding:2px 9px; border-radius:999px; font-weight:600; }
.card { background:#fff; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,.08); border:1px solid #e5e7eb; }
pre.json { background:#1e293b; color:#86efac; padding:16px; border-radius:8px; font-size:11px; overflow-x:auto; max-height:400px; white-space:pre-wrap; word-break:break-all; }
.pill-green  { background:#dcfce7; color:#15803d; }
.pill-red    { background:#fee2e2; color:#b91c1c; }
.pill-yellow { background:#fef9c3; color:#854d0e; }
.pill-blue   { background:#dbeafe; color:#1d4ed8; }
.pill-gray   { background:#f3f4f6; color:#374151; }
.pill-purple { background:#f3e8ff; color:#7c3aed; }
.spinner { border:3px solid #e5e7eb; border-top:3px solid #2563eb; border-radius:50%; width:24px; height:24px; animation:spin .7s linear infinite; display:inline-block; }
@keyframes spin { to { transform:rotate(360deg); } }
.loading-row { text-align:center; padding:32px; color:#94a3b8; }
</style>
</head>
<body class="bg-gray-100 min-h-screen">
<?php include "../../layout/header.php"; ?>

<div class="max-w-7xl mx-auto px-4 py-8">

<div class="flex items-center justify-between mb-6">
    <h1 class="text-3xl font-bold text-gray-800">🛰️ Wialon Explorer</h1>
    <div id="statusBadge" class="badge pill-yellow">⏳ Se conecteaza...</div>
</div>

<!-- Salvare token curent (folosit de toate paginile GPS) -->
<div class="card p-4 mb-4">
    <p class="font-bold text-gray-800 mb-2">Token Wialon curent (salvat în DB, folosit de Curse/Bursă/Mașini)</p>
    <?php if ($tokenSaved): ?>
        <p class="text-green-700 text-sm mb-2">✓ Token salvat.</p>
    <?php endif; ?>
    <form method="POST" class="flex items-center gap-2 flex-wrap">
        <input type="text" name="wialon_token" value="<?= htmlspecialchars($currentWialonToken) ?>"
               class="flex-1 min-w-[300px] border rounded px-3 py-2 text-xs font-mono">
        <button type="submit" name="save_wialon_token" value="1"
                class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-medium">
            Salvează
        </button>
    </form>
    <p class="text-xs text-gray-500 mt-1">Când generezi un token nou mai jos, copiază-l aici și apasă Salvează.</p>
</div>

<!-- Token generator -->
<div id="tokenBox" class="card p-4 mb-4 border-blue-300 bg-blue-50 hidden">
    <div class="flex items-center justify-between">
        <div>
            <p class="font-bold text-blue-800">Token fara acces la unitati</p>
            <p class="text-sm text-gray-600 mt-1">Genereaza un token nou cu acces complet direct din sesiunea curenta.</p>
        </div>
        <button onclick="generateFullToken()" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg font-medium whitespace-nowrap ml-4">
            ⚡ Genereaza token nou
        </button>
    </div>
    <div id="newTokenResult" class="mt-3 hidden">
        <div class="font-semibold text-green-700 mb-1">✓ Token generat cu succes:</div>
        <code id="newTokenValue" class="block bg-white border rounded p-2 text-xs font-mono break-all"></code>
        <p class="text-xs text-gray-500 mt-1">Copiaza acest token si pune-l in aplicatie (inlocuieste tokenul curent).</p>
    </div>
    <div id="newTokenError" class="mt-3 hidden text-red-600 text-sm"></div>
</div>

<!-- Sesiune info -->
<div id="sessionInfo" class="card p-4 mb-4 hidden">
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
        <div><span class="text-gray-500">Utilizator:</span> <strong id="siUser">—</strong></div>
        <div><span class="text-gray-500">API Host:</span> <strong id="siHost" class="text-blue-700">—</strong></div>
        <div><span class="text-gray-500">Fus orar:</span> <strong id="siTz">—</strong></div>
        <div><span class="text-gray-500">Session:</span> <code id="siSid" class="text-xs text-blue-700">—</code></div>
    </div>
</div>

<!-- Statistici -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="card p-4 text-center">
        <div id="cntUnits" class="text-4xl font-bold text-blue-600"><div class="spinner mx-auto"></div></div>
        <div class="text-gray-500 mt-1">Unități</div>
    </div>
    <div class="card p-4 text-center">
        <div id="cntGroups" class="text-4xl font-bold text-green-600">—</div>
        <div class="text-gray-500 mt-1">Grupuri</div>
    </div>
    <div class="card p-4 text-center">
        <div id="cntDrivers" class="text-4xl font-bold text-purple-600">—</div>
        <div class="text-gray-500 mt-1">Șoferi</div>
    </div>
    <div class="card p-4 text-center">
        <div id="cntUsers" class="text-4xl font-bold text-orange-500">—</div>
        <div class="text-gray-500 mt-1">Utilizatori</div>
    </div>
</div>

<!-- Tabs -->
<div class="flex gap-1 flex-wrap mb-0">
    <button class="tab-btn active" onclick="showTab('tab-units', this)">🚛 Unități</button>
    <button class="tab-btn" onclick="showTab('tab-gps', this)">📍 Poziții GPS</button>
    <button class="tab-btn" onclick="showTab('tab-sensors', this)">📡 Senzori</button>
    <button class="tab-btn" onclick="showTab('tab-groups', this)">📂 Grupuri</button>
    <button class="tab-btn" onclick="showTab('tab-drivers', this)">👤 Șoferi</button>
    <button class="tab-btn" onclick="showTab('tab-users', this)">⚙️ Utilizatori</button>
    <button class="tab-btn" onclick="showTab('tab-raw', this)">🔍 JSON Raw</button>
    <button class="tab-btn" onclick="showTab('tab-trip', this)">🧮 Test Curse</button>
    <button class="tab-btn" onclick="showTab('tab-live', this)">⚡ Live Query</button>
</div>

<div class="card rounded-tl-none p-6">

<!-- TAB: UNITATI -->
<div id="tab-units" class="tab-pane active">
    <h2 class="text-xl font-bold mb-4">Toate unitățile</h2>
    <div id="unitsTable" class="loading-row"><div class="spinner mx-auto mb-2"></div>Se incarca...</div>
</div>

<!-- TAB: GPS -->
<div id="tab-gps" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">Poziții GPS — ultima pozitie cunoscuta</h2>
    <div id="gpsCards" class="loading-row"><div class="spinner mx-auto mb-2"></div>Se incarca...</div>
</div>

<!-- TAB: SENZORI -->
<div id="tab-sensors" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">Senzori configurați per unitate</h2>
    <div id="sensorsContent" class="loading-row"><div class="spinner mx-auto mb-2"></div>Se incarca...</div>
</div>

<!-- TAB: GRUPURI -->
<div id="tab-groups" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">Grupuri de unități</h2>
    <div id="groupsContent" class="loading-row"><div class="spinner mx-auto mb-2"></div>Se incarca...</div>
</div>

<!-- TAB: SOFERI -->
<div id="tab-drivers" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">Șoferi înregistrați în Wialon</h2>
    <div id="driversContent" class="loading-row"><div class="spinner mx-auto mb-2"></div>Se incarca...</div>
</div>

<!-- TAB: UTILIZATORI -->
<div id="tab-users" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">Utilizatori Wialon</h2>
    <div id="usersContent" class="loading-row"><div class="spinner mx-auto mb-2"></div>Se incarca...</div>
</div>

<!-- TAB: JSON RAW -->
<div id="tab-raw" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">JSON Raw</h2>
    <div id="rawContent"><p class="text-gray-400">Datele se incarca...</p></div>
</div>

<!-- TAB: TEST CURSE -->
<div id="tab-trip" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">🧮 Test — km și consum pe interval</h2>
    <div class="grid grid-cols-3 gap-4 mb-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Vehicul</label>
            <select id="tripUnit" class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="">— se incarca... —</option>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">De la</label>
            <input id="tripFrom" type="datetime-local" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Pana la</label>
            <input id="tripTo" type="datetime-local" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
    </div>
    <button onclick="calcTrip()" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg font-medium mb-6">
        ▶ Calculeaza
    </button>

    <div id="tripResult" class="hidden">
        <!-- Sumar -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="card p-4 text-center">
                <div id="trKm" class="text-3xl font-bold text-blue-600">—</div>
                <div class="text-gray-500 text-sm mt-1">km parcurși</div>
            </div>
            <div class="card p-4 text-center">
                <div id="trFuel" class="text-3xl font-bold text-orange-500">—</div>
                <div class="text-gray-500 text-sm mt-1">litri consum</div>
            </div>
            <div class="card p-4 text-center">
                <div id="trConsump" class="text-3xl font-bold text-green-600">—</div>
                <div class="text-gray-500 text-sm mt-1">L/100km</div>
            </div>
            <div class="card p-4 text-center">
                <div id="trMsgs" class="text-3xl font-bold text-purple-600">—</div>
                <div class="text-gray-500 text-sm mt-1">curse GPS</div>
            </div>
        </div>

        <!-- Diagnostice (ascunse implicit) -->
        <div id="trDiagSection" class="hidden">
            <h3 class="font-bold text-gray-700 mb-2">Parametrii bruti (diagnosticare):</h3>
            <div id="trParams" class="overflow-x-auto mb-4"></div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <h3 class="font-bold text-gray-700 mb-2">Primul mesaj:</h3>
                    <pre id="trFirst" class="json text-xs"></pre>
                </div>
                <div>
                    <h3 class="font-bold text-gray-700 mb-2">Ultimul mesaj:</h3>
                    <pre id="trLast" class="json text-xs"></pre>
                </div>
            </div>
        </div>
        <button onclick="loadDiagnostics()" id="diagBtn" class="mt-2 text-xs text-blue-600 underline hover:no-underline">Incarca parametrii bruti (diagnosticare)</button>
    </div>
    <div id="tripLoading" class="hidden loading-row"><div class="spinner mx-auto mb-2"></div><div id="tripLoadingMsg">Se calculeaza...</div></div>
    <div id="tripError" class="hidden text-red-600"></div>
</div>

<!-- TAB: LIVE QUERY -->
<div id="tab-live" class="tab-pane">
    <h2 class="text-xl font-bold mb-4">Query Live catre Wialon API</h2>
    <p class="text-sm text-gray-500 mb-4">Trimite orice request catre Wialon. Session ID-ul este injectat automat.</p>
    <div class="grid grid-cols-2 gap-6">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Serviciu (svc)</label>
            <input id="liveSvc" type="text" value="core/search_items" class="w-full border rounded-lg px-3 py-2 text-sm font-mono">
            <label class="block text-sm font-medium text-gray-700 mt-4 mb-1">Parametri (JSON)</label>
            <textarea id="liveParams" rows="12" class="w-full border rounded-lg px-3 py-2 text-sm font-mono">{
  "spec": {
    "itemsType": "avl_unit",
    "propName": "sys_name",
    "propValueMask": "*",
    "sortType": "sys_name"
  },
  "force": 1,
  "flags": 1,
  "from": 0,
  "to": 0
}</textarea>
            <button onclick="liveQuery()" class="mt-3 bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg font-medium">▶ Executa</button>
            <div class="mt-3 text-xs text-gray-500 space-x-2">
                <strong>Exemple:</strong>
                <button onclick="setEx('messages')" class="text-blue-600 hover:underline">Mesaje GPS</button>
                <button onclick="setEx('groups')" class="text-blue-600 hover:underline">Grupuri</button>
                <button onclick="setEx('resources')" class="text-blue-600 hover:underline">Resurse</button>
                <button onclick="setEx('users')" class="text-blue-600 hover:underline">Utilizatori</button>
            </div>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Raspuns:</label>
            <pre id="liveResult" class="json min-h-64">// Rezultatul va aparea aici...</pre>
        </div>
    </div>
</div>

</div><!-- /card -->
</div><!-- /container -->

<script>
const PROXY = '/flotatrans/Wialon/api_proxy';
const TOKEN = '<?= addslashes(wialonGetToken($conn)) ?>';
let SID = '';
let REMOTE_HOST = ''; // IP-ul serverului Wialon local (din campul "host" al login-ului)
let allUnits = [];
let firstUnitId = 0;

async function wialonCall(svc, params) {
    const r = await fetch(PROXY, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ svc, params, sid: SID, remote_host: REMOTE_HOST })
    });
    return r.json();
}

function ts(t) {
    if (!t || t <= 0) return '—';
    return new Date(t * 1000).toLocaleString('ro-RO', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' });
}
function coords(pos) {
    if (!pos || pos.y == null) return '—';
    return pos.y.toFixed(6) + ', ' + pos.x.toFixed(6);
}
function gmapUrl(pos) {
    if (!pos || pos.y == null) return null;
    return 'https://www.google.com/maps?q=' + pos.y + ',' + pos.x;
}
function badge(cls, text) {
    return `<span class="badge ${cls}">${text}</span>`;
}

/* ── INIT: login ── */
async function init() {
    const login = await fetch(PROXY, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ svc: 'token/login', params: { token: TOKEN }, sid: '', host: '' })
    }).then(r => r.json());

    if (login.error || !login.eid) {
        document.getElementById('statusBadge').className = 'badge pill-red';
        document.getElementById('statusBadge').textContent = '✗ Eroare login: ' + (login.error || 'fara eid');
        document.getElementById('cntUnits').textContent = '!';
        document.getElementById('cntGroups').textContent = '!';
        document.getElementById('cntDrivers').textContent = '!';
        document.getElementById('cntUsers').textContent = '!';
        document.getElementById('rawContent').innerHTML = '<pre class="json">' + JSON.stringify(login, null, 2) + '</pre>';
        return;
    }

    SID = login.eid;
    // Trimite remote_host doar pentru servere Wialon locale (IP privat).
    // IP-urile publice (Wialon Hosting cloud) nu au server local — proxy-ul merge direct la hst-api.wialon.com.
    const _h = login.host || '';
    REMOTE_HOST = /^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|127\.)/.test(_h) ? _h : '';

    // sesiune info
    document.getElementById('siUser').textContent = login.user?.nm || '—';
    document.getElementById('siHost').textContent = _h || 'hst-api.wialon.com';
    const tz = login.user?.prp?.tz;
    document.getElementById('siTz').textContent = tz != null ? 'UTC' + (tz >= 0 ? '+' : '') + (tz / 3600) : '—';
    document.getElementById('siSid').textContent = SID.substring(0, 16) + '…';
    document.getElementById('sessionInfo').classList.remove('hidden');

    document.getElementById('statusBadge').className = 'badge pill-green';
    document.getElementById('statusBadge').textContent = '✓ Conectat';

    // raw login
    const loginCopy = Object.assign({}, login);
    delete loginCopy.items; delete loginCopy.avl_unit;
    document.getElementById('rawContent').innerHTML = '<h3 class="font-semibold text-gray-700 mb-2">Login response:</h3><pre class="json">' + JSON.stringify(loginCopy, null, 2) + '</pre>';

    // incarca toate sectiunile in paralel
    loadUnits();
    loadGroups();
    loadDrivers();
    loadUsers();
}

/* ── UNITATI ── */
async function loadUnits() {
    const flags = 1 | 2 | 32 | 64 | 128 | 512 | 1024 | 2048;
    const data = await wialonCall('core/search_items', {
        spec: { itemsType: 'avl_unit', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
        force: 1, flags, from: 0, to: 0
    });

    allUnits = data.items || [];
    firstUnitId = allUnits[0]?.id || 0;
    document.getElementById('cntUnits').textContent = allUnits.length;

    // afiseaza intotdeauna raspunsul brut pentru diagnosticare
    const rawMeta = { error: data.error, totalItemsCount: data.totalItemsCount, dataFlags: data.dataFlags, itemsCount: (data.items||[]).length };
    document.getElementById('rawContent').innerHTML += '<h3 class="font-semibold text-gray-700 mt-4 mb-2">Units search response (meta):</h3><pre class="json">' + JSON.stringify(rawMeta, null, 2) + '</pre>';


    if (data.error) {
        const errMsg = '<div class="bg-red-50 border border-red-300 rounded p-4"><p class="text-red-600 font-bold">Eroare API Wialon: ' + data.error + '</p><p class="text-sm text-gray-600 mt-1">Cod eroare: ' + data.error + '<br>Session ID: ' + SID + '<br>Host: ' + API_HOST + '</p><pre class="json mt-2">' + JSON.stringify(data, null, 2) + '</pre></div>';
        document.getElementById('unitsTable').innerHTML = errMsg;
        document.getElementById('gpsCards').innerHTML = errMsg;
        document.getElementById('sensorsContent').innerHTML = errMsg;
        return;
    }

    if (!allUnits.length) {
        document.getElementById('tokenBox').classList.remove('hidden');
        const dbg = `<div class="bg-yellow-50 border border-yellow-300 rounded p-4">
            <p class="text-yellow-800 font-bold">0 unități returnate. Tokenul nu are acces la vehicule.</p>
            <p class="text-sm text-gray-600 mt-1">Foloseste butonul albastru de sus pentru a genera un token nou cu acces complet.</p>
            <pre class="json mt-2">${JSON.stringify(data, null, 2)}</pre></div>`;
        document.getElementById('unitsTable').innerHTML = dbg;
        document.getElementById('gpsCards').innerHTML = dbg;
        document.getElementById('sensorsContent').innerHTML = dbg;
        return;
    }

    renderUnitsTable(allUnits);
    renderGpsCards(allUnits);
    renderSensors(allUnits);
    populateTripDropdown();

    // raw
    document.getElementById('rawContent').innerHTML += '<h3 class="font-semibold text-gray-700 mt-4 mb-2">Units (meta, fara items):</h3><pre class="json">' +
        JSON.stringify({ totalItemsCount: data.totalItemsCount, dataFlags: data.dataFlags }, null, 2) + '</pre>';
    allUnits.forEach(u => {
        document.getElementById('rawContent').innerHTML += `<h3 class="font-semibold text-gray-700 mt-3 mb-1">Unit: ${u.nm} (ID:${u.id})</h3><pre class="json">${JSON.stringify(u, null, 2)}</pre>`;
    });
}

function renderUnitsTable(units) {
    if (!units.length) {
        document.getElementById('unitsTable').innerHTML = '<p class="text-gray-500">Nu s-au găsit unități.</p>';
        return;
    }
    let html = `<div class="overflow-x-auto"><table class="w-full text-sm">
    <thead><tr class="border-b-2 border-gray-200 text-left text-gray-600 uppercase text-xs">
        <th class="py-2 pr-3">ID</th><th class="py-2 pr-3">Nume</th>
        <th class="py-2 pr-3">Ultimul mesaj</th><th class="py-2 pr-3">Viteză</th>
        <th class="py-2 pr-3">Poziție GPS</th><th class="py-2 pr-3">Senzori</th>
        <th class="py-2 pr-3">Comenzi</th><th class="py-2">Câmpuri custom</th>
    </tr></thead><tbody>`;

    units.forEach(u => {
        const pos = u.pos || {};
        const lm  = u.lmsg || {};
        const isMoving = (pos.s || 0) > 0;
        const hasPos   = pos.y != null;
        const gm       = gmapUrl(pos);
        const cf       = u.flds || {};
        const cfBadges = Object.values(cf).map(f => badge('pill-blue', (f.n || '') + ': ' + (f.v || ''))).join(' ');

        let speedBadge;
        if (isMoving)    speedBadge = badge('pill-green', pos.s + ' km/h');
        else if (hasPos) speedBadge = badge('pill-gray', 'Stationat');
        else             speedBadge = badge('pill-yellow', 'Fara semnal');

        const posHtml = gm ? `<a href="${gm}" target="_blank" class="text-blue-600 hover:underline">${coords(pos)}</a>` : '—';
        const t = lm.t || pos.t || 0;

        html += `<tr class="border-b hover:bg-blue-50">
            <td class="py-3 pr-3 font-mono text-gray-400 text-xs">${u.id}</td>
            <td class="py-3 pr-3 font-bold text-gray-800">${u.nm}</td>
            <td class="py-3 pr-3 text-gray-600 text-xs">${ts(t)}</td>
            <td class="py-3 pr-3">${speedBadge}</td>
            <td class="py-3 pr-3 text-xs">${posHtml}</td>
            <td class="py-3 pr-3">${Object.keys(u.sens || {}).length}</td>
            <td class="py-3 pr-3">${Object.keys(u.cmds || {}).length}</td>
            <td class="py-3 text-xs">${cfBadges}</td>
        </tr>`;
    });
    html += '</tbody></table></div>';
    document.getElementById('unitsTable').innerHTML = html;
}

function renderGpsCards(units) {
    const withPos = units.filter(u => u.pos && u.pos.y != null);
    if (!withPos.length) {
        document.getElementById('gpsCards').innerHTML = '<p class="text-gray-500">Nicio unitate cu pozitie GPS disponibila.</p>';
        return;
    }
    const dirs = ['N','NE','E','SE','S','SV','V','NV'];
    let html = '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">';
    withPos.forEach(u => {
        const pos = u.pos;
        const isMoving = (pos.s || 0) > 0;
        const dir = dirs[Math.round((pos.c || 0) / 45) % 8] || '';
        const gm = gmapUrl(pos);
        const lm = u.lmsg || {};
        let paramHtml = '';
        if (lm.p && Object.keys(lm.p).length) {
            paramHtml = '<div class="mt-2 pt-2 border-t border-gray-200"><div class="text-xs text-gray-400 mb-1">Parametri mesaj:</div>';
            Object.entries(lm.p).forEach(([k, v]) => {
                paramHtml += `<div class="text-xs"><span class="text-gray-400">${k}:</span> ${typeof v === 'object' ? JSON.stringify(v) : v}</div>`;
            });
            paramHtml += '</div>';
        }
        const statBadge = isMoving ? badge('pill-green','In miscare') : badge('pill-gray','Stationat');
        html += `<div class="card p-4">
            <div class="flex justify-between items-start mb-2">
                <h3 class="font-bold text-gray-800">${u.nm}</h3>${statBadge}
            </div>
            <div class="text-sm space-y-1 text-gray-700">
                <div>📍 ${gm ? `<a href="${gm}" target="_blank" class="text-blue-600 hover:underline">${coords(pos)}</a>` : coords(pos)}</div>
                <div>🕐 ${ts(pos.t || 0)}</div>
                <div>🚀 ${pos.s || 0} km/h ${dir ? '(' + dir + ')' : ''}</div>
                <div>⛰️ Altitudine: ${pos.z || 0} m</div>
                <div>🛰️ Sateliți: ${pos.sc || 0}</div>
                ${paramHtml}
            </div>
        </div>`;
    });
    html += '</div>';
    document.getElementById('gpsCards').innerHTML = html;
}

function renderSensors(units) {
    const withSens = units.filter(u => u.sens && Object.keys(u.sens).length > 0);
    if (!withSens.length) {
        document.getElementById('sensorsContent').innerHTML = '<p class="text-gray-500">Nu s-au găsit senzori configurați.</p>';
        return;
    }
    let html = '';
    withSens.forEach(u => {
        html += `<div class="mb-6"><h3 class="font-bold text-gray-700 mb-2 text-lg">🚛 ${u.nm} ${badge('pill-blue', Object.keys(u.sens).length + ' senzori')}</h3>
        <div class="overflow-x-auto"><table class="w-full text-sm">
        <thead><tr class="bg-gray-50 text-xs uppercase text-gray-500 border-b">
            <th class="py-2 px-3 text-left">ID</th><th class="py-2 px-3 text-left">Nume</th>
            <th class="py-2 px-3 text-left">Tip</th><th class="py-2 px-3 text-left">Parametru</th>
            <th class="py-2 px-3 text-left">Unitate</th><th class="py-2 px-3 text-left">Descriere</th>
        </tr></thead><tbody>`;
        Object.entries(u.sens).forEach(([sk, sv]) => {
            html += `<tr class="border-b hover:bg-gray-50">
                <td class="py-2 px-3 text-gray-400 font-mono text-xs">${sv.id || sk}</td>
                <td class="py-2 px-3 font-medium">${sv.n || ''}</td>
                <td class="py-2 px-3">${badge('pill-blue', sv.t || '')}</td>
                <td class="py-2 px-3 font-mono text-xs text-green-700">${sv.p || ''}</td>
                <td class="py-2 px-3">${sv.m || ''}</td>
                <td class="py-2 px-3 text-gray-500 text-xs">${sv.d || ''}</td>
            </tr>`;
        });
        html += '</tbody></table></div></div>';
    });
    document.getElementById('sensorsContent').innerHTML = html;
}

/* ── GRUPURI ── */
async function loadGroups() {
    const data = await wialonCall('core/search_items', {
        spec: { itemsType: 'avl_unit_group', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
        force: 1, flags: 1, from: 0, to: 0
    });
    const groups = data.items || [];
    document.getElementById('cntGroups').textContent = groups.length;

    if (!groups.length) {
        document.getElementById('groupsContent').innerHTML = '<p class="text-gray-500">Nu s-au găsit grupuri.</p>';
        return;
    }
    let html = '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">';
    groups.forEach(g => {
        const unitBadges = (g.u || []).map(uid => {
            const un = allUnits.find(u => u.id == uid);
            return badge('pill-gray', un ? un.nm : '#' + uid);
        }).join(' ');
        html += `<div class="card p-4"><h3 class="font-bold text-gray-800 mb-1">${g.nm}</h3>
            <div class="text-sm text-gray-500">ID: ${g.id}</div>
            <div class="mt-2 text-sm">${unitBadges || '<span class="text-gray-400">Fara unitati</span>'}</div></div>`;
    });
    html += '</div>';
    document.getElementById('groupsContent').innerHTML = html;
}

/* ── SOFERI (din resurse) ── */
async function loadDrivers() {
    const data = await wialonCall('core/search_items', {
        spec: { itemsType: 'avl_resource', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
        force: 1, flags: 1 | 256, from: 0, to: 0
    });
    const resources = data.items || [];
    const drivers = [];
    resources.forEach(res => {
        if (res.drvrs) Object.values(res.drvrs).forEach(d => { d._res = res.nm; drivers.push(d); });
    });
    document.getElementById('cntDrivers').textContent = drivers.length;

    if (!drivers.length) {
        document.getElementById('driversContent').innerHTML = '<p class="text-gray-500">Nu s-au găsit șoferi configurați în Wialon.<br>Resurse gasite: ' +
            resources.map(r => r.nm).join(', ') + '</p>';
        return;
    }
    let html = `<div class="overflow-x-auto"><table class="w-full text-sm">
    <thead><tr class="border-b-2 border-gray-200 text-left text-gray-600 uppercase text-xs">
        <th class="py-2 pr-4">Nume</th><th class="py-2 pr-4">Cod</th>
        <th class="py-2 pr-4">Telefon</th><th class="py-2 pr-4">Descriere</th><th class="py-2">Resursa</th>
    </tr></thead><tbody>`;
    drivers.forEach(d => {
        html += `<tr class="border-b hover:bg-gray-50">
            <td class="py-3 pr-4 font-bold">${d.n || '—'}</td>
            <td class="py-3 pr-4 font-mono text-gray-500">${d.c || '—'}</td>
            <td class="py-3 pr-4">${d.p || '—'}</td>
            <td class="py-3 pr-4 text-gray-500">${d.ds || '—'}</td>
            <td class="py-3">${badge('pill-purple', d._res || '—')}</td>
        </tr>`;
    });
    html += '</tbody></table></div>';
    document.getElementById('driversContent').innerHTML = html;
}

/* ── UTILIZATORI ── */
async function loadUsers() {
    const data = await wialonCall('core/search_items', {
        spec: { itemsType: 'user', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
        force: 1, flags: 1 | 2, from: 0, to: 0
    });
    const users = data.items || [];
    document.getElementById('cntUsers').textContent = users.length;

    if (!users.length) {
        document.getElementById('usersContent').innerHTML = '<p class="text-gray-500">Nu s-au găsit utilizatori.</p>';
        return;
    }
    let html = '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">';
    users.forEach(u => {
        html += `<div class="card p-4"><h3 class="font-bold text-gray-800">${u.nm}</h3>
            <div class="text-sm text-gray-500 mt-1">ID: ${u.id}</div></div>`;
    });
    html += '</div>';
    document.getElementById('usersContent').innerHTML = html;
}

/* ── LIVE QUERY ── */
async function liveQuery() {
    const svc    = document.getElementById('liveSvc').value.trim();
    const result = document.getElementById('liveResult');
    result.textContent = '⏳ Se incarca...';
    try {
        const params = JSON.parse(document.getElementById('liveParams').value);
        const data   = await wialonCall(svc, params);
        result.textContent = JSON.stringify(data, null, 2);
    } catch(e) {
        result.textContent = 'Eroare: ' + e.message;
    }
}

const examples = {
    messages: {
        svc: 'messages/load_interval',
        params: { itemId: 0, timeFrom: Math.floor(Date.now()/1000) - 86400, timeTo: Math.floor(Date.now()/1000), flags: 0, flagsMask: 0xFF00, loadCount: 50 }
    },
    groups:    { svc: 'core/search_items', params: { spec: { itemsType:'avl_unit_group', propName:'sys_name', propValueMask:'*', sortType:'sys_name' }, force:1, flags:1, from:0, to:0 } },
    resources: { svc: 'core/search_items', params: { spec: { itemsType:'avl_resource', propName:'sys_name', propValueMask:'*', sortType:'sys_name' }, force:1, flags:1|256|512, from:0, to:0 } },
    users:     { svc: 'core/search_items', params: { spec: { itemsType:'user', propName:'sys_name', propValueMask:'*', sortType:'sys_name' }, force:1, flags:1|2, from:0, to:0 } },
};
function setEx(name) {
    const ex = examples[name];
    document.getElementById('liveSvc').value    = ex.svc;
    document.getElementById('liveParams').value = JSON.stringify(ex.params, null, 2);
    if (name === 'messages' && firstUnitId) {
        const p = JSON.parse(document.getElementById('liveParams').value);
        p.itemId = firstUnitId;
        document.getElementById('liveParams').value = JSON.stringify(p, null, 2);
    }
}

function populateTripDropdown() {
    const sel = document.getElementById('tripUnit');
    sel.innerHTML = allUnits.map(u => `<option value="${u.id}">${u.nm}</option>`).join('');
    // default: ieri pana azi
    const now   = new Date();
    const yesterday = new Date(now - 86400000);
    document.getElementById('tripTo').value   = now.toISOString().slice(0,16);
    document.getElementById('tripFrom').value = yesterday.toISOString().slice(0,16);
}

// Obtine km si consum din statisticile raportului Wialon (fara sa descarce mesaje)
async function getDataFromReport(unitId, timeFrom, timeTo) {
    const tz = 10800; // UTC+3 Romania (EEST vara)

    async function execTemplate(tmpl) {
        let exec;
        try {
            exec = await wialonCall('report/exec_report', {
                reportResourceId:  tmpl.resId,
                reportTemplateId:  tmpl.tmplId,
                reportObjectId:    unitId,
                reportObjectSecId: 0,
                interval: { from: timeFrom, to: timeTo, flags: 0, tm: tz }
            });
        } catch(e) { return null; }
        if (exec.error) { await wialonCall('report/cleanup_result', {}).catch(() => {}); return null; }

        let km = null, fuel = null, consumMediu = null;
        for (const entry of (exec?.reportResult?.stats || [])) {
            if (!Array.isArray(entry) || entry.length < 2) continue;
            const label = String(entry[0]).toLowerCase();
            const v = parseFloat(String(entry[1]).replace(',', '.').match(/[\d.]+/)?.[0] || '');
            if (isNaN(v) || v <= 0) continue;
            if (label.includes('kilometraj') || label.includes('km efectuat')) km = v;
            else if (label.includes('consumat')) fuel = v;
            else if (label.includes('consum') && label.includes('100')) consumMediu = v;
        }
        const tripCount = exec?.reportResult?.tables?.[0]?.rows || 0;
        await wialonCall('report/cleanup_result', {}).catch(() => {});
        return km !== null ? { km, fuel, tripCount, consumMediu } : null;
    }

    // Incearca template-ul cacheuit fara sa mai ceara lista (0 round-trip extra)
    let cached = null;
    try { cached = JSON.parse(localStorage.getItem('wln_fuel_tmpl')); } catch {}
    if (cached) {
        const r = await execTemplate(cached);
        if (r) return r;
        localStorage.removeItem('wln_fuel_tmpl');
    }

    // Incarca lista de template-uri si incearca pe rand
    const resData = await wialonCall('core/search_items', {
        spec: { itemsType: 'avl_resource', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
        force: 1, flags: 1 | 8192, from: 0, to: 0
    });
    for (const res of (resData.items || [])) {
        for (const t of Object.values(res.rep || {})) {
            const tmpl = { resId: res.id, tmplId: t.id, name: t.n || t.nm || '' };
            if (cached && tmpl.resId === cached.resId && tmpl.tmplId === cached.tmplId) continue;
            const r = await execTemplate(tmpl);
            if (r) {
                try { localStorage.setItem('wln_fuel_tmpl', JSON.stringify(tmpl)); } catch {}
                return r;
            }
        }
    }
    return null;
}

let _lastMsgs = [], _lastCalcUnitId = null, _lastCalcFrom = null, _lastCalcTo = null;

function parseTrips(tripsData) {
    if (!tripsData || tripsData.error) return [];
    return Array.isArray(tripsData)
        ? tripsData.filter(t => t && 'm' in t)
        : Object.values(tripsData).filter(v => v && typeof v === 'object' && 'm' in v);
}

async function calcTrip() {
    const unitId  = parseInt(document.getElementById('tripUnit').value);
    const fromDt  = document.getElementById('tripFrom').value;
    const toDt    = document.getElementById('tripTo').value;
    if (!unitId || !fromDt || !toDt) { alert('Completeaza toate campurile'); return; }

    const timeFrom = Math.floor(new Date(fromDt).getTime() / 1000);
    const timeTo   = Math.floor(new Date(toDt).getTime() / 1000);
    _lastCalcUnitId = unitId; _lastCalcFrom = timeFrom; _lastCalcTo = timeTo;
    _lastMsgs = [];

    document.getElementById('tripResult').classList.add('hidden');
    document.getElementById('tripError').classList.add('hidden');
    document.getElementById('tripLoading').classList.remove('hidden');
    document.getElementById('trDiagSection').classList.add('hidden');
    document.getElementById('tripLoadingMsg').textContent = 'Se calculeaza...';

    let km = null, fuel = null, consumMediu = null, tripCount = 0;

    // ── Metoda 1: raport Wialon — rapid, fara descarcare mesaje ──
    try {
        const r = await getDataFromReport(unitId, timeFrom, timeTo);
        if (r) { km = r.km; fuel = r.fuel; consumMediu = r.consumMediu; tripCount = r.tripCount; }
    } catch(e) {}

    // ── Metoda 2 (fallback): trips fara preloading ──
    if (km === null) {
        try {
            const td = await wialonCall('unit/get_trips', { itemId: unitId, msgsSource: '0', timeFrom, timeTo });
            const trips = parseTrips(td);
            if (trips.length) {
                tripCount = trips.length;
                km = trips.reduce((s, t) => s + (t.m || 0), 0) / 1000;
                const fc = trips.reduce((s, t) => s + (t.fc || 0), 0);
                if (fc > 0) fuel = fc;
            }
        } catch(e) {}
    }

    // ── Metoda 3 (fallback lent): preload mesaje + trips ──
    if (km === null) {
        document.getElementById('tripLoadingMsg').textContent = 'Se incarca mesajele...';
        const loadData = await wialonCall('messages/load_interval', {
            itemId: unitId, timeFrom, timeTo, flags: 0, flagsMask: 0, loadCount: 0xffffffff
        }).catch(() => ({}));
        _lastMsgs = loadData.messages || [];

        if (!_lastMsgs.length) {
            document.getElementById('tripLoading').classList.add('hidden');
            document.getElementById('tripError').textContent = 'Nu s-au gasit date pentru intervalul selectat.';
            document.getElementById('tripError').classList.remove('hidden');
            return;
        }

        try {
            const td = await wialonCall('unit/get_trips', { itemId: unitId, msgsSource: '1', timeFrom, timeTo });
            const trips = parseTrips(td);
            if (trips.length) {
                tripCount = trips.length;
                km = trips.reduce((s, t) => s + (t.m || 0), 0) / 1000;
                const fc = trips.reduce((s, t) => s + (t.fc || 0), 0);
                if (fc > 0 && fuel === null) fuel = fc;
            }
        } catch(e) {}
    }

    document.getElementById('tripLoading').classList.add('hidden');

    if (km === null) {
        document.getElementById('tripError').textContent = 'Nu s-au gasit curse pentru intervalul selectat.';
        document.getElementById('tripError').classList.remove('hidden');
        return;
    }

    // L/100km: preferabil direct din raport (exact ce calculeaza Wialon), altfel calculat
    const consStr = consumMediu !== null
        ? consumMediu.toFixed(2) + ' L/100'
        : (fuel && km > 0 ? (fuel / km * 100).toFixed(2) + ' L/100' : '—');

    document.getElementById('trKm').textContent      = km.toFixed(2) + ' km';
    document.getElementById('trFuel').textContent    = fuel !== null ? fuel.toFixed(2) + ' L' : '—';
    document.getElementById('trConsump').textContent = consStr;
    document.getElementById('trMsgs').textContent    = tripCount;
    document.getElementById('tripResult').classList.remove('hidden');
}

// Diagnostice: arata parametrii bruti din mesaje (deja incarcate sau le incarca acum)
async function loadDiagnostics() {
    if (!_lastCalcUnitId) return;
    document.getElementById('diagBtn').textContent = '⏳ Se incarca...';
    document.getElementById('diagBtn').disabled = true;

    let msgs = _lastMsgs;
    if (!msgs.length) {
        const data = await wialonCall('messages/load_interval', {
            itemId: _lastCalcUnitId, timeFrom: _lastCalcFrom, timeTo: _lastCalcTo,
            flags: 0, flagsMask: 0, loadCount: 0xffffffff
        });
        msgs = _lastMsgs = data.messages || [];
    }

    const paramKeys = {};
    msgs.forEach(m => {
        if (!m.p) return;
        Object.keys(m.p).forEach(k => {
            if (!paramKeys[k]) paramKeys[k] = { count: 0, sample: null, min: Infinity, max: -Infinity };
            paramKeys[k].count++;
            const v = parseFloat(m.p[k]);
            if (!isNaN(v)) {
                paramKeys[k].min = Math.min(paramKeys[k].min, v);
                paramKeys[k].max = Math.max(paramKeys[k].max, v);
                paramKeys[k].sample = m.p[k];
            } else { paramKeys[k].sample = m.p[k]; }
        });
    });

    let html = '<table class="w-full text-xs border-collapse"><thead><tr class="bg-gray-100"><th class="px-3 py-2 border text-left">Parametru</th><th class="px-3 py-2 border">Aparitii</th><th class="px-3 py-2 border">Min</th><th class="px-3 py-2 border">Max</th><th class="px-3 py-2 border">Exemplu</th></tr></thead><tbody>';
    Object.keys(paramKeys).sort().forEach(k => {
        const p = paramKeys[k];
        const cls = /mileage|odometer|dist/i.test(k) ? 'bg-blue-50' : /fuel|consum/i.test(k) ? 'bg-orange-50' : '';
        html += `<tr class="${cls} border-b"><td class="px-3 py-1 border font-mono font-bold">${k}</td><td class="px-3 py-1 border text-center">${p.count}</td><td class="px-3 py-1 border">${p.min === Infinity ? '—' : p.min.toFixed(2)}</td><td class="px-3 py-1 border">${p.max === -Infinity ? '—' : p.max.toFixed(2)}</td><td class="px-3 py-1 border text-gray-500">${p.sample ?? '—'}</td></tr>`;
    });
    html += '</tbody></table>';
    document.getElementById('trParams').innerHTML = html;

    const first = msgs[0], last = msgs[msgs.length - 1];
    document.getElementById('trFirst').textContent = JSON.stringify(first, null, 2);
    document.getElementById('trLast').textContent  = JSON.stringify(last, null, 2);

    document.getElementById('trDiagSection').classList.remove('hidden');
    document.getElementById('diagBtn').textContent = 'Incarca parametrii bruti (diagnosticare)';
    document.getElementById('diagBtn').disabled = false;
}

function showTab(id, btn) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById(id).classList.add('active');
    btn.classList.add('active');
}

async function useManualSid() {
    const sid = document.getElementById('manualSid').value.trim();
    if (!sid) return;
    SID = sid;
    REMOTE_HOST = '';
    document.getElementById('sidResult').textContent = '⏳ Testez sesiunea...';
    // test rapid: cauta unitati
    const data = await wialonCall('core/search_items', {
        spec: { itemsType: 'avl_unit', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
        force: 1, flags: 1, from: 0, to: 0
    });
    if (data.error) {
        document.getElementById('sidResult').innerHTML = '<span class="text-red-600">Eroare: ' + data.error + ' — sesiunea a expirat sau e invalida.</span>';
        return;
    }
    document.getElementById('sidResult').innerHTML = '<span class="text-green-700 font-bold">✓ Sesiune valida! ' + (data.totalItemsCount || 0) + ' unitati gasite.</span>';
    document.getElementById('statusBadge').className = 'badge pill-green';
    document.getElementById('statusBadge').textContent = '✓ Conectat via SID manual';
    allUnits = data.items || [];
    firstUnitId = allUnits[0]?.id || 0;
    document.getElementById('cntUnits').textContent = allUnits.length;
    if (allUnits.length) {
        document.getElementById('tokenBox').classList.add('hidden');
        renderUnitsTable(allUnits);
        // incarca restul
        loadGroups(); loadDrivers(); loadUsers();
        // GPS cu mai multe flags
        const dataGps = await wialonCall('core/search_items', {
            spec: { itemsType: 'avl_unit', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
            force: 1, flags: 1 | 2 | 32 | 64 | 128 | 512 | 1024 | 2048, from: 0, to: 0
        });
        allUnits = dataGps.items || [];
        renderUnitsTable(allUnits);
        renderGpsCards(allUnits);
        renderSensors(allUnits);
    }
}

async function generateTokenFromSid() {
    const sid = document.getElementById('manualSid').value.trim();
    if (!sid) { alert('Introdu session ID mai intai'); return; }
    SID = sid;
    document.getElementById('sidResult').textContent = '⏳ Generez token permanent...';

    const now = Math.floor(Date.now() / 1000);
    let data;
    const attempts = [
        { callmode: 'create', app: 'flotatrans', fl: 0x3F00, at: now, dur: 7776000, p: '{}' },
        { callmode: 'create', app: 'flotatrans', fl: 256,    at: now, dur: 7776000, p: '{}' },
        { callMode: 'create', app: 'flotatrans', fl: 0x3F00, at: now, dur: 7776000, p: '{}' },
    ];
    for (const attempt of attempts) {
        data = await wialonCall('token/update', attempt);
        if (!data.error) break;
    }

    if (data.error) {
        document.getElementById('sidResult').innerHTML = '<span class="text-red-600">Eroare generare token: ' + data.error + ' — ' + JSON.stringify(data) + '</span>';
    } else if (data.h) {
        document.getElementById('sidResult').innerHTML =
            '<span class="text-green-700 font-bold">✓ Token permanent generat:</span><br>' +
            '<code class="block bg-white border rounded p-2 mt-1 text-xs font-mono break-all">' + data.h + '</code>' +
            '<span class="text-xs text-gray-500">Copiaza si trimite-mi acest token.</span>';
    } else {
        document.getElementById('sidResult').innerHTML = '<span class="text-red-600">Raspuns neasteptat: ' + JSON.stringify(data) + '</span>';
    }
}

async function generateFullToken() {
    const btn = document.querySelector('#tokenBox button');
    btn.disabled = true;
    btn.textContent = '⏳ Se genereaza...';
    document.getElementById('newTokenResult').classList.add('hidden');
    document.getElementById('newTokenError').classList.add('hidden');

    try {
        const now = Math.floor(Date.now() / 1000);
        // incearca variante diferite pana una merge
        let data;
        const attempts = [
            { callmode: 'create', app: 'flotatrans', fl: 0x3F00, at: now, dur: 7776000, p: '{}' },
            { callmode: 'create', app: 'flotatrans', fl: 256,    at: now, dur: 7776000, p: '{}' },
            { callMode: 'create', app: 'flotatrans', fl: 0x3F00, at: now, dur: 7776000, p: '{}' },
        ];
        for (const attempt of attempts) {
            data = await wialonCall('token/update', attempt);
            if (!data.error) break;
        }

        if (data.error) {
            document.getElementById('newTokenError').textContent = 'Eroare API: ' + data.error + ' — ' + JSON.stringify(data);
            document.getElementById('newTokenError').classList.remove('hidden');
        } else if (data.h) {
            document.getElementById('newTokenValue').textContent = data.h;
            document.getElementById('newTokenResult').classList.remove('hidden');
        } else {
            document.getElementById('newTokenError').textContent = 'Raspuns neasteptat: ' + JSON.stringify(data);
            document.getElementById('newTokenError').classList.remove('hidden');
        }
    } catch(e) {
        document.getElementById('newTokenError').textContent = 'Eroare: ' + e.message;
        document.getElementById('newTokenError').classList.remove('hidden');
    }

    btn.disabled = false;
    btn.textContent = '⚡ Genereaza token nou';
}

init();
</script>

<?php include "../../layout/footer.php"; ?>
</body>
</html>
