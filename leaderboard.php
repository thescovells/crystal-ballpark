<?php
require_once 'header.php'; // Includes db_connect.php, lmsr.php, authentication, workspace, navigation

function get_leaderboard_display_name($name, $email) {
    return get_user_display_name($name, $email);
}

// 1. Fetch workspace members and their workspace-scoped wallet balances
$users_stmt = $conn->prepare("
    SELECT u.user_id, u.name, u.email, wm.role, u.created_at, COALESCE(w.balance, ?) as wallet_balance
    FROM prdct_workspace_members wm
    JOIN prdct_users u ON wm.user_id = u.user_id
    LEFT JOIN prdct_wallets w ON u.user_id = w.user_id AND w.workspace_id = ?
    WHERE wm.workspace_id = ?
");
$ws_default_bal = (float)($active_workspace['default_balance'] ?? 1000.00);
$users_stmt->bind_param("dii", $ws_default_bal, $active_workspace_id, $active_workspace_id);
$users_stmt->execute();
$users_res = $users_stmt->get_result();

$users_data = [];
while ($row = $users_res->fetch_assoc()) {
    $uid = (int)$row['user_id'];
    $users_data[$uid] = [
        'user_id' => $uid,
        'name' => $row['name'],
        'email' => $row['email'],
        'role' => $row['role'],
        'created_at' => $row['created_at'],
        'wallet_balance' => (float)$row['wallet_balance'],
        'open_portfolio_value' => 0.0,
        'net_worth' => (float)$row['wallet_balance'],
        'profit' => 0.0,
        'profit_pct' => 0.0,
        'resolved_markets_held' => 0,
        'resolved_markets_won' => 0,
        'accuracy_rate' => null, // null if 0 resolved markets
        'total_predictions' => 0,
        'total_volume' => 0.0
    ];
}
$users_stmt->close();

// 2. Fetch current prices for all open markets in this workspace
$open_m_stmt = $conn->prepare("
    SELECT market_id, outstanding_shares, b_value, invalidated_outcomes 
    FROM prdct_markets 
    WHERE workspace_id = ? AND status = 'open'
");
$open_m_stmt->bind_param("i", $active_workspace_id);
$open_m_stmt->execute();
$open_markets_res = $open_m_stmt->get_result();

$open_market_prices = [];
while ($m = $open_markets_res->fetch_assoc()) {
    $mid = (int)$m['market_id'];
    $shares = json_decode($m['outstanding_shares'], true);
    $b = (int)$m['b_value'];
    $invalidated = !empty($m['invalidated_outcomes']) ? json_decode($m['invalidated_outcomes'], true) : [];
    if (is_array($shares) && $b > 0) {
        $open_market_prices[$mid] = get_current_prices($shares, $b, $invalidated);
    }
}
$open_m_stmt->close();

// 3. Mark open positions to market for each user in this workspace
$open_p_stmt = $conn->prepare("
    SELECT p.user_id, p.market_id, p.outcome_index, p.num_shares 
    FROM prdct_portfolios p 
    JOIN prdct_markets m ON p.market_id = m.market_id 
    WHERE m.workspace_id = ? AND m.status = 'open' AND p.num_shares > 0
");
$open_p_stmt->bind_param("i", $active_workspace_id);
$open_p_stmt->execute();
$open_portfolios_res = $open_p_stmt->get_result();

while ($p = $open_portfolios_res->fetch_assoc()) {
    $uid = (int)$p['user_id'];
    $mid = (int)$p['market_id'];
    $outcome = (int)$p['outcome_index'];
    $shares = (float)$p['num_shares'];

    if (isset($users_data[$uid]) && isset($open_market_prices[$mid][$outcome])) {
        $price = $open_market_prices[$mid][$outcome];
        $users_data[$uid]['open_portfolio_value'] += ($shares * $price);
    }
}
$open_p_stmt->close();

// 4. Calculate resolved market accuracy (win rate) in this workspace
$res_m_stmt = $conn->prepare("
    SELECT market_id, winning_outcome_index 
    FROM prdct_markets 
    WHERE workspace_id = ? AND status = 'resolved' AND winning_outcome_index IS NOT NULL
");
$res_m_stmt->bind_param("i", $active_workspace_id);
$res_m_stmt->execute();
$resolved_markets_res = $res_m_stmt->get_result();

$resolved_markets = [];
while ($rm = $resolved_markets_res->fetch_assoc()) {
    $resolved_markets[(int)$rm['market_id']] = (int)$rm['winning_outcome_index'];
}
$res_m_stmt->close();

if (!empty($resolved_markets)) {
    $market_ids_str = implode(',', array_map('intval', array_keys($resolved_markets)));
    $resolved_portfolios_res = $conn->query("
        SELECT user_id, market_id, outcome_index, SUM(num_shares) as total_shares 
        FROM prdct_portfolios 
        WHERE market_id IN ($market_ids_str) AND num_shares > 0 
        GROUP BY user_id, market_id, outcome_index
    ");

    $user_market_outcomes = [];
    while ($rp = $resolved_portfolios_res->fetch_assoc()) {
        $uid = (int)$rp['user_id'];
        $mid = (int)$rp['market_id'];
        $outcome = (int)$rp['outcome_index'];
        $shares = (float)$rp['total_shares'];

        if ($shares > 0) {
            $user_market_outcomes[$uid][$mid][] = $outcome;
        }
    }

    foreach ($user_market_outcomes as $uid => $markets_held) {
        if (!isset($users_data[$uid])) continue;

        $markets_count = count($markets_held);
        $markets_won = 0;

        foreach ($markets_held as $mid => $outcomes_held) {
            $winning_outcome = $resolved_markets[$mid] ?? null;
            if ($winning_outcome !== null && in_array($winning_outcome, $outcomes_held)) {
                $markets_won++;
            }
        }

        $users_data[$uid]['resolved_markets_held'] = $markets_count;
        $users_data[$uid]['resolved_markets_won'] = $markets_won;
        if ($markets_count > 0) {
            $users_data[$uid]['accuracy_rate'] = ($markets_won / $markets_count) * 100.0;
        }
    }
}

// 5. Query trade statistics (prediction count and volume) scoped to this workspace
$ts_stmt = $conn->prepare("
    SELECT t.user_id, COUNT(*) as total_predictions, COALESCE(SUM(t.trade_cost), 0) as total_volume 
    FROM prdct_trades t
    JOIN prdct_markets m ON t.market_id = m.market_id
    WHERE m.workspace_id = ? AND t.trade_type = 'buy' 
    GROUP BY t.user_id
");
$ts_stmt->bind_param("i", $active_workspace_id);
$ts_stmt->execute();
$trades_stats_res = $ts_stmt->get_result();

while ($ts = $trades_stats_res->fetch_assoc()) {
    $uid = (int)$ts['user_id'];
    if (isset($users_data[$uid])) {
        $users_data[$uid]['total_predictions'] = (int)$ts['total_predictions'];
        $users_data[$uid]['total_volume'] = (float)$ts['total_volume'];
    }
}
$ts_stmt->close();

// 6. Compute final Net Worth and Profit relative to workspace default balance
$starting_baseline = $ws_default_bal;
foreach ($users_data as $uid => &$u) {
    $u['net_worth'] = $u['wallet_balance'] + $u['open_portfolio_value'];
    $u['profit'] = $u['net_worth'] - $starting_baseline;
    $u['profit_pct'] = ($starting_baseline > 0) ? ($u['profit'] / $starting_baseline) * 100.0 : 0.0;
}
unset($u);

// Sort modes
$current_view = isset($_GET['view']) ? $_GET['view'] : 'net_worth';
if (!in_array($current_view, ['net_worth', 'accuracy', 'activity'])) {
    $current_view = 'net_worth';
}

$ranked_users = array_values($users_data);

if ($current_view === 'accuracy') {
    // Sort by accuracy (highest first), then by resolved markets count, then by net worth
    usort($ranked_users, function($a, $b) {
        $acc_a = $a['accuracy_rate'] ?? -1;
        $acc_b = $b['accuracy_rate'] ?? -1;
        if ($acc_a != $acc_b) {
            return ($acc_a < $acc_b) ? 1 : -1;
        }
        if ($a['resolved_markets_won'] != $b['resolved_markets_won']) {
            return ($a['resolved_markets_won'] < $b['resolved_markets_won']) ? 1 : -1;
        }
        return ($a['net_worth'] < $b['net_worth']) ? 1 : -1;
    });
} elseif ($current_view === 'activity') {
    // Sort by total predictions count, then by volume, then net worth
    usort($ranked_users, function($a, $b) {
        if ($a['total_predictions'] != $b['total_predictions']) {
            return ($a['total_predictions'] < $b['total_predictions']) ? 1 : -1;
        }
        if ($a['total_volume'] != $b['total_volume']) {
            return ($a['total_volume'] < $b['total_volume']) ? 1 : -1;
        }
        return ($a['net_worth'] < $b['net_worth']) ? 1 : -1;
    });
} else {
    // Default: Sort by Net Worth (highest first), then by profit
    usort($ranked_users, function($a, $b) {
        if ($a['net_worth'] != $b['net_worth']) {
            return ($a['net_worth'] < $b['net_worth']) ? 1 : -1;
        }
        return ($a['profit'] < $b['profit']) ? 1 : -1;
    });
}

// Find current user's standing
$current_user_rank = null;
$current_user_data = null;
foreach ($ranked_users as $idx => $user_entry) {
    if ($user_entry['user_id'] === $user_id) {
        $current_user_rank = $idx + 1;
        $current_user_data = $user_entry;
        break;
    }
}

// Top 3 Podium entries
$podium_gold = $ranked_users[0] ?? null;
$podium_silver = $ranked_users[1] ?? null;
$podium_bronze = $ranked_users[2] ?? null;
?>

<div class="container mx-auto px-4 py-8 max-w-6xl">
    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
        <div>
            <h1 class="text-3xl font-extrabold text-gray-900 tracking-tight flex items-center gap-2">
                <span>🏆</span> Workplace Forecaster Leaderboard
            </h1>
            <p class="text-sm text-gray-600 mt-1">
                Recognizing top forecasters, forecasting accuracy, and collective insights across the company.
            </p>
        </div>

        <!-- View Switcher Tabs -->
        <div class="inline-flex rounded-xl bg-gray-200 p-1 text-xs font-semibold shadow-inner">
            <a href="leaderboard.php?view=net_worth" class="px-4 py-2 rounded-lg transition-all duration-150 <?php echo $current_view === 'net_worth' ? 'bg-white text-indigo-700 shadow font-bold' : 'text-gray-600 hover:text-gray-900'; ?>">
                💰 Net Worth & Returns
            </a>
            <a href="leaderboard.php?view=accuracy" class="px-4 py-2 rounded-lg transition-all duration-150 <?php echo $current_view === 'accuracy' ? 'bg-white text-indigo-700 shadow font-bold' : 'text-gray-600 hover:text-gray-900'; ?>">
                🎯 Forecasting Accuracy
            </a>
            <a href="leaderboard.php?view=activity" class="px-4 py-2 rounded-lg transition-all duration-150 <?php echo $current_view === 'activity' ? 'bg-white text-indigo-700 shadow font-bold' : 'text-gray-600 hover:text-gray-900'; ?>">
                ⚡ Most Active
            </a>
        </div>
    </div>

    <!-- Personal Standing Callout Card -->
    <?php if ($current_user_data): ?>
        <div class="bg-gradient-to-r from-indigo-900 via-indigo-800 to-purple-900 text-white rounded-2xl p-5 mb-8 shadow-lg flex flex-col md:flex-row justify-between items-center gap-4">
            <div class="flex items-center space-x-4">
                <div class="w-14 h-14 rounded-2xl bg-white/10 backdrop-blur-sm border border-white/20 flex flex-col items-center justify-center font-extrabold">
                    <span class="text-[10px] uppercase tracking-wider text-indigo-200">Rank</span>
                    <span class="text-2xl text-yellow-400 font-mono">#<?php echo $current_user_rank; ?></span>
                </div>
                <div>
                    <h2 class="text-lg font-bold flex items-center gap-2">
                        <span><?php echo get_leaderboard_display_name($current_user_data['name'], $current_user_data['email']); ?></span>
                        <span class="text-xs bg-indigo-500/50 px-2 py-0.5 rounded-full border border-indigo-400/30">Your Standing</span>
                    </h2>
                    <p class="text-xs text-indigo-200 mt-0.5">
                        Compared against <?php echo count($ranked_users); ?> colleagues in active forecasting.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-6 text-center border-t md:border-t-0 md:border-l border-white/20 pt-3 md:pt-0 md:pl-6 w-full md:w-auto">
                <div>
                    <p class="text-[11px] text-indigo-200 uppercase tracking-wider font-semibold">Total Net Worth</p>
                    <p class="text-lg font-bold font-mono text-white mt-0.5"><?php echo number_format($current_user_data['net_worth'], 2); ?> <span class="text-xs text-indigo-300 font-normal">Credits</span></p>
                </div>
                <div>
                    <p class="text-[11px] text-indigo-200 uppercase tracking-wider font-semibold">Net Profit</p>
                    <p class="text-lg font-bold font-mono mt-0.5 <?php echo $current_user_data['profit'] >= 0 ? 'text-emerald-400' : 'text-rose-400'; ?>">
                        <?php echo ($current_user_data['profit'] >= 0 ? '+' : '') . number_format($current_user_data['profit'], 2); ?>
                        <span class="text-[11px] block text-indigo-300 font-normal">(<?php echo ($current_user_data['profit_pct'] >= 0 ? '+' : '') . number_format($current_user_data['profit_pct'], 1); ?>%)</span>
                    </p>
                </div>
                <div>
                    <p class="text-[11px] text-indigo-200 uppercase tracking-wider font-semibold">Win Rate</p>
                    <p class="text-lg font-bold font-mono text-amber-300 mt-0.5">
                        <?php echo $current_user_data['accuracy_rate'] !== null ? number_format($current_user_data['accuracy_rate'], 1) . '%' : 'N/A'; ?>
                        <span class="text-[11px] block text-indigo-300 font-normal"><?php echo $current_user_data['resolved_markets_won']; ?>/<?php echo $current_user_data['resolved_markets_held']; ?> won</span>
                    </p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Top 3 Podium -->
    <?php if (count($ranked_users) >= 3): ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10 items-end">
            <!-- 2nd Place (Silver) -->
            <?php if ($podium_silver): ?>
                <div class="bg-white rounded-2xl p-6 shadow-md border-2 border-slate-200 order-2 md:order-1 text-center relative hover:shadow-lg transition transform hover:-translate-y-1">
                    <div class="absolute -top-4 left-1/2 transform -translate-x-1/2 w-8 h-8 rounded-full bg-slate-300 text-slate-800 font-extrabold flex items-center justify-center text-sm shadow">
                        🥈 2
                    </div>
                    <div class="mt-2 w-16 h-16 mx-auto rounded-full bg-slate-100 border-2 border-slate-300 text-slate-700 font-extrabold flex items-center justify-center text-xl shadow-inner mb-3">
                        <?php echo strtoupper(substr($podium_silver['name'] ?: $podium_silver['email'], 0, 1)); ?>
                    </div>
                    <h3 class="font-bold text-gray-900 text-base leading-snug">
                        <?php echo get_leaderboard_display_name($podium_silver['name'], $podium_silver['email']); ?>
                    </h3>
                    <p class="text-xs text-gray-500 font-mono mt-0.5"><?php echo $podium_silver['total_predictions']; ?> predictions</p>
                    
                    <div class="mt-4 pt-3 border-t border-gray-100 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <span class="text-gray-400 block text-[10px] uppercase font-semibold">Net Worth</span>
                            <span class="font-bold text-gray-900 font-mono"><?php echo number_format($podium_silver['net_worth'], 0); ?> C</span>
                        </div>
                        <div>
                            <span class="text-gray-400 block text-[10px] uppercase font-semibold">Profit</span>
                            <span class="font-bold font-mono <?php echo $podium_silver['profit'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo ($podium_silver['profit'] >= 0 ? '+' : '') . number_format($podium_silver['profit'], 0); ?> C
                            </span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 1st Place (Gold) -->
            <?php if ($podium_gold): ?>
                <div class="bg-gradient-to-b from-amber-50 to-white rounded-2xl p-7 shadow-xl border-2 border-amber-300 order-1 md:order-2 text-center relative hover:shadow-2xl transition transform hover:-translate-y-2">
                    <div class="absolute -top-5 left-1/2 transform -translate-x-1/2 w-10 h-10 rounded-full bg-amber-400 text-amber-950 font-extrabold flex items-center justify-center text-lg shadow-md border-2 border-white">
                        👑
                    </div>
                    <div class="mt-2 w-20 h-20 mx-auto rounded-full bg-amber-100 border-4 border-amber-400 text-amber-900 font-extrabold flex items-center justify-center text-2xl shadow-inner mb-3">
                        <?php echo strtoupper(substr($podium_gold['name'] ?: $podium_gold['email'], 0, 1)); ?>
                    </div>
                    <span class="inline-block bg-amber-200 text-amber-900 text-[10px] font-bold px-2.5 py-0.5 rounded-full uppercase tracking-wider mb-1">
                        Rank #1 Forecaster
                    </span>
                    <h3 class="font-black text-gray-900 text-lg leading-snug">
                        <?php echo get_leaderboard_display_name($podium_gold['name'], $podium_gold['email']); ?>
                    </h3>
                    <p class="text-xs text-gray-500 font-mono mt-0.5"><?php echo $podium_gold['total_predictions']; ?> predictions</p>
                    
                    <div class="mt-5 pt-4 border-t border-amber-200/60 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <span class="text-amber-800/70 block text-[10px] uppercase font-bold">Net Worth</span>
                            <span class="font-extrabold text-gray-900 font-mono text-sm"><?php echo number_format($podium_gold['net_worth'], 2); ?> Credits</span>
                        </div>
                        <div>
                            <span class="text-amber-800/70 block text-[10px] uppercase font-bold">Profit</span>
                            <span class="font-extrabold font-mono text-sm <?php echo $podium_gold['profit'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo ($podium_gold['profit'] >= 0 ? '+' : '') . number_format($podium_gold['profit'], 2); ?> Credits
                            </span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 3rd Place (Bronze) -->
            <?php if ($podium_bronze): ?>
                <div class="bg-white rounded-2xl p-6 shadow-md border-2 border-orange-200 order-3 md:order-3 text-center relative hover:shadow-lg transition transform hover:-translate-y-1">
                    <div class="absolute -top-4 left-1/2 transform -translate-x-1/2 w-8 h-8 rounded-full bg-orange-300 text-orange-950 font-extrabold flex items-center justify-center text-sm shadow">
                        🥉 3
                    </div>
                    <div class="mt-2 w-16 h-16 mx-auto rounded-full bg-orange-50 border-2 border-orange-300 text-orange-800 font-extrabold flex items-center justify-center text-xl shadow-inner mb-3">
                        <?php echo strtoupper(substr($podium_bronze['name'] ?: $podium_bronze['email'], 0, 1)); ?>
                    </div>
                    <h3 class="font-bold text-gray-900 text-base leading-snug">
                        <?php echo get_leaderboard_display_name($podium_bronze['name'], $podium_bronze['email']); ?>
                    </h3>
                    <p class="text-xs text-gray-500 font-mono mt-0.5"><?php echo $podium_bronze['total_predictions']; ?> predictions</p>
                    
                    <div class="mt-4 pt-3 border-t border-gray-100 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <span class="text-gray-400 block text-[10px] uppercase font-semibold">Net Worth</span>
                            <span class="font-bold text-gray-900 font-mono"><?php echo number_format($podium_bronze['net_worth'], 0); ?> C</span>
                        </div>
                        <div>
                            <span class="text-gray-400 block text-[10px] uppercase font-semibold">Profit</span>
                            <span class="font-bold font-mono <?php echo $podium_bronze['profit'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo ($podium_bronze['profit'] >= 0 ? '+' : '') . number_format($podium_bronze['profit'], 0); ?> C
                            </span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Full Leaderboard Table -->
    <div class="bg-white rounded-2xl shadow-md overflow-hidden border border-gray-200 mb-8">
        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 text-base">Full Colleague Rankings</h3>
            <span class="text-xs text-gray-500">Starting allocation: 1,000.00 Credits baseline</span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-gray-500 text-[11px] uppercase tracking-wider font-semibold">
                    <tr>
                        <th scope="col" class="px-6 py-3.5 text-left w-16">Rank</th>
                        <th scope="col" class="px-6 py-3.5 text-left">Forecaster</th>
                        <th scope="col" class="px-6 py-3.5 text-right">Available Cash</th>
                        <th scope="col" class="px-6 py-3.5 text-right">Open Positions</th>
                        <th scope="col" class="px-6 py-3.5 text-right font-bold text-gray-700">Total Net Worth</th>
                        <th scope="col" class="px-6 py-3.5 text-right">Profit / Return</th>
                        <th scope="col" class="px-6 py-3.5 text-center">Accuracy (Wins)</th>
                        <th scope="col" class="px-6 py-3.5 text-center">Trades</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    <?php if (empty($ranked_users)): ?>
                        <tr>
                            <td colspan="8" class="px-6 py-10 text-center text-gray-500">No users found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ranked_users as $idx => $user): 
                            $rank = $idx + 1;
                            $is_current_user = ($user['user_id'] === $user_id);
                            $name = get_leaderboard_display_name($user['name'], $user['email']);
                            $initials = strtoupper(substr($user['name'] ?: $user['email'], 0, 1));
                        ?>
                            <tr class="<?php echo $is_current_user ? 'bg-indigo-50/60 font-semibold' : 'hover:bg-gray-50/80'; ?> transition duration-150">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <?php if ($rank === 1): ?>
                                            <span class="w-7 h-7 rounded-full bg-amber-400 text-amber-950 font-black flex items-center justify-center text-xs shadow-sm">1</span>
                                        <?php elseif ($rank === 2): ?>
                                            <span class="w-7 h-7 rounded-full bg-slate-300 text-slate-800 font-black flex items-center justify-center text-xs shadow-sm">2</span>
                                        <?php elseif ($rank === 3): ?>
                                            <span class="w-7 h-7 rounded-full bg-orange-300 text-orange-950 font-black flex items-center justify-center text-xs shadow-sm">3</span>
                                        <?php else: ?>
                                            <span class="text-gray-400 font-mono font-medium pl-2">#<?php echo $rank; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-indigo-500 to-purple-500 text-white font-bold flex items-center justify-center text-xs">
                                            <?php echo $initials; ?>
                                        </div>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-gray-900"><?php echo $name; ?></span>
                                                <?php if ($is_current_user): ?>
                                                    <span class="bg-indigo-600 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">YOU</span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="text-xs text-gray-400"><?php echo htmlspecialchars($user['email']); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-mono text-xs text-gray-600">
                                    <?php echo number_format($user['wallet_balance'], 2); ?> C
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-mono text-xs text-indigo-600">
                                    <?php echo number_format($user['open_portfolio_value'], 2); ?> C
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-mono text-sm font-bold text-gray-900">
                                    <?php echo number_format($user['net_worth'], 2); ?> Credits
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-mono text-xs">
                                    <span class="<?php echo $user['profit'] >= 0 ? 'text-green-600 font-bold' : 'text-red-600 font-bold'; ?>">
                                        <?php echo ($user['profit'] >= 0 ? '+' : '') . number_format($user['profit'], 2); ?> C
                                    </span>
                                    <span class="text-[11px] text-gray-400 ml-1">
                                        (<?php echo ($user['profit_pct'] >= 0 ? '+' : '') . number_format($user['profit_pct'], 1); ?>%)
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center text-xs">
                                    <?php if ($user['accuracy_rate'] !== null): ?>
                                        <div class="inline-flex flex-col items-center">
                                            <span class="font-bold text-gray-900 font-mono"><?php echo number_format($user['accuracy_rate'], 1); ?>%</span>
                                            <span class="text-[10px] text-gray-400">(<?php echo $user['resolved_markets_won']; ?> of <?php echo $user['resolved_markets_held']; ?> won)</span>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-gray-400 text-xs italic">No resolved bets</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center text-xs font-mono text-gray-600">
                                    <?php echo $user['total_predictions']; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Explanation & Guidance Card -->
    <div class="bg-gray-50 border border-gray-200 rounded-2xl p-6 text-xs text-gray-600 space-y-3">
        <h4 class="font-bold text-gray-800 text-sm flex items-center gap-1.5">
            <span>ℹ️</span> How is the Forecaster Leaderboard Calculated?
        </h4>
        <ul class="list-disc list-inside space-y-1.5 pl-1 leading-relaxed">
            <li><strong>Total Net Worth:</strong> The sum of your unallocated Credits in your wallet plus the live mark-to-market value of any outcome positions you currently hold in open markets.</li>
            <li><strong>Profit / Loss:</strong> Your current Net Worth compared to the starting 1,000.00 Credits baseline granted to every colleague upon account creation.</li>
            <li><strong>Forecasting Accuracy:</strong> Calculated once markets resolve. If you held shares in the winning outcome at resolution, it counts as an accurate forecast win!</li>
            <li><strong>Team Wisdom:</strong> High accuracy and disciplined predictions create clearer company consensus signals for everyone on the team.</li>
        </ul>
    </div>
</div>

<?php require_once 'footer.php'; ?>
