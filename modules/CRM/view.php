<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/crm_config.php";
requireAdmin();
require "_setup.php";

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: /flotatrans/CRM/'); exit; }

$c = $conn->query("SELECT * FROM comenzi WHERE id={$id} AND sursa='email'")->fetch_assoc();
if (!$c) { header('Location: /flotatrans/CRM/'); exit; }

$msg_ok  = $_GET['ok']  ?? '';
$msg_err = $_GET['err'] ?? '';

$readonly  = ($c['status_crm'] !== 'in_asteptare');
$ro_attr   = $readonly ? ' readonly' : '';
$ro_sel    = $readonly ? ' disabled' : '';

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <div class="flex items-center gap-3">
        <a href="/flotatrans/CRM/" class="px-3 py-1.5 bg-gray-500 text-white text-xs rounded hover:bg-gray-600">
            ← Inapoi
        </a>
        <h1 class="text-xl font-bold">Comanda email #<?= $id ?></h1>
        <?php
        $badgeCls = match($c['status_crm'] ?? '') {
            'confirmat' => 'bg-green-100 text-green-800 border border-green-300',
            'respins'   => 'bg-red-100 text-red-800 border border-red-300',
            default     => 'bg-amber-100 text-amber-800 border border-amber-300',
        };
        $badgeText = match($c['status_crm'] ?? '') {
            'confirmat' => 'Confirmat',
            'respins'   => 'Respins',
            default     => 'In asteptare',
        };
        ?>
        <span class="px-2 py-0.5 rounded text-xs font-semibold <?= $badgeCls ?>"><?= $badgeText ?></span>
    </div>
</div>

<?php if ($msg_ok): ?>
<div class="mb-4 bg-green-100 border border-green-400 text-green-800 px-4 py-3 rounded text-sm">
    <?= htmlspecialchars($msg_ok) ?>
