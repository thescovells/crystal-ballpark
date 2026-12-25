<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';

// Force OPcache to re-read the included file to ensure recent changes are applied.
if (function_exists('opcache_invalidate')) {
    opcache_invalidate(__DIR__ . '/lmsr.php', true);
}

require_once 'lmsr.php';

// Set timezone to match project requirements
date_default_timezone_set('Pacific/Auckland');

header('Content-Type: application/json');

// --- Parameters ---
$market_id = isset($_GET['market_id']) ? (int)$_GET['market_id'] : 0;
$interval = isset($_GET['interval']) ? $_GET['interval'] : 'ALL';

if ($market_id <= 0) {
    echo json_encode(['error' => 'Invalid market ID']);
    exit;
}

// --- Fetch Market and Trade Data ---
$market_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE market_id = ?");
$market_stmt->bind_param("i", $market_id);
$market_stmt->execute();
$market_result = $market_stmt->get_result();
if ($market_result->num_rows === 0) {
    echo json_encode(['error' => 'Market not found']);
    exit;
}
$market = $market_result->fetch_assoc();
$market_stmt->close();

$outcomes = json_decode($market['outcomes'], true);
$invalidated_outcomes = !empty($market['invalidated_outcomes']) ? json_decode($market['invalidated_outcomes'], true) : [];
$b = $market['b_value'];
$num_outcomes = count($outcomes);

$trades_stmt = $conn->prepare("SELECT * FROM prdct_trades WHERE market_id = ? ORDER BY trade_time ASC");
$trades_stmt->bind_param("i", $market_id);
$trades_stmt->execute();
$trades_result = $trades_stmt->get_result();
$trades = [];
while ($row = $trades_result->fetch_assoc()) {
    $trades[] = $row;
}
$trades_stmt->close();

// --- Generate Full, Fine-Grained History ---
$full_history = [];
$shares = array_fill(0, $num_outcomes, 0);

// 1. Add initial state at market creation
$initial_prices = get_current_prices($shares, $b);
$full_history[] = [
    'time' => strtotime($market['created_at']) * 1000, // JS timestamps are in ms
    'prices' => $initial_prices
];

// 2. Process each trade to generate a history point
foreach ($trades as $trade) {
    if ($trade['trade_type'] === 'buy') {
        $shares[$trade['outcome_index']] += $trade['num_shares'];
    } else {
        // For sells, the 'num_shares' is positive, so we subtract.
        $shares[$trade['outcome_index']] -= $trade['num_shares'];
    }
    
    // Note: We do NOT apply invalidation to historical points because we don't know WHEN
    // the invalidation happened. We only apply it to the current state.
    $current_prices = get_current_prices($shares, $b);
    
    $full_history[] = [
        'time' => strtotime($trade['trade_time']) * 1000, // JS timestamps are in ms
        'prices' => $current_prices
    ];
}

// 3. Add a final point for "Now" that includes the invalidation state
// This ensures the graph drops to 0% for invalidated outcomes at the end.
$current_prices_with_invalidation = get_current_prices($shares, $b, $invalidated_outcomes);
$full_history[] = [
    'time' => time() * 1000,
    'prices' => $current_prices_with_invalidation
];

// --- Aggregate Data Based on Interval ---
$aggregated_history = [];
if ($interval === 'ALL' || count($full_history) < 2) {
    $aggregated_history = $full_history;
} else {
    $interval_seconds = 0;
    switch ($interval) {
        case '1H': $interval_seconds = 3600; break;
        case '6H': $interval_seconds = 21600; break;
        case '1D': $interval_seconds = 86400; break;
        default: $interval_seconds = 3600; // Default to 1 hour
    }

    $market_start_time = strtotime($market['created_at']);
    $end_time = time(); // Now

    $current_bucket_start = $market_start_time;
    $history_idx = 0;

    // Always include the very first point
    $aggregated_history[] = $full_history[0];

    while ($current_bucket_start <= $end_time && $history_idx < count($full_history)) {
        $bucket_end = $current_bucket_start + $interval_seconds;
        
        $last_point_in_bucket = null;

        // Find the last history point within the current bucket
        while ($history_idx < count($full_history) && ($full_history[$history_idx]['time'] / 1000) < $bucket_end) {
            $last_point_in_bucket = $full_history[$history_idx];
            $history_idx++;
        }

        if ($last_point_in_bucket) {
            // To avoid duplicate points, only add if it's different from the last one added
            if (end($aggregated_history)['time'] !== $last_point_in_bucket['time']) {
                 $aggregated_history[] = $last_point_in_bucket;
            }
        }
        
        $current_bucket_start = $bucket_end;
    }
    
    // Always include the very last point of the full history
    $last_point = end($full_history);
    if (end($aggregated_history)['time'] !== $last_point['time']) {
        $aggregated_history[] = $last_point;
    }
}


// --- Format for Chart.js ---
$chart_data = [];
foreach ($outcomes as $index => $label) {
    $chart_data[$index] = [
        'label' => htmlspecialchars($label),
        'data' => []
    ];
}

foreach ($aggregated_history as $point) {
    foreach ($point['prices'] as $outcome_index => $price) {
        if (isset($chart_data[$outcome_index])) {
            $chart_data[$outcome_index]['data'][] = [
                'x' => $point['time'],
                'y' => $price * 100 // Convert to percentage
            ];
        }
    }
}

// Output the final data as a numerically indexed array for JS
echo json_encode(array_values($chart_data));
