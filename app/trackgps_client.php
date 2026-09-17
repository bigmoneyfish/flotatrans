<?php
/**
 * TrackGPS (AROBS) API client — funcții comune folosite de pagina de
 * configurare (modules/TrackGPS/index.php) și, ulterior, de sincronizarea
 * km/consum din modulele Curse/Bursă.
 * Docs: https://docs.trackgps.ro/clientintegrationapi/index.html
 */

const TRACKGPS_API_BASE = 'https://api.trackgps.ro';

/**
 * Acces tolerant la casing: API-ul (.NET) serializează în PascalCase în
 * realitate ("Payload", "VehicleId"...) desi exemplele din docs sunt
 * lowercase ("payload", "vehicleId") - încercăm toate variantele rezonabile.
 */
function tgField(?array $arr, string $key) {
    if ($arr === null) return null;
    if (array_key_exists($key, $arr)) return $arr[$key];
    if (array_key_exists(ucfirst($key), $arr)) return $arr[ucfirst($key)];
    if (array_key_exists(lcfirst($key), $arr)) return $arr[lcfirst($key)];
    foreach ($arr as $k => $v) {
        if (strcasecmp($k, $key) === 0) return $v;
    }
    return null;
}

/**
 * Login cu utilizatorul API (creat din Administrare -> Utilizatori,
 * bifat "Utilizator API"). Întoarce access_token + refresh_token (JWT;
 * durata reală vine din răspuns, câmpul expires_in) sau un mesaj de eroare.
 *
 * Doc-ul arăta corpul cererii ca JSON dar îl descria și ca "form data" — testat
 * cu cont real, JSON dă 400 "Username must be provided", deci endpoint-ul vrea
 * chiar form-urlencoded (username=...&password=...), nu JSON.
 */
function tgLogin(string $username, string $password): array {
    $ch = curl_init(TRACKGPS_API_BASE . '/api/authentication/login?api-version=2.0');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['username' => $username, 'password' => $password]),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $resp     = curl_exec($ch);
    $err      = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) {
        return ['ok' => false, 'error' => "Eroare conexiune: $err"];
    }

    $data = json_decode((string)$resp, true);

    if ($httpCode === 200 && is_array($data) && !empty($data['access_token'])) {
        return [
            'ok'            => true,
            'access_token'  => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? null,
            'expires_in'    => $data['expires_in'] ?? null,
        ];
    }

    $msg = $data['message'] ?? $data['error'] ?? ("HTTP $httpCode");
    return ['ok' => false, 'error' => $msg, 'http_code' => $httpCode, 'raw' => $resp];
}

/**
 * Cerere generică autentificată (Bearer) către API. $body=null => GET, altfel POST JSON
 * (spre deosebire de /login, restul metodelor arată corpul cererii explicit ca JSON,
 * fără mențiunea "form data" din docs — deci trimitem JSON aici).
 */
function tgApiRequest(string $accessToken, string $path, ?array $body = null): array {
    $ch = curl_init(TRACKGPS_API_BASE . $path . (str_contains($path, '?') ? '&' : '?') . 'api-version=2.0');
    $headers = ['Authorization: Bearer ' . $accessToken];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        $headers[] = 'Content-Type: application/json';
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $resp     = curl_exec($ch);
    $err      = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) {
        return ['ok' => false, 'error' => "Eroare conexiune: $err"];
    }

    $decoded = json_decode((string)$resp, true);
    $data    = is_array($decoded) ? $decoded : null;

    if ($httpCode === 200 && $data !== null && tgField($data, 'isSuccess')) {
        return ['ok' => true, 'payload' => tgField($data, 'payload')];
    }

    $snippet = $resp !== '' && $resp !== false ? substr((string)$resp, 0, 300) : '(răspuns gol)';
    $failureReasons = tgField($data, 'failureReasons');
    $firstFailure   = is_array($failureReasons) ? ($failureReasons[0] ?? null) : null;
    $msg = ($firstFailure ? tgField($firstFailure, 'errorCode') : null)
        ?? tgField($data, 'message')
        ?? tgField($data, 'error')
        ?? ("HTTP $httpCode — $snippet");
    return ['ok' => false, 'error' => $msg, 'http_code' => $httpCode, 'raw' => $resp];
}

/** Lista vehiculelor companiei (vehicleId + vehicleRegistrationNumber, printre altele). */
function tgGetVehicles(string $accessToken): array {
    return tgApiRequest($accessToken, '/api/carriers/company-vehicles');
}

/**
 * Consum/distanță/ore pentru maxim 10 vehicule și maxim 31 zile.
 * $fromDt/$toDt: DateTime. Returnează payload brut (array de rânduri per vehicul).
 */
function tgGetConsumption(string $accessToken, array $vehicleIds, \DateTime $fromDt, \DateTime $toDt): array {
    return tgApiRequest($accessToken, '/api/carriers/consumption', [
        'vehiclesList' => array_values(array_map('intval', $vehicleIds)),
        'startDate'    => $fromDt->format('Y-m-d\TH:i:s'),
        'endDate'      => $toDt->format('Y-m-d\TH:i:s'),
    ]);
}

/**
 * Helper de nivel înalt pentru "Preia km și consum din GPS": login + potrivire
 * vehicul după numărul de înmatriculare + consum pentru intervalul dat.
 *
 * $cachedVehicles: dacă e dat (lista de vehicule dintr-un apel anterior, încă
 * proaspătă), sărim complet peste company-vehicles — rate limit-ul de 1
 * cerere/30s e per-utilizator API și fiecare "Preia" fără cache ar consuma
 * DOUĂ cereri (vehicule + consum) din acel buget.
 *
 * Întoarce aceeași formă folosită de fluxul Wialon existent din Curse/Bursă,
 * plus 'vehicles' cu lista bruta ori de câte ori a trebuit să o (re)descarce,
 * ca apelantul (care are acces la DB) să o poată pune în cache.
 * ['ok'=>bool, 'km'=>float|null, 'consum_litri'=>float|null, 'consum_procent'=>float|null, 'matched_name'=>string, 'vehicles'=>array|null, 'error'=>string]
 */
