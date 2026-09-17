<?php

// ========================================
// FUNCTIE UNIVERSALA DE AMORTIZARE COSTURI
// ========================================

function calculeaza_amortizare($inceput, $sfarsit, $cost_total, $filter_start, $filter_end) 
{
    if (!$inceput || !$sfarsit || $cost_total <= 0) {
        return 0;
    }

    $inceput_ts = strtotime($inceput);
    $sfarsit_ts = strtotime($sfarsit);
    $filter_start_ts = strtotime($filter_start);
    $filter_end_ts = strtotime($filter_end);

    if (!$inceput_ts || !$sfarsit_ts || !$filter_start_ts || !$filter_end_ts) {
        return 0;
    }

    // Perioada TOTALA de amortizare
    $total_days = ($sfarsit_ts - $inceput_ts) / 86400;

    if ($total_days <= 0) {
        return 0;
    }

    // Intersectia perioadei cu filtrul dashboard-ului
    $start_overlap = max($inceput_ts, $filter_start_ts);
    $end_overlap = min($sfarsit_ts, $filter_end_ts);

    // Fara suprapunere
    if ($start_overlap > $end_overlap) {
        return 0;
    }

    $overlap_days = ($end_overlap - $start_overlap) / 86400;

    // Calculam valoarea reala pentru perioada selectata
    return round($cost_total * ($overlap_days / $total_days), 2);
}
