<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/crm_config.php";
requireAdmin();

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__ . "/../../app/lib/PHPMailer/src/Exception.php";
require_once __DIR__ . "/../../app/lib/PHPMailer/src/PHPMailer.php";
require_once __DIR__ . "/../../app/lib/PHPMailer/src/SMTP.php";

$id     = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

if (!$id || !in_array($action, ['confirm', 'reject'])) {
    header('Location: /flotatrans/CRM/');
    exit;
}

$c = $conn->query("SELECT * FROM comenzi WHERE id={$id} AND sursa='email' AND status_crm='in_asteptare'")->fetch_assoc();
if (!$c) {
    header('Location: /flotatrans/CRM/');
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);

// ─── RESPINGERE ───────────────────────────────────────────────────────────────
if ($action === 'reject') {
    $motiv = trim($_POST['observatii'] ?? '');
    $stmt  = $conn->prepare("
        UPDATE comenzi
        SET status_crm='respins', respins_motiv=?, confirmat_de=?, confirmat_la=NOW()
        WHERE id=?
    ");
    $stmt->bind_param('sii', $motiv, $userId, $id);
    $stmt->execute();
    addLog($conn, 'crm_respins', "Comanda email ID={$id} respinsa");
    header('Location: /flotatrans/CRM/view?id=' . $id . '&ok=' . urlencode('Comanda a fost marcata ca respinsa.'));
    exit;
}

// ─── CONFIRMARE ──────────────────────────────────────────────────────────────
$client       = trim($_POST['client'] ?? $c['client'] ?? '');
$data_cursa   = trim($_POST['data_cursa'] ?? $c['data_cursa'] ?? '');
$loc_inc      = trim($_POST['crm_loc_incarcare'] ?? $c['crm_loc_incarcare'] ?? '');
$loc_desc     = trim($_POST['crm_loc_descarcare'] ?? $c['crm_loc_descarcare'] ?? '');
$ora_inc      = trim($_POST['crm_ora_incarcare'] ?? $c['crm_ora_incarcare'] ?? '');
$marfa        = trim($_POST['marfa'] ?? $c['marfa'] ?? '');
$pret         = strlen(trim($_POST['pret'] ?? '')) ? (float)$_POST['pret'] : ($c['pret'] ? (float)$c['pret'] : null);
$moneda       = trim($_POST['moneda'] ?? $c['moneda'] ?? 'EUR');
$observatii   = trim($_POST['observatii'] ?? $c['observatii'] ?? '');
$nr_comanda   = trim($_POST['nr_comanda_client'] ?? $c['nr_comanda_client'] ?? '');
$cu_tva       = isset($_POST['cu_tva']) ? (int)$_POST['cu_tva'] : (int)($c['cu_tva'] ?? 0);

// Actualizează înregistrarea
$stmt = $conn->prepare("
    UPDATE comenzi SET
        client=?, data_cursa=?,
        crm_loc_incarcare=?, crm_loc_descarcare=?, crm_ora_incarcare=?,
        marfa=?, pret=?, moneda=?, cu_tva=?,
        nr_comanda_client=?, observatii=?,
        status_crm='confirmat', confirmat_de=?, confirmat_la=NOW()
    WHERE id=?
");
$stmt->bind_param(
    'ssssssdsissii',
    $client, $data_cursa,
    $loc_inc, $loc_desc, $ora_inc,
    $marfa, $pret, $moneda, $cu_tva,
    $nr_comanda, $observatii,
    $userId, $id
);
$stmt->execute();

// ─── TRIMITERE EMAIL CONFIRMARE ───────────────────────────────────────────────
$email_sent = false;
$email_err  = '';

if (!empty($c['email_from'])) {
    $data_formatata  = $data_cursa ? date('d.m.Y', strtotime($data_cursa)) : '-';
    $pret_formatat   = $pret ? number_format($pret, 2) . ' ' . $moneda : '-';
    $ref_display     = $nr_comanda ?: ('#' . $id);

    $body_text = "Stimate client,\r\n\r\n"
        . "Va confirmam primirea comenzii dumneavoastra" . ($nr_comanda ? " cu referinta {$nr_comanda}" : "") . ".\r\n\r\n"
        . "Detalii transport confirmat:\r\n"
        . "  Client:          {$client}\r\n"
        . "  Data transport:  {$data_formatata}\r\n"
        . ($loc_inc  ? "  Loc incarcare:   {$loc_inc}\r\n"  : '')
        . ($loc_desc ? "  Loc descarcare:  {$loc_desc}\r\n" : '')
        . ($ora_inc  ? "  Ora incarcare:   {$ora_inc}\r\n"  : '')
        . ($marfa    ? "  Marfa:           {$marfa}\r\n"    : '')
        . ($pret     ? "  Pret:            {$pret_formatat}" . ($cu_tva ? ' (cu TVA)' : ' (fara TVA)') . "\r\n" : '')
        . ($observatii ? "  Observatii:      {$observatii}\r\n" : '')
        . "\r\nVa multumim pentru colaborare.\r\n\r\n"
        . "Cu stima,\r\nAutotransport NIS";

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = 'mail.autotransport-nis.ro';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'office@autotransport-nis.ro';
        $mail->Password   = 'ngR.nPQ(f*dj';
        $mail->SMTPSecure = 'ssl';
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'base64';
        $mail->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]];

        $mail->setFrom('office@autotransport-nis.ro', 'Autotransport NIS');
        $mail->addAddress($c['email_from']);

        // Reply-To pe originalul expeditorului
        $mail->addReplyTo('office@autotransport-nis.ro', 'Autotransport NIS');

        $subj_ref = $nr_comanda ? " – Ref. {$nr_comanda}" : " #" . $id;
        $mail->Subject = 'Confirmare comanda transport' . $subj_ref;
        $mail->Body    = $body_text;

        // Atașează și PDF-ul original dacă există
        $att_path = $c['attachment_path'] ?? '';
        $att_full = $att_path
            ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/flotatrans/' . ltrim($att_path, '/')
            : '';
        if ($att_path && file_exists($att_full)) {
            $mail->addAttachment($att_full, basename($att_full));
        }

        $mail->send();
        $email_sent = true;

        $conn->query("UPDATE comenzi SET email_confirmare_trimis=1 WHERE id={$id}");

    } catch (Exception $e) {
        $email_err = $mail->ErrorInfo;
    }
}

addLog($conn, 'crm_confirmat', "Comanda email ID={$id} confirmata" . ($email_sent ? ', email trimis' : ', email NEREUSIT'));

if ($email_err) {
    header('Location: /flotatrans/CRM/view?id=' . $id . '&ok=' . urlencode('Comanda confirmata, dar emailul nu s-a trimis: ' . $email_err));
} else {
    $ok_msg = $email_sent
        ? 'Comanda confirmata si email de confirmare trimis la ' . $c['email_from'] . '!'
        : 'Comanda confirmata. (Nicio adresa email destinatar gasita.)';
    header('Location: /flotatrans/CRM/view?id=' . $id . '&ok=' . urlencode($ok_msg));
}
exit;
