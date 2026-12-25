<?php
require_once 'header.php'; // Includes db_connect.php, lmsr.php, session, workspace, navigation

// 1. Fetch all competitions in the active workspace
$all_competitions = [];
$comp_query_error = null;
try {
    $comps_stmt = $conn->prepare("
        SELECT * FROM prdct_competitions 
        WHERE workspace_id = ?
        ORDER BY 
            CASE 
                WHEN status = 'active' THEN 1 
                WHEN status = 'completed' THEN 2 
                ELSE 3 
            END,
            created_at DESC
    ");
    if ($comps_stmt) {
        $comps_stmt->bind_param("i", $active_workspace_id);
        $comps_stmt->execute();
        $comps_res = $comps_stmt->get_result();

        $cat_counts = [];
        try {
            $mc_stmt = $conn->prepare("SELECT category, COUNT(*) as total, SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_count FROM prdct_markets WHERE workspace_id = ? AND category IS NOT NULL AND category != '' GROUP BY category");
            if ($mc_stmt) {
                $mc_stmt->bind_param("i", $active_workspace_id);
                $mc_stmt->execute();
                $mc_res = $mc_stmt->get_result();
                while ($mc = $mc_res->fetch_assoc()) {
                    $cat_counts[$mc['category']] = $mc;
                }
                $mc_stmt->close();
            }
        } catch (Exception $e) {}

        while ($row = $comps_res->fetch_assoc()) {
            $cid = (int)($row['competition_id'] ?? $row['id'] ?? 0);
            $row['competition_id'] = $cid;
            $row['id'] = $cid;
            $row['prize_first'] = $row['prize_first'] ?? $row['prize_1st'] ?? '';
            $row['prize_second'] = $row['prize_second'] ?? $row['prize_2nd'] ?? '';
            $row['prize_third'] = $row['prize_third'] ?? $row['prize_3rd'] ?? '';
            $row['prize_notes'] = $row['prize_notes'] ?? $row['prizes_text'] ?? '';
            
            $cat = $row['category'] ?? '';
            $row['total_series_markets'] = $cat_counts[$cat]['total'] ?? 0;
            $row['open_series_markets'] = $cat_counts[$cat]['open_count'] ?? 0;
            
            $all_competitions[] = $row;
        }
        $comps_stmt->close();
    } else {
        $comp_query_error = $conn->error;
    }
} catch (Exception $e) {
    $comp_query_error = $e->getMessage();
}

// Determine active selected competition
$selected_comp_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$current_comp = null;

if ($selected_comp_id > 0) {
    foreach ($all_competitions as $c) {
        $cid = (int)($c['competition_id'] ?? $c['id'] ?? 0);
        if ($cid === $selected_comp_id) {
            $current_comp = $c;
            break;
        }
    }
}

if (!$current_comp && !empty($all_competitions)) {
    // Default to the first active competition, or the first overall
    foreach ($all_competitions as $c) {
        if ($c['status'] === 'active') {
            $current_comp = $c;
            break;
        }
    }
    if (!$current_comp) {
        $current_comp = $all_competitions[0];
    }
    $selected_comp_id = (int)($current_comp['competition_id'] ?? $current_comp['id'] ?? 0);
}

// 2. If a competition is selected, calculate leaderboard and standings
$participants = [];
$series_markets = [];
$user_standing = null;

if ($current_comp) {
    $cat = $current_comp['category'];
    $starts_at = $current_comp['starts_at'];
    $ends_at = $current_comp['ends_at'];
    $min_wager = (float)$current_comp['min_wager_credits'];
    $min_markets = (int)$current_comp['min_markets_count'];

    // Fetch all markets in this series (scoped to active workspace)
    $markets_stmt = $conn->prepare("
        SELECT market_id, market_question, outcomes, outstanding_shares, b_value, status, winning_outcome_index, invalidated_outcomes, created_at, category
        FROM prdct_markets
        WHERE workspace_id = ? AND category = ?
        ORDER BY CASE WHEN status = 'open' THEN 1 ELSE 2 END, created_at DESC
    ");
    $markets_stmt->bind_param("is", $active_workspace_id, $cat);
    $markets_stmt->execute();
    $markets_res = $markets_stmt->get_result();

    $market_prices = [];
    $market_data_map = [];

    while ($m = $markets_res->fetch_assoc()) {
        $mid = (int)$m['market_id'];
        $series_markets[] = $m;
        $market_data_map[$mid] = $m;

        $shares = json_decode($m['outstanding_shares'], true) ?: [];
        $b = (int)$m['b_value'];
        $invalidated = !empty($m['invalidated_outcomes']) ? json_decode($m['invalidated_outcomes'], true) : [];

        if ($m['status'] === 'open' && is_array($shares) && $b > 0) {
            $market_prices[$mid] = get_current_prices($shares, $b, $invalidated);
        }
    }
    $markets_stmt->close();

    // Fetch all trades in this series within competition window (scoped to active workspace)
    $trades_sql = "
        SELECT t.user_id, u.name as user_name, u.email as user_email, COALESCE(wm.role, 'member') as user_role,
               t.market_id, t.outcome_index, t.num_shares, t.trade_type, t.trade_cost, t.trade_time
        FROM prdct_trades t
        JOIN prdct_markets m ON t.market_id = m.market_id
        JOIN prdct_users u ON t.user_id = u.user_id
        LEFT JOIN prdct_workspace_members wm ON wm.user_id = u.user_id AND wm.workspace_id = m.workspace_id
        WHERE m.workspace_id = ?
          AND m.category = ?
          AND t.trade_time >= ?
    ";
    if (!empty($ends_at) && $current_comp['status'] !== 'active') {
        $trades_sql .= " AND t.trade_time <= ?";
        $trades_stmt = $conn->prepare($trades_sql);
        $trades_stmt->bind_param("isss", $active_workspace_id, $cat, $starts_at, $ends_at);
    } else {
        $trades_stmt = $conn->prepare($trades_sql);
        $trades_stmt->bind_param("iss", $active_workspace_id, $cat, $starts_at);
    }
    $trades_stmt->execute();
    $trades_res = $trades_stmt->get_result();

    $user_trades_cost = [];
    $user_trades_rev = [];
    $user_shares = []; // [user_id][market_id][outcome_index] => net shares bought during comp
    $user_markets_traded = []; // [user_id][market_id] => count
    $user_info = [];

    while ($tr = $trades_res->fetch_assoc()) {
        $uid = (int)$tr['user_id'];
        $mid = (int)$tr['market_id'];
        $outcome = (int)$tr['outcome_index'];
        $type = $tr['trade_type'];
        $cost = (float)$tr['trade_cost'];
        $shares = (float)$tr['num_shares'];

        if (!isset($user_info[$uid])) {
            $user_info[$uid] = [
                'user_id' => $uid,
                'name' => $tr['user_name'],
                'email' => $tr['user_email'],
                'role' => $tr['user_role']
            ];
            $user_trades_cost[$uid] = 0.0;
            $user_trades_rev[$uid] = 0.0;
            $user_shares[$uid] = [];
            $user_markets_traded[$uid] = [];
        }

        $user_markets_traded[$uid][$mid] = true;

        if ($type === 'buy') {
            $user_trades_cost[$uid] += $cost;
            $user_shares[$uid][$mid][$outcome] = ($user_shares[$uid][$mid][$outcome] ?? 0.0) + $shares;
        } else {
            $user_trades_rev[$uid] += $cost;
            $user_shares[$uid][$mid][$outcome] = ($user_shares[$uid][$mid][$outcome] ?? 0.0) - $shares;
        }
    }
    $trades_stmt->close();

    // Calculate open position values and resolved payouts
    foreach ($user_info as $uid => $info) {
        $open_val = 0.0;
        $resolved_payout = 0.0;

        if (isset($user_shares[$uid])) {
            foreach ($user_shares[$uid] as $mid => $outcomes) {
                if (!isset($market_data_map[$mid])) continue;
                $m = $market_data_map[$mid];

                foreach ($outcomes as $outcome => $shares_held) {
                    if ($shares_held <= 0.0001) continue;

                    if ($m['status'] === 'open') {
                        $price = $market_prices[$mid][$outcome] ?? 0.0;
                        $open_val += ($shares_held * $price);
                    } elseif ($m['status'] === 'resolved' && $m['winning_outcome_index'] !== null) {
                        if ((int)$m['winning_outcome_index'] === (int)$outcome) {
                            $resolved_payout += ($shares_held * 1.00);
                        }
                    }
                }
            }
        }

        $bought = $user_trades_cost[$uid] ?? 0.0;
        $sold = $user_trades_rev[$uid] ?? 0.0;
        $net_gain = ($sold + $resolved_payout + $open_val) - $bought;
        $roi_pct = ($bought > 0) ? ($net_gain / $bought) * 100.0 : 0.0;
        $mkts_count = count($user_markets_traded[$uid] ?? []);
        $is_qualified = ($bought >= $min_wager) && ($mkts_count >= $min_markets);

        $participants[$uid] = [
            'user_id' => $uid,
            'name' => $info['name'],
            'email' => $info['email'],
            'role' => $info['role'],
            'total_wagered' => $bought,
            'total_sold' => $sold,
            'open_value' => $open_val,
            'resolved_payout' => $resolved_payout,
            'net_gain' => $net_gain,
            'roi_pct' => $roi_pct,
            'markets_count' => $mkts_count,
            'is_qualified' => $is_qualified,
            'rank' => null
        ];
    }

    // Separate qualified and unqualified participants
    $qualified = [];
    $unqualified = [];

    foreach ($participants as $p) {
        if ($p['is_qualified']) {
            $qualified[] = $p;
        } else {
            $unqualified[] = $p;
        }
    }

    // Sort qualified by Net Gain descending, then by total wagered
    usort($qualified, function($a, $b) {
        if (abs($a['net_gain'] - $b['net_gain']) > 0.001) {
            return ($a['net_gain'] < $b['net_gain']) ? 1 : -1;
        }
        return ($a['total_wagered'] < $b['total_wagered']) ? 1 : -1;
    });

    // Assign rank to qualified participants
    $rank = 1;
    foreach ($qualified as &$q) {
        $q['rank'] = $rank++;
    }
    unset($q);

    // Sort unqualified by Net Gain descending
    usort($unqualified, function($a, $b) {
        if (abs($a['net_gain'] - $b['net_gain']) > 0.001) {
            return ($a['net_gain'] < $b['net_gain']) ? 1 : -1;
        }
        return ($a['total_wagered'] < $b['total_wagered']) ? 1 : -1;
    });

    // Combine for overall table
    $all_ranked = array_merge($qualified, $unqualified);

    // Find logged in user standing
    if (isset($_SESSION['user_id'])) {
        $logged_uid = (int)$_SESSION['user_id'];
        foreach ($all_ranked as $p) {
            if ($p['user_id'] === $logged_uid) {
                $user_standing = $p;
                break;
            }
        }
        if (!$user_standing) {
            // User hasn't traded in this series yet
            $user_standing = [
                'user_id' => $logged_uid,
                'name' => $_SESSION['user_name'] ?? 'You',
                'email' => $_SESSION['user_email'] ?? '',
                'role' => 'user',
                'total_wagered' => 0.0,
                'total_sold' => 0.0,
                'open_value' => 0.0,
                'resolved_payout' => 0.0,
                'net_gain' => 0.0,
                'roi_pct' => 0.0,
                'markets_count' => 0,
                'is_qualified' => false,
                'rank' => null
            ];
        }
    }
}
?>

<div class="container mx-auto px-4 py-6 max-w-7xl">
    <?php if (!empty($comp_query_error)): ?>
        <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 text-sm flex items-center gap-2">
            <span class="font-bold">⚠️ Competition Query Error:</span>
            <span><?php echo htmlspecialchars($comp_query_error); ?></span>
        </div>
    <?php endif; ?>
    <!-- Header / Selector -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2 text-sm text-indigo-600 font-semibold mb-1">
                <a href="index.php" class="hover:underline">Markets</a>
                <span>&rsaquo;</span>
                <span class="text-gray-500">Trading Tournaments</span>
            </div>
            <h1 class="text-3xl sm:text-4xl font-extrabold text-gray-900 tracking-tight flex items-center gap-3">
                <span>🏆 Trading Competitions</span>
            </h1>
            <p class="text-sm text-gray-500 mt-1">
                Compete on featured market series with your credits. Highest net gain wins real prizes!
            </p>
        </div>

        <!-- Competition Selector Tabs / Dropdown if multiple exist -->
        <?php if (count($all_competitions) > 1): ?>
            <div class="flex items-center gap-2 bg-gray-100 p-1.5 rounded-xl border border-gray-200 overflow-x-auto self-start lg:self-auto max-w-full">
                <?php foreach ($all_competitions as $c): 
                    $cid = (int)($c['competition_id'] ?? $c['id'] ?? 0);
                    $is_sel = ($current_comp && (int)($current_comp['competition_id'] ?? $current_comp['id'] ?? 0) === $cid);
                ?>
                    <a href="competitions.php?id=<?php echo $cid; ?>" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition whitespace-nowrap flex items-center gap-1.5 <?php echo $is_sel ? 'bg-white text-indigo-700 shadow-xs' : 'text-gray-600 hover:text-gray-900'; ?>">
                        <span><?php echo $c['status'] === 'active' ? '🟢' : ($c['status'] === 'completed' ? '🏁' : '🛑'); ?></span>
                        <span class="truncate max-w-[140px]"><?php echo htmlspecialchars($c['title']); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$current_comp): ?>
        <!-- No competitions view -->
        <div class="bg-white rounded-3xl p-12 text-center border border-gray-200 shadow-sm">
            <div class="w-16 h-16 bg-amber-50 text-amber-500 rounded-2xl flex items-center justify-center text-3xl mx-auto mb-4 border border-amber-200">
                🏆
            </div>
            <h3 class="text-xl font-bold text-gray-900 mb-2">No Trading Competitions Active</h3>
            <p class="text-sm text-gray-500 max-w-md mx-auto mb-6">
                Administrators can launch series-based competitions to let users compete for prizes on specific market categories.
            </p>
            <?php if ($is_workspace_admin): ?>
                <a href="admin.php?tab=competitions" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm shadow-md transition">
                    <span>⚙️ Create Competition in Admin</span>
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- Active Tournament Banner / Hero -->
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-900 via-indigo-800 to-amber-900 text-white p-6 sm:p-8 lg:p-10 shadow-xl mb-8">
            <!-- Background glow accents -->
            <div class="absolute -right-20 -top-20 w-80 h-80 bg-amber-500/10 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute -left-20 -bottom-20 w-80 h-80 bg-indigo-500/20 rounded-full blur-3xl pointer-events-none"></div>

            <div class="relative z-10">
                <div class="flex flex-wrap items-center gap-2.5 mb-4">
                    <?php if ($current_comp['status'] === 'active'): ?>
                        <span class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-emerald-500/20 text-emerald-300 border border-emerald-400/30 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            Active Tournament
                        </span>
                    <?php elseif ($current_comp['status'] === 'completed'): ?>
                        <span class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-blue-500/20 text-blue-300 border border-blue-400/30">
                            🏁 Completed (Final Standings)
                        </span>
                    <?php else: ?>
                        <span class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-gray-500/20 text-gray-300 border border-gray-400/30">
                            🛑 Cancelled
                        </span>
                    <?php endif; ?>

                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-400/20 text-amber-300 border border-amber-400/30">
                        Category: <?php echo htmlspecialchars($current_comp['category']); ?>
                    </span>

                    <span class="text-xs text-indigo-200">
                        <?php echo count($series_markets); ?> Markets Included
                    </span>

                    <?php if ($is_workspace_admin): ?>
                        <a href="admin.php?tab=competitions&edit_comp_id=<?php echo (int)($current_comp['competition_id'] ?? $current_comp['id'] ?? 0); ?>" class="px-3 py-1 rounded-full text-xs font-bold bg-white/10 hover:bg-white/20 text-white border border-white/20 transition flex items-center gap-1.5 ml-auto">
                            <span>✏️ Edit Competition (Admin)</span>
                        </a>
                    <?php endif; ?>
                </div>

                <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
                    <div class="max-w-3xl">
                        <h2 class="text-2xl sm:text-4xl font-extrabold tracking-tight text-white mb-2">
                            <?php echo htmlspecialchars($current_comp['title']); ?>
                        </h2>
                        <?php if (!empty($current_comp['description'])): ?>
                            <p class="text-sm sm:text-base text-indigo-100/90 leading-relaxed">
                                <?php echo nl2br(htmlspecialchars($current_comp['description'])); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <!-- Countdown or Deadline Info -->
                    <?php if (!empty($current_comp['ends_at'])): ?>
                        <?php 
                        $end_ts = strtotime($current_comp['ends_at']);
                        $is_ended = time() > $end_ts;
                        ?>
                        <div class="bg-black/30 backdrop-blur-md rounded-2xl p-4 border border-white/10 shrink-0 text-center lg:text-right">
                            <span class="text-xs font-semibold text-amber-300 uppercase tracking-wider block mb-1">
                                <?php echo $is_ended ? 'Tournament Ended' : 'Competition Deadline'; ?>
                            </span>
                            <div class="text-lg font-bold text-white">
                                <?php echo date('M j, Y - H:i T', $end_ts); ?>
                            </div>
                            <?php if (!$is_ended && $current_comp['status'] === 'active'): ?>
                                <span class="text-xs text-emerald-300 font-mono mt-0.5 block">
                                    ⏳ <?php 
                                    $diff = $end_ts - time();
                                    $days = floor($diff / 86400);
                                    $hours = floor(($diff % 86400) / 3600);
                                    echo "{$days}d {$hours}h remaining"; 
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Prize Showcase Podium -->
                <div class="mt-8 pt-6 border-t border-white/10 grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- 1st Prize -->
                    <div class="rounded-2xl p-4 bg-gradient-to-br from-amber-400/20 via-amber-500/10 to-transparent border border-amber-400/30 flex items-center gap-3.5">
                        <div class="w-12 h-12 rounded-2xl bg-amber-400/30 border border-amber-300/40 flex items-center justify-center text-2xl shrink-0">
                            🥇
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-300 block">1st Place Prize</span>
                            <p class="text-sm sm:text-base font-bold text-white truncate"><?php echo htmlspecialchars($current_comp['prize_first'] ?: 'Top Honor Trophy'); ?></p>
                        </div>
                    </div>

                    <!-- 2nd Prize -->
                    <div class="rounded-2xl p-4 bg-gradient-to-br from-slate-300/20 via-slate-400/10 to-transparent border border-slate-300/30 flex items-center gap-3.5">
                        <div class="w-12 h-12 rounded-2xl bg-slate-300/30 border border-slate-200/40 flex items-center justify-center text-2xl shrink-0">
                            🥈
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-200 block">2nd Place Prize</span>
                            <p class="text-sm sm:text-base font-bold text-white truncate"><?php echo htmlspecialchars($current_comp['prize_second'] ?: 'Silver Honors'); ?></p>
                        </div>
                    </div>

                    <!-- 3rd Prize -->
                    <div class="rounded-2xl p-4 bg-gradient-to-br from-orange-400/20 via-orange-500/10 to-transparent border border-orange-400/30 flex items-center gap-3.5">
                        <div class="w-12 h-12 rounded-2xl bg-orange-400/30 border border-orange-300/40 flex items-center justify-center text-2xl shrink-0">
                            🥉
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-orange-300 block">3rd Place Prize</span>
                            <p class="text-sm sm:text-base font-bold text-white truncate"><?php echo htmlspecialchars($current_comp['prize_third'] ?: 'Bronze Honors'); ?></p>
                        </div>
                    </div>
                </div>

                <?php if (!empty($current_comp['prize_notes'])): ?>
                    <p class="text-xs text-indigo-200/80 mt-3 flex items-center gap-1.5">
                        <span>ℹ️</span>
                        <span><?php echo htmlspecialchars($current_comp['prize_notes']); ?></span>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Qualification & User Standing Card -->
        <?php if ($user_standing): ?>
            <div class="bg-white rounded-2xl p-6 sm:p-7 border border-gray-200 shadow-sm mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-5 pb-5 border-b border-gray-100">
                    <div>
                        <span class="text-xs font-extrabold text-indigo-600 uppercase tracking-wider block mb-0.5">Forecaster Status</span>
                        <h3 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                            <span>Your Tournament Performance</span>
                            <?php if ($user_standing['is_qualified']): ?>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    ✓ Qualified for Prizes
                                </span>
                            <?php else: ?>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-50 text-amber-700 border border-amber-200">
                                    ⏳ Action Required to Qualify
                                </span>
                            <?php endif; ?>
                        </h3>
                    </div>

                    <?php if ($user_standing['rank']): ?>
                        <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 px-4 py-2 rounded-xl">
                            <span class="text-2xl"><?php echo $user_standing['rank'] === 1 ? '🥇' : ($user_standing['rank'] === 2 ? '🥈' : ($user_standing['rank'] === 3 ? '🥉' : '🎖️')); ?></span>
                            <div>
                                <span class="text-[10px] font-bold text-amber-700 uppercase block">Current Standings</span>
                                <span class="text-lg font-black text-amber-900">Rank #<?php echo $user_standing['rank']; ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-5">
                    <!-- Credits Wagered -->
                    <div class="bg-gray-50 rounded-xl p-4 border border-gray-100">
                        <span class="text-xs font-medium text-gray-500 block mb-1">Series Wagered</span>
                        <div class="text-xl font-bold text-gray-900">₵<?php echo number_format($user_standing['total_wagered'], 2); ?></div>
                        <div class="mt-2 text-[11px] text-gray-500 flex items-center justify-between">
                            <span>Req: ₵<?php echo number_format($min_wager, 0); ?></span>
                            <?php if ($user_standing['total_wagered'] >= $min_wager): ?>
                                <span class="text-emerald-600 font-bold">✓ Met</span>
                            <?php else: ?>
                                <span class="text-amber-600 font-bold">Needs ₵<?php echo number_format(max(0, $min_wager - $user_standing['total_wagered']), 0); ?></span>
                            <?php endif; ?>
                        </div>
                        <!-- Progress bar -->
                        <div class="w-full bg-gray-200 h-1.5 rounded-full mt-1.5 overflow-hidden">
                            <div class="bg-indigo-600 h-full rounded-full transition-all" style="width: <?php echo min(100, ($min_wager > 0 ? ($user_standing['total_wagered'] / $min_wager) * 100 : 100)); ?>%"></div>
                        </div>
                    </div>

                    <!-- Markets Traded -->
                    <div class="bg-gray-50 rounded-xl p-4 border border-gray-100">
                        <span class="text-xs font-medium text-gray-500 block mb-1">Markets Traded</span>
                        <div class="text-xl font-bold text-gray-900"><?php echo $user_standing['markets_count']; ?> <span class="text-xs font-normal text-gray-500">/ <?php echo count($series_markets); ?></span></div>
                        <div class="mt-2 text-[11px] text-gray-500 flex items-center justify-between">
                            <span>Req: <?php echo $min_markets; ?> mkts</span>
                            <?php if ($user_standing['markets_count'] >= $min_markets): ?>
                                <span class="text-emerald-600 font-bold">✓ Met</span>
                            <?php else: ?>
                                <span class="text-amber-600 font-bold">Needs <?php echo max(0, $min_markets - $user_standing['markets_count']); ?> more</span>
                            <?php endif; ?>
                        </div>
                        <!-- Progress bar -->
                        <div class="w-full bg-gray-200 h-1.5 rounded-full mt-1.5 overflow-hidden">
                            <div class="bg-indigo-600 h-full rounded-full transition-all" style="width: <?php echo min(100, ($min_markets > 0 ? ($user_standing['markets_count'] / $min_markets) * 100 : 100)); ?>%"></div>
                        </div>
                    </div>

                    <!-- Open Positions Value -->
                    <div class="bg-gray-50 rounded-xl p-4 border border-gray-100">
                        <span class="text-xs font-medium text-gray-500 block mb-1">Current Open Value</span>
                        <div class="text-xl font-bold text-indigo-600">₵<?php echo number_format($user_standing['open_value'], 2); ?></div>
                        <span class="text-[11px] text-gray-400 mt-1 block">Live mark-to-market value</span>
                    </div>

                    <!-- Net Gain -->
                    <div class="bg-gray-50 rounded-xl p-4 border border-gray-100">
                        <span class="text-xs font-medium text-gray-500 block mb-1">Net Gain (PnL)</span>
                        <div class="text-xl font-bold <?php echo $user_standing['net_gain'] >= 0 ? 'text-emerald-600' : 'text-rose-600'; ?>">
                            <?php echo ($user_standing['net_gain'] >= 0 ? '+' : '') . number_format($user_standing['net_gain'], 2); ?> ₵
                        </div>
                        <span class="text-[11px] font-semibold <?php echo $user_standing['roi_pct'] >= 0 ? 'text-emerald-600' : 'text-rose-600'; ?> mt-1 block">
                            <?php echo ($user_standing['roi_pct'] >= 0 ? '+' : '') . number_format($user_standing['roi_pct'], 1); ?>% ROI
                        </span>
                    </div>
                </div>

                <?php if (!$user_standing['is_qualified']): ?>
                    <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 text-amber-900 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-base">💡</span>
                            <span>
                                To be eligible for 1st, 2nd, and 3rd place prizes, forecasters must wager at least <strong>₵<?php echo number_format($min_wager, 0); ?></strong> across at least <strong><?php echo $min_markets; ?> different markets</strong> in the "<?php echo htmlspecialchars($cat); ?>" series.
                            </span>
                        </div>
                        <a href="#series-markets" class="inline-flex items-center gap-1 font-bold text-indigo-600 hover:text-indigo-800 bg-white px-3 py-1.5 rounded-lg border border-amber-300 shadow-2xs whitespace-nowrap shrink-0 transition">
                            Explore Markets &darr;
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Leaderboard Table -->
        <div class="bg-white rounded-3xl border border-gray-200 shadow-sm overflow-hidden mb-10">
            <div class="p-6 sm:p-7 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                        <span>📊 Tournament Standings</span>
                        <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-gray-100 text-gray-600">
                            <?php echo count($all_ranked); ?> Participants
                        </span>
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Ranked by highest net gains on "<?php echo htmlspecialchars($cat); ?>" series markets.
                    </p>
                </div>

                <div class="flex items-center gap-2 text-xs font-semibold text-gray-500">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 inline-block"></span> Qualified
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-400 inline-block ml-2"></span> Unqualified
                </div>
            </div>

            <?php if (empty($all_ranked)): ?>
                <div class="p-12 text-center text-gray-400">
                    <div class="text-3xl mb-2">🎯</div>
                    <p class="font-bold text-gray-600 text-base">No trades placed in this series yet</p>
                    <p class="text-xs text-gray-400 mt-1 max-w-sm mx-auto">Be the first to predict an outcome in the <?php echo htmlspecialchars($cat); ?> series to take the #1 spot on the leaderboard!</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm divide-y divide-gray-200">
                        <thead class="bg-gray-50/80 text-[11px] font-bold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="py-3.5 pl-6 pr-3">Rank</th>
                                <th class="py-3.5 px-3">Forecaster</th>
                                <th class="py-3.5 px-3 text-center">Markets</th>
                                <th class="py-3.5 px-3 text-right">Wagered</th>
                                <th class="py-3.5 px-3 text-right">Open Value</th>
                                <th class="py-3.5 px-3 text-right">Net Gain (PnL)</th>
                                <th class="py-3.5 px-3 text-right">ROI</th>
                                <th class="py-3.5 pr-6 pl-3 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700">
                            <?php foreach ($all_ranked as $p): ?>
                                <?php 
                                $is_current_user = isset($_SESSION['user_id']) && ((int)$_SESSION['user_id'] === (int)$p['user_id']);
                                $row_bg = $is_current_user ? 'bg-indigo-50/40 font-medium' : 'hover:bg-gray-50/60 transition';
                                ?>
                                <tr class="<?php echo $row_bg; ?>">
                                    <!-- Rank -->
                                    <td class="py-4 pl-6 pr-3 whitespace-nowrap">
                                        <?php if ($p['rank'] === 1): ?>
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-amber-100 text-amber-700 font-extrabold text-base border border-amber-300 shadow-xs">🥇</span>
                                        <?php elseif ($p['rank'] === 2): ?>
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-slate-100 text-slate-700 font-extrabold text-base border border-slate-300 shadow-xs">🥈</span>
                                        <?php elseif ($p['rank'] === 3): ?>
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-orange-100 text-orange-800 font-extrabold text-base border border-orange-300 shadow-xs">🥉</span>
                                        <?php elseif ($p['rank']): ?>
                                            <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gray-100 text-gray-700 font-bold text-xs border border-gray-200">#<?php echo $p['rank']; ?></span>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-400 font-semibold px-2">—</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Forecaster Name -->
                                    <td class="py-4 px-3 whitespace-nowrap">
                                        <div class="flex items-center gap-2.5">
                                            <div class="w-8 h-8 rounded-full bg-gradient-to-br from-indigo-500 to-indigo-700 text-white font-bold text-xs flex items-center justify-center shrink-0">
                                                <?php 
                                                $disp = get_user_display_name($p['name'], $p['email']);
                                                echo strtoupper(substr($disp, 0, 1)); 
                                                ?>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="font-bold text-gray-900 truncate flex items-center gap-1.5">
                                                    <span><?php echo htmlspecialchars($disp); ?></span>
                                                    <?php if ($is_current_user): ?>
                                                        <span class="text-[10px] font-extrabold px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700">YOU</span>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="text-xs text-gray-400 block"><?php echo htmlspecialchars($p['role']); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Markets Traded -->
                                    <td class="py-4 px-3 text-center whitespace-nowrap">
                                        <span class="px-2.5 py-1 rounded-lg text-xs font-semibold <?php echo $p['markets_count'] >= $min_markets ? 'bg-indigo-50 text-indigo-700' : 'bg-gray-100 text-gray-600'; ?>">
                                            <?php echo $p['markets_count']; ?>
                                        </span>
                                    </td>

                                    <!-- Total Wagered -->
                                    <td class="py-4 px-3 text-right whitespace-nowrap font-mono text-xs">
                                        ₵<?php echo number_format($p['total_wagered'], 2); ?>
                                    </td>

                                    <!-- Open Value -->
                                    <td class="py-4 px-3 text-right whitespace-nowrap font-mono text-xs text-gray-600">
                                        ₵<?php echo number_format($p['open_value'], 2); ?>
                                    </td>

                                    <!-- Net Gain (PnL) -->
                                    <td class="py-4 px-3 text-right whitespace-nowrap font-mono text-sm font-bold <?php echo $p['net_gain'] >= 0 ? 'text-emerald-600' : 'text-rose-600'; ?>">
                                        <?php echo ($p['net_gain'] >= 0 ? '+' : '') . number_format($p['net_gain'], 2); ?> ₵
                                    </td>

                                    <!-- ROI % -->
                                    <td class="py-4 px-3 text-right whitespace-nowrap font-mono text-xs font-semibold <?php echo $p['roi_pct'] >= 0 ? 'text-emerald-600' : 'text-rose-600'; ?>">
                                        <?php echo ($p['roi_pct'] >= 0 ? '+' : '') . number_format($p['roi_pct'], 1); ?>%
                                    </td>

                                    <!-- Status Badge -->
                                    <td class="py-4 pr-6 pl-3 text-center whitespace-nowrap">
                                        <?php if ($p['is_qualified']): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                ✓ Qualified
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200" title="Needs ₵<?php echo number_format(max(0, $min_wager - $p['total_wagered']), 0); ?> more wagered and <?php echo max(0, $min_markets - $p['markets_count']); ?> more markets">
                                                ⏳ Needs Req
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Series Markets Section -->
        <div id="series-markets" class="bg-white rounded-3xl border border-gray-200 shadow-sm p-6 sm:p-8">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                <div>
                    <h3 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                        <span>🎯 Eligible Series Markets</span>
                        <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            <?php echo count($series_markets); ?> in <?php echo htmlspecialchars($cat); ?>
                        </span>
                    </h3>
                    <p class="text-xs text-gray-500 mt-1">
                        Any buy or sell trade placed on these markets directly affects your tournament score.
                    </p>
                </div>

                <a href="index.php?category=<?php echo urlencode($cat); ?>" class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 hover:text-indigo-800 bg-indigo-50 hover:bg-indigo-100 px-3.5 py-2 rounded-xl transition self-start sm:self-auto">
                    <span>View Consensus Grid on Home &rarr;</span>
                </a>
            </div>

            <?php if (empty($series_markets)): ?>
                <div class="p-8 text-center text-gray-400">
                    <p class="text-sm">No markets currently found under series "<?php echo htmlspecialchars($cat); ?>".</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    <?php foreach ($series_markets as $m): ?>
                        <?php 
                        $outcomes = json_decode($m['outcomes'], true) ?: [];
                        $shares = json_decode($m['outstanding_shares'], true) ?: [];
                        $b = (int)$m['b_value'];
                        $prices = ($m['status'] === 'open' && is_array($shares) && $b > 0) ? get_current_prices($shares, $b) : [];
                        $is_open = ($m['status'] === 'open');
                        ?>
                        <div class="border border-gray-200 rounded-2xl p-5 hover:border-indigo-300 hover:shadow-md transition bg-white flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase tracking-wide <?php echo $is_open ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-gray-100 text-gray-600 border border-gray-200'; ?>">
                                        <?php echo $m['status']; ?>
                                    </span>
                                    <?php if (!empty($m['resolution_date'])): ?>
                                        <span class="text-[11px] text-gray-400">
                                            Resolved <?php echo date('M j', strtotime($m['resolution_date'])); ?>
                                        </span>
                                    <?php elseif (!empty($m['created_at'])): ?>
                                        <span class="text-[11px] text-gray-400">
                                            Added <?php echo date('M j', strtotime($m['created_at'])); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <h4 class="font-bold text-gray-900 text-base leading-snug line-clamp-2 mb-4">
                                    <a href="market.php?id=<?php echo $m['market_id']; ?>" class="hover:text-indigo-600 transition">
                                        <?php echo htmlspecialchars($m['market_question']); ?>
                                    </a>
                                </h4>

                                <!-- Outcomes preview -->
                                <div class="space-y-1.5 mb-5">
                                    <?php foreach ($outcomes as $idx => $outcome_text): ?>
                                        <?php 
                                        $prob = isset($prices[$idx]) ? round($prices[$idx] * 100) : null;
                                        $is_winner = ($m['status'] === 'resolved' && (int)$m['winning_outcome_index'] === $idx);
                                        ?>
                                        <div class="flex items-center justify-between text-xs py-1 px-2.5 rounded-lg bg-gray-50 border border-gray-100">
                                            <span class="truncate font-medium text-gray-700 max-w-[170px]">
                                                <?php echo htmlspecialchars($outcome_text); ?>
                                                <?php if ($is_winner): ?>
                                                    <span class="ml-1 text-[10px] font-bold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">WIN</span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="font-mono font-bold <?php echo $prob !== null && $prob >= 50 ? 'text-indigo-600' : 'text-gray-600'; ?>">
                                                <?php echo $prob !== null ? "{$prob}%" : '—'; ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <a href="market.php?id=<?php echo $m['market_id']; ?>" class="w-full py-2.5 rounded-xl text-xs font-bold text-center transition flex items-center justify-center gap-1.5 <?php echo $is_open ? 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs' : 'bg-gray-100 hover:bg-gray-200 text-gray-700'; ?>">
                                <span><?php echo $is_open ? 'Predict & Trade' : 'View Market'; ?></span>
                                <span>&rarr;</span>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>
