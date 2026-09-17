<?php
/**
 * BNR exchange rate helper.
 * getBnrRate($conn, '2025-02-15', 'EUR')  → float (1 EUR în RON)
 * getBnrRate($conn, '2025-02-15', 'HUF')  → float (1 HUF în RON)
 * getBnrRate($conn, '2025-02-15', 'RON')  → 1.0
 *
 * Weekenduri/sărbători → cursul celei mai recente zile lucrătoare disponibile.
 * Dacă data e în viitor → ultimul curs publicat.
 */

function getBnrRate(mysqli $conn, string $date, string $currency): float
{
    if ($currency === 'RON') return 1.0;
    $col = strtolower($currency); // 'eur' sau 'huf'
    if (!in_array($col, ['eur', 'huf'])) return 1.0;

    // Normalizare dată
    $ts = strtotime($date);
    if ($ts === false) return 0.0;
    $date = date('Y-m-d', $ts);

    // Verifică dacă tabelul cache există
    $tblRes   = $conn->query("SHOW TABLES LIKE 'bnr_cursuri'");
    $hasTable = $tblRes && $tblRes->num_rows > 0;

    // 1. Caută cursul exact în cache
    if ($hasTable) {
        $rate = _bnrFromDb($conn, $col, $date, true);
        if ($rate > 0) return $rate;
    }

    // 2. Fetch XML anual de la BNR (cURL cu SSL dezactivat pentru Windows/XAMPP)
    $year = (int)substr($date, 0, 4);
    $xml  = _bnrFetchXml($year);

    if ($xml) {
        $parsed = _bnrParseXml($xml, $col); // ['2025-01-03' => 4.9736, ...]

        // Salvează în cache dacă tabelul există
        if ($hasTable && !empty($parsed)) {
            _bnrSaveToDb($conn, $parsed, $col);
        }

        // Cursul exact sau cel mai recent <= data cerută (inclusiv date viitoare)
        $rate = _bnrNearest($parsed, $date);
        if ($rate > 0) return $rate;
    }

    // 3. Fallback: cel mai recent curs din DB <= data
    if ($hasTable) {
        $rate = _bnrFromDb($conn, $col, $date, false);
        if ($rate > 0) return $rate;
    }

    return 0.0;
}

// ────────────────────────────────────────────────────────────────
// Helpers private
// ────────────────────────────────────────────────────────────────

function _bnrFetchXml(int $year): string
{
    return _bnrFetchRaw("https://www.bnr.ro/files/xml/years/nbrfxrates{$year}.xml")['body'];
}

/** Returnează ['body' => string, 'http_code' => int, 'curl_error' => string] */
function _bnrFetchRaw(string $url): array
{
    $result = ['body' => '', 'http_code' => 0, 'curl_error' => ''];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; FlotaTrans/1.0)',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_ENCODING       => '',   // acceptă gzip/deflate
        ]);
        $res  = curl_exec($ch);
        $result['http_code']  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $result['curl_error'] = curl_error($ch);
        curl_close($ch);
        if ($res && $result['http_code'] === 200) {
            $result['body'] = $res;
            return $result;
        }
    }

    // Fallback: file_get_contents cu context SSL relaxat
    $ctx = stream_context_create([
        'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
        'http' => ['timeout' => 30, 'user_agent' => 'Mozilla/5.0 (compatible; FlotaTrans/1.0)'],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    $result['body'] = $data ?: '';
    if (!$data) $result['curl_error'] .= ' | file_get_contents failed';
    return $result;
}

/** Parsează XML BNR și returnează [ 'YYYY-MM-DD' => float ] pentru $col. */
function _bnrParseXml(string $xml, string $col): array
{
    $currency = strtoupper($col); // 'EUR' sau 'HUF'
    $result   = [];

    preg_match_all(
        '/<Cube\s+date="(\d{4}-\d{2}-\d{2})">(.*?)<\/Cube>/s',
        $xml, $cubes, PREG_SET_ORDER
    );

    foreach ($cubes as $c) {
        $cubeDate = $c[1];
        $block    = $c[2];

        if (!preg_match(
            '/<Rate\s+currency="' . $currency . '"(?:\s+multiplier="(\d+)")?\s*>([\d.]+)<\/Rate>/',
            $block, $m
        )) continue;

        $mult = (int)($m[1] ?: 1);
        $rate = (float)$m[2] / max(1, $mult);
        if ($rate > 0) $result[$cubeDate] = $rate;
    }

    return $result;
}

/** Returnează cursul exact (exact=true) sau cel mai recent <= $date (exact=false). */
function _bnrFromDb(mysqli $conn, string $col, string $date, bool $exact): float
{
    if ($exact) {
        $sql = "SELECT `$col` FROM bnr_cursuri WHERE data = ? AND `$col` > 0 LIMIT 1";
    } else {
        $sql = "SELECT `$col` FROM bnr_cursuri WHERE data <= ? AND `$col` > 0 ORDER BY data DESC LIMIT 1";
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0.0;
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (float)$row[$col] : 0.0;
}

/** Upsert batch în bnr_cursuri pentru coloana $col. */
function _bnrSaveToDb(mysqli $conn, array $parsed, string $col): void
{
    $stmt = $conn->prepare(
        "INSERT INTO bnr_cursuri (data, `$col`) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE `$col` = VALUES(`$col`)"
    );
    if (!$stmt) return;
    foreach ($parsed as $d => $r) {
        $stmt->bind_param('sd', $d, $r);
        $stmt->execute();
    }
}

/** Din array [ date => rate ], returnează cursul exact sau cel mai recent <= $date. */
function _bnrNearest(array $parsed, string $date): float
{
    if (isset($parsed[$date])) return $parsed[$date];

    // Sortează descrescător și returnează primul <= $date
    krsort($parsed);
    foreach ($parsed as $d => $r) {
        if ($d <= $date) return (float)$r;
    }
    return 0.0;
}
