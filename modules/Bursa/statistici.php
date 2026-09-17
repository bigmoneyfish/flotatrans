<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');

if (!$isAdmin) {
    die("Acces restricționat: doar administratorul poate accesa statistici.");
}


// Șoferi activi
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

include "../../layout/header.php";
?>

<div class="flex justify-between items-center mb-4">
    <h2 class="text-2xl font-bold">Statistici bursă / ture</h2>

    <?php if ($isAdmin): ?>
        <div class="flex gap-3">
            <form action="/flotatrans/modules/Bursa/statistici_export_csv.php" method="POST" target="_blank">
                <button class="px-3 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
                    ⬇ Export CSV
                </button>
            </form>

            <form action="/flotatrans/modules/Bursa/statistici_export_pdf.php" method="POST" target="_blank">
                <button class="px-3 py-2 bg-red-600 text-white rounded text-sm hover:bg-red-700">
                    🖨 Export PDF
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>


<!-- FILTRE -->
<form id="filters-form" class="bg-white border rounded-lg p-4 mb-6 space-y-4">

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <label class="block text-xs font-semibold mb-1">Data început</label>
            <input type="date" name="data_start" class="w-full border rounded px-2 py-1 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data sfârșit</label>
            <input type="date" name="data_end" class="w-full border rounded px-2 py-1 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tipuri cursă</label>
            <div class="flex gap-3 text-sm mt-1">
                <label class="inline-flex items-center gap-1">
                    <input type="checkbox" name="tipuri[]" value="TUR" class="border rounded">
                    <span>TUR</span>
                </label>
                <label class="inline-flex items-center gap-1">
                    <input type="checkbox" name="tipuri[]" value="RETUR" class="border rounded">
                    <span>RETUR</span>
                </label>
                <label class="inline-flex items-center gap-1">
                    <input type="checkbox" name="tipuri[]" value="AMBELE" class="border rounded">
                    <span>AMBELE</span>
                </label>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- ȘOFERI -->
        <div>
            <label class="block text-xs font-semibold mb-1">Șoferi (bifează pe cine vrei în statistici)</label>
            <div class="max-h-40 overflow-y-auto border rounded p-2 text-sm space-y-1">
                <?php while($s = $soferi->fetch_assoc()): ?>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="soferi[]" value="<?= $s['id'] ?>" class="border rounded">
                        <span><?= htmlspecialchars($s['nume']) ?></span>
                    </label>
                <?php endwhile; ?>
            </div>
        </div>

        <!-- CAMIOANE -->
        <div>
            <label class="block text-xs font-semibold mb-1">Camioane (bifează care te interesează)</label>
            <div class="max-h-40 overflow-y-auto border rounded p-2 text-sm space-y-1">
                <?php while($c = $camioane->fetch_assoc()): ?>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="camioane[]" value="<?= $c['id'] ?>" class="border rounded">
                        <span><?= htmlspecialchars($c['numar_inmatriculare']) ?></span>
                    </label>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">
            Aplică filtre
        </button>
        <button type="button" id="reset-filters" class="px-3 py-2 bg-gray-300 text-sm rounded hover:bg-gray-400">
            Resetează
        </button>
    </div>
</form>

<!-- CARDURI STATISTICI -->
<div id="cards-container" class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Total KM</div>
        <div id="card-total-km" class="text-xl font-bold">-</div>
    </div>
    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Consum total</div>
        <div id="card-total-consum" class="text-xl font-bold">-</div>
    </div>
    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Consum / 100 km</div>
        <div id="card-consum100" class="text-xl font-bold">-</div>
    </div>
    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Număr locații</div>
        <div id="card-locatii" class="text-xl font-bold">-</div>
    </div>
</div>

<!-- CHARTURI -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">

    <div class="bg-white border rounded p-3">
        <div class="text-sm font-semibold mb-2">KM pe zile</div>
        <canvas id="chart-km-zile" height="120"></canvas>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-sm font-semibold mb-2">Consum pe zile</div>
        <canvas id="chart-consum-zile" height="120"></canvas>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-sm font-semibold mb-2">Consum pe șofer</div>
        <canvas id="chart-soferi" height="120"></canvas>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-sm font-semibold mb-2">Consum pe camioane</div>
        <canvas id="chart-camioane" height="120"></canvas>
    </div>
</div>

<!-- TABELE DETALIATE -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-10">

    <div class="bg-white border rounded p-3">
        <div class="text-sm font-semibold mb-2">Detaliu pe șoferi</div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="px-2 py-1 text-left">Șofer</th>
                        <th class="px-2 py-1 text-right">KM</th>
                        <th class="px-2 py-1 text-right">Consum</th>
                        <th class="px-2 py-1 text-right">Consum / 100 km</th>
                    </tr>
                </thead>
                <tbody id="table-soferi-body"></tbody>
            </table>
        </div>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-sm font-semibold mb-2">Detaliu pe camioane</div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="px-2 py-1 text-left">Camion</th>
                        <th class="px-2 py-1 text-right">KM</th>
                        <th class="px-2 py-1 text-right">Consum</th>
                        <th class="px-2 py-1 text-right">Consum / 100 km</th>
                    </tr>
                </thead>
                <tbody id="table-camioane-body"></tbody>
            </table>
        </div>
    </div>