</div>
<?php endif; ?>
<?php if ($msg_err): ?>
<div class="mb-4 bg-red-100 border border-red-400 text-red-800 px-4 py-3 rounded text-sm">
    <?= htmlspecialchars($msg_err) ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">

    <!-- ─── Stânga: email original ─────────────────────────────── -->
    <div class="space-y-3">

        <div class="bg-white border rounded-lg p-4 text-sm">
            <h2 class="font-bold mb-3">Email original</h2>
            <dl class="space-y-1 text-xs">
                <div class="flex gap-2">
                    <dt class="text-gray-500 font-semibold w-16 shrink-0">De la:</dt>
                    <dd class="break-all">
                        <?php if (!empty($c['email_from_name'])): ?>
                        <span class="font-semibold"><?= htmlspecialchars($c['email_from_name']) ?></span>
                        <span class="text-gray-400 ml-1">&lt;<?= htmlspecialchars($c['email_from'] ?? '') ?>&gt;</span>
                        <?php else: ?>
                        <?= htmlspecialchars($c['email_from'] ?? '-') ?>
                        <?php endif; ?>
                    </dd>
                </div>
                <div class="flex gap-2">
                    <dt class="text-gray-500 font-semibold w-16 shrink-0">Subiect:</dt>
                    <dd><?= htmlspecialchars($c['email_subject'] ?? '-') ?></dd>
                </div>
                <div class="flex gap-2">
                    <dt class="text-gray-500 font-semibold w-16 shrink-0">Primit:</dt>
                    <?php $email_disp = $c['email_date'] ?: $c['created_at']; ?>
                    <dd><?= $email_disp ? date('d.m.Y H:i', strtotime($email_disp)) : '-' ?></dd>
                </div>
            </dl>

            <?php
            $att_path = $c['attachment_path'] ?? '';
            $att_full = $att_path ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/flotatrans/' . ltrim($att_path, '/') : '';
            if ($att_path && file_exists($att_full)):
            ?>
            <div class="mt-3 pt-3 border-t">
                <a href="/flotatrans/<?= htmlspecialchars($att_path) ?>" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 border border-blue-200 rounded text-xs text-blue-700 hover:bg-blue-100 transition-colors">
                    📎 Deschide atașament PDF
                </a>
            </div>
            <?php endif; ?>
        </div>

        <div class="bg-white border rounded-lg p-4">
            <h3 class="text-xs font-bold text-gray-500 uppercase mb-2">Conținut email</h3>
            <div class="text-xs text-gray-700 whitespace-pre-wrap max-h-[420px] overflow-y-auto
                        border rounded p-3 bg-gray-50 font-mono leading-relaxed">
                <?= htmlspecialchars($c['email_body'] ?? '(fără conținut salvat)') ?>
            </div>
        </div>

    </div>

    <!-- ─── Dreapta: date extrase + acțiuni ───────────────────── -->
    <div>
        <div class="bg-white border rounded-lg p-4 text-sm">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold">Date extrase de AI <?= $readonly ? '' : '<span class="text-xs text-gray-400 font-normal">(editabile înainte de confirmare)</span>' ?></h2>
                <?php if (!$readonly): ?>
                <button type="button" id="btn-reextract" onclick="doReextract()"
                        class="px-3 py-1 text-xs bg-purple-600 text-white rounded hover:bg-purple-700 font-semibold">
                    🤖 Re-extrage cu AI
                </button>
                <?php endif; ?>
            </div>

            <form method="post" action="/flotatrans/CRM/confirm" class="space-y-3">
                <input type="hidden" name="id" value="<?= $id ?>">

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Client</label>
                        <input type="text" name="client"
                               value="<?= htmlspecialchars($c['client'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Nr. comandă client</label>
                        <input type="text" name="nr_comanda_client"
                               value="<?= htmlspecialchars($c['nr_comanda_client'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Data cursei</label>
                        <input type="date" name="data_cursa"
                               value="<?= htmlspecialchars($c['data_cursa'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Ora încărcare</label>
                        <input type="text" name="crm_ora_incarcare"
                               value="<?= htmlspecialchars($c['crm_ora_incarcare'] ?? '') ?>"
                               placeholder="ex: 08:00"
                               class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Loc încărcare</label>
                    <input type="text" name="crm_loc_incarcare"
                           value="<?= htmlspecialchars($c['crm_loc_incarcare'] ?? '') ?>"
                           class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Loc descărcare</label>
                    <input type="text" name="crm_loc_descarcare"
                           value="<?= htmlspecialchars($c['crm_loc_descarcare'] ?? '') ?>"
                           class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Marfă</label>
                    <input type="text" name="marfa"
                           value="<?= htmlspecialchars($c['marfa'] ?? '') ?>"
                           class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Preț</label>
                        <input type="number" step="0.01" name="pret"
                               value="<?= htmlspecialchars($c['pret'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Monedă</label>
                        <select name="moneda" class="w-full border rounded px-2 py-1 text-xs"<?= $ro_sel ?>>
                            <?php
                            $monede = [
                                'EUR'=>'EUR – Euro',
                                'RON'=>'RON – Leu',
                                'HUF'=>'HUF – Forint',
                                'PLN'=>'PLN – Zlot',
                                'CZK'=>'CZK – Coroana CZ',
                                'BGN'=>'BGN – Lev',
                                'RSD'=>'RSD – Dinar',
                                'CHF'=>'CHF – Franc CH',
                                'GBP'=>'GBP – Liră',
                                'NOK'=>'NOK – Coroana NO',
                                'SEK'=>'SEK – Coroana SE',
                                'DKK'=>'DKK – Coroana DK',
                                'UAH'=>'UAH – Hryvnia',
                                'MDL'=>'MDL – Leu MD',
                                'BAM'=>'BAM – Marcă BA',
                                'ALL'=>'ALL – Lek',
                                'MKD'=>'MKD – Denar',
                                'ISK'=>'ISK – Coroana IS',
                                'TRY'=>'TRY – Liră TR',
                                'USD'=>'USD – Dolar',
                            ];
                            foreach ($monede as $code => $label):
                            ?>
                            <option value="<?= $code ?>" <?= ($c['moneda'] ?? 'EUR') === $code ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">TVA</label>
                        <select name="cu_tva" class="w-full border rounded px-2 py-1 text-xs"<?= $ro_sel ?>>
                            <option value="0" <?= empty($c['cu_tva']) ? 'selected' : '' ?>>Fără TVA</option>
                            <option value="1" <?= !empty($c['cu_tva']) ? 'selected' : '' ?>>Cu TVA</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Observații</label>
                    <textarea name="observatii" rows="3"
                              class="w-full border rounded px-2 py-1 text-xs"<?= $ro_attr ?>><?= htmlspecialchars($c['observatii'] ?? '') ?></textarea>
                </div>

                <?php if (!$readonly): ?>
                <!-- Butoane acțiune -->
                <div class="flex gap-2 pt-3 border-t">
                    <button type="submit" name="action" value="confirm"
                            class="flex-1 py-2 bg-green-600 text-white rounded text-sm font-semibold hover:bg-green-700 transition-colors">
                        ✓ Confirmă & Trimite email
                    </button>
                    <button type="submit" name="action" value="reject"
                            onclick="return confirm('Ești sigur că respingi această comandă?')"
                            class="px-4 py-2 bg-red-600 text-white rounded text-sm font-semibold hover:bg-red-700 transition-colors">
                        ✕ Respinge
                    </button>
                </div>
                <p class="text-[10px] text-gray-400">
                    La confirmare, se va trimite automat un email de confirmare la <?= htmlspecialchars($c['email_from'] ?? '') ?>
                </p>

                <?php elseif ($c['status_crm'] === 'confirmat'): ?>
                <div class="pt-3 border-t text-xs text-gray-500 space-y-1">
                    <div>Confirmată la: <strong><?= $c['confirmat_la'] ? date('d.m.Y H:i', strtotime($c['confirmat_la'])) : '-' ?></strong></div>
                    <?php if ($c['email_confirmare_trimis']): ?>
                    <div class="text-green-600 font-semibold">✓ Email de confirmare trimis</div>
                    <?php endif; ?>
                </div>

                <?php elseif ($c['status_crm'] === 'respins'): ?>
                <div class="pt-3 border-t text-xs text-red-600">
                    <strong>Respinsă</strong>
                    <?php if ($c['respins_motiv']): ?>
                    — Motiv: <?= htmlspecialchars($c['respins_motiv']) ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            </form>
        </div>
    </div>

