<?php
require_once __DIR__ . '/pdf_lite.php';

/**
 * Parseaza un numar dintr-o factura de tip "e-factura" (format international:
 * punct zecimal, spatiu ca separator de mii, ex. "1 725.69") SAU format
 * romanesc clasic (virgula zecimala, ex. "1.725,69") - detectat automat.
 */
function stoc_parse_number(string $s): ?float {
    $s = trim($s);
    $s = str_replace(["\xC2\xA0", ' '], '', $s); // spatii normale + NBSP (separator de mii)
    if ($s === '') return null;
    $neg = false;
    if ($s !== '' && $s[0] === '-') { $neg = true; $s = substr($s, 1); }

    $hasComma = strpos($s, ',') !== false;
    $hasDot   = strpos($s, '.') !== false;

    if ($hasComma && $hasDot) {
        if (strrpos($s, ',') > strrpos($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }
    } elseif ($hasComma) {
        $s = str_replace(',', '.', $s);
    }

    if (!preg_match('/^\d+(\.\d+)?$/', $s)) return null;
    $v = (float)$s;
    return $neg ? -$v : $v;
}

/**
 * Parser generic pentru facturi de achizitie STOC (ex. AdBlue in vrac).
 * Nu presupune un singur format rigid: cauta pattern-uri text flexibile
 * (serie+numar+data, cota TVA, total factura) si extrage TOATE liniile
 * de produs numerotate ("1 Denumire U.M. Cant. Pret Valoare TVA").
 */
function parse_stoc_invoice(array $pages): array {
    $fullLines = [];
    foreach ($pages as $p) foreach ($p['lines'] as $li) $fullLines[] = pdf_lite_line_text($li);
    $fullText = implode("\n", $fullLines);

    $result = [
        'numar_document' => null,
        'data_factura'   => null,
        'furnizor_raw'   => null,
        'tva_procent'    => null,
        'total_factura'  => null,
        'rows'           => [],
    ];

    if (preg_match('/Seria\s+([A-Z0-9]+)\s*Nr\.?\s*(\d+)\s*din\s*(\d{2})\/(\d{2})\/(\d{4})/ui', $fullText, $m)) {
        $result['numar_document'] = $m[1] . $m[2];
        $result['data_factura']   = "{$m[5]}-{$m[4]}-{$m[3]}";
    } elseif (preg_match('/(?:Factura|Serie[a]?)\D{0,20}(\d{2}[.\/]\d{2}[.\/]\d{4})/ui', $fullText, $m)) {
        $d = preg_split('/[.\/]/', $m[1]);
        if (count($d) === 3) $result['data_factura'] = "{$d[2]}-{$d[1]}-{$d[0]}";
    }

    if (preg_match('/Cota\s+TVA\s+(\d+(?:[.,]\d+)?)\s*%/ui', $fullText, $m)) {
        $result['tva_procent'] = (float)str_replace(',', '.', $m[1]);
    }

    if (preg_match('/FURNIZOR\s*(?:CLIENT)?\s*\n\s*([^\n]+)/ui', $fullText, $m)) {
        $result['furnizor_raw'] = trim($m[1]);
    }

    if (preg_match('/Total\s+factur[aă]\s+([\d.,\s]+\d)/ui', $fullText, $m)) {
        $result['total_factura'] = stoc_parse_number($m[1]);
    }

    foreach ($fullLines as $line) {
        $line = trim($line);
        // numar cu eventual spatiu ca separator de mii, ex. "1 725.69" SAU fara separator
        // deloc, ex. "1090" (unele sabloane nu grupeaza cifrele la coloana Cantitate) -
        // grupul de spatiu+3cifre ramane strict, ca sa nu se confunde cu spatiul dintre coloane
        $num = '\d+(?:[ ]\d{3})*(?:[.,]\d+)?';
        if (preg_match(
            "/^\\d+\\s+(.+?)\\s+(LITRU|KG|BUC|BAX|L|KGM)\\s+($num)\\s+($num)\\s+($num)\\s+($num)\$/ui",
            $line, $m
        )) {
            $denumire   = trim(preg_replace('/\s+/', ' ', $m[1]));
            $um         = strtoupper($m[2]);
            $cant       = stoc_parse_number($m[3]);
            $pret       = stoc_parse_number($m[4]);
            $valoare    = stoc_parse_number($m[5]);
            $valoareTva = stoc_parse_number($m[6]);

            if ($cant === null || $cant <= 0 || $pret === null) continue;

            $isAdblue = stripos($denumire, 'adblue') !== false
                     || stripos($denumire, 'ad blue') !== false
                     || stripos($denumire, 'uree') !== false
                     || stripos($denumire, 'urea') !== false;

            $result['rows'][] = [
                'denumire'         => $denumire,
                'um'               => $um,
                'cantitate'        => $cant,
                'pret_fara_tva'    => $pret,
                'valoare_fara_tva' => $valoare,
                'valoare_tva'      => $valoareTva,
                'total_cu_tva'     => ($valoare !== null && $valoareTva !== null) ? round($valoare + $valoareTva, 2) : null,
                'plausibil_adblue' => $isAdblue || in_array($um, ['LITRU', 'L'], true),
            ];
        }
    }

    return $result;
}
