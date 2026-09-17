<?php
/**
 * pdf_lite.php — extractor de text din PDF, fara dependente externe.
 * Functioneaza pe PDF-uri cu strat de text (nu scanate). Reconstruieste
 * liniile pe baza pozitiei (x,y) a fiecarui fragment de text din content stream.
 */

function pdf_lite_extract_lines(string $path, ?callable $lineScorer = null): array {
    $raw = file_get_contents($path);
    if ($raw === false) return [];

    // 1) Indexeaza toate obiectele "N G obj ... endobj"
    $objects = []; // num => body (raw, poate contine stream binar)
    if (!preg_match_all('/(\d+)\s+\d+\s+obj(.*?)endobj/s', $raw, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return [];
    }
    foreach ($m as $match) {
        $num = (int)$match[1][0];
        $objects[$num] = $match[2][0];
    }

    // 2) Determina ordinea paginilor: Catalog -> Pages -> Kids -> Page -> Contents
    $pageEntries = pdf_lite_resolve_page_order($objects);
    if (!$pageEntries) {
        // Fallback: nu am gasit arborele de pagini -> tratam toate obiectele
        // care par content stream (au BT/Tj) ca fiind pagini, in ordinea aparitiei.
        $pageEntries = [];
        foreach ($objects as $num => $body) {
            if (strpos($body, '/Type') !== false && strpos($body, '/Page') !== false) continue;
            $pageEntries[] = ['content_nums' => [$num], 'page_num' => null];
        }
    }

    $fontCache = [];
    $pages = [];
    foreach ($pageEntries as $pageIdx => $entry) {
        $streamText = '';
        foreach ($entry['content_nums'] as $num) {
            if (!isset($objects[$num])) continue;
            $decoded = pdf_lite_decode_stream($objects[$num]);
            if ($decoded !== null) $streamText .= $decoded . "\n";
        }
        if (trim($streamText) === '') continue;
        if (strpos($streamText, 'BT') === false) continue; // nu e content stream de text

        $fontsForPage = [];
        if ($entry['page_num'] !== null && isset($objects[$entry['page_num']])) {
            $fontMap = pdf_lite_extract_font_map($objects, $objects[$entry['page_num']]);
            foreach ($fontMap as $resName => $fontObjNum) {
                $fontsForPage[$resName] = pdf_lite_resolve_font_info($objects, $fontObjNum, $fontCache);
            }
        }

        $items = pdf_lite_tokenize_text($streamText, $fontsForPage);
        if (!$items) continue;

        if ($lineScorer) {
            $linesA = pdf_lite_group_lines($items, 'normal');
            $linesB = pdf_lite_group_lines($items, 'transposed');
            $lines = $lineScorer($linesA) >= $lineScorer($linesB) ? $linesA : $linesB;
        } else {
            $lines = pdf_lite_group_lines($items);
        }
        $pages[] = ['page' => $pageIdx + 1, 'lines' => $lines];
    }

    return $pages;
}

function pdf_lite_resolve_page_order(array $objects): array {
    // Gaseste /Type /Catalog -> /Pages N 0 R
    $rootPagesNum = null;
    foreach ($objects as $num => $body) {
        if (strpos($body, '/Catalog') !== false && preg_match('/\/Pages\s+(\d+)\s+0\s+R/', $body, $mm)) {
            $rootPagesNum = (int)$mm[1];
            break;
        }
    }
    if ($rootPagesNum === null) return [];

    $kidsOrder = [];
    pdf_lite_walk_pages($objects, $rootPagesNum, $kidsOrder, 0);

    $result = [];
    foreach ($kidsOrder as $pageObjNum) {
        if (!isset($objects[$pageObjNum])) continue;
        $body = $objects[$pageObjNum];
        $contentNums = [];
        if (preg_match('/\/Contents\s*\[(.*?)\]/s', $body, $mm)) {
            preg_match_all('/(\d+)\s+0\s+R/', $mm[1], $refs);
            $contentNums = array_map('intval', $refs[1]);
        } elseif (preg_match('/\/Contents\s+(\d+)\s+0\s+R/', $body, $mm)) {
            $contentNums = [(int)$mm[1]];
        }
        if ($contentNums) $result[] = ['content_nums' => $contentNums, 'page_num' => $pageObjNum];
    }
    return $result;
}

/** Extrage maparea "nume-resursa-font" (ex. F1) -> numar-obiect-font, din dictionarul paginii. */
function pdf_lite_extract_font_map(array $objects, string $pageBody): array {
    $resourcesBody = $pageBody;
    if (preg_match('/\/Resources\s+(\d+)\s+0\s+R/', $pageBody, $m)) {
        $resourcesBody = $objects[(int)$m[1]] ?? '';
    }
    $map = [];
    if (preg_match('/\/Font\s*<<(.*?)>>/s', $resourcesBody, $m)) {
        preg_match_all('/\/(\w+)\s+(\d+)\s+0\s+R/', $m[1], $mm, PREG_SET_ORDER);
        foreach ($mm as $mmm) $map[$mmm[1]] = (int)$mmm[2];
    }
    return $map;
}

/**
 * Rezolva info-ul unui font (e Type0 cu 2 octeti/cod? are ToUnicode CMap?),
 * cu cache ca sa nu reparsam acelasi font pe fiecare pagina.
 */
function pdf_lite_resolve_font_info(array $objects, int $fontObjNum, array &$cache): array {
    if (isset($cache[$fontObjNum])) return $cache[$fontObjNum];

    $body = $objects[$fontObjNum] ?? '';
    $info = ['type0' => false, 'map' => []];
    $info['type0'] = (strpos($body, '/Type0') !== false);

    if (preg_match('/\/ToUnicode\s+(\d+)\s+0\s+R/', $body, $m)) {
        $cmapObjNum = (int)$m[1];
        if (isset($objects[$cmapObjNum])) {
            $cmapText = pdf_lite_decode_stream($objects[$cmapObjNum]);
            if ($cmapText) $info['map'] = pdf_lite_parse_tounicode_cmap($cmapText);
        }
    }

    $cache[$fontObjNum] = $info;
    return $info;
}

/** Parseaza un stream ToUnicode (format CMap: bfchar/bfrange) intr-o mapa cod(int) => text UTF-8. */
function pdf_lite_parse_tounicode_cmap(string $cmapText): array {
    $map = [];

    if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmapText, $blocks)) {
        foreach ($blocks[1] as $block) {
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER);
            foreach ($pairs as $p) {
                $map[hexdec($p[1])] = pdf_lite_hex_to_utf8($p[2]);
            }
        }
    }

    if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmapText, $blocks)) {
        foreach ($blocks[1] as $block) {
            // forma <lo><hi><dstStart> - destinatia creste secvential in interiorul rangeului
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $trip, PREG_SET_ORDER);
            foreach ($trip as $t) {
                $lo = hexdec($t[1]);
                $hi = hexdec($t[2]);
                $dstStart = hexdec($t[3]);
                if ($hi - $lo > 65535) continue; // siguranta, evitam range-uri absurd de mari
                for ($c = $lo; $c <= $hi; $c++) {
                    $map[$c] = pdf_lite_codepoint_to_utf8($dstStart + ($c - $lo));
                }
            }
        }
    }

    return $map;
}

