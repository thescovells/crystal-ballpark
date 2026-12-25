<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/lmsr.php';

// Ensure reasoning column exists if not present (safe migration helper)
function ensure_trades_reasoning_column($conn) {
    static $checked = false;
    static $has_column = false;
    if ($checked) return $has_column;
    try {
        $res = $conn->query("SHOW COLUMNS FROM `prdct_trades` LIKE 'reasoning'");
        if ($res && $res->num_rows > 0) {
            $has_column = true;
        } else {
            $conn->query("ALTER TABLE `prdct_trades` ADD COLUMN `reasoning` TEXT NULL AFTER `trade_cost`");
            $has_column = true;
        }
    } catch (Exception $e) {
        // Leave $has_column false if error
    }
    $checked = true;
    return $has_column;
}

if (!function_exists('get_user_display_name')) {
    function get_user_display_name($name, $email) {
        $trimmed = trim($name ?? '');
        if (!empty($trimmed)) {
            return htmlspecialchars($trimmed);
        }
        $parts = explode('@', (string)$email);
        return htmlspecialchars(ucwords(str_replace(['.', '_', '-'], ' ', $parts[0] ?? '')));
    }
}

$trade_error = null;
$trade_success = null;

// Handle all POST logic before any HTML output to allow for redirection.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
        header("Location: login.php");
        exit();
    }

    $user_id = (int)$_SESSION['user_id'];
    $market_id = (int)$_GET['id'];
    require_csrf("market.php?id={$market_id}");
    $active_workspace_id = cb_get_active_workspace_id($conn, $user_id);

    $conn->begin_transaction();
    try {
        if (isset($_POST['buy_shares'])) {
            $outcome_index = (int)$_POST['outcome_index'];
            $num_shares = (float)$_POST['num_shares'];

            if ($num_shares <= 0) {
                throw new Exception("Number of shares must be positive.");
            }

            $market_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE market_id = ? AND workspace_id = ? FOR UPDATE");
            $market_stmt->bind_param("ii", $market_id, $active_workspace_id);
            $market_stmt->execute();
            $market_res = $market_stmt->get_result();
            if ($market_res->num_rows === 0) {
                $market_stmt->close();
                throw new Exception("Market not found in this workspace.");
            }
            $market_data = $market_res->fetch_assoc();
            $b = $market_data['b_value'];
            $current_shares = json_decode($market_data['outstanding_shares'], true);
            $invalidated_outcomes = !empty($market_data['invalidated_outcomes']) ? json_decode($market_data['invalidated_outcomes'], true) : [];
            $market_stmt->close();

            if ($market_data['status'] !== 'open') {
                throw new Exception("This market is closed and no longer accepting predictions.");
            }

            if (in_array($outcome_index, $invalidated_outcomes)) {
                throw new Exception("This outcome has been invalidated and can no longer be traded.");
            }

            $wallet_stmt = $conn->prepare("SELECT * FROM prdct_wallets WHERE user_id = ? AND workspace_id = ? FOR UPDATE");
            $wallet_stmt->bind_param("ii", $user_id, $active_workspace_id);
            $wallet_stmt->execute();
            $wallet_res = $wallet_stmt->get_result();
            $wallet = $wallet_res->fetch_assoc();
            $user_balance = $wallet ? (float)$wallet['balance'] : 0.0;
            $wallet_stmt->close();

            $cost_before = calculate_total_cost($current_shares, $b, $invalidated_outcomes);
            $new_shares_list = $current_shares;
            $new_shares_list[$outcome_index] += $num_shares;
            $cost_after = calculate_total_cost($new_shares_list, $b, $invalidated_outcomes);
            $trade_cost = $cost_after - $cost_before;

            if ($user_balance < $trade_cost) {
                throw new Exception("Insufficient credits. Cost: " . number_format($trade_cost, 2) . " Credits, Available: " . number_format($user_balance, 2) . " Credits");
            }

            $update_wallet_stmt = $conn->prepare("UPDATE prdct_wallets SET balance = balance - ? WHERE user_id = ? AND workspace_id = ?");
            $update_wallet_stmt->bind_param("dii", $trade_cost, $user_id, $active_workspace_id);
            $update_wallet_stmt->execute();
            $update_wallet_stmt->close();

            $new_shares_json = json_encode($new_shares_list);
            $update_market_stmt = $conn->prepare("UPDATE prdct_markets SET outstanding_shares = ? WHERE market_id = ? AND workspace_id = ?");
            $update_market_stmt->bind_param("sii", $new_shares_json, $market_id, $active_workspace_id);
            $update_market_stmt->execute();
            $update_market_stmt->close();

            $update_portfolio_stmt = $conn->prepare("INSERT INTO prdct_portfolios (user_id, market_id, outcome_index, num_shares) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE num_shares = num_shares + ?");
            $update_portfolio_stmt->bind_param("iiidi", $user_id, $market_id, $outcome_index, $num_shares, $num_shares);
            $update_portfolio_stmt->execute();
            $update_portfolio_stmt->close();

            // Optional reasoning/thesis for the prediction
            $reasoning = isset($_POST['reasoning']) ? trim($_POST['reasoning']) : '';
            if (strlen($reasoning) > 500) {
                $reasoning = substr($reasoning, 0, 500);
            }
            $has_reasoning_col = ensure_trades_reasoning_column($conn);

            if ($has_reasoning_col && $reasoning !== '') {
                $log_trade_stmt = $conn->prepare("INSERT INTO prdct_trades (user_id, market_id, outcome_index, trade_type, num_shares, trade_cost, reasoning) VALUES (?, ?, ?, 'buy', ?, ?, ?)");
                $log_trade_stmt->bind_param("iiidds", $user_id, $market_id, $outcome_index, $num_shares, $trade_cost, $reasoning);
            } else {
                $log_trade_stmt = $conn->prepare("INSERT INTO prdct_trades (user_id, market_id, outcome_index, trade_type, num_shares, trade_cost) VALUES (?, ?, ?, 'buy', ?, ?)");
                $log_trade_stmt->bind_param("iiidd", $user_id, $market_id, $outcome_index, $num_shares, $trade_cost);
            }
            $log_trade_stmt->execute();
            $log_trade_stmt->close();

            $trade_success = "Successfully invested " . number_format($trade_cost, 2) . " Credits for " . round($num_shares, 2) . " shares in this outcome.";

        } elseif (isset($_POST['sell_shares'])) {
            $outcome_index = (int)$_POST['outcome_index'];
            $num_shares_to_sell = (float)$_POST['num_shares'];

            if ($num_shares_to_sell <= 0) {
                throw new Exception("Number of shares to sell must be greater than zero.");
            }

            $market_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE market_id = ? AND workspace_id = ? FOR UPDATE");
            $market_stmt->bind_param("ii", $market_id, $active_workspace_id);
            $market_stmt->execute();
            $market_res = $market_stmt->get_result();
            if ($market_res->num_rows === 0) {
                $market_stmt->close();
                throw new Exception("Market not found in this workspace.");
            }
            $market_data = $market_res->fetch_assoc();
            $b = $market_data['b_value'];
            $current_shares = json_decode($market_data['outstanding_shares'], true);
            $invalidated_outcomes = !empty($market_data['invalidated_outcomes']) ? json_decode($market_data['invalidated_outcomes'], true) : [];
            $market_stmt->close();

            if ($market_data['status'] !== 'open') {
                throw new Exception("This market is closed and no longer accepting trades.");
            }

            if (in_array($outcome_index, $invalidated_outcomes)) {
                throw new Exception("This outcome has been invalidated and can no longer be traded.");
            }

            $portfolio_stmt = $conn->prepare("SELECT num_shares FROM prdct_portfolios WHERE user_id = ? AND market_id = ? AND outcome_index = ? FOR UPDATE");
            $portfolio_stmt->bind_param("iii", $user_id, $market_id, $outcome_index);
            $portfolio_stmt->execute();
            $portfolio_res = $portfolio_stmt->get_result();
            $portfolio_entry = $portfolio_res->fetch_assoc();
            $portfolio_stmt->close();

            if (!$portfolio_entry || $portfolio_entry['num_shares'] < $num_shares_to_sell) {
                throw new Exception("You do not own enough shares to sell.");
            }

            $cost_before = calculate_total_cost($current_shares, $b, $invalidated_outcomes);
            $new_shares_list = $current_shares;
            $new_shares_list[$outcome_index] -= $num_shares_to_sell;
            $cost_after = calculate_total_cost($new_shares_list, $b, $invalidated_outcomes);
            $trade_cost = $cost_after - $cost_before;
            $payout_amount = -$trade_cost;

            $update_wallet_stmt = $conn->prepare("UPDATE prdct_wallets SET balance = balance + ? WHERE user_id = ? AND workspace_id = ?");
            $update_wallet_stmt->bind_param("dii", $payout_amount, $user_id, $active_workspace_id);
            $update_wallet_stmt->execute();
            $update_wallet_stmt->close();

            $new_shares_json = json_encode($new_shares_list);
            $update_market_stmt = $conn->prepare("UPDATE prdct_markets SET outstanding_shares = ? WHERE market_id = ? AND workspace_id = ?");
            $update_market_stmt->bind_param("sii", $new_shares_json, $market_id, $active_workspace_id);
            $update_market_stmt->execute();
            $update_market_stmt->close();

            $update_portfolio_stmt = $conn->prepare("UPDATE prdct_portfolios SET num_shares = num_shares - ? WHERE user_id = ? AND market_id = ? AND outcome_index = ?");
            $update_portfolio_stmt->bind_param("diii", $num_shares_to_sell, $user_id, $market_id, $outcome_index);
            $update_portfolio_stmt->execute();
            $update_portfolio_stmt->close();

            $delete_portfolio_stmt = $conn->prepare("DELETE FROM prdct_portfolios WHERE user_id = ? AND market_id = ? AND outcome_index = ? AND num_shares <= 0");
            $delete_portfolio_stmt->bind_param("iii", $user_id, $market_id, $outcome_index);
            $delete_portfolio_stmt->execute();
            $delete_portfolio_stmt->close();

            $log_trade_stmt = $conn->prepare("INSERT INTO prdct_trades (user_id, market_id, outcome_index, trade_type, num_shares, trade_cost) VALUES (?, ?, ?, 'sell', ?, ?)");
            $log_trade_stmt->bind_param("iiidd", $user_id, $market_id, $outcome_index, $num_shares_to_sell, $payout_amount);
            $log_trade_stmt->execute();
            $log_trade_stmt->close();

            $trade_success = "Successfully sold " . round($num_shares_to_sell, 2) . " shares for " . number_format($payout_amount, 2) . " Credits.";
        }

        $conn->commit();
        header("Location: market.php?id=$market_id&success=" . urlencode($trade_success) . "&tab=portfolio");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        $trade_error = $e->getMessage();
    }
}

