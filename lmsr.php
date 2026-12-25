<?php
// LMSR algorithm functions from the functional specification.

/**
 * Calculates the total cost C(q) for a given market state using the log-sum-exp trick for numerical stability.
 * It ignores outcomes that have been marked as invalid.
 * Formula: C = b * (max_scaled_q + ln(sum(e^(qi/b - max_scaled_q))))
 *
 * @param array $shares_list An array of the number of outstanding shares for each outcome (q_i).
 * @param int $b The liquidity parameter.
 * @param array $invalidated_outcomes An array of indices for outcomes that are no longer valid.
 * @return float The total cost for the current market state.
 */
function calculate_total_cost($shares_list, $b, $invalidated_outcomes = []) {
    $valid_scaled_shares = [];
    $max_scaled_share = -INF;

    foreach ($shares_list as $index => $q) {
        if (!in_array($index, $invalidated_outcomes)) {
            $scaled_q = $q / $b;
            $valid_scaled_shares[$index] = $scaled_q;
            if ($scaled_q > $max_scaled_share) {
                $max_scaled_share = $scaled_q;
            }
        }
    }

    if ($max_scaled_share === -INF) { // This means all outcomes were invalidated
        return 0;
    }

    $sum_of_exponentials = 0;
    foreach ($valid_scaled_shares as $scaled_q) {
        $sum_of_exponentials += exp($scaled_q - $max_scaled_share);
    }

    if ($sum_of_exponentials <= 0) {
        return 0;
    }

    return $b * ($max_scaled_share + log($sum_of_exponentials));
}


/**
 * Calculates the current price p_i for all outcomes using a numerically stable method.
 * It sets the price of invalid outcomes to 0 and normalizes the rest.
 * Formula: p_i = e^(qi/b - max_scaled_q) / sum(e^(qj/b - max_scaled_q)) for valid j
 *
 * @param array $shares_list An array of the number of outstanding shares for each outcome (q_i).
 * @param int $b The liquidity parameter.
 * @param array $invalidated_outcomes An array of indices for outcomes that are no longer valid.
 * @return array An array of the current prices for each outcome.
 */
function get_current_prices($shares_list, $b, $invalidated_outcomes = []) {
    $prices = [];
    $num_outcomes = count($shares_list);
    
    $scaled_shares = [];
    $max_scaled_share = -INF;
    $valid_indices = [];

    for ($i = 0; $i < $num_outcomes; $i++) {
        if (!in_array($i, $invalidated_outcomes)) {
            $valid_indices[] = $i;
            $scaled_q = $shares_list[$i] / $b;
            $scaled_shares[$i] = $scaled_q;
            if ($scaled_q > $max_scaled_share) {
                $max_scaled_share = $scaled_q;
            }
        }
    }

    if ($max_scaled_share === -INF) { // All outcomes invalidated
        return array_fill(0, $num_outcomes, 0);
    }

    $sum_of_exponentials = 0;
    foreach ($valid_indices as $index) {
        $sum_of_exponentials += exp($scaled_shares[$index] - $max_scaled_share);
    }

    if ($sum_of_exponentials == 0) {
        return array_fill(0, $num_outcomes, 0);
    }

    for ($i = 0; $i < $num_outcomes; $i++) {
        if (in_array($i, $invalidated_outcomes)) {
            $prices[$i] = 0;
        } else {
            $prices[$i] = exp($scaled_shares[$i] - $max_scaled_share) / $sum_of_exponentials;
        }
    }
    return $prices;
}


function format_percentage($price, $decimals = 1) {
    $percentage = $price * 100;
    $threshold = 1 / pow(10, $decimals); // e.g., 0.1 for 1 decimal
    if ($percentage > 0 && $percentage < $threshold) {
        return '&lt;' . $threshold . '%';
    }
    return round($percentage, $decimals) . '%';
}

function format_currency($value) {
    if (abs($value) > 0 && abs($value) < 0.01) {
        return number_format($value, 4) . ' Credits';
    }
    return number_format($value, 2) . ' Credits';
}

?>