function pdf_lite_hex_to_utf8(string $hex): string {
    if (strlen($hex) % 2) $hex .= '0';
    $bytes = @hex2bin($hex);
    if ($bytes === false || $bytes === '') return '';
    $out = @mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
    return $out !== false ? $out : '';
}

function pdf_lite_codepoint_to_utf8(int $cp): string {
    if ($cp <= 0 || $cp > 0xFFFF) return '';
    $out = @mb_convert_encoding(pack('n', $cp), 'UTF-8', 'UTF-16BE');
    return $out !== false ? $out : '';
}

/** Decodeaza un string brut (octeti) prin CMap-ul fontului curent, daca fontul e Type0 (2 octeti/cod). */
function pdf_lite_decode_font_string(string $raw, ?array $fontInfo): string {
    if (!$fontInfo || empty($fontInfo['type0']) || empty($fontInfo['map'])) return $raw;
    $map = $fontInfo['map'];
    $out = '';
    $len = strlen($raw);
    for ($i = 0; $i + 1 < $len; $i += 2) {
        $code = (ord($raw[$i]) << 8) | ord($raw[$i + 1]);
        $out .= $map[$code] ?? '';
    }
    return $out;
}

function pdf_lite_walk_pages(array $objects, int $num, array &$out, int $depth): void {
    if ($depth > 6 || !isset($objects[$num])) return;
    $body = $objects[$num];
    if (preg_match('/\/Kids\s*\[(.*?)\]/s', $body, $mm)) {
        preg_match_all('/(\d+)\s+0\s+R/', $mm[1], $refs);
        foreach ($refs[1] as $kidNum) {
            pdf_lite_walk_pages($objects, (int)$kidNum, $out, $depth + 1);
        }
    } else {
        $out[] = $num;
    }
}

