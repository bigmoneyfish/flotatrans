<?php

if (!function_exists('tahograf_normalize_name')) {
    function tahograf_normalize_name(string $name): string {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        $map = [
            'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
            'Ă' => 'a', 'Â' => 'a', 'Î' => 'i', 'Ș' => 's', 'Ş' => 's', 'Ț' => 't', 'Ţ' => 't',
        ];
        $name = strtr($name, $map);
        $name = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
        $name = preg_replace('/[^a-z0-9]+/u', ' ', $name);
        $name = preg_replace('/\s+/u', ' ', (string)$name);
        return trim((string)$name);
    }
}

if (!function_exists('tahograf_name_tokens')) {
    function tahograf_name_tokens(string $name): array {
        $norm = tahograf_normalize_name($name);
        if ($norm === '') {
            return [];
        }
        return array_values(array_filter(explode(' ', $norm), static function ($v) {
            return $v !== '';
        }));
    }
}

if (!function_exists('tahograf_sorted_token_key')) {
    function tahograf_sorted_token_key(string $name): string {
        $tokens = tahograf_name_tokens($name);
        sort($tokens, SORT_NATURAL | SORT_FLAG_CASE);
        return implode(' ', $tokens);
    }
}

if (!function_exists('tahograf_update_status_bucket')) {
    function tahograf_update_status_bucket(array &$bucket, array $row): void {
        $activ = (int)($row['activ'] ?? 0);
        $id = (int)($row['id'] ?? 0);

        if (!isset($bucket['matched'])) {
            $bucket = [
                'matched' => true,
                'activ' => $activ,
                'best_id' => $id,
                'source_name' => (string)($row['nume'] ?? ''),
                'has_active' => ($activ === 1),
            ];
            return;
        }

        if ($activ === 1) {
            if (empty($bucket['has_active']) || $id > (int)$bucket['best_id']) {
                $bucket['activ'] = 1;
                $bucket['best_id'] = $id;
                $bucket['source_name'] = (string)($row['nume'] ?? '');
            }
            $bucket['has_active'] = true;
            return;
        }

        if (empty($bucket['has_active']) && $id > (int)$bucket['best_id']) {
            $bucket['activ'] = 0;
            $bucket['best_id'] = $id;
            $bucket['source_name'] = (string)($row['nume'] ?? '');
        }
    }
}

if (!function_exists('tahograf_build_angajati_index')) {
    function tahograf_build_angajati_index(mysqli $conn): array {
        $index = [
            'exact' => [],
            'sorted' => [],
            'rows' => [],
        ];

        $res = $conn->query("SELECT id, nume, activ FROM angajati");
        if (!$res) {
            return $index;
        }

        while ($row = $res->fetch_assoc()) {
            $exactKey = tahograf_normalize_name((string)$row['nume']);
            if ($exactKey === '') {
                continue;
            }

            $sortedKey = tahograf_sorted_token_key((string)$row['nume']);
            $tokens = tahograf_name_tokens((string)$row['nume']);

            if (!isset($index['exact'][$exactKey])) {
                $index['exact'][$exactKey] = [];
            }
            tahograf_update_status_bucket($index['exact'][$exactKey], $row);

            if ($sortedKey !== '') {
                if (!isset($index['sorted'][$sortedKey])) {
                    $index['sorted'][$sortedKey] = [];
                }
                tahograf_update_status_bucket($index['sorted'][$sortedKey], $row);
            }

            $index['rows'][] = [
                'id' => (int)$row['id'],
                'nume' => (string)$row['nume'],
                'activ' => (int)$row['activ'],
                'tokens' => $tokens,
                'token_count' => count($tokens),
            ];
        }

        return $index;
    }
}

if (!function_exists('tahograf_get_angajat_status_for_card')) {
    function tahograf_get_angajat_status_for_card(string $numeSofer, array $index): array {
        $exactKey = tahograf_normalize_name($numeSofer);
        if ($exactKey === '') {
            return ['matched' => false, 'activ' => 1, 'source_name' => null];
        }

        if (isset($index['exact'][$exactKey])) {
            return [
                'matched' => true,
                'activ' => (int)$index['exact'][$exactKey]['activ'],
                'source_name' => $index['exact'][$exactKey]['source_name'] ?? null,
            ];
        }

        $sortedKey = tahograf_sorted_token_key($numeSofer);
        if ($sortedKey !== '' && isset($index['sorted'][$sortedKey])) {
            return [
                'matched' => true,
                'activ' => (int)$index['sorted'][$sortedKey]['activ'],
                'source_name' => $index['sorted'][$sortedKey]['source_name'] ?? null,
            ];
        }

        $tokens = tahograf_name_tokens($numeSofer);
        if (!$tokens) {
            return ['matched' => false, 'activ' => 1, 'source_name' => null];
        }

        $best = null;
        foreach ($index['rows'] as $row) {
            if (empty($row['tokens'])) {
                continue;
            }

            $common = count(array_intersect($tokens, $row['tokens']));
            if ($common <= 0) {
                continue;
            }

            $cardMissing = count(array_diff($tokens, $row['tokens']));
            $empMissing = count(array_diff($row['tokens'], $tokens));
            $isSubsetMatch = ($cardMissing === 0 || $empMissing === 0);

            if (!$isSubsetMatch && $common < 2) {
                continue;
            }

            $score = ($common * 100) - ($cardMissing * 10) - $empMissing;
            if ($best === null || $score > $best['score'] || ($score === $best['score'] && $row['id'] > $best['id'])) {
                $best = [
                    'score' => $score,
                    'id' => (int)$row['id'],
                    'activ' => (int)$row['activ'],
                    'source_name' => (string)$row['nume'],
                ];
            }
        }

        if ($best !== null) {
            return [
                'matched' => true,
                'activ' => (int)$best['activ'],
                'source_name' => $best['source_name'],
            ];
        }

        return ['matched' => false, 'activ' => 1, 'source_name' => null];
    }
}

if (!function_exists('tahograf_sort_cards_with_inactive_last')) {
    function tahograf_sort_cards_with_inactive_last(array &$rows): void {
        usort($rows, static function (array $a, array $b): int {
            $aInactive = ((int)($a['activ_angajat'] ?? 1) === 0) ? 1 : 0;
            $bInactive = ((int)($b['activ_angajat'] ?? 1) === 0) ? 1 : 0;

            if ($aInactive !== $bInactive) {
                return $aInactive <=> $bInactive;
            }

            $aDate = (string)($a['urmatoare_desc'] ?? '9999-12-31');
            $bDate = (string)($b['urmatoare_desc'] ?? '9999-12-31');
            if ($aDate !== $bDate) {
                return strcmp($aDate, $bDate);
            }

            return strcmp((string)($a['nume_sofer'] ?? ''), (string)($b['nume_sofer'] ?? ''));
        });
    }
}
