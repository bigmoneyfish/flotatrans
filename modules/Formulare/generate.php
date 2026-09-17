<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

// --------------------------------------------------
// CONFIG FORMULARE
// --------------------------------------------------
$tip = $_GET['type'] ?? '';
$tipuri = [
    'cerere_concediu' => [
        'titlu' => 'Cerere concediu',
        'descriere' => 'Cerere de concediu de odihnă',
        'campuri' => [
            'angajat_id' => 'Angajat',
            'data_start' => 'Data început concediu',
            'data_end'   => 'Data sfârșit concediu',
            // ZILE — eliminat, se calculează automat!
            'motiv'      => 'Motiv (opțional)',
        ],
    ],
    'cerere_concediu_fara_plata' => [
        'titlu' => 'Cerere concediu fără plată',
        'descriere' => 'Cerere pentru concediu fără plată',
        'campuri' => [
            'angajat_id' => 'Angajat',
            'data_start' => 'Data început',
            'data_end'   => 'Data sfârșit',
            'motiv'      => 'Motivul solicitării',
        ],
    ],
    'cerere_invoire' => [
        'titlu' => 'Cerere învoire',
        'descriere' => 'Cerere de învoire pentru o perioadă scurtă',
        'campuri' => [
            'angajat_id' => 'Angajat',
            'data_zi'    => 'Data pentru care se solicită învoirea',
            'interval'   => 'Interval orar (ex: 08:00-12:00)',
            'motiv'      => 'Motivul învoirii',
        ],
    ],
    'cerere_demisie' => [
        'titlu' => 'Cerere demisie',
        'descriere' => 'Cerere de încetare a contractului de muncă',
        'campuri' => [
            'angajat_id' => 'Angajat',
            'data_inregistrare' => 'Data înregistrării cererii',
            'data_plecare'      => 'Data propusă pentru încetare',
            'motiv'             => 'Motiv (opțional)',
        ],
    ],
    'adeverinta_angajare' => [
        'titlu' => 'Adeverință de angajare',
        'descriere' => 'Dovadă că persoana este angajată în firmă',
        'campuri' => [
            'angajat_id' => 'Angajat',
            'scop'       => 'Scop (ex: prezentare la bancă)',
        ],
    ],
    'adeverinta_venit' => [
        'titlu' => 'Adeverință de venit',
        'descriere' => 'Adeverință cu venitul brut / net lunar',
        'campuri' => [
            'angajat_id' => 'Angajat',
            'venit'      => 'Venit lunar (lei)',
            'scop'       => 'Scop (ex: credit bancar)',
        ],
    ],
];

if (!isset($tipuri[$tip])) {
    die("Tip formular necunoscut.");
}

$cfg = $tipuri[$tip];

// --------------------------------------------------
// LISTĂ ANGAJAȚI
// --------------------------------------------------
$angajati = $conn->query("SELECT id, nume FROM angajati ORDER BY nume ASC");

$angajatiMap = [];
while ($a = $angajati->fetch_assoc()) {
    $angajatiMap[$a['id']] = $a['nume'];
}
$angajati->data_seek(0);

