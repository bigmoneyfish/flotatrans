<?php
/**
 * Proxy server-side catre Wialon API (evita CORS).
 * Accepta POST cu { svc, params, sid? } si returneaza JSON direct de la Wialon.
 */
require "../../app/config.php";
require "../../app/auth.php";
requireLogin();

header('Content-Type: application/json');

$WIALON_BASE = 'https://hst-api.wialon.com/wialon/ajax.html';

$body = json_decode(file_get_contents('php://input'), true);
if (!$body || !isset($body['svc'])) {
    echo json_encode(['error' => 'invalid request']);
    exit;
}

$svc        = $body['svc'];
$params     = isset($body['params']) ? json_encode($body['params']) : '{}';
$sid        = $body['sid'] ?? '';
$remoteHost = $body['remote_host'] ?? ''; // IP-ul serverului local Wialon

$postFields = "svc={$svc}&params=" . urlencode($params);
if ($sid) $postFields .= "&sid=" . urlencode($sid);

// construieste lista de URL-uri de incercat in ordine
$urls = [];
if ($remoteHost) {
    $ip = preg_replace('#^https?://#', '', $remoteHost);
    $ip = rtrim($ip, '/');
    $urls[] = "https://{$ip}/wialon/ajax.html";
    $urls[] = "http://{$ip}/wialon/ajax.html";
    $urls[] = "http://{$ip}:8084/wialon/ajax.html";
    $urls[] = "http://{$ip}:8080/wialon/ajax.html";
}
$urls[] = $WIALON_BASE; // fallback intotdeauna

foreach ($urls as $url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$err && $resp && $httpCode >= 200 && $httpCode < 500) {
        // adauga url-ul folosit pentru debug
        $decoded = json_decode($resp, true);
        if (is_array($decoded)) {
            $decoded['_proxy_url'] = $url;
            echo json_encode($decoded);
        } else {
            echo $resp;
        }
        exit;
    }
}

echo json_encode(['wialon_curl_error' => 'Toate URL-urile au esuat', 'tried' => $urls]);
