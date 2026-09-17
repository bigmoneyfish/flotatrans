<?php
require "../app/config.php";
require "../app/auth.php";
require "../app/db.php";
require_once "../app/bnr.php";
requireLogin();

header('Content-Type: application/json');

$date     = $_GET['date']     ?? '';
$currency = strtoupper($_GET['currency'] ?? 'RON');
$debug    = !empty($_GET['debug']);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !in_array($currency, ['RON','EUR','HUF'])) {
    echo json_encode(['rate' => 1.0, 'error' => 'invalid params']);
    exit;
}

if ($debug) {
    $year   = (int)substr($date, 0, 4);
    $rawXml = _bnrFetchRaw("https://www.bnr.ro/files/xml/years/nbrfxrates{$year}.xml");
    $xml    = $rawXml['body'];
    $parsed = $xml ? _bnrParseXml($xml, strtolower($currency)) : [];
    echo json_encode([
        'http_code'    => $rawXml['http_code'],
        'curl_error'   => $rawXml['curl_error'],
        'xml_bytes'    => strlen($xml),
        'xml_preview'  => substr($xml, 0, 400),
        'parsed_count' => count($parsed),
        'nearest'      => _bnrNearest($parsed, $date),
        'rate'         => getBnrRate($conn, $date, $currency),
        'currency'     => $currency,
        'date'         => $date,
        'url_tried'    => "https://www.bnr.ro/files/xml/years/nbrfxrates{$year}.xml",
    ], JSON_PRETTY_PRINT);
    exit;
}

$rate = getBnrRate($conn, $date, $currency);
echo json_encode(['rate' => $rate, 'currency' => $currency, 'date' => $date]);