// --------------------------------------------------
// GENERARE DOCUMENT
// --------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $angajat_id = (int)($_POST['angajat_id'] ?? 0);
    $nume = $angajatiMap[$angajat_id] ?? trim($_POST['nume_manual'] ?? '');

    if (!$nume) die("Nu a fost selectat sau introdus numele angajatului.");

    $azi = date('d.m.Y');
    $v = $_POST;

    // --------------------------------------------------
    // CALCUL ZILE CONCEDIU (DOAR PENTRU CERERE CONCEDIU)
    // --------------------------------------------------
    $zile = null;

    if ($tip === 'cerere_concediu') {
        if (!empty($v['data_start']) && !empty($v['data_end'])) {
            $start = strtotime($v['data_start']);
            $end   = strtotime($v['data_end']);

            if ($end < $start) {
                die("Data de sfârșit nu poate fi înainte de data de început.");
            }

            // diferenta + 1 zi
            $zile = round(($end - $start) / 86400) + 1;
        }
    }

    ?>
    <!DOCTYPE html>
    <html lang="ro">
    <head>
        <meta charset="UTF-8">
        <title><?= htmlspecialchars($cfg['titlu']) ?> - <?= htmlspecialchars($nume) ?></title>
        <script src="https://cdn.tailwindcss.com"></script>
        <style>
            @media print { #printBtn { display:none; } }
        </style>
    </head>

    <body class="bg-gray-100">
    <div class="max-w-3xl mx-auto bg-white shadow p-10 mt-10">

        <div class="flex justify-between items-start mb-8">
            <div>
                <h1 class="text-xl font-bold uppercase mb-1"><?= htmlspecialchars($cfg['titlu']) ?></h1>
                <p class="text-sm text-gray-600">Data generării: <?= $azi ?></p>
            </div>

            <button id="printBtn"
                    onclick="window.print()"
                    class="px-4 py-2 bg-blue-600 text-white rounded shadow hover:bg-blue-700">
                Printează / Salvează PDF
            </button>
        </div>

        <?php

        switch ($tip) {

            // --------------------------------------------------
            // CERERE CONCEDIU DE ODIHNĂ — ZILE CALCULATE AICI
            // --------------------------------------------------
            case 'cerere_concediu':
                ?>
                <p style="text-align:right;">Către: Conducerea societății</p>
                <br>

                <p>
                    Subsemnatul(a) <b><?= htmlspecialchars($nume) ?></b>,
                    angajat(ă) al societății, vă rog să aprobați acordarea
                    concediului de odihnă în perioada
                    <b><?= htmlspecialchars($v['data_start']) ?></b> –
                    <b><?= htmlspecialchars($v['data_end']) ?></b>,
                    pe durata a
                    <b><?= $zile ?></b> zile calendaristice.
                </p>

                <?php if (!empty($v['motiv'])): ?>
                    <p>Motiv: <?= nl2br(htmlspecialchars($v['motiv'])) ?></p>
                <?php endif; ?>

                <br><br>
                <p>Data: <?= $azi ?></p><br><br>
                <p style="text-align:right;">Semnătura: ______________________</p>
                <?php
                break;

            // --------------------------------------------------
            // RESTUL FORMULARELOR RĂMÂN EXACT CA ÎNAINTE
            // --------------------------------------------------

            case 'cerere_concediu_fara_plata':
                ?>
                <p style="text-align:right;">Către: Conducerea societății</p><br>

                <p>
                    Subsemnatul(a) <b><?= htmlspecialchars($nume) ?></b> vă rog să-mi aprobați
                    concediul fără plată în perioada
                    <b><?= htmlspecialchars($v['data_start']) ?></b> –
                    <b><?= htmlspecialchars($v['data_end']) ?></b>.
                </p>

                <p>Motiv: <?= nl2br(htmlspecialchars($v['motiv'] ?? '')) ?></p>

                <br><br><p>Data: <?= $azi ?></p><br>
                <p style="text-align:right;">Semnătura: ______________________</p>
                <?php
                break;

            case 'cerere_invoire':
                ?>
                <p style="text-align:right;">Către: Conducerea societății</p><br>

                <p>
                    Subsemnatul(a) <b><?= htmlspecialchars($nume) ?></b>,
                    solicit învoirea în data de
                    <b><?= htmlspecialchars($v['data_zi']) ?></b>,
                    în intervalul <b><?= htmlspecialchars($v['interval']) ?></b>.
                </p>

                <p>Motiv: <?= nl2br(htmlspecialchars($v['motiv'] ?? '')) ?></p>

                <br><br><p>Data: <?= $azi ?></p><br>
                <p style="text-align:right;">Semnătura: ______________________</p>
                <?php
                break;

            case 'cerere_demisie':
                ?>
                <p style="text-align:right;">Către: Conducerea societății</p><br>

                <p>
                    Subsemnatul(a) <b><?= htmlspecialchars($nume) ?></b>,
                    transmit prezenta cerere de demisie, solicitând încetarea
                    contractului începând cu data
                    <b><?= htmlspecialchars($v['data_plecare']) ?></b>.
                </p>

                <?php if (!empty($v['motiv'])): ?>
                    <p>Motiv: <?= nl2br(htmlspecialchars($v['motiv'])) ?></p>
                <?php endif; ?>

                <p>Data înregistrării: <?= htmlspecialchars($v['data_inregistrare'] ?: $azi) ?></p>

                <br><br><p style="text-align:right;">Semnătura: ______________________</p>
                <?php
                break;

            case 'adeverinta_angajare':
                ?>
                <p style="text-align:center;font-size:18px;font-weight:bold;">ADEVERINȚĂ</p><br>

                <p>
                    Se adeverește că dl/dna <b><?= htmlspecialchars($nume) ?></b>
                    este angajat(ă) al societății.
                </p>

                <p>Scop: <?= nl2br(htmlspecialchars($v['scop'])) ?></p>

                <br><br><p>Data: <?= $azi ?></p>
                <p>Reprezentant angajator: ______________________</p>
                <?php
                break;

            case 'adeverinta_venit':
                ?>
                <p style="text-align:center;font-size:18px;font-weight:bold;">ADEVERINȚĂ DE VENIT</p><br>

                <p>
                    Dl/Dna <b><?= htmlspecialchars($nume) ?></b> are un venit lunar de
                    <b><?= htmlspecialchars($v['venit']) ?> lei</b>.
                </p>

                <p>Scop: <?= nl2br(htmlspecialchars($v['scop'])) ?></p>

                <br><br><p>Data: <?= $azi ?></p>
                <p>Reprezentant angajator: ______________________</p>
                <?php
                break;
        }
        ?>

    </div>
    </body>
    </html>

    <?php
    exit;
}

