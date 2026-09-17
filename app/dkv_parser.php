<?php
require_once __DIR__ . '/pdf_lite.php';

function dkv_parse_number(string $s): ?float {
    $s = trim($s);
    if ($s === '' || $s === '-') return null;
    $neg = false;
    if ($s[0] === '-') { $neg = true; $s = substr($s, 1); }
    $s = str_replace('.', '', $s);
    $s = str_replace(',', '.', $s);
    if (!preg_match('/^\d+(\.\d+)?$/', $s)) return null;
    $v = (float)$s;
    return $neg ? -$v : $v;
}

function dkv_normalize_plate(string $s): string {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s));
}

function dkv_classify_product(string $produs): ?string {
    $p = strtoupper(trim($produs));
    if ($p === '') return null;
    if (strpos($p, 'ADBLUE') !== false) return 'adblue';
    foreach (['DIESEL', 'MOTORINA', 'BENZINA', 'PETROL', 'GASOLINE', 'GASOIL'] as $kw) {
        if (strpos($p, $kw) !== false) return 'carburant';
    }
    return null;
}

/**
 * Elimina zgomotul de tip watermark (litere diagonale "C O P Y" care se
 * pot intercala oriunde intre coloanele reale) dintr-o linie de item-uri:
 * stringuri goale sau litere singure izolate.
 */
function dkv_strip_noise(array $lineItems): array {
    return array_values(array_filter($lineItems, function ($it) {
        $t = trim($it['text']);
        if ($t === '') return false;
        if (strlen($t) === 1 && ctype_alpha($t)) return false;
        return true;
    }));
}

/**
 * Scorer pentru orientarea paginii: numara liniile care par randuri reale
 * de tranzactie (incep cu o data). Folosit ca sa alegem intre gruparea
 * "normala" si cea "transpusa" atunci cand euristica generica de clustere
 * (din pdf_lite) da gres pe pagini cu putine randuri de date.
 */
function dkv_line_score(array $lines): int {
    $score = 0;
    foreach ($lines as $lineItems) {
        if (!$lineItems) continue;
        if (preg_match('/^\d{2}\.\d{2}\.\d{4}/', trim($lineItems[0]['text']))) $score++;
    }
    return $score;
}

/**
 * Cauta linia-sumar "Sume totale cu TVA ..." si extrage cantitatea si
 * valoarea totala tiparite de DKV, ca sa putem verifica (best-effort)
 * daca parserul a prins toate randurile. Nu e critic - daca nu se
 * gaseste, verificarea se omite silentios (nu blocheaza importul).
 */
function dkv_extract_grand_total(array $pages): ?array {
    foreach ($pages as $page) {
        foreach ($page['lines'] as $lineItems) {
            $txt = pdf_lite_line_text($lineItems);
            if (preg_match('/^\s*\d{2}\.\d{2}\.\d{4}/', $txt)) continue; // rand de tranzactie, nu sumarul
            if (preg_match(
                '/(?:Diesel|Motorina|Benzina)\s*0009\s*LTR\s+([\d.,]+)\s+([\-\d.,]+)\s+([\-\d.,]+)\s+([\-\d.,]+)\s+([\-\d.,]+)\s+([\-\d.,]+)/u',
                $txt, $mm
            )) {
                return [
                    'cantitate'      => dkv_parse_number($mm[1]),
                    'valoare_baza'   => dkv_parse_number($mm[2]),
                    'reducere'       => dkv_parse_number($mm[3]),
                    'total_fara_tva' => dkv_parse_number($mm[4]),
                    'tva'            => dkv_parse_number($mm[5]),
                    'total_cu_tva'   => dkv_parse_number($mm[6]),
                ];
            }
        }
    }
    return null;
}

/**
 * Parseaza toate liniile (din toate paginile) unei facturi centralizate DKV.
 */
