<?php
/**
 * Webeye GPS client — funcții comune folosite atât de interfața web (webeye_sync.php)
 * cât și de scriptul cron (webeye_sync_cron.php).
 */

function wbCurlInit(): \CurlHandle {
    $jar = sys_get_temp_dir() . '/webeye_sess.txt';
    $ch  = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/124',
        CURLOPT_COOKIEJAR      => $jar,
        CURLOPT_COOKIEFILE     => $jar,
        CURLOPT_HEADER         => false,
    ]);
    return $ch;
}

function wbGet(string $url, \CurlHandle $ch): string {
    curl_setopt($ch, CURLOPT_URL,  $url);
    curl_setopt($ch, CURLOPT_POST, false);
    $r = curl_exec($ch);
    return $r === false ? '' : wbFixEncoding((string)$r);
}

function wbPost(string $url, array $fields, \CurlHandle $ch): string {
    curl_setopt($ch, CURLOPT_URL,        $url);
    curl_setopt($ch, CURLOPT_POST,       true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    $r = curl_exec($ch);
    curl_setopt($ch, CURLOPT_POST, false);
    return $r === false ? '' : wbFixEncoding((string)$r);
}

function wbFixEncoding(string $s): string {
    if (mb_detect_encoding($s, ['UTF-8'], true) === 'UTF-8') return $s;
    $conv = @iconv('windows-1250', 'UTF-8//TRANSLIT//IGNORE', $s);
    return $conv !== false ? $conv : $s;
}

/**
 * Login la history.webeye.eu/avlf.cgi
 * Parametrii CGI: Gr = username (ex: autotransport/autotransport), Pw = parola
 * Răspunsul conține Si=XXXXXXXXXX în URL-urile interne după autentificare.
 */
function wbLogin(string $username, string $password, \CurlHandle $ch): array {
    $base = 'https://history.webeye.eu/avlf.cgi';

    $combos = [
        ['Gr' => $username, 'Pw'   => $password, 'Lang' => 'ro'],
        ['Gr' => $username, 'Pass' => $password, 'Lang' => 'ro'],
        ['Gr' => $username, 'Pw'   => $password, 'Lang' => 'ro', 'OK' => '1'],
        ['User' => $username, 'Pass' => $password, 'Gr' => $username, 'Lang' => 'ro'],
    ];

    foreach ($combos as $params) {
        $html = wbGet($base . '?' . http_build_query($params), $ch);
        if ($si = wbExtractSi($html)) {
            return ['si' => $si, 'gr' => $username, 'html_snippet' => substr($html, 0, 500)];
        }

        $html = wbPost($base, $params, $ch);
        if ($si = wbExtractSi($html)) {
            return ['si' => $si, 'gr' => $username, 'html_snippet' => substr($html, 0, 500)];
        }
    }

    $html = wbPost('https://www.webeye.eu/eu-en/login/', [
        'username' => $username, 'password' => $password,
    ], $ch);
    if ($si = wbExtractSi($html)) {
        return ['si' => $si, 'gr' => $username, 'html_snippet' => substr($html, 0, 500)];
    }

    $lastHtml = wbGet($base . '?' . http_build_query($combos[0]), $ch);
    return ['si' => null, 'debug_html' => substr(strip_tags($lastHtml), 0, 800)];
}

function wbExtractSi(string $html): ?string {
    if (preg_match('/[?&;\'"\s]Si=(\d{9,12})/i', $html, $m)) return $m[1];
    if (preg_match('/Si%3D(\d{9,12})/i', $html, $m))           return $m[1];
    return null;
}

/**
 * Preia lista vehiculelor {webeye_id => numar_inmatriculare} din Webeye.
 */
function wbGetVehicles(string $si, string $gr, \CurlHandle $ch): array {
    $endpoints = [
        'https://history.webeye.eu/exec.cgi?' . http_build_query([
            'Gr' => $gr, 'Si' => $si, 'Lang' => 'ro', 'Xlat' => 'AvlWayCL.htm',
        ]),
        'https://history.webeye.eu/avlw.cgi?' . http_build_query([
            'Gr' => $gr, 'Si' => $si, 'Lang' => 'ro', 'TN' => '3', 'Con' => 'htm',
        ]),
        'https://history.webeye.eu/avlm.cgi?' . http_build_query([
            'Gr' => $gr, 'Si' => $si, 'Lang' => 'ro',
        ]),
    ];

    foreach ($endpoints as $url) {
        $html = wbGet($url, $ch);
        $v    = wbParseVehicleOptions($html);
        if (!empty($v)) return $v;
    }

    return [];
}

function wbParseVehicleOptions(string $html): array {
    $vehicles = [];

    if (preg_match_all('/<option[^>]+value=["\'](\d+)["\'][^>]*>\s*([^<]{2,25}?)\s*<\/option>/i', $html, $m)) {
        foreach ($m[1] as $i => $id) {
            $nr = trim($m[2][$i]);
            if (str_starts_with($nr, '!')) continue;
            if ($id > 0 && preg_match('/[A-Z0-9]{2,}/i', $nr) && strlen($nr) < 25) {
                $vehicles[(int)$id] = $nr;
            }
        }
    }

    if (empty($vehicles)) {
        if (preg_match_all('/[?&]C=(\d+)[^"]*["\'][^>]*>([A-Z0-9][A-Z0-9 \-]{1,15})</i', $html, $m)) {
            foreach ($m[1] as $i => $id) {
                $vehicles[(int)$id] = trim($m[2][$i]);
            }
        }
    }

    return $vehicles;
}

/**
 * Webeye folosește frameset/iframe — urmărește frame-urile până găsește raportul.
 */
function wbGetReportHtml(string $url, \CurlHandle $ch): string {
    $html = wbGet($url, $ch);
    if (!$html) return '';

    if (preg_match_all('/<(?:frame|iframe)[^>]+\bsrc=["\']([^"\']+)["\'][^>]*>/i', $html, $m)) {
        foreach ($m[1] as $src) {
            if (!preg_match('/^https?:\/\//i', $src)) {
                $src = 'https://history.webeye.eu/' . ltrim($src, '/');
            }
            $frameHtml = wbGet($src, $ch);
            if (stripos($frameHtml, 'parcurs') !== false || stripos($frameHtml, 'CAN') !== false) {
                return $frameHtml;
            }
        }
        if (!empty($m[1])) {
            $lastSrc = end($m[1]);
            if (!preg_match('/^https?:\/\//i', $lastSrc)) {
                $lastSrc = 'https://history.webeye.eu/' . ltrim($lastSrc, '/');
            }
            return wbGet($lastSrc, $ch);
        }
    }

    if (preg_match('/<meta[^>]+http-equiv=["\']?refresh["\']?[^>]+content=["\'][^;]+;\s*url=([^"\'>\s]+)/i', $html, $m)) {
        $rUrl = html_entity_decode(trim($m[1], '"\''));
        if (!preg_match('/^https?:\/\//i', $rUrl)) {
            $rUrl = 'https://history.webeye.eu/' . ltrim($rUrl, '/');
        }
        return wbGet($rUrl, $ch);
    }

    return $html;
}

/**
 * Construiește URL-ul raportului F.P. Detaliată pentru un vehicul și perioadă.
 */
function wbReportUrl(string $si, string $gr, int $vehicleId, int $days): string {
    $sLo = date('d/m/Y', strtotime("-$days days")) . ' 00:00';
    // SHi = ultima zi a lunii curente (nu "azi") — Webeye nu include datele din ziua
    // curentă dacă SHi = azi; un SHi viitor asigură că toate cursele de azi sunt incluse.
    $sHi = date('t/m/Y') . ' 23:59';
    return 'https://history.webeye.eu/avlw.cgi?' . http_build_query([
        'Gr'    => $gr,
        'Si'    => $si,
        'Lang'  => 'ro',
        'Big'   => '',
        'Pw'    => '',
        'GX'    => '',
        'GY'    => '',
        'Xlat'  => '',
        'Par0'  => '',
        'Par1'  => '',
        'Par2'  => '',
        'Con'   => 'htm',
        'C'     => $vehicleId,
        'SLo'   => $sLo,
        'SHi'   => $sHi,
        'TN'    => '3',
        'AO'    => '1',
        'I0'    => '1',
        'FPoi'  => '',
        'F'     => '',
        'L'     => '02 R',
        'CG'    => '',
        'CD'    => '',
        'LenA0' => '0.001',
        'LenM1' => '1',
        'Drv'   => '0',
        'Home'  => '',
    ]);
}

/**
 * Preia odometrul CAN (CAN dr parcurs → Val. finală) pentru un vehicul.
 * Interval scurt (ca utilizatorul manual: 2 zile) → raport mic → HTML complet
 * → secțiunea Senzori sumară e la final → Val. finală corectă.
 * Extinde intervalul dacă nu găsește date (mașini parcate).
 */
function wbGetOdometer(string $si, string $gr, int $vehicleId, \CurlHandle $ch): ?int {
    foreach ([2, 7, 14, 30, 60] as $days) {
        $url    = wbReportUrl($si, $gr, $vehicleId, $days);
        $html   = wbGetReportHtml($url, $ch);
        if ($html) {
            $result = wbParseCanOdometer($html);
            if (is_int($result) && $result > 0) return $result;
        }
    }
    return null;
}

function wbGetOdometerDebug(string $si, string $gr, int $vehicleId, \CurlHandle $ch, int $daysBack = 2): array {
    $url     = wbReportUrl($si, $gr, $vehicleId, $daysBack);
    $rawHtml = wbGet($url, $ch);
    $html    = wbGetReportHtml($url, $ch);

    $parsed  = wbParseCanOdometer($html, true);

    $rawHead = substr($rawHtml, 0, 2000);

    $scriptBlocks = [];
    if (preg_match_all('/<script[^>]*>(.*?)<\/script>/si', $html, $sm)) {
        foreach ($sm[1] as $sc) {
            $sc = trim($sc);
            if (strlen($sc) > 30) {
                $scriptBlocks[] = substr($sc, 0, 500);
            }
        }
    }

    $csvUrl  = str_replace('Con=htm', 'Con=csv', $url);
    $csvResp = wbGet($csvUrl, $ch);
    $csvHead = substr($csvResp, 0, 1000);

    $snippet = '';
    if (preg_match('/.{0,300}parcurs.{0,500}/si', $html, $sm)) {
        $snippet = strip_tags($sm[0]);
    }

    $canRows = [];
    if (preg_match_all('/<tr[^>]*>.*?<\/tr>/si', $html, $rows)) {
        foreach ($rows[0] as $rowHtml) {
            $text = trim(strip_tags($rowHtml));
            $text = preg_replace('/\s+/', ' ', $text);
            if (stripos($text, 'CAN') !== false) {
                $canRows[] = $text;
            }
        }
    }

    $frames = [];
    if (preg_match_all('/<(?:frame|iframe)[^>]+\bsrc=["\']([^"\']+)["\'][^>]*>/i', $rawHtml, $fm)) {
        $frames = $fm[1];
    }

    $keywords    = ['Senzori', 'CAN', 'parcurs', 'odometr', 'Sensori'];
    $keywordHits = [];
    foreach ($keywords as $kw) {
        $pos = stripos($html, $kw);
        $keywordHits[$kw] = $pos !== false ? "găsit la pos $pos" : 'LIPSĂ';
    }

    $afterCss = '';
    $styleEnd = strripos($html, '</style>');
    if ($styleEnd !== false) {
        $afterCss = strip_tags(substr($html, $styleEnd));
        $afterCss = preg_replace('/\s{3,}/', "\n\n", $afterCss);
        $afterCss = trim(substr($afterCss, 0, 8000));
    }

    return [
        'url'           => $url,
        'raw_head'      => $rawHead,
        'script_blocks' => $scriptBlocks,
        'csv_url'       => $csvUrl,
        'csv_head'      => $csvHead,
        'parsed'        => $parsed,
        'snippet'       => $snippet,
        'can_rows'      => $canRows,
        'frames'        => $frames,
        'keyword_hits'  => $keywordHits,
        'after_css'     => $afterCss,
        'raw_len'       => strlen($rawHtml),
        'final_len'     => strlen($html),
    ];
}

/**
 * Parsează numărul din celulă — gestionează formate europene și cu spații.
 * "1 085 960,9" → 1085960.9 | "1.085.960,9" → 1085960.9 | "1085960.9" → 1085960.9
 */
function wbParseNum(string $text): ?float {
    $text = trim($text);
    $text = preg_replace('/[^\d.,]/', '', $text);
    if ($text === '' || !preg_match('/\d/', $text)) return null;

    $dots   = substr_count($text, '.');
    $commas = substr_count($text, ',');

    if ($dots > 1) {
        $text = str_replace('.', '', $text);
        $text = str_replace(',', '.', $text);
    } elseif ($commas > 1) {
        $text = str_replace(',', '', $text);
    } elseif ($dots === 1 && $commas === 1) {
        if (strrpos($text, ',') > strrpos($text, '.')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } else {
            $text = str_replace(',', '', $text);
        }
    } elseif ($commas === 1 && $dots === 0) {
        $text = str_replace(',', '.', $text);
    }

    $v = (float)$text;
    return $v > 0 ? $v : null;
}

/**
 * Parsează odometrul CAN (CAN dr parcurs → Val. finală) din HTML-ul raportului Webeye.
 *
 * Strategie text-based (fără parsare DOM):
 * 1. Caută ULTIMA apariție a "Senzori" (secțiunea sumară de jos).
 * 2. Convertește HTML-ul secțiunii la text plain.
 * 3. Găsește "CAN dr parcurs" în text.
 * 4. Extrage toate numerele > 10 000 din rândul respectiv.
 * 5. Returnează maximul = Val. finală (odometrul curent).
 */
function wbParseCanOdometer(string $html, bool $debug = false): int|array|null {
    $debugInfo = [];

    $html = preg_replace('/<(script|style)[^>]*>.*?<\/(script|style)>/si', '', $html);

    $senzoriPos = strripos($html, 'Senzori');
    if ($senzoriPos === false) {
        if ($debug) return ['value' => null, 'debug' => ['error' => 'Senzori absent din HTML']];
        return null;
    }

    $senzoriHtml = substr($html, $senzoriPos, 5000);
    $senzoriText = html_entity_decode(strip_tags($senzoriHtml), ENT_HTML5, 'UTF-8');
    $senzoriText = preg_replace('/\s+/', ' ', trim($senzoriText));
    if ($debug) $debugInfo['senzori_text'] = substr($senzoriText, 0, 600);

    if (!preg_match('/CAN\b.{0,30}parcurs/iu', $senzoriText, $m, PREG_OFFSET_CAPTURE)) {
        if ($debug) return ['value' => null, 'debug' => $debugInfo + ['error' => 'CAN parcurs absent după Senzori']];
        return null;
    }

    $canPos  = $m[0][1];
    $rowText = substr($senzoriText, $canPos, 300);
    if ($debug) $debugInfo['row_text'] = $rowText;

    $odometers = [];
    foreach (preg_split('/[^\d.,]+/', $rowText) as $token) {
        $token = trim($token, '.,');
        if ($token === '') continue;
        $val = wbParseNum($token);
        if ($val !== null && $val > 10000) {
            $odometers[] = $val;
        }
    }
    if ($debug) $debugInfo['odometers'] = $odometers;

    if (empty($odometers)) {
        if ($debug) return ['value' => null, 'debug' => $debugInfo];
        return null;
    }

    $result = (int)round(max($odometers));
    if ($debug) return ['value' => $result, 'debug' => $debugInfo];
    return $result;
}

function wbNormNr(string $nr): string {
    return strtoupper(preg_replace('/[^A-Z0-9]/', '', $nr));
}