</div>

<?php if (!$readonly): ?>
<script>
let reextractTimer = null;

function doReextract() {
    const btn = document.getElementById('btn-reextract');
    btn.disabled = true;
    btn.textContent = '⏳ Se procesează...';

    fetch('/flotatrans/CRM/reextract', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'id=<?= $id ?>'
    })
    .then(r => r.json())
    .then(d => {
        if (d.error) {
            if (d.retry_after && d.retry_after > 0) {
                // Rate limit — arată countdown și reîncearcă automat
                startCountdown(btn, d.retry_after);
            } else {
                btn.disabled = false;
                btn.textContent = '🤖 Re-extrage cu AI';
                alert('Eroare Gemini: ' + d.error);
            }
            return;
        }
        // Completează câmpurile cu datele extrase
        const f = {
            client:              d.client              ?? '',
            nr_comanda_client:   d.nr_comanda_client   ?? '',
            data_cursa:          d.data_cursa          ?? '',
            crm_ora_incarcare:   d.ora_incarcare       ?? '',
            crm_loc_incarcare:   d.loc_incarcare       ?? '',
            crm_loc_descarcare:  d.loc_descarcare      ?? '',
            marfa:               d.marfa               ?? '',
            pret:                d.pret !== null ? d.pret : '',
            observatii:          d.observatii          ?? '',
        };
        for (const [name, val] of Object.entries(f)) {
            const el = document.querySelector('[name="' + name + '"]');
            if (el && val !== '') el.value = val;
        }
        if (d.moneda) {
            const sel = document.querySelector('[name="moneda"]');
            if (sel) sel.value = d.moneda;
        }
        btn.textContent = '✓ Completat!';
        btn.classList.replace('bg-purple-600','bg-green-600');
        btn.classList.replace('hover:bg-purple-700','hover:bg-green-700');
        setTimeout(() => {
            btn.disabled = false;
            btn.textContent = '🤖 Re-extrage cu AI';
            btn.classList.replace('bg-green-600','bg-purple-600');
            btn.classList.replace('hover:bg-green-700','hover:bg-purple-700');
        }, 3000);
    })
    .catch(() => {
        btn.disabled = false;
        btn.textContent = '🤖 Re-extrage cu AI';
        alert('Eroare de rețea — serverul a durat prea mult. Încearcă din nou.');
    });
}

function startCountdown(btn, secs) {
    clearInterval(reextractTimer);
    let remaining = secs;
    btn.disabled = true;
    btn.textContent = '⏳ Retry în ' + remaining + 's...';
    reextractTimer = setInterval(() => {
        remaining--;
        if (remaining <= 0) {
            clearInterval(reextractTimer);
            btn.textContent = '⏳ Se procesează...';
            doReextract();
        } else {
            btn.textContent = '⏳ Retry în ' + remaining + 's...';
        }
    }, 1000);
}
</script>
<?php endif; ?>

<?php include "../../layout/footer.php"; ?>