function tgPullKmConsum(string $username, string $password, string $plate, \DateTime $fromDt, \DateTime $toDt, ?array $cachedVehicles = null): array {
    $login = tgLogin($username, $password);
    if (!$login['ok']) {
        return ['ok' => false, 'error' => 'Login TrackGPS eșuat: ' . $login['error']];
    }
    $token = $login['access_token'];

    $freshVehicles = null;
    if ($cachedVehicles !== null) {
        $vehicles = $cachedVehicles;
    } else {
        $veh = tgGetVehicles($token);
        if (!$veh['ok']) {
            return ['ok' => false, 'error' => 'Nu am putut prelua lista de vehicule TrackGPS: ' . $veh['error']];
        }
        $vehicles = $freshVehicles = $veh['payload'] ?? [];

        // Rate limit-ul (1 cerere/30s) e per-utilizator, nu per-endpoint — tocmai am
        // "cheltuit" cererea pe company-vehicles, deci fără o pauză, consumption de mai
        // jos ar lua mereu 429. Se întâmplă o singură dată (cache-ul ține 10 minute).
        sleep(31);
    }

    $norm = fn($s) => strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)$s));
    $target = $norm($plate);

    $match = null;
    foreach ($vehicles as $v) {
        if ($norm(tgField($v, 'vehicleRegistrationNumber') ?? '') === $target && $target !== '') {
            $match = $v;
            break;
        }
    }
    if (!$match) {
        // Cache-ul de vehicule poate fi învechit (mașină nouă în TrackGPS) — reîncercăm o dată cu lista proaspătă.
        if ($cachedVehicles !== null) {
            return tgPullKmConsum($username, $password, $plate, $fromDt, $toDt, null);
        }
        $available = implode(', ', array_map(fn($v) => tgField($v, 'vehicleRegistrationNumber') ?? '?', $vehicles));
        return ['ok' => false, 'error' => "Mașina \"$plate\" nu a fost găsită în TrackGPS. Vehicule disponibile: $available"];
    }

    $cons = tgGetConsumption($token, [tgField($match, 'vehicleId')], $fromDt, $toDt);
    if (!$cons['ok']) {
        return ['ok' => false, 'error' => 'Nu am putut prelua consumul din TrackGPS: ' . $cons['error'], 'vehicles' => $freshVehicles];
    }

    $row = ($cons['payload'] ?? [])[0] ?? null;
    if (!$row) {
        return ['ok' => false, 'error' => 'Niciun rând de consum întors pentru intervalul selectat.', 'vehicles' => $freshVehicles];
    }

    $distance = (float)(tgField($row, 'distance') ?? 0);
    $fuel     = (float)(tgField($row, 'consumptionValue') ?? 0);
    $secondary = tgField($row, 'secondarySource');
    if (!empty($secondary)) {
        $distance += (float)(tgField($secondary, 'distance') ?? 0);
        $fuel     += (float)(tgField($secondary, 'consumptionValue') ?? 0);
    }
    $procent = $distance > 0 ? round($fuel / $distance * 100, 2) : null;

    return [
        'ok'            => true,
        'km'            => round($distance, 2),
        'consum_litri'  => round($fuel, 2),
        'consum_procent'=> $procent,
        'matched_name'  => tgField($match, 'vehicleRegistrationNumber') ?? $plate,
        'vehicles'      => $freshVehicles,
    ];
}

/**
 * Wrapper folosit de endpoint-urile gps_pull_trackgps.php din Curse/Bursă:
 * ține lista de vehicule în cache (tabela trackgps_config) 10 minute, ca un
 * "Preia" obișnuit să consume o singură cerere din bugetul de 1/30s
 * (consumption), nu două (company-vehicles + consumption).
 */
function tgPullKmConsumCached(\mysqli $conn, string $username, string $password, string $plate, \DateTime $fromDt, \DateTime $toDt): array {
    @set_time_limit(90); // primul apel (fără cache) așteaptă 31s între cele 2 cereri către TrackGPS

    foreach (['vehicles_cache' => 'MEDIUMTEXT', 'vehicles_cached_at' => 'DATETIME DEFAULT NULL'] as $col => $def) {
        $chk = $conn->query("SHOW COLUMNS FROM trackgps_config LIKE '$col'");
        if ($chk && $chk->num_rows === 0) {
            $conn->query("ALTER TABLE trackgps_config ADD COLUMN $col $def");
        }
    }

    $row = $conn->query("SELECT vehicles_cache, vehicles_cached_at FROM trackgps_config WHERE id=1")->fetch_assoc();
    $cached = null;
    if (!empty($row['vehicles_cache']) && !empty($row['vehicles_cached_at'])
        && (time() - strtotime($row['vehicles_cached_at'])) < 600
    ) {
        $decoded = json_decode($row['vehicles_cache'], true);
        if (is_array($decoded)) $cached = $decoded;
    }

    $result = tgPullKmConsum($username, $password, $plate, $fromDt, $toDt, $cached);

    if (!empty($result['vehicles'])) {
        $stmt = $conn->prepare("UPDATE trackgps_config SET vehicles_cache=?, vehicles_cached_at=NOW() WHERE id=1");
        $json = json_encode($result['vehicles']);
        $stmt->bind_param("s", $json);
        $stmt->execute();
    }

    return $result;
}
