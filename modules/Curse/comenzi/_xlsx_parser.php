<?php
/**
 * Parsează un fișier XLSX (format Comandă FM Logistics) și returnează liniile pentru comenzi.
 * Returnează array cu liniile extrase, sau string cu mesaj de eroare.
 */
function parseComandaXlsx(string $path): array|string {
    if (!class_exists('ZipArchive')) {
        return "Extensia PHP ZIP nu este activată. Reporniți Apache după activare.";
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return "Nu pot deschide fișierul Excel. Asigurați-vă că este format .xlsx.";
    }

    $ssContent = $zip->getFromName('xl/sharedStrings.xml') ?: '';
    $shContent = $zip->getFromName('xl/worksheets/sheet1.xml') ?: '';
    $zip->close();

    if (empty($shContent)) {
        return "Fișierul Excel nu conține date în sheet1.";
    }

    // Parsăm shared strings cu regex (evităm probleme cu namespace-uri XML)
    $strings = [];
    preg_match_all('/<si>(.*?)<\/si>/s', $ssContent, $siMs);
    foreach ($siMs[1] as $siBody) {
        preg_match_all('/<t(?:\s[^>]*)?>([^<]*)<\/t>/s', $siBody, $tMs);
        $strings[] = implode('', $tMs[1]);
    }

    // Parsăm rândurile
    $rawRows = [];
    preg_match_all('/<row\b[^>]*\br="(\d+)"[^>]*>(.*?)<\/row>/s', $shContent, $rowMs, PREG_SET_ORDER);

    foreach ($rowMs as $rm) {
        $rowNum  = (int)$rm[1];
        $rowXml  = $rm[2];
        $cells   = [];

        preg_match_all('/<c\b([^>]*)>(.*?)<\/c>/s', $rowXml, $cellMs, PREG_SET_ORDER);
        foreach ($cellMs as $cm) {
            $attrs = $cm[1];
            $inner = $cm[2];

            preg_match('/\br="([A-Z]+)\d+"/', $attrs, $refM);
            $col = $refM[1] ?? '';

            preg_match('/\bt="([^"]+)"/', $attrs, $typeM);
            $t = $typeM[1] ?? '';

            preg_match('/<v>([^<]*)<\/v>/', $inner, $vM);
            $v = $vM[1] ?? '';

            if ($t === 's') {
                $val = $strings[(int)$v] ?? '';
            } elseif ($t === 'inlineStr') {
                preg_match('/<t>([^<]*)<\/t>/', $inner, $inM);
                $val = $inM[1] ?? '';
            } else {
                $val = $v;
            }

            $cells[$col] = html_entity_decode($val, ENT_XML1, 'UTF-8');
        }

        $rawRows[$rowNum] = $cells;
    }

    if (empty($rawRows)) {
        return "Fișierul nu conține rânduri de date.";
    }

    // Ignorăm rândul 1 (header) și procesăm restul
    // Format coloane:
    // B = Cap tractor (camion), C = Semiremorca, D = Sofer
    // F = Cursa 1 (rute), G = Ora incarcare C1, K = Obs C1
    // L = Cursa 2 (rute), M = Ora incarcare C2, O = Obs C2
    // P = Cursa 3 (rute), Q = Ora incarcare C3, S = Obs C3

    $linii = [];
    foreach ($rawRows as $rowNum => $cells) {
        if ($rowNum === 1) continue; // skip header
        if (empty(trim($cells['B'] ?? ''))) continue; // skip empty rows

        $camion_nr  = trim($cells['B'] ?? '');
        $remorca_nr = trim($cells['C'] ?? '');
        $sofer_nume = trim($cells['D'] ?? '');

        $grupuri = [
            ['rute' => $cells['F'] ?? '', 'ora' => $cells['G'] ?? '', 'obs' => $cells['K'] ?? ''],
            ['rute' => $cells['L'] ?? '', 'ora' => $cells['M'] ?? '', 'obs' => $cells['O'] ?? ''],
            ['rute' => $cells['P'] ?? '', 'ora' => $cells['Q'] ?? '', 'obs' => $cells['S'] ?? ''],
        ];

        foreach ($grupuri as $grup) {
            $rute = trim($grup['rute']);
            if ($rute === '') continue;

            $linii[] = [
                'camion_nr'     => $camion_nr,
                'remorca_nr'    => $remorca_nr,
                'sofer_nume'    => $sofer_nume,
                'numar_cursa'   => $rute,
                'ora_incarcare' => trim($grup['ora']),
                'observatii'    => trim($grup['obs']),
            ];
        }
    }

    if (empty($linii)) {
        return "Nu s-au găsit linii de curse în fișier. Verificați că formatul este corect.";
    }

    return $linii;
}

/**
 * Normalizează un număr de înmatriculare (elimină spații, majuscule).
 */
function normNr(string $s): string {
    return strtoupper(preg_replace('/\s+/', '', $s));
}

/**
 * Încearcă să găsească camion_id după numărul de înmatriculare.
 */
function matchCamion(mysqli $conn, string $nr): ?int {
    $norm = normNr($nr);
    $res = $conn->query("SELECT id, numar_inmatriculare FROM masini");
    while ($row = $res->fetch_assoc()) {
        if (normNr($row['numar_inmatriculare']) === $norm) {
            return (int)$row['id'];
        }
    }
    return null;
}

/**
 * Încearcă să găsească remorca_id după numărul de înmatriculare.
 */
function matchRemorca(mysqli $conn, string $nr): ?int {
    $norm = normNr($nr);
    $res = $conn->query("SELECT id, numar_inmatriculare FROM remorci");
    while ($row = $res->fetch_assoc()) {
        if (normNr($row['numar_inmatriculare']) === $norm) {
            return (int)$row['id'];
        }
    }
    return null;
}

/**
 * Încearcă să găsească sofer_id după nume (angajati activi).
 */
function matchSofer(mysqli $conn, string $name): ?int {
    if (trim($name) === '') return null;
    $words = preg_split('/\s+/', strtoupper(trim($name)));
    $res = $conn->query("SELECT id, nume FROM angajati WHERE activ = 1");
    $best = null;
    $bestScore = 0;
    while ($row = $res->fetch_assoc()) {
        $dbWords = preg_split('/\s+/', strtoupper(trim($row['nume'])));
        $common = count(array_intersect($words, $dbWords));
        if ($common > $bestScore) {
            $bestScore = $common;
            $best = (int)$row['id'];
        }
    }
    return ($bestScore >= 1) ? $best : null;
}
