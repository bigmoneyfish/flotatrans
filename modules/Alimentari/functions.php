<?php

// extrage alimentările unui camion în ordinea corectă
function getFuelRows($conn, $camion_id) {
    return $conn->query("
        SELECT * FROM alimentari_carburant
        WHERE masina_id = $camion_id
        ORDER BY data_alimentare ASC, km_bord ASC
    ");
}

// calculează consum L/100km între alimentări
function calculeazaConsumCarburant($conn, $camion_id) {
    $rows = getFuelRows($conn, $camion_id);

    $consumuri = [];
    $last = null;

    while ($r = $rows->fetch_assoc()) {

        if ($last && $r['km_bord'] > $last['km_bord']) {

            $km = $r['km_bord'] - $last['km_bord'];
            $litri = $last['litri'];

            if ($km > 0 && $litri > 0) {
                $consumuri[] = [
                    'data_start' => $last['data_alimentare'],
                    'data_end'   => $r['data_alimentare'],
                    'km'  => $km,
                    'litri' => $litri,
                    'consum' => round(($litri / $km) * 100, 2)
                ];
            }
        }

        $last = $r;
    }

    return $consumuri;
}

function getAdblueRows($conn, $camion_id) {
    return $conn->query("
        SELECT * FROM alimentari_adblue
        WHERE masina_id = $camion_id
        ORDER BY data_alimentare ASC, km_bord ASC
    ");
}

function calculeazaConsumAdblue($conn, $camion_id) {
    $rows = getAdblueRows($conn, $camion_id);

    $consumuri = [];
    $last = null;

    while ($r = $rows->fetch_assoc()) {

        if ($last && $r['km_bord'] > $last['km_bord']) {

            $km = $r['km_bord'] - $last['km_bord'];
            $litri = $last['litri'];

            if ($km > 0 && $litri > 0) {
                $consumuri[] = [
                    'data_start' => $last['data_alimentare'],
                    'data_end'   => $r['data_alimentare'],
                    'km'  => $km,
                    'litri' => $litri,
                    'consum' => round(($litri / $km) * 100, 2)
                ];
            }
        }

        $last = $r;
    }

    return $consumuri;
}