function pdf_lite_decode_stream(string $objBody): ?string {
    $sPos = strpos($objBody, 'stream');
    if ($sPos === false) return null;
    $ePos = strpos($objBody, 'endstream', $sPos);
    if ($ePos === false) return null;

    $dict = substr($objBody, 0, $sPos);

    // continutul incepe imediat dupa "stream" + un singur CRLF sau LF
    $start = $sPos + strlen('stream');
    if (substr($objBody, $start, 2) === "\r\n") $start += 2;
    elseif (substr($objBody, $start, 1) === "\n") $start += 1;

    $data = substr($objBody, $start, $ePos - $start);
    // trim eventual EOL inainte de endstream
    $data = rtrim($data, "\r\n");

    if (stripos($dict, '/FlateDecode') !== false) {
        $out = @gzuncompress($data);
        if ($out === false) $out = @gzinflate($data);
        if ($out === false) $out = @gzinflate(substr($data, 2)); // fara header zlib
        return $out === false ? null : $out;
    }

    // Fara filtru sau filtru necunoscut (ASCII85, CCITT, DCT/imagini) -> nu procesam
    if (stripos($dict, '/Filter') !== false) return null;

    return $data;
}

/**
 * Tokenizeaza un content stream si extrage [text, x, y] pentru fiecare
 * operator de afisare text (Tj, TJ, ', "), urmarind matricea text curenta.
 */
function pdf_lite_matrix_mul(array $n, array $c): array {
    // concateneaza N (noua transformare din 'cm') cu CTM curent C: rezultat = N * C
    return [
        $n[0] * $c[0] + $n[1] * $c[2],
        $n[0] * $c[1] + $n[1] * $c[3],
        $n[2] * $c[0] + $n[3] * $c[2],
        $n[2] * $c[1] + $n[3] * $c[3],
        $n[4] * $c[0] + $n[5] * $c[2] + $c[4],
        $n[4] * $c[1] + $n[5] * $c[3] + $c[5],
    ];
}

function pdf_lite_apply_matrix(float $px, float $py, array $m): array {
    return [$px * $m[0] + $py * $m[2] + $m[4], $px * $m[1] + $py * $m[3] + $m[5]];
}

