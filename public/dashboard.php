<?php
require "../app/config.php";
require "../app/auth.php";
requireLogin();

$role      = $_SESSION['user']['role'] ?? '';
$isAdmin   = ($role === 'admin');
$isMecanic = ($role === 'mecanic');
$base      = "/flotatrans";
?>
<!DOCTYPE html>
<html>
<head>
    <title>Dashboard - Gestiune Flotă</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body class="bg-gray-100 min-h-screen">
<?php include "../layout/header.php"; ?>

<div class="container mx-auto mt-6 sm:mt-10 max-w-7xl px-4 sm:px-6">

    <div style="margin-bottom:24px;">
        <h1 style="font-size:1.5rem;font-weight:700;color:var(--text);margin:0 0 2px;">
            Bun venit, <?= htmlspecialchars($_SESSION['user']['name']) ?>
        </h1>
        <p style="font-size:0.85rem;color:var(--text-muted);margin:0;">Gestiune Flotă Transport</p>
    </div>

    <?php if ($isMecanic): ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">

        <a href="<?= $base ?>/Intretinere/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🧰</span><i class="ph ph-toolbox ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Întreținere Auto</div>
                <div class="dash-sub">Revizii, ulei, frâne, anvelope</div>
            </div>
        </a>

        <a href="<?= $base ?>/IntretinereRemorci/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🔩</span><i class="ph ph-nut ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Întreținere Remorci</div>
                <div class="dash-sub">Revizii și intervenții remorci</div>
            </div>
        </a>

        <a href="<?= $base ?>/Mentenanta/list_fise" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🛠</span><i class="ph ph-wrench ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Mentenanță</div>
                <div class="dash-sub">Fișe garaj, intervenții</div>
            </div>
        </a>

        <a href="<?= $base ?>/Tasks/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">✅</span><i class="ph ph-check-square ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Task-uri</div>
                <div class="dash-sub">Propuneri & urmărire implementare</div>
            </div>
        </a>

    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">

        <a href="/temps/" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🌡</span><i class="ph ph-thermometer ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Monitorizare Server</div>
                <div class="dash-sub">Temperaturi și rapoarte orare</div>
            </div>
        </a>

        <a href="<?= $base ?>/Masini/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🚛</span><i class="ph ph-truck ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Mașini</div>
                <div class="dash-sub">Camioane, detalii & acte</div>
            </div>
        </a>

        <a href="<?= $base ?>/Remorci/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🛞</span><i class="ph ph-steering-wheel ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Remorci</div>
                <div class="dash-sub">Flotă remorci & expirări</div>
            </div>
        </a>

        <a href="<?= $base ?>/Documente/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Documente</div>
                <div class="dash-sub">RCA, ITP, taxe & expirări</div>
            </div>
        </a>

        <a href="<?= $base ?>/Alimentari/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">⛽</span><i class="ph ph-gas-pump ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Alimentări</div>
                <div class="dash-sub">Costuri, consum & bonuri</div>
            </div>
        </a>

        <a href="<?= $base ?>/Adblue/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">💧</span><i class="ph ph-drop ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Stoc Adblue</div>
                <div class="dash-sub">Consum și alimentări adblue</div>
            </div>
        </a>

        <a href="<?= $base ?>/Mentenanta/list_fise" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🛠</span><i class="ph ph-wrench ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Mentenanță</div>
                <div class="dash-sub">Fișe garaj, costuri & amortizare</div>
            </div>
        </a>

        <a href="<?= $base ?>/Curse/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📦</span><i class="ph ph-list-bullets ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Curse</div>
                <div class="dash-sub">Management curse & încasări</div>
            </div>
        </a>

        <a href="<?= $base ?>/Bursa/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📦</span><i class="ph ph-package ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Bursă</div>
                <div class="dash-sub">Oferte și comenzi bursă</div>
            </div>
        </a>

        <a href="<?= $base ?>/Gestiune/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📦</span><i class="ph ph-warehouse ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Gestiune</div>
                <div class="dash-sub">Piese & consumabile stoc</div>
            </div>
        </a>

        <a href="<?= $base ?>/Tahograf/carduri" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">💳</span><i class="ph ph-credit-card ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Carduri Tahograf</div>
                <div class="dash-sub">Stare, descărcări & validări</div>
            </div>
        </a>

        <a href="<?= $base ?>/Tahograf/tahografe" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">⏱</span><i class="ph ph-timer ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Tahografe</div>
                <div class="dash-sub">Descărcări & expirări</div>
            </div>
        </a>

        <a href="<?= $base ?>/Remindere/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Remindere</div>
                <div class="dash-sub">Alerte & notificări scadențe</div>
            </div>
        </a>

        <a href="<?= $base ?>/Birocratie/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🗄</span><i class="ph ph-archive ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Arhivă</div>
                <div class="dash-sub">Documente și registre arhivate</div>
            </div>
        </a>

        <a href="<?= $base ?>/modules/angajati/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🧍</span><i class="ph ph-person ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Angajați</div>
                <div class="dash-sub">Evidență personal & contracte</div>
            </div>
        </a>

        <a href="<?= $base ?>/Formulare/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Formulare</div>
                <div class="dash-sub">Cereri concediu & alte formulare</div>
            </div>
        </a>

        <a href="<?= $base ?>/Tasks/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">✅</span><i class="ph ph-check-square ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Task-uri</div>
                <div class="dash-sub">Propuneri & urmărire implementare</div>
            </div>
        </a>

        <?php if ($isAdmin): ?>

        <a href="<?= $base ?>/Dashboard" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📊</span><i class="ph ph-chart-bar ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Dashboard Financiar</div>
                <div class="dash-sub">Profit, costuri & grafice</div>
            </div>
        </a>

        <a href="<?= $base ?>/Salarii/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">💼</span><i class="ph ph-briefcase ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Salarii</div>
                <div class="dash-sub">Fluturași & costuri salariale</div>
            </div>
        </a>

        <a href="<?= $base ?>/Devize/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Devize</div>
                <div class="dash-sub">Calcul devize & oferte</div>
            </div>
        </a>

        <a href="<?= $base ?>/Facturi/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🧾</span><i class="ph ph-receipt ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Facturi</div>
                <div class="dash-sub">Emitere și gestiune facturi</div>
            </div>
        </a>

        <a href="<?= $base ?>/NumereInregistrare/index" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">🔢</span><i class="ph ph-hash ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Numere de Înregistrare</div>
                <div class="dash-sub">Registru intrări / ieșiri pe ani</div>
            </div>
        </a>

        <a href="<?= $base ?>/modules/Logs/list" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">📝</span><i class="ph ph-note-pencil ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Loguri Sistem</div>
                <div class="dash-sub">Audit & activitate utilizatori</div>
            </div>
        </a>

        <a href="<?= $base ?>/modules/Admin/" class="dash-card">
            <div class="dash-icon"><span class="ico-emoji">⚙</span><i class="ph ph-gear ico-ph"></i></div>
            <div class="dash-info">
                <div class="dash-title">Administrare</div>
                <div class="dash-sub">Utilizatori & setări sistem</div>
            </div>
        </a>

        <?php endif; ?>

    </div>
    <?php endif; ?>

</div>

<?php include "../layout/footer.php"; ?>
</body>
</html>