// --------------------------------------------------
// AFIȘARE FORMULAR DATE
// --------------------------------------------------
$angajati->data_seek(0);
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($cfg['titlu']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-2xl bg-white shadow p-6 rounded-lg">

    <h1 class="text-2xl font-bold mb-1"><?= htmlspecialchars($cfg['titlu']) ?></h1>
    <p class="text-gray-600 mb-5"><?= htmlspecialchars($cfg['descriere']) ?></p>

    <form method="POST">

        <!-- SELECT ANGAJAT -->
        <label class="block mb-1 font-semibold">Angajat</label>
        <select name="angajat_id" class="w-full border p-2 rounded mb-3">
            <option value="">-- alege angajat --</option>
            <?php while ($a = $angajati->fetch_assoc()): ?>
                <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['nume']) ?></option>
            <?php endwhile; ?>
        </select>

        <p class="text-xs text-gray-500 mb-4">Dacă nu găsești persoana, scrie manual:</p>

        <input type="text" name="nume_manual" placeholder="Nume angajat" class="w-full border p-2 rounded mb-4">

        <hr class="my-4">

        <?php
        foreach ($cfg['campuri'] as $key => $label) {
            if ($key === 'angajat_id') continue;
            ?>
            <div class="mb-4">
                <label class="block mb-1 font-semibold"><?= htmlspecialchars($label) ?></label>

                <?php if (str_starts_with($key, 'data')): ?>
                    <input type="date" name="<?= $key ?>" class="w-full border p-2 rounded">

                <?php elseif ($key === 'venit'): ?>
                    <input type="number" step="0.01" name="<?= $key ?>" class="w-full border p-2 rounded">

                <?php else: ?>
                    <textarea name="<?= $key ?>" class="w-full border p-2 rounded" rows="2"></textarea>

                <?php endif; ?>
            </div>
            <?php
        }
        ?>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Generează document
        </button>

    </form>

</div>
</body>
</html>