function pdf_lite_tokenize_text(string $stream, array $fontsForPage = []): array {
    $items = [];

    // stare text
    $tm = [1, 0, 0, 1, 0, 0]; // Tm curent (a b c d e f)
    $tlm = [1, 0, 0, 1, 0, 0]; // text line matrix
    $leading = 0.0;
    $currentFont = null; // info fontul activ (Type0 + harta ToUnicode), setat de Tf

    // stare grafica (CTM) - necesara pt. pagini generate cu 'cm' de rotatie/translatie inainte de BT
    $ctm = [1, 0, 0, 1, 0, 0];
    $ctmStack = [];

    $tokens = pdf_lite_split_tokens($stream);
    $stack = []; // operanzi numerici/string acumulati inaintea unui operator

    foreach ($tokens as $tok) {
        if ($tok === 'q') { $ctmStack[] = $ctm; $stack = []; continue; }
        if ($tok === 'Q') { $ctm = array_pop($ctmStack) ?? $ctm; $stack = []; continue; }
        if ($tok === 'cm') {
            if (count($stack) >= 6) {
                $n = array_map('floatval', array_slice($stack, -6));
                $ctm = pdf_lite_matrix_mul($n, $ctm);
            }
            $stack = [];
            continue;
        }

        if ($tok === 'BT') {
            $tm = [1, 0, 0, 1, 0, 0];
            $tlm = [1, 0, 0, 1, 0, 0];
            $stack = [];
            continue;
        }
        if ($tok === 'ET') { $stack = []; continue; }

        if ($tok === 'Tm') {
            if (count($stack) >= 6) {
                $vals = array_slice($stack, -6);
                $tm = array_map('floatval', $vals);
                $tlm = $tm;
            }
            $stack = [];
            continue;
        }
        if ($tok === 'Td' || $tok === 'TD') {
            if (count($stack) >= 2) {
                $tx = (float)$stack[count($stack) - 2];
                $ty = (float)$stack[count($stack) - 1];
                $tlm[4] += $tx * $tlm[0] + $ty * $tlm[2];
                $tlm[5] += $tx * $tlm[1] + $ty * $tlm[3];
                $tm = $tlm;
                if ($tok === 'TD') $leading = -$ty;
            }
            $stack = [];
            continue;
        }
        if ($tok === 'T*') {
            $tlm[4] += (-$leading) * $tlm[2];
            $tlm[5] += (-$leading) * $tlm[3];
            $tm = $tlm;
            $stack = [];
            continue;
        }
        if ($tok === 'TL') {
            if ($stack) $leading = (float)end($stack);
            $stack = [];
            continue;
        }
        if ($tok === 'Tf') {
            if (count($stack) >= 2) {
                $fname = $stack[count($stack) - 2];
                if (is_string($fname) && $fname !== '' && $fname[0] === '/') {
                    $currentFont = $fontsForPage[substr($fname, 1)] ?? null;
                }
            }
            $stack = [];
            continue;
        }

        if (in_array($tok, ['Tc','Tw','Tz','Ts','Tr','g','G','rg','RG','k','K','cs','CS','w','J','j','M','d','i','ri','gs','re','f','f*','S','s','n','W','W*','sh','Do','BI','ID','EI','scn','SCN','sc','SC'], true)) {
            $stack = [];
            continue;
        }

        if ($tok === 'Tj' || $tok === "'" || $tok === '"') {
            if ($stack) {
                $strVal = end($stack);
                if (is_string($strVal)) {
                    $decoded = pdf_lite_decode_font_string($strVal, $currentFont);
                    [$px, $py] = pdf_lite_apply_matrix($tm[4], $tm[5], $ctm);
                    $items[] = ['text' => $decoded, 'x' => $px, 'y' => $py];
                }
            }
            $stack = [];
            continue;
        }
        if ($tok === 'TJ') {
            if ($stack) {
                $arr = end($stack);
                if (is_array($arr)) {
                    $strPiecesRaw = array_values(array_filter($arr, 'is_string'));
                    $strPieces = array_map(fn($s) => pdf_lite_decode_font_string($s, $currentFont), $strPiecesRaw);
                    $gapVals = array_values(array_filter($arr, 'is_float'));
                    $minAbsGap = $gapVals ? min(array_map('abs', $gapVals)) : 0;

                    // Unele generatoare (ex. DKV) randeaza un rand INTREG de tabel intr-un
                    // singur TJ, folosind valori de kerning mari ca separatoare de celule
                    // (fara Tj/Td separate per celula). Distingem de kerning-ul normal
                    // intre litere (valori mici) dupa numarul de piese si magnitudinea lor.
                    $looksTabular = count($strPieces) >= 5 && $minAbsGap >= 150;

                    if ($looksTabular) {
                        // Emitem UN singur "item" pentru clustering (pozitia reala Tm/CTM,
                        // neafectata de avansul aproximativ), care isi poarta sub-piesele
                        // deja in ordine - clusteringul de linii/coloane nu se mai atinge
                        // de coordonatele fabricate, doar parserul specific le desface.
                        $subTexts = array_values(array_filter(array_map('trim', $strPieces), fn($t) => $t !== ''));
                        if ($subTexts) {
                            [$px, $py] = pdf_lite_apply_matrix($tm[4], $tm[5], $ctm);
                            $items[] = ['text' => $subTexts[0], 'x' => $px, 'y' => $py, 'preformed' => $subTexts];
                        }
                    } else {
                        $combined = implode('', $strPieces);
                        if ($combined !== '') {
                            [$px, $py] = pdf_lite_apply_matrix($tm[4], $tm[5], $ctm);
                            $items[] = ['text' => $combined, 'x' => $px, 'y' => $py];
                        }
                    }
                }
            }
            $stack = [];
            continue;
        }

        // nu e operator recunoscut -> e operand: numar, string, sau array (pentru TJ)
        $stack[] = $tok;
    }

    return $items;
}

/**
 * Sparge un content stream in tokeni: numere, /Nume, (string), <hex>, [array], si operatori.
 * Returneaza un flux de "valori" (string PHP deja decodat / float / array) si operatori (string simplu).
 */
