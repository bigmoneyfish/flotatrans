<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/crm_config.php";
requireAdmin();
require "_setup.php";

// Încarcă TOATE comenzile email o singură dată
$comenzi_all = $conn->query("
    SELECT c.*, u.name AS confirmat_de_name
    FROM comenzi c
    LEFT JOIN users u ON c.confirmat_de = u.id
    WHERE c.sursa = 'email'
    ORDER BY c.created_at DESC
");

$rows = [];
while ($r = $comenzi_all->fetch_assoc()) $rows[] = $r;

$cnt_asteptare = count(array_filter($rows, fn($r) => ($r['status_crm'] ?? '') === 'in_asteptare'));

include "../../layout/header.php";
?>

<div id="crm-flash" class="mb-3 hidden rounded px-4 py-2 text-sm"></div>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">
        CRM — Comenzi Email
        <span id="badge-cnt" class="ml-2 inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold bg-red-600 text-white <?= $cnt_asteptare > 0 ? '' : 'hidden' ?>"><?= $cnt_asteptare ?></span>
    </h1>
    <button id="btn-refresh" onclick="doRefresh()"
            class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded hover:bg-blue-700 transition-colors">
        🔄 Verifică inbox
    </button>
</div>

<!-- Tabs (filtrare JS, fără reload) -->
<div class="flex gap-2 mb-4 flex-wrap" id="tabs">
    <?php foreach (['in_asteptare'=>'In asteptare','confirmat'=>'Confirmate','respins'=>'Respinse','all'=>'Toate'] as $k=>$v): ?>
    <button onclick="setTab('<?= $k ?>')" data-tab="<?= $k ?>"
            class="tab-btn px-3 py-1.5 rounded text-xs font-semibold border transition-colors bg-white text-gray-700 border-gray-300 hover:border-blue-400">
        <?= $v ?>
        <?php if ($k === 'in_asteptare' && $cnt_asteptare > 0): ?>
        <span class="ml-1 bg-red-500 text-white rounded-full px-1.5 py-0.5 text-[10px]" id="tab-badge"><?= $cnt_asteptare ?></span>
        <?php endif; ?>
    </button>
    <?php endforeach; ?>
</div>

<div class="bg-white border rounded-lg overflow-x-auto">
    <table class="w-full text-xs">
        <thead>
            <tr>
                <th class="px-3 py-2 text-left">#</th>
                <th class="px-3 py-2 text-left">Primit</th>
                <th class="px-3 py-2 text-left">De la</th>
                <th class="px-3 py-2 text-left">Subiect</th>
                <th class="px-3 py-2 text-left">Client</th>
                <th class="px-3 py-2 text-left">Data cursei</th>
                <th class="px-3 py-2 text-left">Ruta</th>
                <th class="px-3 py-2 text-left">Pret</th>
                <th class="px-3 py-2 text-left">Status</th>
                <th class="px-3 py-2 text-right">Actiuni</th>
            </tr>
        </thead>
        <tbody id="crm-tbody">
        <?php foreach ($rows as $c):
            $status  = $c['status_crm'] ?? 'in_asteptare';
            $badgeCls = match($status) {
                'confirmat' => 'bg-green-100 text-green-800',
                'respins'   => 'bg-red-100 text-red-700',
                default     => 'bg-amber-100 text-amber-800',
            };
            $badgeText = match($status) {
                'confirmat' => 'Confirmat',
                'respins'   => 'Respins',
                default     => 'In asteptare',
            };
            $rowBg = ($status === 'in_asteptare') ? 'bg-amber-50' : '';
            $ruta  = trim(($c['crm_loc_incarcare'] ?? '') . ' → ' . ($c['crm_loc_descarcare'] ?? ''));
            $ruta  = ($ruta === ' → ' || $ruta === '→' || trim($ruta, ' →') === '') ? '-' : $ruta;
        ?>
        <tr class="border-t <?= $rowBg ?>" data-status="<?= $status ?>">
            <td class="px-3 py-2 font-semibold text-gray-500"><?= $c['id'] ?></td>
            <?php $disp_date = $c['email_date'] ?: $c['created_at']; ?>
            <td class="px-3 py-2 whitespace-nowrap"><?= $disp_date ? date('d.m.Y H:i', strtotime($disp_date)) : '-' ?></td>
            <td class="px-3 py-2 max-w-[150px] truncate" title="<?= htmlspecialchars($c['email_from'] ?? '') ?>"><?= htmlspecialchars($c['email_from'] ?? '-') ?></td>
            <td class="px-3 py-2 max-w-[180px] truncate" title="<?= htmlspecialchars($c['email_subject'] ?? '') ?>"><?= htmlspecialchars($c['email_subject'] ?? '-') ?></td>
            <td class="px-3 py-2 font-semibold"><?= htmlspecialchars($c['client'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= $c['data_cursa'] ? date('d.m.Y', strtotime($c['data_cursa'])) : '-' ?></td>
            <td class="px-3 py-2 max-w-[160px] truncate text-gray-600" title="<?= htmlspecialchars($ruta) ?>"><?= htmlspecialchars($ruta) ?></td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold"><?= $c['pret'] ? number_format((float)$c['pret'], 2) . ' ' . htmlspecialchars($c['moneda'] ?? '') : '-' ?></td>
            <td class="px-3 py-2"><span class="px-2 py-0.5 rounded text-[10px] font-semibold <?= $badgeCls ?>"><?= $badgeText ?></span></td>
            <td class="px-3 py-2 text-right">
                <a href="/flotatrans/CRM/view?id=<?= $c['id'] ?>"
                   class="px-2 py-1 rounded text-[11px] font-semibold text-white <?= $status==='in_asteptare' ? 'bg-blue-600 hover:bg-blue-700' : 'bg-gray-500 hover:bg-gray-600' ?>">
                    <?= $status==='in_asteptare' ? 'Revizuieste' : 'Vizualizeaza' ?>
                </a>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="10" class="px-3 py-8 text-center text-gray-400">Nicio comandă email încă.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
let activeTab = 'in_asteptare';

function setTab(tab) {
    activeTab = tab;
    document.querySelectorAll('.tab-btn').forEach(btn => {
        const isActive = btn.dataset.tab === tab;
        btn.classList.toggle('bg-blue-600',   isActive);
        btn.classList.toggle('text-white',    isActive);
        btn.classList.toggle('border-blue-600', isActive);
        btn.classList.toggle('bg-white',      !isActive);
        btn.classList.toggle('text-gray-700', !isActive);
        btn.classList.toggle('border-gray-300', !isActive);
    });

    document.querySelectorAll('#crm-tbody tr[data-status]').forEach(row => {
        row.style.display = (tab === 'all' || row.dataset.status === tab) ? '' : 'none';
    });

    const visible = document.querySelectorAll('#crm-tbody tr[data-status]:not([style*="none"])').length;
    const empty   = document.getElementById('crm-empty');
    if (empty) empty.style.display = visible === 0 ? '' : 'none';
}

function showFlash(msg, type) {
    const el = document.getElementById('crm-flash');
    el.className = 'mb-3 rounded px-4 py-2 text-sm ' +
        (type === 'ok' ? 'bg-green-100 border border-green-400 text-green-800'
                       : 'bg-red-100 border border-red-400 text-red-800');
    el.textContent = msg;
    el.classList.remove('hidden');
    setTimeout(() => el.classList.add('hidden'), 6000);
}

function doRefresh() {
    const btn = document.getElementById('btn-refresh');
    btn.disabled = true;
    btn.innerHTML = '⏳ Se verifică...';

    fetch('/flotatrans/CRM/refresh', { method: 'POST' })
        .then(r => r.json())
        .then(data => {
            if (data.error) {
                showFlash('Eroare: ' + data.error, 'err');
                btn.disabled = false;
                btn.innerHTML = '🔄 Verifică inbox';
                return;
            }
            if (data.processed > 0) {
                showFlash(data.processed + ' comenzi noi adăugate! Se reîncarcă...', 'ok');
                setTimeout(() => location.reload(), 1500);
            } else {
                showFlash('Niciun email nou în inbox.', 'ok');
                btn.disabled = false;
                btn.innerHTML = '🔄 Verifică inbox';
            }
        })
        .catch(() => {
            showFlash('Eroare de rețea. Încearcă din nou.', 'err');
            btn.disabled = false;
            btn.innerHTML = '🔄 Verifică inbox';
        });
}

// Inițializare tab activ
setTab('in_asteptare');
</script>

<?php include "../../layout/footer.php"; ?>