</div>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
let chartKmZile = null;
let chartConsumZile = null;
let chartSoferi = null;
let chartCamioane = null;

function resetCharts() {
    [chartKmZile, chartConsumZile, chartSoferi, chartCamioane].forEach(ch => {
        if (ch) ch.destroy();
    });
    chartKmZile = chartConsumZile = chartSoferi = chartCamioane = null;
}

function applyDataToCards(totals) {
    document.getElementById('card-total-km').textContent = totals.km.toFixed(2);
    document.getElementById('card-total-consum').textContent = totals.consum.toFixed(2);
    document.getElementById('card-locatii').textContent = totals.locatii;
    document.getElementById('card-consum100').textContent = totals.consum100 ? totals.consum100.toFixed(2) : '-';
}

function applyDataToTables(drivers, trucks) {
    const tbodyS = document.getElementById('table-soferi-body');
    const tbodyC = document.getElementById('table-camioane-body');
    tbodyS.innerHTML = '';
    tbodyC.innerHTML = '';

    if (drivers.length === 0) {
        tbodyS.innerHTML = '<tr><td colspan="4" class="px-2 py-2 text-center text-gray-500">Fără date</td></tr>';
    } else {
        drivers.forEach(d => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="px-2 py-1">${d.nume}</td>
                <td class="px-2 py-1 text-right">${d.km.toFixed(2)}</td>
                <td class="px-2 py-1 text-right">${d.consum.toFixed(2)}</td>
                <td class="px-2 py-1 text-right">${d.consum100 ? d.consum100.toFixed(2) : '-'}</td>
            `;
            tbodyS.appendChild(tr);
        });
    }

    if (trucks.length === 0) {
        tbodyC.innerHTML = '<tr><td colspan="4" class="px-2 py-2 text-center text-gray-500">Fără date</td></tr>';
    } else {
        trucks.forEach(t => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="px-2 py-1">${t.camion}</td>
                <td class="px-2 py-1 text-right">${t.km.toFixed(2)}</td>
                <td class="px-2 py-1 text-right">${t.consum.toFixed(2)}</td>
                <td class="px-2 py-1 text-right">${t.consum100 ? t.consum100.toFixed(2) : '-'}</td>
            `;
            tbodyC.appendChild(tr);
        });
    }
}

function buildCharts(data) {
    resetCharts();

    // KM pe zile
    const ctxKm = document.getElementById('chart-km-zile').getContext('2d');
    chartKmZile = new Chart(ctxKm, {
        type: 'line',
        data: {
            labels: data.chart_km.labels,
            datasets: [{
                label: 'KM',
                data: data.chart_km.values,
                tension: 0.2
            }]
        },
        options: {
            responsive: true,
            scales: {
                x: { display: true },
                y: { display: true }
            }
        }
    });

    // Consum pe zile
    const ctxCons = document.getElementById('chart-consum-zile').getContext('2d');
    chartConsumZile = new Chart(ctxCons, {
        type: 'line',
        data: {
            labels: data.chart_consum.labels,
            datasets: [{
                label: 'Consum',
                data: data.chart_consum.values,
                tension: 0.2
            }]
        },
        options: {
            responsive: true,
            scales: {
                x: { display: true },
                y: { display: true }
            }
        }
    });

    // Consum pe soferi
    const ctxS = document.getElementById('chart-soferi').getContext('2d');
    chartSoferi = new Chart(ctxS, {
        type: 'bar',
        data: {
            labels: data.drivers.map(d => d.nume),
            datasets: [{
                label: 'Consum total',
                data: data.drivers.map(d => d.consum)
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true
        }
    });

    // Consum pe camioane
    const ctxT = document.getElementById('chart-camioane').getContext('2d');
    chartCamioane = new Chart(ctxT, {
        type: 'bar',
        data: {
            labels: data.trucks.map(t => t.camion),
            datasets: [{
                label: 'Consum total',
                data: data.trucks.map(t => t.consum)
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true
        }
    });
}

async function fetchStats() {
    const form = document.getElementById('filters-form');
    const fd = new FormData(form);

    const response = await fetch('/flotatrans/modules/Bursa/statistici_data.php', {
        method: 'POST',
        body: fd
    });

    const data = await response.json();

    applyDataToCards(data.totals);
    applyDataToTables(data.drivers, data.trucks);
    buildCharts(data);
}

document.getElementById('filters-form').addEventListener('submit', function(e) {
    e.preventDefault();
    fetchStats();
});

document.getElementById('reset-filters').addEventListener('click', function() {
    document.getElementById('filters-form').reset();
    // debifează toate checkbox-urile
    document.querySelectorAll('#filters-form input[type=checkbox]').forEach(ch => ch.checked = false);
    fetchStats();
});

// încărcare inițială fără filtre
fetchStats();
</script>

<?php include "../../layout/footer.php"; ?>