function pdf_lite_split_tokens(string $s): array {
    $out = [];
    $len = strlen($s);
    $i = 0;
    while ($i < $len) {
        $c = $s[$i];

        if ($c === "\0" || $c === "\t" || $c === "\n" || $c === "\r" || $c === "\f" || $c === ' ') { $i++; continue; }

        if ($c === '%') { // comentariu pana la EOL
            while ($i < $len && $s[$i] !== "\n" && $s[$i] !== "\r") $i++;
            continue;
        }

        if ($c === '(') {
            [$str, $ni] = pdf_lite_read_literal_string($s, $i);
            $out[] = $str;
            $i = $ni;
            continue;
        }

        if ($c === '<' && ($i + 1 >= $len || $s[$i + 1] !== '<')) {
            $j = strpos($s, '>', $i);
            if ($j === false) break;
            $hex = substr($s, $i + 1, $j - $i - 1);
            $hex = preg_replace('/\s+/', '', $hex);
            $out[] = @hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
            $i = $j + 1;
            continue;
        }

        if ($c === '<' && $i + 1 < $len && $s[$i + 1] === '<') {
            // dictionar inline (rar in content streams, gs/BDC) -> sarim pana la >>
            $j = strpos($s, '>>', $i);
            $i = ($j === false) ? $len : $j + 2;
            continue;
        }

        if ($c === '[') {
            $depth = 1; $j = $i + 1; $inner = '';
            $arrItems = [];
            $bufStart = $j;
            while ($j < $len && $depth > 0) {
                if ($s[$j] === '[') $depth++;
                elseif ($s[$j] === ']') { $depth--; if ($depth === 0) break; }
                $j++;
            }
            $arrContent = substr($s, $i + 1, $j - $i - 1);
            $arrItems = pdf_lite_split_tokens($arrContent);
            $out[] = $arrItems;
            $i = $j + 1;
            continue;
        }

        if ($c === '/') {
            $j = $i + 1;
            while ($j < $len && !ctype_space($s[$j]) && strpos('()<>[]{}/%', $s[$j]) === false) $j++;
            $out[] = substr($s, $i, $j - $i); // pastram cu tot cu slash, il ignoram oricum ca operand
            $i = $j;
            continue;
        }

        if ($c === '-' || $c === '+' || $c === '.' || ctype_digit($c)) {
            $j = $i + 1;
            while ($j < $len && (ctype_digit($s[$j]) || $s[$j] === '.' || $s[$j] === '-' || $s[$j] === '+' || $s[$j] === 'e' || $s[$j] === 'E')) $j++;
            $out[] = (float)substr($s, $i, $j - $i);
            $i = $j;
            continue;
        }

        // operator: litere (posibil cu * sau ')
        $j = $i;
        while ($j < $len && (ctype_alpha($s[$j]) || $s[$j] === '*' || $s[$j] === "'" || $s[$j] === '"')) $j++;
        if ($j === $i) { $i++; continue; } // caracter necunoscut, sarim
        $out[] = substr($s, $i, $j - $i);
        $i = $j;
    }
    return $out;
}

function pdf_lite_read_literal_string(string $s, int $start): array {
    $i = $start + 1;
    $len = strlen($s);
    $depth = 1;
    $buf = '';
    while ($i < $len && $depth > 0) {
        $c = $s[$i];
        if ($c === '\\') {
            $next = $s[$i + 1] ?? '';
            switch ($next) {
                case 'n': $buf .= "\n"; $i += 2; break;
                case 'r': $buf .= "\r"; $i += 2; break;
                case 't': $buf .= "\t"; $i += 2; break;
                case 'b': $buf .= "\x08"; $i += 2; break;
                case 'f': $buf .= "\x0c"; $i += 2; break;
                case '(': $buf .= '('; $i += 2; break;
                case ')': $buf .= ')'; $i += 2; break;
                case '\\': $buf .= '\\'; $i += 2; break;
                default:
                    if (ctype_digit($next)) {
                        $oct = '';
                        $k = $i + 1;
                        while ($k < $len && strlen($oct) < 3 && ctype_digit($s[$k]) && $s[$k] < '8') { $oct .= $s[$k]; $k++; }
                        $buf .= chr(octdec($oct) & 0xFF);
                        $i = $k;
                    } else {
                        $i += 2; // escape necunoscut, sarim backslash
                    }
            }
            continue;
        }
        if ($c === '(') { $depth++; $buf .= $c; $i++; continue; }
        if ($c === ')') { $depth--; $i++; if ($depth === 0) break; $buf .= $c; continue; }
        $buf .= $c;
        $i++;
    }
    return [$buf, $i];
}

