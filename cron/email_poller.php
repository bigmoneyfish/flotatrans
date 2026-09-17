<?php
/**
 * Cron job: citește inbox-ul, extrage datele comenzilor cu Gemini,
 * le salvează automat în CRM (tabela comenzi, sursa='email').
 *
 * Rulare cron (la fiecare 5 minute):
 *   * /5 * * * * php /var/www/html/flotatrans/cron/email_poller.php >> /tmp/crm_poller.log 2>&1
 */

// Rulează din CLI (cron) sau apelat din refresh.php (web, admin autentificat)
if (PHP_SAPI !== 'cli' && !defined('CRM_WEB_TRIGGER')) {
    http_response_code(403);
    exit('Acces interzis');
}

if (!defined('BASE_PATH')) define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/app/config.php';
require_once BASE_PATH . '/app/db.php';
require_once BASE_PATH . '/app/logs.php';
require_once BASE_PATH . '/app/crm_config.php';
require_once BASE_PATH . '/app/gemini.php';
require_once BASE_PATH . '/modules/CRM/_setup.php';

date_default_timezone_set('Europe/Bucharest');

$log_prefix = '[' . date('Y-m-d H:i:s') . '] ';

// ─── Verificare extensie IMAP ─────────────────────────────────────────────────
if (!function_exists('imap_open')) {
    echo $log_prefix . "EROARE: extensia PHP IMAP nu este activata.\n";
    exit(1);
}

// ─── Conectare IMAP ──────────────────────────────────────────────────────────
$imap = @imap_open(CRM_IMAP_HOST, CRM_IMAP_USER, CRM_IMAP_PASS, 0, 1, [
    'DISABLE_AUTHENTICATOR' => 'GSSAPI'
]);

if (!$imap) {
    $err = imap_last_error();
    echo $log_prefix . "EROARE IMAP: {$err}\n";
    exit(1);
}

echo $log_prefix . "Conectat la inbox.\n";

// Cauta emailurile din ultimele 30 zile (indiferent daca sunt citite sau nu)
$since = date('d-M-Y', strtotime('-30 days'));
$msg_nums = imap_search($imap, 'SINCE "' . $since . '"');

if (!$msg_nums) {
    echo $log_prefix . "Niciun email in ultimele 30 zile.\n";
    imap_close($imap);
    exit(0);
}

echo $log_prefix . count($msg_nums) . " email(uri) noi gasite.\n";

$processed = 0;
$skipped   = 0;
$errors    = 0;

// ─── Funcții helper (în afara buclei) ────────────────────────────────────────

function _decode_body(string $body, int $encoding): string
{
    switch ($encoding) {
        case 3: return base64_decode($body);
        case 4: return quoted_printable_decode($body);
        default: return $body;
    }
}

function _to_utf8(string $text, array $params): string
{
    $charset = 'UTF-8';
    foreach ($params as $p) {
        if (strtolower($p->attribute ?? '') === 'charset') {
            $charset = strtoupper($p->value ?? 'UTF-8');
            break;
        }
    }
    if ($charset !== 'UTF-8') {
        $converted = @iconv($charset, 'UTF-8//TRANSLIT//IGNORE', $text);
        if ($converted !== false) $text = $converted;
    }
    return $text;
}

function processParts($imap, $msg_num, $structure, $part_num = ''): array
{
    $result = ['text' => '', 'pdf_b64' => null, 'att_path' => null];

    $parts = $structure->parts ?? [];

    if (empty($parts)) {
        $body = $part_num
            ? imap_fetchbody($imap, $msg_num, $part_num)
            : imap_body($imap, $msg_num);

        $body    = _decode_body($body, $structure->encoding ?? 0);
        $subtype = strtolower($structure->subtype ?? '');
        if ($subtype === 'plain' || $subtype === '') {
            $result['text'] = _to_utf8($body, $structure->parameters ?? []);
        }
        return $result;
    }

    foreach ($parts as $i => $part) {
        $num = $part_num ? ($part_num . '.' . ($i + 1)) : (string)($i + 1);
        $sub = processParts($imap, $msg_num, $part, $num);

        if (!$result['text'] && $sub['text']) {
            $result['text'] = $sub['text'];
        }
        if (!$result['pdf_b64'] && $sub['pdf_b64']) {
            $result['pdf_b64']  = $sub['pdf_b64'];
            $result['att_path'] = $sub['att_path'];
        }

        $type    = $part->type ?? 0;
        $subtype = strtolower($part->subtype ?? '');
        $disp    = strtolower($part->disposition ?? '');
        $is_pdf  = ($type === 3 && $subtype === 'pdf') || ($disp === 'attachment' && $subtype === 'pdf');

        if ($is_pdf && !$result['pdf_b64']) {
            $raw = _decode_body(imap_fetchbody($imap, $msg_num, $num), $part->encoding ?? 0);
            $result['pdf_b64'] = base64_encode($raw);

            if (!is_dir(CRM_UPLOAD_DIR)) mkdir(CRM_UPLOAD_DIR, 0755, true);
            $filename  = 'pdf_' . time() . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $num) . '.pdf';
            $full_path = CRM_UPLOAD_DIR . $filename;
            file_put_contents($full_path, $raw);
            $result['att_path'] = CRM_UPLOAD_URL . $filename;
        }
    }

    return $result;
}

// ─────────────────────────────────────────────────────────────────────────────

