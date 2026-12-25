<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/lmsr.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

$active_workspace_id = cb_get_active_workspace_id($conn, (int)$_SESSION['user_id']);

// --- Parameters ---
$market_id = isset($_GET['market_id']) ? (int)$_GET['market_id'] : 0;
$interval = isset($_GET['interval']) ? $_GET['interval'] : 'ALL';

if ($market_id <= 0) {
    echo json_encode(['error' => 'Invalid market ID']);
    exit;
}

// --- Fetch Market and Trade Data (scoped to active workspace) ---
$market_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE market_id = ? AND workspace_id = ?");
$market_stmt->bind_param("ii", $market_id, $active_workspace_id);
$market_stmt->execute();
$market_result = $market_stmt->get_result();
if ($market_result->num_rows === 0) {
    http_response_code(404);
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
    'time' => strtotime($market['created_at']) * 1000,
    'prices' => $initial_prices
];

// 2. Process each trade to generate a history point
foreach ($trades as $trade) {
    if ($trade['trade_type'] === 'buy') {
        $shares[$trade['outcome_index']] += $trade['num_shares'];
    } else {
        $shares[$trade['outcome_index']] -= $trade['num_shares'];
    }

    $current_prices = get_current_prices($shares, $b);

    $full_history[] = [
        'time' => strtotime($trade['trade_time']) * 1000,
        'prices' => $current_prices
    ];
}

// 3. Final point for "Now" with invalidation state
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
    switch ($interval) {
        case '1H': $interval_seconds = 3600; break;
        case '6H': $interval_seconds = 21600; break;
        case '1D': $interval_seconds = 86400; break;
        default: $interval_seconds = 3600;
    }

    $market_start_time = strtotime($market['created_at']);
    $end_time = time();

    $current_bucket_start = $market_start_time;
    $history_idx = 0;

    $aggregated_history[] = $full_history[0];

    while ($current_bucket_start <= $end_time && $history_idx < count($full_history)) {
        $bucket_end = $current_bucket_start + $interval_seconds;
        $last_point_in_bucket = null;

        while ($history_idx < count($full_history) && ($full_history[$history_idx]['time'] / 1000) < $bucket_end) {
            $last_point_in_bucket = $full_history[$history_idx];
            $history_idx++;
        }

        if ($last_point_in_bucket) {
            if (end($aggregated_history)['time'] !== $last_point_in_bucket['time']) {
                $aggregated_history[] = $last_point_in_bucket;
            }
        }

        $current_bucket_start = $bucket_end;
    }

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
                'y' => $price * 100
            ];
        }
    }
}

echo json_encode(array_values($chart_data));