/**
 * Grupeaza item-urile de text intr-o pagina in linii.
 *
 * Unele generatoare de PDF (ex. DKV) randeaza tabelul cu pagina rotita
 * (/Rotate 90), fara ca acest lucru sa fie reflectat intr-un operator 'cm'
 * din content stream — coordonatele brute din text-space ajung "transpuse"
 * fata de aspectul vizual (axa cu multe randuri de date apare ca "x", nu "y").
 * Detectam automat orientarea numarand cate valori distincte are fiecare
 * axa: axa "randurilor" (multe date/transporturi) va avea mult mai multe
 * clustere distincte decat axa "coloanelor" (Data, Statie, Ora, Km, ...).
 */
function pdf_lite_group_lines(array $items, ?string $forceMode = null): array {
    if (!$items) return [];

    if ($forceMode === null) {
        $countClusters = function (array $vals): int {
            sort($vals);
            $clusters = 0;
            $prev = null;
            foreach ($vals as $v) {
                if ($prev === null || abs($v - $prev) > 2.5) $clusters++;
                $prev = $v;
            }
            return $clusters;
        };

        $xs = array_column($items, 'x');
        $ys = array_column($items, 'y');
        $forceMode = $countClusters($xs) > $countClusters($ys) ? 'transposed' : 'normal';
    }

    if ($forceMode === 'transposed') {
        // mod "transpus": randurile cresc pe axa X, coloanele pe axa Y
        $rowKey = 'x'; $colKey = 'y'; $rowAscending = true;
    } else {
        // mod normal PDF: randurile scad pe axa Y (sus->jos), coloanele cresc pe X
        $rowKey = 'y'; $colKey = 'x'; $rowAscending = false;
    }

    usort($items, function ($a, $b) use ($rowKey, $colKey, $rowAscending) {
        if (abs($a[$rowKey] - $b[$rowKey]) > 0.01) {
            return $rowAscending ? ($a[$rowKey] <=> $b[$rowKey]) : ($b[$rowKey] <=> $a[$rowKey]);
        }
        return $a[$colKey] <=> $b[$colKey];
    });

    $lines = [];
    $currentRow = null;
    $currentItems = [];
    $tol = 2.5;

    $expandPreformed = function (array $lineItems) use ($colKey): array {
        $out = [];
        foreach ($lineItems as $it) {
            if (isset($it['preformed'])) {
                foreach (array_values($it['preformed']) as $k => $text) {
                    $sub = $it;
                    unset($sub['preformed']);
                    $sub['text'] = $text;
                    $sub[$colKey] = $it[$colKey] + $k * 0.001; // pastreaza ordinea din TJ
                    $out[] = $sub;
                }
            } else {
                $out[] = $it;
            }
        }
        return $out;
    };

    foreach ($items as $it) {
        if ($currentRow === null || abs($it[$rowKey] - $currentRow) <= $tol) {
            $currentItems[] = $it;
            $currentRow = $currentRow === null ? $it[$rowKey] : $currentRow;
        } else {
            usort($currentItems, fn($a, $b) => $a[$colKey] <=> $b[$colKey]);
            $lines[] = $expandPreformed($currentItems);
            $currentItems = [$it];
            $currentRow = $it[$rowKey];
        }
    }
    if ($currentItems) {
        usort($currentItems, fn($a, $b) => $a[$colKey] <=> $b[$colKey]);
        $lines[] = $expandPreformed($currentItems);
    }

    // fiecare "linie" e acum un array de item-uri brute (text + pozitie),
    // in ordinea coloanelor - NU le unim euristic, parserul specific decide asta.
    return $lines;
}

/** Concateneaza item-urile unei linii intr-un text lizibil (doar pt. debug/afisare/fallback generic). */
function pdf_lite_line_text(array $lineItems): string {
    $parts = array_map(fn($it) => $it['text'], $lineItems);
    $s = implode(' ', $parts);
    return trim(preg_replace('/\s+/', ' ', $s));
}

function pdf_lite_render_line(array $items, string $colKey = 'x'): string {
    usort($items, fn($a, $b) => $a[$colKey] <=> $b[$colKey]);
    $out = '';
    $lastEnd = null;
    foreach ($items as $it) {
        $text = $it['text'];
        $pos = $it[$colKey];
        if ($lastEnd !== null) {
            $gap = $pos - $lastEnd;
            // spatiu vizibil intre celule de tabel (euristic simplu)
            if ($gap > 3.0) $out .= ' | ';
        }
        $out .= $text;
        // aproximam "latimea" celulei (nu avem metrici reale de font aici)
        $lastEnd = $pos + max(strlen($text) * 4.0, 4.0);
    }
    return trim(preg_replace('/[ \t]+/', ' ', $out));
}