foreach ($msg_nums as $msg_num) {

    $uid = imap_uid($imap, $msg_num);

    $check = $conn->query("SELECT id FROM comenzi WHERE email_uid='{$uid}' AND sursa='email'");
    if ($check && $check->num_rows > 0) {
        $skipped++;
        continue;
    }

    // ─── Header email ────────────────────────────────────────────
    $header   = imap_headerinfo($imap, $msg_num);
    $from_arr = $header->from ?? [];
    $from_obj = $from_arr[0] ?? null;

    $email_from      = '';
    $email_from_name = '';
    if ($from_obj) {
        $mailbox         = $from_obj->mailbox ?? '';
        $host            = $from_obj->host    ?? '';
        $email_from      = $mailbox . '@' . $host;
        $email_from_name = mb_decode_mimeheader($from_obj->personal ?? '');
    }

    $subject_raw   = $header->subject ?? '';
    $email_subject = mb_decode_mimeheader($subject_raw);

    // Data reală a emailului din header
    $email_date = null;
    $date_raw   = $header->date ?? '';
    if ($date_raw) {
        $ts = strtotime($date_raw);
        if ($ts) $email_date = date('Y-m-d H:i:s', $ts);
    }
    if (!$email_date) $email_date = date('Y-m-d H:i:s');

    // ─── Body + attachments ──────────────────────────────────────
    $structure  = imap_fetchstructure($imap, $msg_num);
    $parsed     = processParts($imap, $msg_num, $structure);
    $body_text  = trim($parsed['text']);
    $pdf_base64 = $parsed['pdf_b64'];
    $att_path   = $parsed['att_path'];

    if (empty($body_text) && !$pdf_base64) {
        echo $log_prefix . "  UID {$uid}: corp gol si fara PDF, sar.\n";
        $skipped++;
        continue;
    }

    // ─── Gemini API ──────────────────────────────────────────────
    $sender_hint = $email_from_name ? "EXPEDITOR: {$email_from_name} <{$email_from}>" : "DE LA: {$email_from}";
    $input_text  = "SUBIECT: {$email_subject}\n{$sender_hint}\n\n{$body_text}";
    $extracted  = gemini_extract_order($input_text, $pdf_base64);

    if (isset($extracted['error'])) {
        echo $log_prefix . "  UID {$uid}: Gemini eroare: {$extracted['error']}\n";
        // Salvăm oricum emailul în CRM, cu datele goale — adminul le completează manual
    }

    // ─── Normalizare date extrase ─────────────────────────────────
    $client        = substr(trim($extracted['client'] ?? $email_from_name ?? ''), 0, 150);
    $nr_comanda    = substr(trim($extracted['nr_comanda_client'] ?? ''), 0, 150);
    $data_cursa    = '';
    if (!empty($extracted['data_cursa'])) {
        $ts = strtotime($extracted['data_cursa']);
        if ($ts) $data_cursa = date('Y-m-d', $ts);
    }
    if (!$data_cursa) $data_cursa = date('Y-m-d', strtotime('+1 day'));

    $loc_inc       = substr(trim($extracted['loc_incarcare']  ?? ''), 0, 255);
    $loc_desc      = substr(trim($extracted['loc_descarcare'] ?? ''), 0, 255);
    $ora_inc       = substr(trim($extracted['ora_incarcare']  ?? ''), 0, 50);
    $marfa         = substr(trim($extracted['marfa']          ?? ''), 0, 500);
    $pret          = is_numeric($extracted['pret'] ?? '') ? (float)$extracted['pret'] : null;
    $moneda        = substr(trim($extracted['moneda']         ?? 'EUR'), 0, 10);
    $observatii    = substr(trim($extracted['observatii']     ?? ''), 0, 1000);

    $email_body_save = mb_substr($body_text, 0, 65000);
    $today           = date('Y-m-d');

    // ─── INSERT în DB ─────────────────────────────────────────────
    $stmt = $conn->prepare("
        INSERT INTO comenzi
            (data_comanda, data_cursa, client, observatii, sursa,
             email_uid, email_from, email_from_name, email_subject, email_body, attachment_path, email_date,
             nr_comanda_client, crm_loc_incarcare, crm_loc_descarcare, crm_ora_incarcare,
             marfa, pret, moneda, status_crm, introdus_de, created_at)
        VALUES
            (?, ?, ?, ?, 'email',
             ?, ?, ?, ?, ?, ?, ?,
             ?, ?, ?, ?,
             ?, ?, ?, 'in_asteptare', 0, NOW())
    ");

    $pret_str = ($pret !== null) ? (string)$pret : null;

    $stmt->bind_param(
        'ssssssssssssssssss',
        $today, $data_cursa, $client, $observatii,
        $uid, $email_from, $email_from_name, $email_subject, $email_body_save, $att_path, $email_date,
        $nr_comanda, $loc_inc, $loc_desc, $ora_inc,
        $marfa, $pret_str, $moneda
    );

    if ($stmt->execute()) {
        $new_id = $conn->insert_id;
        addLog($conn, 'crm_email_primit', "Email NOU ID={$new_id}, de la: {$email_from}, subiect: {$email_subject}");
        echo $log_prefix . "  UID {$uid}: salvat ca comanda ID={$new_id} (client: {$client})\n";
        $processed++;
    } else {
        echo $log_prefix . "  UID {$uid}: EROARE DB: " . $stmt->error . "\n";
        $errors++;
    }

    // Nu modificăm starea emailului în inbox
}

imap_close($imap);

echo $log_prefix . "Gata. Procesate: {$processed}, Sarite: {$skipped}, Erori: {$errors}\n";
