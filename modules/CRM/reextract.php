<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/crm_config.php";
require "../../app/gemini.php";
requireAdmin();

header('Content-Type: application/json; charset=utf-8');

$id = (int)($_POST['id'] ?? 0);
if (!$id) { echo json_encode(['error' => 'ID invalid']); exit; }

$c = $conn->query("SELECT * FROM comenzi WHERE id={$id} AND sursa='email'")->fetch_assoc();
if (!$c) { echo json_encode(['error' => 'Comanda nu exista']); exit; }
if (($c['status_crm'] ?? '') !== 'in_asteptare') {
    echo json_encode(['error' => 'Comanda nu mai poate fi reextrasă (status: ' . $c['status_crm'] . ')']);
    exit;
}

$body_text       = $c['email_body']       ?? '';
$att_path        = $c['attachment_path']  ?? '';
$email_from      = $c['email_from']       ?? '';
$email_from_name = $c['email_from_name']  ?? '';
$subject         = $c['email_subject']    ?? '';

// Reconstruiește PDF base64 dacă există atașament salvat
$pdf_base64 = null;
if ($att_path) {
    $full = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/flotatrans/' . ltrim($att_path, '/');
    if (file_exists($full)) {
        $pdf_base64 = base64_encode(file_get_contents($full));
    }
}

$sender_hint = $email_from_name ? "EXPEDITOR: {$email_from_name} <{$email_from}>" : "DE LA: {$email_from}";
$input_text  = "SUBIECT: {$subject}\n{$sender_hint}\n\n{$body_text}";
$extracted  = gemini_extract_order($input_text, $pdf_base64);

if (isset($extracted['error'])) {
    echo json_encode(['error' => $extracted['error']]);
    exit;
}

// Normalizare dată
$data_cursa = '';
if (!empty($extracted['data_cursa'])) {
    $ts = strtotime($extracted['data_cursa']);
    if ($ts) $data_cursa = date('Y-m-d', $ts);
}
$extracted['data_cursa'] = $data_cursa ?: null;

// Actualizează rândul în DB cu datele proaspăt extrase
$client    = substr(trim($extracted['client'] ?? $email_from_name ?? ''), 0, 150);
$nr_cmd    = substr(trim($extracted['nr_comanda_client'] ?? ''), 0, 150);
$loc_inc   = substr(trim($extracted['loc_incarcare']  ?? ''), 0, 255);
$loc_desc  = substr(trim($extracted['loc_descarcare'] ?? ''), 0, 255);
$ora_inc   = substr(trim($extracted['ora_incarcare']  ?? ''), 0, 50);
$marfa     = substr(trim($extracted['marfa']          ?? ''), 0, 500);
$moneda    = substr(trim($extracted['moneda']         ?? 'EUR'), 0, 10);
$observatii= substr(trim($extracted['observatii']     ?? ''), 0, 1000);
$pret      = is_numeric($extracted['pret'] ?? '') ? (float)$extracted['pret'] : null;
$pret_str  = $pret !== null ? (string)$pret : null;

$stmt = $conn->prepare("
    UPDATE comenzi SET
        client=?, nr_comanda_client=?, data_cursa=?,
        crm_loc_incarcare=?, crm_loc_descarcare=?, crm_ora_incarcare=?,
        marfa=?, pret=?, moneda=?, observatii=?
    WHERE id=?
");
$stmt->bind_param('ssssssssssi',
    $client, $nr_cmd, $data_cursa,
    $loc_inc, $loc_desc, $ora_inc,
    $marfa, $pret_str, $moneda, $observatii,
    $id
);
$stmt->execute();

// Returnează datele extrase pentru JS să le pună în câmpuri
echo json_encode(array_merge($extracted, [
    'data_cursa'        => $data_cursa,
    'loc_incarcare'     => $loc_inc,
    'loc_descarcare'    => $loc_desc,
    'ora_incarcare'     => $ora_inc,
    'nr_comanda_client' => $nr_cmd,
    'client'            => $client,
    'marfa'             => $marfa,
    'pret'              => $pret,
    'moneda'            => $moneda,
    'observatii'        => $observatii,
]));
