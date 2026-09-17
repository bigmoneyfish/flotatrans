<?php
set_time_limit(120);

require "../../app/config.php";
require "../../app/auth.php";
requireAdmin();

if (!defined('BASE_PATH')) define('BASE_PATH', realpath(__DIR__ . '/../../'));
define('CRM_WEB_TRIGGER', true);

ob_start();
require BASE_PATH . '/cron/email_poller.php';
$output = ob_get_clean();

$processed = 0; $skipped = 0; $errors = 0; $err_msg = '';
if (preg_match('/Procesate:\s*(\d+)/i',  $output, $m)) $processed = (int)$m[1];
if (preg_match('/Sarite:\s*(\d+)/i',     $output, $m)) $skipped   = (int)$m[1];
if (preg_match('/Erori:\s*(\d+)/i',      $output, $m)) $errors    = (int)$m[1];
if (preg_match('/EROARE[^:]*:\s*(.+)/i', $output, $m)) $err_msg   = trim($m[1]);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'processed' => $processed,
    'skipped'   => $skipped,
    'errors'    => $errors,
    'error'     => $err_msg,
    'log'       => $output,
]);