// The header file now handles session start, user authentication, workspace init, and fetching user/wallet data.
require_once 'header.php';

// Fetch market details (scoped to active workspace)
if (!isset($_GET['id'])) {
    die("Market ID is required.");
}
$market_id = (int)$_GET['id'];

$market_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE market_id = ? AND workspace_id = ?");
$market_stmt->bind_param("ii", $market_id, $active_workspace_id);
$market_stmt->execute();
$market_result = $market_stmt->get_result();
if ($market_result->num_rows === 0) {
    die("Market not found in this workspace.");
}
$market = $market_result->fetch_assoc();
$market_stmt->close();

$outcomes = json_decode($market['outcomes'], true);
$outstanding_shares = json_decode($market['outstanding_shares'], true);
$invalidated_outcomes = !empty($market['invalidated_outcomes']) ? json_decode($market['invalidated_outcomes'], true) : [];
$prices = get_current_prices($outstanding_shares, $market['b_value'], $invalidated_outcomes);

// Display success message from URL parameter
if(isset($_GET['success'])){
    $trade_success = $_GET['success'];
}


// Fetch user's current portfolio for this market
$portfolio_stmt = $conn->prepare("SELECT * FROM prdct_portfolios WHERE user_id = ? AND market_id = ?");
$portfolio_stmt->bind_param("ii", $user_id, $market_id);
$portfolio_stmt->execute();
$portfolio_result = $portfolio_stmt->get_result();
$user_portfolio = [];
while ($row = $portfolio_result->fetch_assoc()) {
    $user_portfolio[$row['outcome_index']] = $row;
}
$portfolio_stmt->close();

// Fetch user's buy trades for this market to calculate average cost
$avg_cost_stmt = $conn->prepare("SELECT outcome_index, SUM(trade_cost) as total_spent, SUM(num_shares) as total_shares_bought FROM prdct_trades WHERE user_id = ? AND market_id = ? AND trade_type = 'buy' GROUP BY outcome_index");
$avg_cost_stmt->bind_param("ii", $user_id, $market_id);
$avg_cost_stmt->execute();
$avg_cost_result = $avg_cost_stmt->get_result();
$acquisition_costs = [];
while ($row = $avg_cost_result->fetch_assoc()) {
    $acquisition_costs[$row['outcome_index']] = $row;
}
$avg_cost_stmt->close();