function dkv_parse_invoice(array $pages): array {
    $rows = [];
    $blocks = [];
    $ignoredLines = 0;

    $currentPlateRaw = null;
    $currentPlateNorm = null;
    $currentCard = null;

    foreach ($pages as $page) {
        foreach ($page['lines'] as $lineItems) {
            if (!$lineItems) continue;
            $lineText = pdf_lite_line_text($lineItems);
            if ($lineText === '') continue;

            if (preg_match('/VEHICUL:\s*([A-Z0-9\-\s]+?)\s*NR\.\s*CARD:\s*([\d.]+)/u', $lineText, $mm)) {
                $currentPlateRaw = trim($mm[1]);
                $currentPlateNorm = dkv_normalize_plate($currentPlateRaw);
                $currentCard = $mm[2];
                if (!isset($blocks[$currentPlateNorm])) {
                    $blocks[$currentPlateNorm] = ['plate_raw' => $currentPlateRaw, 'card' => $currentCard, 'row_idx' => []];
                }
                continue;
            }

            // scoatem zgomotul de watermark (litere diagonale izolate "C","O","P","Y", celule goale)
            $clean = dkv_strip_noise($lineItems);
            if (!$clean) continue;

            $firstItemText = trim($clean[0]['text']);
            if (!preg_match('/^(\d{2}\.\d{2}\.\d{4})(.*)$/', $firstItemText, $m0)) {
                continue; // header, TOTAL, adnotari (RO-B/RO-VL), footer etc.
            }
            if ($currentPlateNorm === null) { $ignoredLines++; continue; }

            $queue = $clean;
            array_shift($queue); // scoatem "data"

            [$zi, $luna, $an] = explode('.', $m0[1]);
            $dataSql = "$an-$luna-$zi";
            // rar, statia poate fi lipita de data in acelasi item (ex. "17.06.2026SOCAR")
            $statieDenumireInline = trim($m0[2]);

            $statieDenumire   = $statieDenumireInline !== '' ? $statieDenumireInline : ($queue ? trim(array_shift($queue)['text']) : '');
            $statieLocalitate = $queue ? trim(array_shift($queue)['text']) : '';
            $statieNumar      = $queue ? trim(array_shift($queue)['text']) : '';

            // Numarul tranzactiei (optional; poate contine si '/', ex. "371/791605") + Ora (HH:MM)
            $nrTranzactie = null; $ora = null;
            if ($queue) {
                $front = trim($queue[0]['text']);
                if (preg_match('/^(\d{2}:\d{2})$/', $front)) {
                    $ora = $front; array_shift($queue);
                } elseif (count($queue) >= 2 && preg_match('/^(\d{2}:\d{2})$/', trim($queue[1]['text']))) {
                    // front nu e ora insasi -> e nr. de tranzactie (orice format: cifre, cu '/')
                    $nrTranzactie = $front; $ora = trim($queue[1]['text']);
                    array_shift($queue); array_shift($queue);
                } elseif (preg_match('/^(\d*)(\d{2}:\d{2})$/', $front, $mt)) {
                    // varianta rara: nr. tranzactie + ora lipite intr-un singur item
                    $nrTranzactie = $mt[1] !== '' ? $mt[1] : null;
                    $ora = $mt[2];
                    array_shift($queue);
                }
            }

            // Kilometraj (optional) + Produs
            $km = null; $produs = null;
            if ($queue) {
                $front = trim($queue[0]['text']);
                if (preg_match('/^[A-Za-z]/', $front)) {
                    $produs = $front; array_shift($queue);
                } elseif (preg_match('/^\d+$/', $front) && count($queue) >= 2 && preg_match('/^[A-Za-z]/', trim($queue[1]['text']))) {
                    $km = $front; $produs = trim($queue[1]['text']);
                    array_shift($queue); array_shift($queue);
                } elseif (preg_match('/^(\d*)\s*([A-Za-z][A-Za-z\/ ]*)$/', $front, $mp)) {
                    $km = $mp[1] !== '' ? $mp[1] : null;
                    $produs = trim($mp[2]);
                    array_shift($queue);
                }
            }
            if ($produs === null) { $ignoredLines++; continue; }

            $tip = dkv_classify_product($produs);
            if ($tip === null) { $ignoredLines++; continue; } // ex. "Taxa de administrare"

            // Cod unitate (ex. 0009) + Unitate (LTR/KG) - unul sau doua item-uri
            $unitate = null;
            if ($queue) {
                $front = trim($queue[0]['text']);
                if (preg_match('/^\d+\s*([A-Za-z]+)$/', $front, $mu)) {
                    $unitate = strtoupper($mu[1]);
                    array_shift($queue);
                } elseif (preg_match('/^[A-Za-z]+$/', $front)) {
                    $unitate = strtoupper($front);
                    array_shift($queue);
                    // cod unitate separat inaintea acesteia (ex. "0009") - deja consumat gresit? verificam invers:
                } elseif (preg_match('/^\d+$/', $front) && count($queue) >= 2 && preg_match('/^[A-Za-z]+$/', trim($queue[1]['text']))) {
                    $unitate = strtoupper(trim($queue[1]['text']));
                    array_shift($queue); array_shift($queue);
                }
            }

            // Restul cozii, in ordine: cantitate, pret_brut, pret_net, valoare_baza, [reducere], total_fara_tva, tva, total_cu_tva
            $nums = [];
            foreach ($queue as $it) {
                $t = trim($it['text']);
                if (preg_match('/^(-?[\d.]+,\d+|-?\d+)/', $t, $mnum)) {
                    $nums[] = dkv_parse_number($mnum[1]);
                }
            }

            if (count($nums) < 7) { $ignoredLines++; continue; }

            if (count($nums) >= 8) {
                [$cantitate, $pretBrut, $pretNet, $valoareBaza, $reducere, $totalFaraTva, $tva, $totalCuTva] = array_slice($nums, 0, 8);
            } else {
                [$cantitate, $pretBrut, $pretNet, $valoareBaza, $totalFaraTva, $tva, $totalCuTva] = array_slice($nums, 0, 7);
                $reducere = 0.0;
            }

            if ($cantitate === null || $cantitate <= 0 || $totalFaraTva === null || $totalCuTva === null) {
                $ignoredLines++;
                continue;
            }

            $idx = count($rows);
            $rows[] = [
                'tip'               => $tip,
                'plate_raw'         => $currentPlateRaw,
                'plate_norm'        => $currentPlateNorm,
                'card_nr'           => $currentCard,
                'data'              => $dataSql,
                'ora'               => $ora,
                'statie_denumire'   => $statieDenumire,
                'statie_localitate' => $statieLocalitate,
                'statie_numar'      => $statieNumar,
                'nr_tranzactie'     => $nrTranzactie,
                'km'                => $km !== null ? (int)$km : null,
                'produs'            => trim($produs),
                'unitate'           => $unitate ?? 'LTR',
                'cantitate'         => $cantitate,
                'pret_brut'         => $pretBrut,
                'pret_net'          => $pretNet,
                'valoare_baza'      => $valoareBaza,
                'reducere'          => $reducere,
                'total_fara_tva'    => $totalFaraTva,
                'tva'               => $tva,
                'total_cu_tva'      => $totalCuTva,
                'pret_efectiv'      => round($totalFaraTva / $cantitate, 4),
            ];
            $blocks[$currentPlateNorm]['row_idx'][] = $idx;
        }
    }

    $grandTotal = dkv_extract_grand_total($pages);
    $sumCantitate = array_sum(array_column($rows, 'cantitate'));
    $sumTotalCuTva = array_sum(array_column($rows, 'total_cu_tva'));

    $totalsMatch = null;
    if ($grandTotal !== null && $grandTotal['cantitate'] > 0) {
        $diffPct = abs($sumCantitate - $grandTotal['cantitate']) / $grandTotal['cantitate'];
        $totalsMatch = $diffPct < 0.005; // toleranta mica de rotunjire
    }

    return [
        'rows' => $rows,
        'blocks' => $blocks,
        'ignored' => $ignoredLines,
        'grand_total_document' => $grandTotal,
        'grand_total_extras' => ['cantitate' => $sumCantitate, 'total_cu_tva' => $sumTotalCuTva],
        'totals_match' => $totalsMatch, // true/false/null (necunoscut - nu s-a gasit linia sumar)
    ];
}