// Fetch market stats
$stats_stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) as trader_count, SUM(num_shares) as total_shares FROM prdct_portfolios WHERE market_id = ? AND num_shares > 0");
$stats_stmt->bind_param("i", $market_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result()->fetch_assoc();
$stats_stmt->close();
$trader_count = $stats_result['trader_count'] ?? 0;
$total_shares_held = $stats_result['total_shares'] ?? 0;

// Fetch market stats per outcome
$outcome_stats_stmt = $conn->prepare("
    SELECT 
        outcome_index, 
        COUNT(DISTINCT user_id) as trader_count, 
        SUM(num_shares) as total_shares 
    FROM prdct_portfolios 
    WHERE market_id = ? AND num_shares > 0 
    GROUP BY outcome_index
");
$outcome_stats_stmt->bind_param("i", $market_id);
$outcome_stats_stmt->execute();
$outcome_stats_result = $outcome_stats_stmt->get_result();
$outcome_stats = [];
while ($row = $outcome_stats_result->fetch_assoc()) {
    $outcome_stats[$row['outcome_index']] = $row;
}
$outcome_stats_stmt->close();

// Fetch user's trade history for this market
$trades_stmt = $conn->prepare("SELECT * FROM prdct_trades WHERE user_id = ? AND market_id = ? ORDER BY trade_time DESC");
$trades_stmt->bind_param("ii", $user_id, $market_id);
$trades_stmt->execute();
$trades_result = $trades_stmt->get_result();
$your_trade_history = [];
while ($row = $trades_result->fetch_assoc()) {
    $your_trade_history[] = $row;
}
$trades_stmt->close();

// --- Market Trades Pagination ---
$trades_per_page = 20;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $trades_per_page;

// Get total number of market trades for pagination
$total_trades_stmt = $conn->prepare("SELECT COUNT(*) as total FROM prdct_trades WHERE market_id = ?");
$total_trades_stmt->bind_param("i", $market_id);
$total_trades_stmt->execute();
$total_trades_result = $total_trades_stmt->get_result();
$total_market_trades = $total_trades_result->fetch_assoc()['total'];
$total_pages = ceil($total_market_trades / $trades_per_page);
$total_trades_stmt->close();

// Fetch all trades for the current market (paginated) with user details
$has_reasoning_col = ensure_trades_reasoning_column($conn);
$market_trades_stmt = $conn->prepare("
    SELECT t.*, u.name as user_name, u.email as user_email 
    FROM prdct_trades t 
    JOIN prdct_users u ON t.user_id = u.user_id 
    WHERE t.market_id = ? 
    ORDER BY t.trade_time DESC 
    LIMIT ? OFFSET ?
");
$market_trades_stmt->bind_param("iii", $market_id, $trades_per_page, $offset);
$market_trades_stmt->execute();
$market_trades_result = $market_trades_stmt->get_result();
$market_trade_history = [];
while ($row = $market_trades_result->fetch_assoc()) {
    $market_trade_history[] = $row;
}
$market_trades_stmt->close();

// Fetch all predictions that include a reasoning thesis for "Team Insights"
$theses = [];
if ($has_reasoning_col) {
    $theses_stmt = $conn->prepare("
        SELECT t.*, u.name as user_name, u.email as user_email 
        FROM prdct_trades t 
        JOIN prdct_users u ON t.user_id = u.user_id 
        WHERE t.market_id = ? AND t.reasoning IS NOT NULL AND TRIM(t.reasoning) != '' 
        ORDER BY t.trade_time DESC
    ");
    $theses_stmt->bind_param("i", $market_id);
    $theses_stmt->execute();
    $theses_result = $theses_stmt->get_result();
    while ($row = $theses_result->fetch_assoc()) {
        $theses[] = $row;
    }
    $theses_stmt->close();
}


// Prepare data for the portfolio chart
$portfolio_for_chart = [];
if (!empty($user_portfolio)) {
    foreach ($user_portfolio as $p) {
        $portfolio_for_chart[] = [
            'label' => htmlspecialchars($outcomes[$p['outcome_index']]),
            'value' => $p['num_shares'] * $prices[$p['outcome_index']]
        ];
    }
}

// Prepare a complete, dense array of shares for JavaScript to prevent simulation errors.
$js_shares = [];
$num_outcomes = count($outcomes);
for ($i = 0; $i < $num_outcomes; $i++) {
    $js_shares[$i] = $outstanding_shares[$i] ?? 0;
}

// Fetch sibling markets in the same category/series (scoped to active workspace)
$sibling_markets = [];
$market_category = trim($market['category'] ?? '');
if (!empty($market_category)) {
    $sib_stmt = $conn->prepare("
        SELECT market_id, market_question, category, outcomes, outstanding_shares, b_value, status, created_at
        FROM prdct_markets
        WHERE workspace_id = ? AND category = ? AND market_id != ? AND status = 'open'
        ORDER BY market_id ASC
        LIMIT 8
    ");
    $sib_stmt->bind_param("isi", $active_workspace_id, $market_category, $market_id);
    $sib_stmt->execute();
    $sib_res = $sib_stmt->get_result();
    while ($sib = $sib_res->fetch_assoc()) {
        $sib_outcomes = json_decode($sib['outcomes'], true) ?: [];
        $sib_shares = json_decode($sib['outstanding_shares'], true) ?: [];
        $sib_prices = get_current_prices($sib_shares, $sib['b_value']);
        
        $sib['outcomes_arr'] = $sib_outcomes;
        $sib['prices_arr'] = $sib_prices;
        $is_binary = (count($sib_outcomes) === 2 && strcasecmp($sib_outcomes[0], 'Yes') === 0 && strcasecmp($sib_outcomes[1], 'No') === 0);
        $sib['is_binary'] = $is_binary;
        $sib['yes_pct'] = $is_binary ? round(($sib_prices[0] ?? 0.5) * 100) : null;
        
        $sibling_markets[] = $sib;
    }
    $sib_stmt->close();
}

// Check if this market belongs to an active tournament in this workspace
$active_market_comp = null;
if (!empty($market_category)) {
    try {
        $mc_stmt = $conn->prepare("SELECT * FROM prdct_competitions WHERE workspace_id = ? AND category = ? AND status = 'active' LIMIT 1");
        $mc_stmt->bind_param("is", $active_workspace_id, $market_category);
        $mc_stmt->execute();
        $row = $mc_stmt->get_result()->fetch_assoc();
        if ($row) {
            $cid = (int)($row['competition_id'] ?? $row['id'] ?? 0);
            $row['competition_id'] = $cid;
            $row['id'] = $cid;
            $row['prize_first'] = $row['prize_first'] ?? $row['prize_1st'] ?? '';
            $row['prize_second'] = $row['prize_second'] ?? $row['prize_2nd'] ?? '';
            $row['prize_third'] = $row['prize_third'] ?? $row['prize_3rd'] ?? '';
            $row['prize_notes'] = $row['prize_notes'] ?? $row['prizes_text'] ?? '';
            $active_market_comp = $row;
        }
        $mc_stmt->close();
    } catch (Exception $e) {}
}

?>
<div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <a href="/crystal-ballpark/" class="text-indigo-600 hover:text-indigo-800 inline-flex items-center text-sm font-medium">
        &larr; Back to all markets
    </a>
    <?php if (!empty($market_category)): ?>
        <a href="index.php?category=<?php echo urlencode($market_category); ?>" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 transition">
            <span>🏷️ Series:</span>
            <span class="underline decoration-indigo-300"><?php echo htmlspecialchars($market_category); ?></span>
            <span class="text-indigo-400">&rarr;</span>
        </a>
    <?php endif; ?>
</div>

<?php if ($active_market_comp): ?>
    <div class="mb-5 bg-gradient-to-r from-amber-500 via-amber-600 to-orange-600 rounded-2xl p-3.5 sm:p-4 text-white shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="text-2xl p-2 rounded-xl bg-white/20">🏆</span>
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-black/20 text-amber-100">Trading Tournament Active</span>
                    <span class="text-xs font-bold text-amber-100 truncate"><?php echo htmlspecialchars($active_market_comp['title']); ?></span>
                </div>
                <p class="text-xs text-white/95 mt-0.5">
                    Trades on this market count towards tournament standings! 
                    <?php if (!empty($active_market_comp['prize_first'])): ?>
                        Top Prize: <strong>🥇 <?php echo htmlspecialchars($active_market_comp['prize_first']); ?></strong>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <a href="competitions.php?id=<?php echo $active_market_comp['competition_id'] ?? $active_market_comp['id']; ?>" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-white text-amber-900 hover:bg-amber-50 shadow-xs transition shrink-0">
            <span>View Standings &rarr;</span>
        </a>
    </div>
<?php endif; ?>

<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 leading-snug"><?php echo htmlspecialchars($market['market_question']); ?></h1>
        <div class="flex flex-wrap items-center gap-2 mt-2 text-xs text-gray-500">
            <?php if (!empty($market_category)): ?>
                <a href="index.php?category=<?php echo urlencode($market_category); ?>" class="inline-flex items-center gap-1 font-semibold text-indigo-600 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md hover:bg-indigo-100">
                    🏷️ <?php echo htmlspecialchars($market_category); ?>
                </a>
                <span>&bull;</span>
            <?php endif; ?>
            <span>Created: <?php echo date("M j, Y, g:i a", strtotime($market['created_at'])); ?></span>
            <span>&bull;</span>
            <span>Liquidity Depth: b=<?php echo $market['b_value']; ?></span>
            <span>&bull;</span>
            <span>Status: <strong class="<?php echo $market['status'] === 'open' ? 'text-green-600' : 'text-amber-600'; ?> uppercase"><?php echo $market['status']; ?></strong></span>
        </div>
    </div>
</div>

<?php if ($trade_success): ?>
    <div class="mb-6 p-4 bg-green-50 border border-green-300 text-green-800 rounded-xl shadow-sm flex items-center justify-between">
        <span><?php echo htmlspecialchars($trade_success); ?></span>
    </div>
<?php endif; ?>
<?php if ($trade_error): ?>
    <div class="mb-6 p-4 bg-red-50 border border-red-300 text-red-800 rounded-xl shadow-sm flex items-center justify-between">
        <span><?php echo htmlspecialchars($trade_error); ?></span>
    </div>
<?php endif; ?>

<?php if ($market['status'] === 'resolved'): ?>
    <div class="bg-amber-50 border-l-4 border-amber-500 text-amber-900 p-6 rounded-xl shadow-md mb-8" role="alert">
        <h3 class="text-xl font-bold mb-2">Market Resolved</h3>
        <p class="text-sm text-amber-700">This market was officially resolved on <?php echo date("F j, Y", strtotime($market['resolution_date'])); ?>.</p>
        <p class="text-lg font-semibold mt-3">Winning Outcome: <span class="text-green-700 bg-green-100 px-3 py-1 rounded-md ml-1"><?php echo htmlspecialchars($outcomes[$market['winning_outcome_index']]); ?></span></p>
        <p class="text-xs text-amber-600 mt-2">All winning shares paid out 1.00 Credit each directly into forecaster balances.</p>
    </div>
<?php else: ?>
    <!-- Top Grid: Left = Consensus & Outcomes, Right = Action Console -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 mb-10 items-start">
        
        <!-- Left: Consensus & Outcomes List -->
        <div class="lg:col-span-7 space-y-6">
            <div class="bg-white p-6 rounded-xl shadow-md">
                <div class="flex justify-between items-center mb-4">
                    <div>
                        <h2 class="text-xl font-bold text-gray-900">Current Market Consensus</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Probabilities reflect the team's aggregated collective forecast.</p>
                    </div>
                </div>

                <div class="space-y-4">
                    <?php foreach ($outcomes as $index => $outcome): 
                        $o_traders = $outcome_stats[$index]['trader_count'] ?? 0;
                        $o_shares = $outcome_stats[$index]['total_shares'] ?? 0;
                        $is_invalid = in_array($index, $invalidated_outcomes);
                        $prob = $prices[$index];
                    ?>
                        <div class="p-4 rounded-xl border <?php echo $is_invalid ? 'bg-gray-100 border-gray-200 opacity-60' : 'bg-gray-50 border-gray-200 hover:border-indigo-300 transition duration-150'; ?>">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-2">
                                <div>
                                    <span class="text-base font-bold <?php echo $is_invalid ? 'text-gray-500 line-through' : 'text-gray-900'; ?>">
                                        <?php echo htmlspecialchars($outcome); ?>
                                    </span>
                                    <?php if (!$is_invalid): ?>
                                        <p class="text-xs text-gray-500 mt-0.5">
                                            Payout: 1 share pays 1.00 Credit if correct
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <div class="flex items-center justify-between sm:justify-end gap-3">
                                    <?php if ($is_invalid): ?>
                                        <span class="text-sm font-bold text-red-600 uppercase">Invalidated</span>
                                    <?php else: ?>
                                        <div class="text-right">
                                            <span class="text-2xl font-black text-indigo-600 font-mono"><?php echo format_percentage($prob); ?></span>
                                        </div>
                                        <button type="button" class="quick-forecast-btn inline-flex items-center px-3.5 py-2 border border-transparent text-xs font-bold rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition" data-outcome-index="<?php echo $index; ?>" data-outcome-name="<?php echo htmlspecialchars($outcome); ?>">
                                            Forecast &rarr;
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if (!$is_invalid): ?>
                                <!-- Probability Bar -->
                                <div class="w-full bg-gray-200 rounded-full h-2 mt-2 overflow-hidden">
                                    <div class="bg-indigo-600 h-2 rounded-full transition-all duration-300" style="width: <?php echo max(2, min(100, round($prob * 100))); ?>%"></div>
                                </div>
                                <div class="flex justify-between items-center mt-2 pt-2 border-t border-gray-100 text-xs text-gray-500">
                                    <span><?php echo $o_traders; ?> forecaster<?php echo $o_traders == 1 ? '' : 's'; ?></span>
                                    <span><?php echo round($o_shares); ?> active shares</span>
                                </div>
                            <?php endif; ?>

                            <?php if ($is_workspace_admin && $market['status'] === 'open' && !$is_invalid): ?>
                                <div class="mt-2 pt-2 border-t border-gray-100 text-right">
                                    <form action="invalidate_outcome.php" method="POST" onsubmit="return confirm('Are you sure you want to invalidate this outcome? This action cannot be undone.');" class="inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="market_id" value="<?php echo $market_id; ?>">
                                        <input type="hidden" name="outcome_index" value="<?php echo $index; ?>">
                                        <button type="submit" class="text-xs text-red-500 hover:text-red-700 font-medium">Admin: Invalidate Outcome</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mt-6 pt-4 border-t border-gray-200 grid grid-cols-2 gap-4 text-center text-xs text-gray-600">
                    <div>
                        <span class="block text-xl font-bold text-gray-800"><?php echo $trader_count; ?></span>
                        <span>Forecasters Active</span>
                    </div>
                    <div>
                        <span class="block text-xl font-bold text-gray-800"><?php echo round($total_shares_held); ?></span>
                        <span>Circulating Shares</span>
                    </div>
                </div>
            </div>

            <?php if (!empty($sibling_markets)): ?>
                <div class="bg-white p-5 rounded-xl shadow-md border border-indigo-100">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <span class="text-base">🏷️</span>
                            <h3 class="text-sm font-bold text-gray-900">More in Series: <span class="text-indigo-600"><?php echo htmlspecialchars($market_category); ?></span></h3>
                        </div>
                        <a href="index.php?category=<?php echo urlencode($market_category); ?>" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 inline-flex items-center gap-1">
                            <span>View series consensus</span>
                            <span>&rarr;</span>
                        </a>
                    </div>
                    <div class="divide-y divide-gray-100">
                        <?php foreach ($sibling_markets as $sm): ?>
                            <div class="py-2.5 flex items-center justify-between gap-3 text-sm hover:bg-gray-50 -mx-2 px-2 rounded-lg transition">
                                <div class="min-w-0 flex-1">
                                    <a href="market.php?id=<?php echo $sm['market_id']; ?>" class="font-medium text-gray-900 hover:text-indigo-600 line-clamp-1 block text-xs md:text-sm">
                                        <?php echo htmlspecialchars($sm['market_question']); ?>
                                    </a>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <?php if ($sm['is_binary'] && $sm['yes_pct'] !== null): ?>
                                        <span class="text-xs font-bold font-mono px-2 py-0.5 rounded-full <?php echo $sm['yes_pct'] >= 50 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <?php echo $sm['yes_pct']; ?>% Yes
                                        </span>
                                    <?php endif; ?>
                                    <a href="market.php?id=<?php echo $sm['market_id']; ?>" class="px-2.5 py-1 text-xs font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-md transition">
                                        Forecast &rarr;
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right: Forecast Action Console -->
        <div class="lg:col-span-5 lg:sticky lg:top-20 space-y-4">
            <div class="bg-white p-6 rounded-xl shadow-md border border-gray-200">
                <!-- Action Tabs (Predict vs Sell) -->
                <div class="flex border-b border-gray-200 mb-4 pb-1">
                    <button type="button" id="tab-btn-buy" class="flex-1 pb-2 text-center text-sm font-bold border-b-2 border-indigo-600 text-indigo-600 focus:outline-none">
                        Make Prediction
                    </button>
                    <button type="button" id="tab-btn-sell" class="flex-1 pb-2 text-center text-sm font-bold border-b-2 border-transparent text-gray-500 hover:text-gray-700 focus:outline-none">
                        Close Position (Sell)
                    </button>
                </div>

                <div class="mb-4 p-3 bg-indigo-50 border border-indigo-100 rounded-lg flex justify-between items-center text-sm">
                    <span class="text-indigo-900 font-medium">Available Balance:</span>
                    <span class="text-base font-bold text-indigo-900 font-mono"><?php echo number_format($current_wallet['balance'], 2); ?> Credits</span>
                </div>

                <!-- Buy / Predict Panel -->
                <div id="action-panel-buy">
                    <form id="buy-form" action="market.php?id=<?php echo $market_id; ?>" method="POST" class="space-y-4">
                        <?php echo csrf_field(); ?>
                        <div>
                            <label for="buy_outcome_index" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Target Outcome</label>
                            <select name="outcome_index" id="buy_outcome_index" class="block w-full pl-3 pr-10 py-2.5 text-sm bg-gray-50 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                <?php foreach ($outcomes as $index => $outcome): ?>
                                    <?php if (!in_array($index, $invalidated_outcomes)): 
                                        $percentage = format_percentage($prices[$index]);
                                    ?>
                                        <option value="<?php echo $index; ?>"><?php echo htmlspecialchars($outcome) . " (" . $percentage . ")"; ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Amount to Invest Input -->
                        <div id="buy_cost_input_container">
                            <label for="buy_cost_amount" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Amount to Invest</label>
                            <div class="relative">
                                <input type="number" name="cost_amount" id="buy_cost_amount" min="0.01" step="any" required class="block w-full rounded-lg border border-gray-300 px-3 py-2.5 text-base font-semibold focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500" placeholder="e.g. 50">
                                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                    <span class="text-xs text-gray-500 font-bold">Credits</span>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Chips -->
                        <div>
                            <div class="flex items-center justify-between text-xs text-gray-500 mb-1.5">
                                <span>Quick Amounts:</span>
                                <a href="#" id="buy-mode-toggle" class="text-indigo-600 hover:text-indigo-800">Or enter shares directly</a>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" class="quick-chip px-3 py-1 text-xs font-semibold bg-gray-100 hover:bg-indigo-100 hover:text-indigo-700 text-gray-700 rounded-md border border-gray-200 transition" data-amount="10">+10</button>
                                <button type="button" class="quick-chip px-3 py-1 text-xs font-semibold bg-gray-100 hover:bg-indigo-100 hover:text-indigo-700 text-gray-700 rounded-md border border-gray-200 transition" data-amount="25">+25</button>
                                <button type="button" class="quick-chip px-3 py-1 text-xs font-semibold bg-gray-100 hover:bg-indigo-100 hover:text-indigo-700 text-gray-700 rounded-md border border-gray-200 transition" data-amount="50">+50</button>
                                <button type="button" class="quick-chip px-3 py-1 text-xs font-semibold bg-gray-100 hover:bg-indigo-100 hover:text-indigo-700 text-gray-700 rounded-md border border-gray-200 transition" data-amount="100">+100</button>
                                <button type="button" class="quick-chip-max px-3 py-1 text-xs font-semibold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-md border border-indigo-200 transition" data-max="<?php echo floor($current_wallet['balance']); ?>">Max</button>
                            </div>
                        </div>

                        <!-- Hidden Shares Input (active when toggled to shares mode) -->
                        <div id="buy_shares_input_container" class="hidden">
                            <label for="buy_num_shares" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Number of Shares</label>
                            <input type="number" name="num_shares" id="buy_num_shares" min="0.0001" step="any" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>

                        <!-- Live Forecast Simulation Summary Card -->
                        <div id="buy_simulation_result" class="p-4 bg-gray-50 border border-gray-200 rounded-xl space-y-2 text-xs hidden">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Total Investment:</span>
                                <span id="buy_sim_cost" class="font-bold text-gray-900 font-mono text-sm">0.00 Credits</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Potential Payout (if right):</span>
                                <span id="buy_sim_payout" class="font-bold text-green-700 font-mono text-sm">0.00 Credits</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Net Profit / Return:</span>
                                <span id="buy_sim_roi" class="font-bold text-green-600 font-mono">+0.0%</span>
                            </div>
                            <div class="border-t border-gray-200 pt-2 flex justify-between items-center">
                                <span class="text-gray-600">Consensus Shift:</span>
                                <span id="buy_sim_slippage" class="font-semibold text-indigo-600">0% &rarr; 0%</span>
                            </div>
                            <div class="flex justify-between items-center text-gray-500 text-[11px]">
                                <span>Avg. Cost / Share:</span>
                                <span id="buy_sim_avg_price" class="font-mono">0.00</span>
                            </div>
                        </div>

                        <!-- Optional Reasoning / Thesis Input -->
                        <div>
                            <label for="trade_reasoning" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                                Forecasting Rationale <span class="text-gray-400 font-normal lowercase">(optional)</span>
                            </label>
                            <textarea name="reasoning" id="trade_reasoning" rows="2" maxlength="500" placeholder="Share why you predict this (e.g. data points, project status, customer feedback)..." class="block w-full rounded-lg border border-gray-300 p-2.5 text-xs text-gray-800 placeholder-gray-400 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 resize-none bg-white"></textarea>
                            <p class="text-[10px] text-gray-400 mt-1">Visible to colleagues in Team Insights to foster shared wisdom.</p>
                        </div>

                        <button type="submit" name="buy_shares" class="w-full py-3 px-4 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150">
                            Confirm Prediction
                        </button>
                    </form>
                </div>

                <!-- Sell Panel -->
                <div id="action-panel-sell" class="hidden">
                    <form action="market.php?id=<?php echo $market_id; ?>" method="POST" class="space-y-4">
                        <?php echo csrf_field(); ?>
                        <div>
                            <label for="sell_outcome_index" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Outcome to Sell</label>
                            <select name="outcome_index" id="sell_outcome_index" class="block w-full pl-3 pr-10 py-2.5 text-sm bg-gray-50 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500">
                                <option value="">-- Select Owned Position --</option>
                                <?php foreach ($outcomes as $index => $outcome): ?>
                                    <?php if (isset($user_portfolio[$index]) && $user_portfolio[$index]['num_shares'] > 0 && !in_array($index, $invalidated_outcomes)): ?>
                                        <option value="<?php echo $index; ?>" data-max-shares="<?php echo $user_portfolio[$index]['num_shares']; ?>"><?php echo htmlspecialchars($outcome); ?> (You hold <?php echo round($user_portfolio[$index]['num_shares'], 2); ?>)</option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="sell_num_shares" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Shares to Sell</label>
                            <input type="number" name="num_shares" id="sell_num_shares" min="0.0001" step="any" required class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-red-500 focus:ring-red-500" placeholder="0">
                        </div>
                        <div id="sell_simulation_result" class="p-4 bg-gray-50 border border-gray-200 rounded-xl space-y-2 text-xs hidden">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Credits to Receive:</span>
                                <span id="sell_sim_payout" class="font-bold text-green-700 font-mono text-sm">0.00 Credits</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Avg. Sale Price:</span>
                                <span id="sell_sim_avg_price" class="font-bold text-gray-700 font-mono">0.00</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Realized Profit:</span>
                                <span id="sell_sim_profit" class="font-bold text-green-600 font-mono">0.00</span>
                            </div>
                        </div>
                        <button type="submit" name="sell_shares" class="w-full py-3 px-4 rounded-xl text-sm font-bold text-white bg-red-600 hover:bg-red-700 shadow-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition duration-150">
                            Sell Shares & Collect Credits
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Tabs: Insights, My Position, and Activity Stream -->
    <div class="bg-white rounded-xl shadow-md p-6 mb-8">
        <div class="border-b border-gray-200 mb-6">
            <ul class="flex flex-wrap -mb-px text-sm font-semibold text-center" id="insightsTab" role="tablist">
                <li class="mr-4" role="presentation">
                    <button class="inline-block py-3 px-2 border-b-2 border-indigo-600 text-indigo-600 focus:outline-none" id="prediction-history-tab" type="button">Prediction History</button>
                </li>
                <li class="mr-4" role="presentation">
                    <button class="inline-block py-3 px-2 border-b-2 border-transparent text-gray-500 hover:text-gray-700 focus:outline-none flex items-center gap-1.5" id="team-insights-tab" type="button">
                        <span>Team Insights</span>
                        <?php if (!empty($theses)): ?>
                            <span class="bg-indigo-100 text-indigo-700 text-[10px] font-bold px-1.5 py-0.5 rounded-full"><?php echo count($theses); ?></span>
                        <?php endif; ?>
                    </button>
                </li>
                <li class="mr-4" role="presentation">
                    <button class="inline-block py-3 px-2 border-b-2 border-transparent text-gray-500 hover:text-gray-700 focus:outline-none" id="portfolio-tab" type="button">My Position & History</button>
                </li>
                <li class="mr-4" role="presentation">
                    <button class="inline-block py-3 px-2 border-b-2 border-transparent text-gray-500 hover:text-gray-700 focus:outline-none" id="market-trades-tab" type="button">Market Activity</button>
                </li>
            </ul>
        </div>

        <div id="insightsTabContent">
            <!-- Prediction History Chart -->
            <div class="p-2" id="prediction-history" role="tabpanel">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <h3 class="text-base font-bold text-gray-800">Consensus Probability Over Time</h3>
                    <div id="interval-selector" class="flex items-center space-x-1 p-1 bg-gray-100 rounded-lg">
                        <button data-interval="1H" class="interval-btn px-3 py-1 text-xs font-medium text-gray-700 rounded-md">1H</button>
                        <button data-interval="6H" class="interval-btn px-3 py-1 text-xs font-medium text-gray-700 rounded-md">6H</button>
                        <button data-interval="1D" class="interval-btn px-3 py-1 text-xs font-medium text-gray-700 rounded-md">1D</button>
                        <button data-interval="ALL" class="interval-btn px-3 py-1 text-xs font-medium text-gray-700 rounded-md bg-white shadow">All</button>
                    </div>
                </div>
                <div id="prediction-chart-container" class="relative h-80">
                    <canvas id="predictionHistoryChart"></canvas>
                    <div id="prediction-loader" class="absolute inset-0 bg-white bg-opacity-75 flex items-center justify-center hidden">
                        <div class="text-center">
                            <svg class="animate-spin h-8 w-8 text-indigo-600 mx-auto" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <p class="mt-2 text-xs font-semibold text-gray-600">Loading chart data...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Team Insights & Theses Panel -->
            <div class="hidden p-2" id="team-insights" role="tabpanel">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-gray-800">Team Theses & Insights</h3>
                        <p class="text-xs text-gray-500">Real-world context and reasoning shared by colleagues who predicted on this question.</p>
                    </div>
                </div>

                <?php if (empty($theses)): ?>
                    <div class="text-center py-10 bg-gray-50 rounded-xl border border-dashed border-gray-200">
                        <span class="text-3xl">💡</span>
                        <h4 class="mt-2 text-sm font-bold text-gray-700">No theses shared yet</h4>
                        <p class="text-xs text-gray-500 max-w-sm mx-auto mt-1">
                            Be the first to share your reasoning! When placing a prediction in the Forecast Console, add a brief note to explain your viewpoint to the team.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php foreach ($theses as $thesis): 
                            $outcome_name = htmlspecialchars($outcomes[$thesis['outcome_index']] ?? 'Outcome #' . $thesis['outcome_index']);
                            $colleague_name = get_user_display_name($thesis['user_name'], $thesis['user_email']);
                            $initials = strtoupper(substr($thesis['user_name'] ?: $thesis['user_email'], 0, 1));
                        ?>
                            <div class="p-4 rounded-xl border border-gray-200 bg-gray-50 hover:bg-white transition-colors duration-150 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-2 pb-2 border-b border-gray-200">
                                        <div class="flex items-center space-x-2">
                                            <div class="w-7 h-7 rounded-full bg-gradient-to-tr from-indigo-500 to-purple-600 text-white font-bold flex items-center justify-center text-xs shadow-sm">
                                                <?php echo $initials; ?>
                                            </div>
                                            <div>
                                                <p class="font-semibold text-gray-900 text-xs leading-tight"><?php echo $colleague_name; ?></p>
                                                <p class="text-[10px] text-gray-400 font-mono"><?php echo date("M j, g:i a", strtotime($thesis['trade_time'])); ?></p>
                                            </div>
                                        </div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            Predicted: <?php echo $outcome_name; ?>
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-700 bg-white p-3 rounded-lg border border-gray-100 leading-relaxed font-normal">
                                        &ldquo;<?php echo nl2br(htmlspecialchars($thesis['reasoning'])); ?>&rdquo;
                                    </div>
                                </div>
                                <div class="mt-2 text-[10px] text-gray-400 font-mono text-right">
                                    Invested <?php echo number_format($thesis['trade_cost'], 2); ?> Credits (<?php echo round($thesis['num_shares'], 2); ?> shares)
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Portfolio & User Trades -->
            <div class="hidden p-2" id="portfolio" role="tabpanel">
                <h3 class="text-base font-bold text-gray-800 mb-4">Your Position in this Market</h3>
                <?php if (!empty($user_portfolio)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-center mb-8">
                        <div class="relative h-64">
                            <canvas id="portfolioChart"></canvas>
                        </div>
                        <div class="space-y-3">
                            <?php 
                            $total_value = 0;
                            $total_acquired_for = 0;
                            foreach ($user_portfolio as $p): 
                                $current_value = $p['num_shares'] * $prices[$p['outcome_index']];
                                $total_value += $current_value;

                                $acquired_for = 0;
                                if (isset($acquisition_costs[$p['outcome_index']])) {
                                    $avg_cost_data = $acquisition_costs[$p['outcome_index']];
                                    if ($avg_cost_data['total_shares_bought'] > 0) {
                                        $avg_price = $avg_cost_data['total_spent'] / $avg_cost_data['total_shares_bought'];
                                        $acquired_for = $p['num_shares'] * $avg_price;
                                        $total_acquired_for += $acquired_for;
                                    }
                                }
                            ?>
                                <div class="border rounded-lg p-3 bg-gray-50 flex justify-between items-center">
                                    <div>
                                        <p class="font-bold text-sm text-gray-900"><?php echo htmlspecialchars($outcomes[$p['outcome_index']]); ?></p>
                                        <p class="text-xs text-gray-500"><?php echo round($p['num_shares'], 2); ?> shares</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-bold text-sm text-indigo-600"><?php echo number_format($current_value, 2); ?> Credits</p>
                                        <p class="text-xs text-gray-500">Acquired for: <?php echo number_format($acquired_for, 2); ?> Credits</p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <div class="pt-3 border-t flex justify-between items-center font-bold text-sm">
                                <span>Total Position Value:</span>
                                <span class="text-indigo-700"><?php echo number_format($total_value, 2); ?> Credits</span>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-sm text-gray-500 mb-6">You do not currently own any shares in this market.</p>
                <?php endif; ?>

                <h4 class="text-sm font-bold text-gray-800 mb-3 pt-4 border-t">Your Trade History</h4>
                <div class="space-y-2">
                    <?php if (empty($your_trade_history)): ?>
                        <p class="text-xs text-gray-500">You have not executed any trades in this market yet.</p>
                    <?php else: ?>
                        <?php foreach ($your_trade_history as $trade): ?>
                            <div class="border rounded-lg p-3 flex justify-between items-center text-xs">
                                <div>
                                    <span class="font-bold uppercase px-2 py-0.5 rounded mr-2 <?php echo $trade['trade_type'] === 'buy' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                                        <?php echo $trade['trade_type'] === 'buy' ? 'Prediction' : 'Sale'; ?>
                                    </span>
                                    <span class="font-semibold text-gray-800"><?php echo htmlspecialchars($outcomes[$trade['outcome_index']]); ?></span>
                                    <span class="text-gray-500 ml-2"><?php echo round($trade['num_shares'], 2); ?> shares</span>
                                </div>
                                <div class="text-right">
                                    <span class="font-semibold text-gray-900 font-mono"><?php echo number_format($trade['trade_cost'], 2); ?> Credits</span>
                                    <span class="text-gray-400 ml-2"><?php echo date("M j, g:i a", strtotime($trade['trade_time'])); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Market Activity Stream -->
            <div class="hidden p-2" id="market-trades" role="tabpanel">
                <h3 class="text-base font-bold text-gray-800 mb-4">All Activity for this Market</h3>
                <div class="space-y-2">
                    <?php if (empty($market_trade_history)): ?>
                        <p class="text-xs text-gray-500">No predictions recorded yet.</p>
                    <?php else: ?>
                        <?php foreach ($market_trade_history as $trade): 
                            $trade_user_name = get_user_display_name($trade['user_name'] ?? '', $trade['user_email'] ?? '');
                            $trade_initials = strtoupper(substr($trade['user_name'] ?? $trade['user_email'] ?? 'U', 0, 1));
                        ?>
                            <div class="border border-gray-200 rounded-xl p-3.5 bg-gray-50 text-xs space-y-2">
                                <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-1.5">
                                    <div class="flex items-center space-x-2 flex-wrap gap-y-1">
                                        <div class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 font-bold flex items-center justify-center text-[11px]">
                                            <?php echo $trade_initials; ?>
                                        </div>
                                        <span class="font-semibold text-gray-900"><?php echo $trade_user_name; ?></span>
                                        <span class="font-bold uppercase px-2 py-0.5 rounded text-[10px] <?php echo $trade['trade_type'] === 'buy' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                                            <?php echo $trade['trade_type'] === 'buy' ? 'Prediction' : 'Sale'; ?>
                                        </span>
                                        <span class="font-semibold text-gray-800"><?php echo htmlspecialchars($outcomes[$trade['outcome_index']]); ?></span>
                                        <span class="text-gray-500 text-[11px]">(<?php echo round($trade['num_shares'], 2); ?> shares)</span>
                                    </div>
                                    <div class="text-right sm:text-right text-[11px]">
                                        <span class="font-semibold text-gray-900 font-mono"><?php echo number_format($trade['trade_cost'], 2); ?> Credits</span>
                                        <span class="text-gray-400 ml-2"><?php echo date("M j, g:i a", strtotime($trade['trade_time'])); ?></span>
                                    </div>
                                </div>
                                <?php if (!empty($trade['reasoning'])): ?>
                                    <div class="pl-8 text-gray-700 bg-white p-2.5 rounded-lg border border-gray-200 text-xs italic">
                                        <span class="not-italic font-semibold text-indigo-600 mr-1">💬 Rationale:</span>
                                        &ldquo;<?php echo nl2br(htmlspecialchars($trade['reasoning'])); ?>&rdquo;
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="mt-6 flex justify-between items-center text-xs">
                        <div>
                            <?php if ($current_page > 1): ?>
                                <a href="?id=<?php echo $market_id; ?>&tab=market-trades&page=<?php echo $current_page - 1; ?>" class="px-3 py-1.5 bg-gray-200 rounded-lg hover:bg-gray-300 font-medium">&larr; Previous</a>
                            <?php endif; ?>
                        </div>
                        <div class="text-gray-600">
                            Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>
                        </div>
                        <div>
                            <?php if ($current_page < $total_pages): ?>
                                <a href="?id=<?php echo $market_id; ?>&tab=market-trades&page=<?php echo $current_page + 1; ?>" class="px-3 py-1.5 bg-gray-200 rounded-lg hover:bg-gray-300 font-medium">Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($is_workspace_admin): ?>
<div class="mt-8 mb-10 space-y-6">
    <?php if ($market['status'] === 'open'): ?>
    <div class="bg-white p-6 rounded-xl shadow-md border-2 border-red-300">
        <h3 class="text-lg font-bold mb-2 text-red-700">Admin: Resolve Market</h3>
        <p class="text-xs text-gray-600 mb-4">Selecting the winning outcome pays 1.00 Credit per share to winning position holders. This action is irreversible.</p>
        <form action="resolve_market.php" method="POST" onsubmit="return confirm('Are you sure you want to resolve this market? This will distribute payouts immediately.');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="market_id" value="<?php echo $market_id; ?>">
            <div class="mb-4">
                <label for="winning_outcome_index" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Official Winning Outcome</label>
                <select name="winning_outcome_index" id="winning_outcome_index" class="block w-full pl-3 pr-10 py-2.5 text-sm border-gray-300 rounded-lg focus:ring-red-500 focus:border-red-500 bg-gray-50">
                    <?php foreach ($outcomes as $index => $outcome): ?>
                        <option value="<?php echo $index; ?>"><?php echo htmlspecialchars($outcome); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" name="resolve_market" class="w-full py-2.5 px-4 rounded-xl text-sm font-bold text-white bg-red-600 hover:bg-red-700 shadow focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition duration-150">
                Resolve Market & Distribute Payouts
            </button>
        </form>
    </div>
    <?php endif; ?>

    <div class="bg-gray-50 p-6 rounded-xl border border-dashed border-red-300">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h4 class="text-sm font-bold text-red-800">Admin Danger Zone: Delete Market</h4>
                <p class="text-xs text-gray-600 mt-1">
                    Permanently deletes this market. If forecasters have placed predictions, all credits spent will be automatically refunded back to their wallets.
                </p>
            </div>
            <form action="delete_market.php" method="POST" onsubmit="return confirm('WARNING: Are you sure you want to permanently delete this market? If bets were made, forecasters will be refunded their credits. This cannot be undone.');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="market_id" value="<?php echo $market_id; ?>">
                <button type="submit" name="delete_market" class="px-4 py-2.5 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg transition shadow-sm whitespace-nowrap">
                    🗑️ Delete Market
                </button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Confirmation Modal -->
<div id="buy-confirmation-modal" class="fixed z-50 inset-0 overflow-y-auto hidden" aria-labelledby="modal-title" role="dialog" aria-modal="true">
  <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
    <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true"></div>
    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
    <div class="inline-block align-bottom bg-white rounded-xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
      <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
        <div class="sm:flex sm:items-start">
          <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-indigo-100 sm:mx-0 sm:h-10 sm:w-10">
            <svg class="h-6 w-6 text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
          </div>
          <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
            <h3 class="text-lg leading-6 font-bold text-gray-900" id="modal-title">Confirm Prediction Impact</h3>
            <div class="mt-2">
              <p class="text-xs text-gray-500">Because your order is large relative to market liquidity, price per share adjusts as your order fills. Review order details below:</p>
              <div class="mt-4 space-y-2 text-xs bg-gray-50 p-3 rounded-lg border border-gray-200">
                  <div class="flex justify-between">
                      <span class="text-gray-600">Current Share Price:</span>
                      <span id="modal_current_price" class="font-mono text-gray-900 font-semibold"></span>
                  </div>
                  <div class="flex justify-between">
                      <span class="text-gray-600">Effective Avg. Price:</span>
                      <span id="modal_avg_price" class="font-mono text-gray-900 font-semibold"></span>
                  </div>
                  <div class="flex justify-between">
                      <span class="text-gray-600">Consensus Impact:</span>
                      <span id="modal_slippage" class="font-mono font-bold text-indigo-600"></span>
                  </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
        <button type="button" id="confirm-buy-btn" class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none sm:w-auto">
          Confirm Prediction
        </button>
        <button type="button" id="cancel-buy-btn" class="mt-2 sm:mt-0 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none sm:w-auto">
          Cancel
        </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Core Data
    const market_id = <?php echo $market_id; ?>;
    const b_value = <?php echo $market['b_value']; ?>;
    const outstanding_shares = <?php echo json_encode($js_shares); ?>;
    const acquisition_costs = <?php echo json_encode($acquisition_costs); ?>;
    const portfolioData = <?php echo json_encode($portfolio_for_chart); ?>;
    const invalidated_outcomes = <?php echo json_encode($invalidated_outcomes); ?>;

    // 2. State & Chart Instances
    let portfolioChartInstance = null;
    let predictionHistoryChartInstance = null;
    let currentInterval = 'ALL';
    let isPredictionChartLoaded = false;
    let buyMode = 'cost'; // 'cost' (Credits) or 'shares'

    // 3. Numerically Stable LMSR Functions (Log-Sum-Exp Trick)
    function calculateTotalCost(shares, b, invalidated) {
        let maxScaled = -Infinity;
        const validScaled = [];
        for (let i = 0; i < shares.length; i++) {
            if (!invalidated.includes(i)) {
                const scaled = shares[i] / b;
                validScaled.push(scaled);
                if (scaled > maxScaled) maxScaled = scaled;
            }
        }
        if (maxScaled === -Infinity) return 0;
        let sumOfExps = 0;
        for (let i = 0; i < validScaled.length; i++) {
            sumOfExps += Math.exp(validScaled[i] - maxScaled);
        }
        if (sumOfExps <= 0) return 0;
        return b * (maxScaled + Math.log(sumOfExps));
    }

    function getCurrentPrices(shares, b, invalidated) {
        const numOutcomes = shares.length;
        let maxScaled = -Infinity;
        const scaledShares = [];
        const validIndices = [];
        for (let i = 0; i < numOutcomes; i++) {
            if (!invalidated.includes(i)) {
                validIndices.push(i);
                const scaled = shares[i] / b;
                scaledShares[i] = scaled;
                if (scaled > maxScaled) maxScaled = scaled;
            }
        }
        if (maxScaled === -Infinity) return Array(numOutcomes).fill(0);
        let sumOfExps = 0;
        for (let i = 0; i < validIndices.length; i++) {
            sumOfExps += Math.exp(scaledShares[validIndices[i]] - maxScaled);
        }
        if (sumOfExps === 0) return Array(numOutcomes).fill(0);
        const prices = Array(numOutcomes).fill(0);
        for (let i = 0; i < numOutcomes; i++) {
            if (!invalidated.includes(i)) {
                prices[i] = Math.exp(scaledShares[i] - maxScaled) / sumOfExps;
            }
        }
        return prices;
    }

    function calculateSharesForCost(targetCost, outcomeIndex, initialShares, b, invalidated) {
        if (targetCost <= 0) return 0;

        let low = 0;
        let high = Math.max(1e7, targetCost / 0.0001);
        const costBefore = calculateTotalCost(initialShares, b, invalidated);

        for (let i = 0; i < 100; i++) {
            const mid = (low + high) / 2;
            if (mid === low || mid === high) break;

            const tempShares = [...initialShares];
            tempShares[outcomeIndex] += mid;
            const costAfter = calculateTotalCost(tempShares, b, invalidated);
            const estimatedCost = costAfter - costBefore;

            if (estimatedCost < targetCost) {
                low = mid;
            } else {
                high = mid;
            }
        }
        return low;
    }

    // 4. Action Console Panel Elements
    const tabBtnBuy = document.getElementById('tab-btn-buy');
    const tabBtnSell = document.getElementById('tab-btn-sell');
    const actionPanelBuy = document.getElementById('action-panel-buy');
    const actionPanelSell = document.getElementById('action-panel-sell');

    if (tabBtnBuy && tabBtnSell) {
        tabBtnBuy.addEventListener('click', () => {
            tabBtnBuy.classList.add('border-indigo-600', 'text-indigo-600');
            tabBtnBuy.classList.remove('border-transparent', 'text-gray-500');
            tabBtnSell.classList.remove('border-indigo-600', 'text-indigo-600');
            tabBtnSell.classList.add('border-transparent', 'text-gray-500');
            actionPanelBuy.classList.remove('hidden');
            actionPanelSell.classList.add('hidden');
        });

        tabBtnSell.addEventListener('click', () => {
            tabBtnSell.classList.add('border-indigo-600', 'text-indigo-600');
            tabBtnSell.classList.remove('border-transparent', 'text-gray-500');
            tabBtnBuy.classList.remove('border-indigo-600', 'text-indigo-600');
            tabBtnBuy.classList.add('border-transparent', 'text-gray-500');
            actionPanelSell.classList.remove('hidden');
            actionPanelBuy.classList.add('hidden');
        });
    }

    // 5. Buy / Prediction Form Controls & Simulation
    const buyOutcomeIndexEl = document.getElementById('buy_outcome_index');
    const buyNumSharesEl = document.getElementById('buy_num_shares');
    const buyCostAmountEl = document.getElementById('buy_cost_amount');
    const buyCostInputContainer = document.getElementById('buy_cost_input_container');
    const buySharesInputContainer = document.getElementById('buy_shares_input_container');
    const buyModeToggle = document.getElementById('buy-mode-toggle');

    const buySimulationResultEl = document.getElementById('buy_simulation_result');
    const buySimCostEl = document.getElementById('buy_sim_cost');
    const buySimPayoutEl = document.getElementById('buy_sim_payout');
    const buySimRoiEl = document.getElementById('buy_sim_roi');
    const buySimSlippageEl = document.getElementById('buy_sim_slippage');
    const buySimAvgPriceEl = document.getElementById('buy_sim_avg_price');

    function updateBuySimulation() {
        if (!buyOutcomeIndexEl || !buyNumSharesEl || !buySimulationResultEl) return;
        const outcomeIndex = parseInt(buyOutcomeIndexEl.value);
        const numShares = parseFloat(buyNumSharesEl.value);

        if (isNaN(outcomeIndex) || invalidated_outcomes.includes(outcomeIndex) || isNaN(numShares) || numShares <= 0) {
            buySimulationResultEl.classList.add('hidden');
            return;
        }

        const costBefore = calculateTotalCost(outstanding_shares, b_value, invalidated_outcomes);
        const newShares = [...outstanding_shares];
        newShares[outcomeIndex] += numShares;
        const costAfter = calculateTotalCost(newShares, b_value, invalidated_outcomes);
        const tradeCost = costAfter - costBefore;
        const potentialPayout = numShares * 1.0;
        const profit = potentialPayout - tradeCost;

        const currentPrices = getCurrentPrices(outstanding_shares, b_value, invalidated_outcomes);
        const newPrices = getCurrentPrices(newShares, b_value, invalidated_outcomes);
        const currentProb = currentPrices[outcomeIndex] || 0;
        const newProb = newPrices[outcomeIndex] || 0;
        const probShift = (newProb - currentProb) * 100;
        const avgPrice = numShares > 0 ? tradeCost / numShares : currentProb;

        buySimCostEl.textContent = `${tradeCost.toFixed(2)} Credits`;
        buySimPayoutEl.textContent = `${potentialPayout.toFixed(2)} Credits`;
        buySimAvgPriceEl.textContent = `${avgPrice.toFixed(4)} Credits`;

        const roi = tradeCost > 0 ? (profit / tradeCost) * 100 : 0;
        buySimRoiEl.textContent = `+${profit.toFixed(2)} Credits (${roi >= 0 ? '+' : ''}${roi.toFixed(1)}% ROI)`;

        buySimSlippageEl.textContent = `${(currentProb * 100).toFixed(1)}% → ${(newProb * 100).toFixed(1)}% (${probShift >= 0 ? '+' : ''}${probShift.toFixed(1)}%)`;

        buySimulationResultEl.classList.remove('hidden');
    }

    function syncBuyInputs() {
        if (!buyOutcomeIndexEl) return;
        const outcomeIndex = parseInt(buyOutcomeIndexEl.value);
        if (isNaN(outcomeIndex) || invalidated_outcomes.includes(outcomeIndex)) {
            if (buySimulationResultEl) buySimulationResultEl.classList.add('hidden');
            return;
        }

        if (buyMode === 'cost') {
            const cost = parseFloat(buyCostAmountEl.value);
            if (isNaN(cost) || cost <= 0) {
                if (buyNumSharesEl) buyNumSharesEl.value = '';
                if (buySimulationResultEl) buySimulationResultEl.classList.add('hidden');
                return;
            }
            const shares = calculateSharesForCost(cost, outcomeIndex, outstanding_shares, b_value, invalidated_outcomes);
            if (buyNumSharesEl) {
                buyNumSharesEl.value = shares.toFixed(4);
            }
        } else {
            const shares = parseFloat(buyNumSharesEl.value);
            if (isNaN(shares) || shares <= 0) {
                if (buySimulationResultEl) buySimulationResultEl.classList.add('hidden');
                return;
            }
        }
        updateBuySimulation();
    }

    // Outcome Predict Buttons in Left Column ("Forecast ->")
    document.querySelectorAll('.quick-forecast-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const outcomeIndex = this.dataset.outcomeIndex;
            if (buyOutcomeIndexEl) {
                buyOutcomeIndexEl.value = outcomeIndex;
            }
            if (tabBtnBuy && actionPanelBuy && actionPanelSell) {
                tabBtnBuy.classList.add('border-indigo-600', 'text-indigo-600');
                tabBtnBuy.classList.remove('border-transparent', 'text-gray-500');
                tabBtnSell.classList.remove('border-indigo-600', 'text-indigo-600');
                tabBtnSell.classList.add('border-transparent', 'text-gray-500');
                actionPanelBuy.classList.remove('hidden');
                actionPanelSell.classList.add('hidden');
            }
            syncBuyInputs();
            if (buyCostAmountEl) {
                buyCostAmountEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                buyCostAmountEl.focus();
            }
        });
    });

    // Quick Chip Buttons (+10, +25, +50, +100)
    document.querySelectorAll('.quick-chip').forEach(btn => {
        btn.addEventListener('click', function() {
            const addAmount = parseFloat(this.dataset.amount);
            const currentVal = parseFloat(buyCostAmountEl.value) || 0;
            buyCostAmountEl.value = (currentVal + addAmount).toFixed(2);
            syncBuyInputs();
        });
    });

    // Max Button
    const maxBtn = document.querySelector('.quick-chip-max');
    if (maxBtn) {
        maxBtn.addEventListener('click', function() {
            const maxVal = parseFloat(this.dataset.max) || 0;
            buyCostAmountEl.value = maxVal.toFixed(2);
            syncBuyInputs();
        });
    }

    if (buyCostAmountEl) {
        buyCostAmountEl.addEventListener('input', syncBuyInputs);
    }
    if (buyNumSharesEl) {
        buyNumSharesEl.addEventListener('input', syncBuyInputs);
    }
    if (buyOutcomeIndexEl) {
        buyOutcomeIndexEl.addEventListener('change', syncBuyInputs);
    }

    if (buyModeToggle) {
        buyModeToggle.addEventListener('click', function(e) {
            e.preventDefault();
            if (buyMode === 'shares') {
                buyMode = 'cost';
                if (buySharesInputContainer) buySharesInputContainer.classList.add('hidden');
                if (buyCostInputContainer) buyCostInputContainer.classList.remove('hidden');
                buyModeToggle.textContent = 'Or enter shares directly';
                if (buyCostAmountEl) buyCostAmountEl.focus();
            } else {
                buyMode = 'shares';
                if (buyCostInputContainer) buyCostInputContainer.classList.add('hidden');
                if (buySharesInputContainer) buySharesInputContainer.classList.remove('hidden');
                buyModeToggle.textContent = 'Or enter amount in Credits';
                if (buyNumSharesEl) buyNumSharesEl.focus();
            }
            syncBuyInputs();
        });
    }

    // 6. Sell Logic
    const sellOutcomeIndexEl = document.getElementById('sell_outcome_index');
    const sellNumSharesEl = document.getElementById('sell_num_shares');
    const sellSimulationResultEl = document.getElementById('sell_simulation_result');
    const sellSimPayoutEl = document.getElementById('sell_sim_payout');
    const sellSimAvgPriceEl = document.getElementById('sell_sim_avg_price');
    const sellSimProfitEl = document.getElementById('sell_sim_profit');

    function updateSellSimulation() {
        if (!sellOutcomeIndexEl || !sellNumSharesEl || !sellSimulationResultEl) return;
        const selectedOption = sellOutcomeIndexEl.options[sellOutcomeIndexEl.selectedIndex];
        if (!selectedOption || !selectedOption.value) {
            sellSimulationResultEl.classList.add('hidden');
            return;
        }

        const outcomeIndex = parseInt(selectedOption.value);
        if (invalidated_outcomes.includes(outcomeIndex)) {
            sellSimulationResultEl.classList.add('hidden');
            return;
        }

        let numShares = parseFloat(sellNumSharesEl.value);
        const maxShares = parseFloat(selectedOption.getAttribute('data-max-shares'));

        if (isNaN(numShares) || numShares <= 0) {
            sellSimulationResultEl.classList.add('hidden');
            return;
        }

        if (numShares > maxShares) {
            numShares = maxShares;
            sellNumSharesEl.value = numShares;
        }

        const costBefore = calculateTotalCost(outstanding_shares, b_value, invalidated_outcomes);
        const newShares = [...outstanding_shares];
        newShares[outcomeIndex] -= numShares;
        const costAfter = calculateTotalCost(newShares, b_value, invalidated_outcomes);
        const payout = costBefore - costAfter;
        const avgSalePrice = numShares > 0 ? payout / numShares : 0;

        sellSimPayoutEl.textContent = `${payout.toFixed(2)} Credits`;
        sellSimAvgPriceEl.textContent = `${avgSalePrice.toFixed(4)} Credits`;

        if (acquisition_costs && acquisition_costs[outcomeIndex]) {
            const acq = acquisition_costs[outcomeIndex];
            const avgAcqPrice = acq.total_shares_bought > 0 ? acq.total_spent / acq.total_shares_bought : 0;
            const profit = (avgSalePrice - avgAcqPrice) * numShares;
            sellSimProfitEl.textContent = `${profit >= 0 ? '+' : ''}${profit.toFixed(2)} Credits`;
            if (profit < 0) {
                sellSimProfitEl.classList.remove('text-green-600');
                sellSimProfitEl.classList.add('text-red-600');
            } else {
                sellSimProfitEl.classList.remove('text-red-600');
                sellSimProfitEl.classList.add('text-green-600');
            }
        } else {
            sellSimProfitEl.textContent = 'N/A';
        }

        sellSimulationResultEl.classList.remove('hidden');
    }

    if (sellOutcomeIndexEl) sellOutcomeIndexEl.addEventListener('change', updateSellSimulation);
    if (sellNumSharesEl) sellNumSharesEl.addEventListener('input', updateSellSimulation);

    // 7. Confirmation Modal & Form Submit
    const buyForm = document.getElementById('buy-form');
    const confirmModal = document.getElementById('buy-confirmation-modal');
    const confirmBuyBtn = document.getElementById('confirm-buy-btn');
    const cancelBuyBtn = document.getElementById('cancel-buy-btn');
    const modalCurrentPrice = document.getElementById('modal_current_price');
    const modalAvgPrice = document.getElementById('modal_avg_price');
    const modalSlippage = document.getElementById('modal_slippage');

    if (buyForm) {
        buyForm.addEventListener('submit', function(e) {
            e.preventDefault();

            // Ensure shares are calculated before submit
            syncBuyInputs();

            const outcomeIndex = parseInt(buyOutcomeIndexEl.value);
            const numShares = parseFloat(buyNumSharesEl.value);

            if (isNaN(outcomeIndex) || invalidated_outcomes.includes(outcomeIndex) || isNaN(numShares) || numShares <= 0) {
                buyForm.submit();
                return;
            }

            const submitForm = () => {
                if (!buyForm.querySelector('input[name="buy_shares"]')) {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'buy_shares';
                    hiddenInput.value = '1';
                    buyForm.appendChild(hiddenInput);
                }
                buyForm.submit();
            };

            const currentPrices = getCurrentPrices(outstanding_shares, b_value, invalidated_outcomes);
            const currentPrice = currentPrices[outcomeIndex] || 0;

            const costBefore = calculateTotalCost(outstanding_shares, b_value, invalidated_outcomes);
            const newShares = [...outstanding_shares];
            newShares[outcomeIndex] += numShares;
            const costAfter = calculateTotalCost(newShares, b_value, invalidated_outcomes);
            const tradeCost = costAfter - costBefore;
            const averagePrice = tradeCost / numShares;

            const slippagePercent = currentPrice > 0 ? ((averagePrice - currentPrice) / currentPrice) * 100 : 0;

            // Show impact modal if market impact is large (> 5% shift)
            if (slippagePercent > 5 && numShares > 5) {
                modalCurrentPrice.textContent = `${(currentPrice * 100).toFixed(1)}% (${currentPrice.toFixed(4)} Credits)`;
                modalAvgPrice.textContent = `${(averagePrice * 100).toFixed(1)}% (${averagePrice.toFixed(4)} Credits)`;
                modalSlippage.textContent = `+${slippagePercent.toFixed(1)}%`;

                confirmModal.classList.remove('hidden');

                confirmBuyBtn.onclick = function() {
                    submitForm();
                };
                cancelBuyBtn.onclick = function() {
                    confirmModal.classList.add('hidden');
                };
            } else {
                submitForm();
            }
        });
    }

    // 8. Chart Drawing Functions
    function drawPortfolioChart() {
        const canvas = document.getElementById('portfolioChart');
        if (!canvas || portfolioChartInstance) return;
        const ctx = canvas.getContext('2d');
        portfolioChartInstance = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: portfolioData.map(p => p.label),
                datasets: [{
                    label: 'Current Value (Credits)',
                    data: portfolioData.map(p => p.value),
                    backgroundColor: ['#4F46E5', '#DB2777', '#10B981', '#F59E0B', '#8B5CF6', '#EF4444'],
                    borderColor: '#fff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top' },
                    title: { display: true, text: 'Position Distribution' },
                    tooltip: {
                        callbacks: {
                            label: (context) => `${context.label}: ${context.parsed.toFixed(2)} Credits`
                        }
                    }
                }
            }
        });
    }

    const intervalSelector = document.getElementById('interval-selector');
    const loader = document.getElementById('prediction-loader');

    function fetchAndDrawPredictionChart(interval) {
        currentInterval = interval;
        if (loader) loader.classList.remove('hidden');

        if (intervalSelector) {
            intervalSelector.querySelectorAll('.interval-btn').forEach(btn => {
                if (btn.dataset.interval === interval) {
                    btn.classList.add('bg-white', 'shadow');
                    btn.classList.remove('text-gray-700');
                } else {
                    btn.classList.remove('bg-white', 'shadow');
                    btn.classList.add('text-gray-700');
                }
            });
        }

        fetch(`get_prediction_history.php?market_id=${market_id}&interval=${interval}&t=${new Date().getTime()}`)
            .then(response => response.json())
            .then(data => {
                drawPredictionHistoryChart(data);
                if (loader) loader.classList.add('hidden');
            })
            .catch(error => {
                console.error('Error fetching prediction history:', error);
                if (loader) loader.classList.add('hidden');
            });
    }

    function drawPredictionHistoryChart(historyData) {
        const canvas = document.getElementById('predictionHistoryChart');
        if (!canvas) return;
        if (predictionHistoryChartInstance) {
            predictionHistoryChartInstance.destroy();
        }
        const ctx = canvas.getContext('2d');
        const chartColors = ['#4F46E5', '#DB2777', '#10B981', '#F59E0B', '#8B5CF6', '#EF4444'];

        const datasets = historyData.map((outcomeData, index) => ({
            label: outcomeData.label,
            data: outcomeData.data,
            borderColor: chartColors[index % chartColors.length],
            backgroundColor: chartColors[index % chartColors.length] + '33',
            tension: 0.1,
            fill: false,
            pointRadius: 2,
            pointHoverRadius: 5
        }));

        predictionHistoryChartInstance = new Chart(ctx, {
            type: 'line',
            data: { datasets: datasets },
            options: {
                responsive: true, maintainAspectRatio: false,
                scales: {
                    x: {
                        type: 'time',
                        time: {
                            unit: 'day',
                            tooltipFormat: 'MMM d, yyyy h:mm a',
                            displayFormats: { hour: 'hA', day: 'MMM d', month: 'MMM yyyy' }
                        },
                        title: { display: true, text: 'Date' }
                    },
                    y: {
                        beginAtZero: true,
                        max: 100,
                        title: { display: true, text: 'Consensus Likelihood' },
                        ticks: {
                            callback: (value) => value + '%'
                        }
                    }
                },
                plugins: {
                    legend: { position: 'top' },
                    title: { display: false },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: (context) => `${context.dataset.label}: ${context.parsed.y.toFixed(2)}%`
                        }
                    }
                },
                interaction: { mode: 'nearest', axis: 'x', intersect: false }
            }
        });
    }

    if (intervalSelector) {
        intervalSelector.addEventListener('click', function(e) {
            if (e.target.classList.contains('interval-btn')) {
                const interval = e.target.dataset.interval;
                if (interval !== currentInterval) {
                    fetchAndDrawPredictionChart(interval);
                }
            }
        });
    }

    // 9. Bottom Insights Tab Switching
    const predictionHistoryTab = { trigger: document.getElementById('prediction-history-tab'), content: document.getElementById('prediction-history') };
    const teamInsightsTab = { trigger: document.getElementById('team-insights-tab'), content: document.getElementById('team-insights') };
    const portfolioTab = { trigger: document.getElementById('portfolio-tab'), content: document.getElementById('portfolio') };
    const marketTradesTab = { trigger: document.getElementById('market-trades-tab'), content: document.getElementById('market-trades') };
    const insightTabs = [predictionHistoryTab, teamInsightsTab, portfolioTab, marketTradesTab];

    function switchInsightTab(activeTab) {
        insightTabs.forEach(tab => {
            if (!tab.trigger || !tab.content) return;
            if (tab.trigger === activeTab.trigger) {
                tab.trigger.classList.add('border-indigo-600', 'text-indigo-600');
                tab.trigger.classList.remove('border-transparent', 'text-gray-500');
                tab.content.classList.remove('hidden');
                
                if (tab.content.id === 'portfolio' && portfolioData.length > 0) {
                    drawPortfolioChart();
                }
                if (tab.content.id === 'prediction-history' && !isPredictionChartLoaded) {
                    fetchAndDrawPredictionChart(currentInterval);
                    isPredictionChartLoaded = true;
                }
            } else {
                tab.trigger.classList.remove('border-indigo-600', 'text-indigo-600');
                tab.trigger.classList.add('border-transparent', 'text-gray-500');
                tab.content.classList.add('hidden');
            }
        });
    }

    insightTabs.forEach(tab => {
        if (tab.trigger) {
            tab.trigger.addEventListener('click', () => switchInsightTab(tab));
        }
    });

    // 10. Initial Page State & Execution
    const urlParams = new URLSearchParams(window.location.search);
    const requestedTab = urlParams.get('tab');
    if (requestedTab === 'team-insights' && teamInsightsTab.trigger) {
        switchInsightTab(teamInsightsTab);
    } else if (requestedTab === 'portfolio' && portfolioTab.trigger) {
        switchInsightTab(portfolioTab);
    } else if (requestedTab === 'market-trades' && marketTradesTab.trigger) {
        switchInsightTab(marketTradesTab);
    } else if (predictionHistoryTab.trigger) {
        switchInsightTab(predictionHistoryTab);
    }

    // Initial check in case cost or shares are already filled
    syncBuyInputs();
});
</script>
<?php require_once 'footer.php'; ?>