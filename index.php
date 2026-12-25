<?php
if (ob_get_level() === 0) {
    ob_start();
}
require_once 'header.php';

// Helper for clean redirects without output pollution
if (!function_exists('safe_redirect')) {
    function safe_redirect($url) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header("Location: " . $url);
        exit();
    }
}

// Handle single market creation (workspace admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_market'])) {
    require_csrf('index.php');
    if (!$is_workspace_admin) {
        safe_redirect("index.php?error=" . urlencode("Only workspace administrators can create markets."));
    }

    $question = trim($_POST['market_question'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $outcomes = array_values(array_filter(array_map('trim', explode(',', $_POST['outcomes'] ?? ''))));
    $b_value = (int)($_POST['b_value'] ?? 100);
    $creator_uid = (int)$current_user['user_id'];

    if (empty($question) || count($outcomes) < 2 || $b_value <= 0) {
        safe_redirect("index.php?tab=create&error=" . urlencode("Please provide a question, at least 2 outcomes, and a positive liquidity parameter."));
    }
    
    $cat_val = !empty($category) ? $category : null;
    $outstanding_shares = array_fill(0, count($outcomes), 0);

    $stmt = $conn->prepare("INSERT INTO prdct_markets (workspace_id, creator_user_id, market_question, category, outcomes, b_value, outstanding_shares) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $outcomes_json = json_encode($outcomes);
    $shares_json = json_encode($outstanding_shares);
    $stmt->bind_param("iisssis", $active_workspace_id, $creator_uid, $question, $cat_val, $outcomes_json, $b_value, $shares_json);
    $stmt->execute();
    $stmt->close();

    $redirect_url = "index.php?success=" . urlencode("Market created successfully!");
    if (!empty($category)) {
        $redirect_url .= "&category=" . urlencode($category);
    }
    safe_redirect($redirect_url);
}

// Handle batch / series market creation (workspace admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_batch_markets'])) {
    require_csrf('index.php');
    if (!$is_workspace_admin) {
        safe_redirect("index.php?error=" . urlencode("Only workspace administrators can create markets."));
    }

    $category = trim($_POST['batch_category'] ?? '');
    $template = trim($_POST['batch_template'] ?? '');
    $items_raw = trim($_POST['batch_items'] ?? '');
    $b_value = max(1, (int)($_POST['batch_b_value'] ?? 100));
    $creator_uid = (int)$current_user['user_id'];

    if (empty($category) || empty($template) || empty($items_raw)) {
        safe_redirect("index.php?tab=create&mode=batch&error=" . urlencode("Please provide a series category, a question template with {item}, and candidate items."));
    }

    if (strpos($template, '{item}') === false) {
        safe_redirect("index.php?tab=create&mode=batch&error=" . urlencode("The question template must contain the placeholder {item}."));
    }

    $lines = preg_split('/[\r\n,]+/', $items_raw);
    $items = array_values(array_unique(array_filter(array_map('trim', $lines))));

    if (empty($items)) {
        safe_redirect("index.php?tab=create&mode=batch&error=" . urlencode("No valid candidate items found."));
    }

    $outcomes = ['Yes', 'No'];
    $outcomes_json = json_encode($outcomes);
    $shares_json = json_encode([0, 0]);

    $created_count = 0;
    $stmt = $conn->prepare("INSERT INTO prdct_markets (workspace_id, creator_user_id, market_question, category, outcomes, b_value, outstanding_shares) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($items as $item) {
        $q = str_replace('{item}', $item, $template);
        $stmt->bind_param("iisssis", $active_workspace_id, $creator_uid, $q, $category, $outcomes_json, $b_value, $shares_json);
        if ($stmt->execute()) {
            $created_count++;
        }
    }
    $stmt->close();

    safe_redirect("index.php?category=" . urlencode($category) . "&success=" . urlencode("Successfully created {$created_count} binary markets in series '{$category}'!"));
}

// Display messages from URL parameters
if (isset($_GET['success'])) {
    echo '<div class="mb-6 p-4 bg-green-50 border border-green-300 text-green-800 rounded-xl flex items-center justify-between shadow-sm">
            <div class="flex items-center space-x-2">
                <span class="text-green-600 font-bold">✓</span>
                <span class="text-sm font-medium">' . htmlspecialchars($_GET['success']) . '</span>
            </div>
          </div>';
}
if (isset($_GET['error'])) {
    echo '<div class="mb-6 p-4 bg-red-50 border border-red-300 text-red-800 rounded-xl flex items-center justify-between shadow-sm">
            <div class="flex items-center space-x-2">
                <span class="text-red-600 font-bold">⚠️</span>
                <span class="text-sm font-medium">' . htmlspecialchars($_GET['error']) . '</span>
            </div>
          </div>';
}
if (isset($_GET['info'])) {
    echo '<div class="mb-6 p-4 bg-indigo-50 border border-indigo-200 text-indigo-800 rounded-xl flex items-center justify-between shadow-sm">
            <div class="flex items-center space-x-2">
                <span class="text-indigo-600 font-bold">ℹ️</span>
                <span class="text-sm font-medium">' . htmlspecialchars($_GET['info']) . '</span>
            </div>
          </div>';
}

// Active category filter
$selected_category = trim($_GET['category'] ?? '');

// Fetch unique categories and counts across open markets in this workspace
$open_categories = [];
try {
    $cat_stmt = $conn->prepare("
        SELECT category, COUNT(*) as count 
        FROM prdct_markets 
        WHERE workspace_id = ? AND status = 'open' AND category IS NOT NULL AND category != '' 
        GROUP BY category 
        ORDER BY count DESC, category ASC
    ");
    if ($cat_stmt) {
        $cat_stmt->bind_param("i", $active_workspace_id);
        $cat_stmt->execute();
        $cat_res = $cat_stmt->get_result();
        while ($row = $cat_res->fetch_assoc()) {
            $open_categories[] = $row;
        }
        $cat_stmt->close();
    }
} catch (Exception $e) {}

// Fetch all open markets in this workspace
$open_m_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE workspace_id = ? AND status = 'open' ORDER BY created_at DESC");
$open_m_stmt->bind_param("i", $active_workspace_id);
$open_m_stmt->execute();
$open_markets_res = $open_m_stmt->get_result();
$all_open_markets = [];
$open_markets = [];
while ($row = $open_markets_res->fetch_assoc()) {
    $all_open_markets[] = $row;
    if (empty($selected_category) || ($row['category'] ?? '') === $selected_category) {
        $open_markets[] = $row;
    }
}
$open_m_stmt->close();

// Fetch active competitions in this workspace
$category_competitions = [];
$active_series_comp = null;
$featured_comp = null;
try {
    $comps_stmt = $conn->prepare("SELECT * FROM prdct_competitions WHERE workspace_id = ? AND status = 'active' ORDER BY created_at DESC");
    if ($comps_stmt) {
        $comps_stmt->bind_param("i", $active_workspace_id);
        $comps_stmt->execute();
        $comps_res = $comps_stmt->get_result();
        while ($crow = $comps_res->fetch_assoc()) {
            $cid = (int)($crow['competition_id'] ?? $crow['id'] ?? 0);
            $crow['competition_id'] = $cid;
            $crow['id'] = $cid;
            $crow['prize_first'] = $crow['prize_first'] ?? $crow['prize_1st'] ?? '';
            $crow['prize_second'] = $crow['prize_second'] ?? $crow['prize_2nd'] ?? '';
            $crow['prize_third'] = $crow['prize_third'] ?? $crow['prize_3rd'] ?? '';
            $crow['prize_notes'] = $crow['prize_notes'] ?? $crow['prizes_text'] ?? '';
            
            if (!$featured_comp) $featured_comp = $crow;
            $category_competitions[$crow['category']] = $crow;
            if (!empty($selected_category) && $crow['category'] === $selected_category) {
                $active_series_comp = $crow;
            }
        }
        $comps_stmt->close();
    }
} catch (Exception $e) {}

// Determine if current view is a binary series (e.g. Lineup / Nominees)
$is_binary_series = false;
$lineup_candidates = [];
if (!empty($selected_category) && !empty($open_markets)) {
    $all_binary = true;
    foreach ($open_markets as $m) {
        $m_outcomes = json_decode($m['outcomes'], true) ?: [];
        if (count($m_outcomes) !== 2 || strtolower($m_outcomes[0]) !== 'yes' || strtolower($m_outcomes[1]) !== 'no') {
            $all_binary = false;
            break;
        }
    }
    if ($all_binary) {
        $is_binary_series = true;
        foreach ($open_markets as $m) {
            $outcomes = json_decode($m['outcomes'], true);
            $shares = json_decode($m['outstanding_shares'], true);
            $inv = !empty($m['invalidated_outcomes']) ? json_decode($m['invalidated_outcomes'], true) : [];
            $prices = get_current_prices($shares, $m['b_value'], $inv);
            $yes_price = $prices[0] ?? 0.5;

            $q = $m['market_question'];
            $cand_name = $q;
            if (preg_match('/^Will\s+(.+?)\s+(appear|headline|win|be|perform|join|release)/i', $q, $matches)) {
                $cand_name = $matches[1];
            }

            $lineup_candidates[] = [
                'market_id' => $m['market_id'],
                'market_question' => $q,
                'display_name' => $cand_name,
                'yes_price' => $yes_price,
                'b_value' => $m['b_value'],
                'created_at' => $m['created_at']
            ];
        }
        usort($lineup_candidates, function($a, $b) {
            if ($b['yes_price'] == $a['yes_price']) return 0;
            return ($b['yes_price'] > $a['yes_price']) ? 1 : -1;
        });
    }
}

// Fetch resolved markets in this workspace
$res_m_stmt = $conn->prepare("SELECT * FROM prdct_markets WHERE workspace_id = ? AND status = 'resolved' ORDER BY COALESCE(resolution_date, created_at) DESC");
$res_m_stmt->bind_param("i", $active_workspace_id);
$res_m_stmt->execute();
$resolved_markets_res = $res_m_stmt->get_result();
$resolved_markets = [];
while ($row = $resolved_markets_res->fetch_assoc()) {
    if (empty($selected_category) || ($row['category'] ?? '') === $selected_category) {
        $resolved_markets[] = $row;
    }
}
$res_m_stmt->close();

$is_admin = $is_workspace_admin;
?>

<div class="space-y-6">
    <!-- Top Navigation Header & Tabs -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-200 pb-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 tracking-tight">Prediction Markets</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-0.5">Explore company questions and forecast outcomes with collective intelligence.</p>
        </div>

        <div class="flex items-center gap-3 flex-wrap self-start sm:self-auto">
            <a href="propose_market.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition shadow-2xs">
                <span>💡</span> Propose a Market
            </a>

            <!-- View Switcher Tabs -->
            <div class="inline-flex rounded-xl bg-gray-200 p-1 text-xs font-semibold shadow-inner">
                <button type="button" id="tab-btn-open" onclick="switchHomeTab('open')" class="px-4 py-2 rounded-lg transition-all duration-150 bg-white text-indigo-700 shadow font-bold">
                    Active Markets (<?php echo count($open_markets); ?>)
                </button>
                <button type="button" id="tab-btn-resolved" onclick="switchHomeTab('resolved')" class="px-4 py-2 rounded-lg transition-all duration-150 text-gray-600 hover:text-gray-900">
                    Resolved (<?php echo count($resolved_markets); ?>)
                </button>
                <?php if ($is_admin): ?>
                    <button type="button" id="tab-btn-create" onclick="switchHomeTab('create')" class="px-4 py-2 rounded-lg transition-all duration-150 text-gray-600 hover:text-gray-900 flex items-center gap-1">
                        <span>+</span> Create Market
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Category & Series Filter Pills -->
    <?php if (!empty($open_categories)): ?>
        <div class="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-thin">
            <a href="index.php" class="px-3.5 py-1.5 rounded-full text-xs font-bold transition whitespace-nowrap <?php echo empty($selected_category) ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'; ?>">
                All Categories (<?php echo count($all_open_markets); ?>)
            </a>
            <?php foreach ($open_categories as $cat): 
                $is_selected = ($selected_category === $cat['category']);
                $has_comp = isset($category_competitions[$cat['category']]);
            ?>
                <a href="index.php?category=<?php echo urlencode($cat['category']); ?>" class="px-3.5 py-1.5 rounded-full text-xs font-bold transition whitespace-nowrap flex items-center gap-1.5 <?php echo $is_selected ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'; ?>">
                    <?php if ($has_comp): ?>
                        <span title="Active Trading Tournament">🏆</span>
                    <?php endif; ?>
                    <span><?php echo htmlspecialchars($cat['category']); ?></span>
                    <span class="opacity-80 font-mono text-[11px]">(<?php echo $cat['count']; ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Featured Tournament Banner if browsing all categories -->
    <?php if (empty($selected_category) && $featured_comp): ?>
        <div class="bg-gradient-to-r from-indigo-900 via-indigo-800 to-amber-900 rounded-2xl p-4 sm:p-5 text-white shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="w-10 h-10 rounded-xl bg-amber-400/20 border border-amber-400/30 flex items-center justify-center text-xl shrink-0">
                    🏆
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-amber-400/25 text-amber-300">
                            Featured Tournament
                        </span>
                        <span class="text-sm font-bold text-white"><?php echo htmlspecialchars($featured_comp['title']); ?></span>
                    </div>
                    <p class="text-xs text-indigo-200 mt-0.5">
                        Trading tournament active on the <strong><?php echo htmlspecialchars($featured_comp['category']); ?></strong> series! Top prize: 🥇 <?php echo htmlspecialchars($featured_comp['prize_first'] ?: 'Custom Prize'); ?>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0 self-start sm:self-auto">
                <a href="index.php?category=<?php echo urlencode($featured_comp['category']); ?>" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white/10 hover:bg-white/20 text-white border border-white/20 transition">
                    Filter Series
                </a>
                <a href="competitions.php?id=<?php echo $featured_comp['competition_id'] ?? $featured_comp['id']; ?>" class="px-3.5 py-1.5 rounded-lg text-xs font-bold bg-amber-400 hover:bg-amber-300 text-amber-950 transition">
                    View Tournament &rarr;
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Series Tournament Banner if a category with active competition is selected -->
    <?php if ($active_series_comp): ?>
        <div class="bg-gradient-to-r from-amber-500 via-amber-600 to-orange-600 rounded-2xl p-4 sm:p-5 text-white shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-white/20 border border-white/30 flex items-center justify-center text-2xl shrink-0 shadow-xs">
                    🏆
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-black/25 text-amber-200">
                            Tournament Active
                        </span>
                        <span class="text-sm font-bold text-white"><?php echo htmlspecialchars($active_series_comp['title']); ?></span>
                    </div>
                    <p class="text-xs text-amber-100 mt-0.5">
                        Trades on this series count towards tournament standings! 
                        <?php if (!empty($active_series_comp['prize_first'])): ?>
                            1st Place: <strong>🥇 <?php echo htmlspecialchars($active_series_comp['prize_first']); ?></strong>
                        <?php endif; ?>
                        &bull; Min wager: ₵<?php echo number_format($active_series_comp['min_wager_credits'], 0); ?>
                    </p>
                </div>
            </div>
            <a href="competitions.php?id=<?php echo $active_series_comp['competition_id'] ?? $active_series_comp['id']; ?>" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-white text-amber-900 hover:bg-amber-50 shadow-xs transition shrink-0 self-start sm:self-auto">
                <span>View Tournament Standings</span>
                <span>&rarr;</span>
            </a>
        </div>
    <?php endif; ?>

    <!-- Series Header Banner if a category is selected -->
    <?php if (!empty($selected_category)): ?>
        <div class="bg-gradient-to-r from-indigo-50 via-white to-purple-50 border border-indigo-200/80 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-800 bg-indigo-200/60 px-2 py-0.5 rounded">Series</span>
                    <h2 class="text-xl font-extrabold text-gray-900"><?php echo htmlspecialchars($selected_category); ?></h2>
                </div>
                <p class="text-xs text-gray-500 mt-1">Showing <?php echo count($open_markets); ?> active markets in this series.</p>
            </div>
            <div class="flex items-center gap-2.5 self-start sm:self-auto">
                <?php if ($is_binary_series): ?>
                    <!-- View Switcher between Lineup Board and Cards Grid -->
                    <div class="inline-flex rounded-xl bg-gray-200/80 p-0.5 text-xs font-bold text-gray-700">
                        <button type="button" id="btn-view-board" onclick="toggleSeriesView('board')" class="px-3 py-1.5 rounded-lg bg-white text-indigo-700 shadow-xs">
                            🏆 Lineup Board
                        </button>
                        <button type="button" id="btn-view-cards" onclick="toggleSeriesView('cards')" class="px-3 py-1.5 rounded-lg text-gray-600 hover:text-gray-900">
                            🗂️ Cards Grid
                        </button>
                    </div>
                <?php endif; ?>
                <a href="index.php" class="text-xs font-semibold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 hover:bg-gray-50 px-3 py-1.5 rounded-lg transition shadow-2xs">
                    Clear Filter ✕
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- TAB 1: Open / Active Markets (Front & Center) -->
    <div id="tab-panel-open" class="space-y-6">
        <?php if (!empty($open_markets)): ?>
            
            <?php if ($is_binary_series): ?>
                <!-- Lineup Consensus Board (Aggregated view for festival lineups / candidate series) -->
                <div id="series-view-board" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden divide-y divide-gray-100">
                    <div class="px-6 py-4 bg-gray-50/80 flex items-center justify-between border-b border-gray-100 text-xs font-bold text-gray-500 uppercase tracking-wider">
                        <span>Rank &amp; Candidate</span>
                        <span>Consensus Probability &amp; Quick Forecast</span>
                    </div>
                    <?php foreach ($lineup_candidates as $rank => $candidate): 
                        $pct = round($candidate['yes_price'] * 100);
                    ?>
                        <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-indigo-50/30 transition">
                            <div class="flex items-center space-x-3.5 flex-1 min-w-0">
                                <span class="w-7 h-7 rounded-full <?php echo $rank === 0 ? 'bg-amber-100 text-amber-800 font-extrabold border border-amber-300' : 'bg-gray-100 text-gray-600 font-bold'; ?> text-xs flex items-center justify-center font-mono flex-shrink-0">
                                    #<?php echo $rank + 1; ?>
                                </span>
                                <div class="flex-1 min-w-0">
                                    <h4 class="text-base font-bold text-gray-900 truncate">
                                        <a href="market.php?id=<?php echo $candidate['market_id']; ?>" class="hover:text-indigo-600 transition">
                                            <?php echo htmlspecialchars($candidate['display_name']); ?>
                                        </a>
                                    </h4>
                                    <p class="text-xs text-gray-400 truncate mt-0.5"><?php echo htmlspecialchars($candidate['market_question']); ?></p>
                                </div>
                            </div>

                            <div class="flex items-center space-x-4 sm:w-80 flex-shrink-0">
                                <div class="flex-1">
                                    <div class="flex justify-between items-center text-xs mb-1">
                                        <span class="font-bold text-indigo-600 font-mono text-sm"><?php echo format_percentage($candidate['yes_price']); ?> Yes</span>
                                        <span class="text-gray-400 text-[11px]"><?php echo number_format($candidate['yes_price'], 2); ?> C / share</span>
                                    </div>
                                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                                        <div class="bg-gradient-to-r from-indigo-500 to-purple-600 h-2.5 rounded-full transition-all duration-300" style="width: <?php echo $pct; ?>%"></div>
                                    </div>
                                </div>

                                <a href="market.php?id=<?php echo $candidate['market_id']; ?>&outcome=0" class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-2xs transition whitespace-nowrap flex items-center gap-1">
                                    Forecast &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Cards Grid (Shown always if not binary series, or toggled in binary series) -->
            <div id="series-view-cards" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 <?php echo $is_binary_series ? 'hidden' : ''; ?>">
                <?php foreach ($open_markets as $market): 
                    $outcomes = json_decode($market['outcomes'], true);
                    $outstanding_shares = json_decode($market['outstanding_shares'], true);
                    $invalidated_outcomes = !empty($market['invalidated_outcomes']) ? json_decode($market['invalidated_outcomes'], true) : [];
                    $prices = get_current_prices($outstanding_shares, $market['b_value'], $invalidated_outcomes);
                ?>
                    <div class="bg-white rounded-2xl shadow-sm hover:shadow-xl transition-all duration-200 border border-gray-200 flex flex-col justify-between overflow-hidden group">
                        <div class="p-6">
                            <div class="flex justify-between items-start gap-2 mb-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase tracking-wider">
                                        ● Active
                                    </span>
                                    <?php if (!empty($market['category'])): ?>
                                        <a href="index.php?category=<?php echo urlencode($market['category']); ?>" class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-100 hover:bg-indigo-100 uppercase tracking-wider transition">
                                            🏷️ <?php echo htmlspecialchars($market['category']); ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <span class="text-[11px] font-mono text-gray-400">b=<?php echo $market['b_value']; ?></span>
                            </div>

                            <h3 class="text-base font-bold text-gray-900 mb-2 leading-snug line-clamp-2 group-hover:text-indigo-600 transition-colors">
                                <a href="market.php?id=<?php echo $market['market_id']; ?>">
                                    <?php echo htmlspecialchars($market['market_question']); ?>
                                </a>
                            </h3>
                            <p class="text-[11px] text-gray-400 mb-4">Current consensus probability across outcomes:</p>

                            <div class="space-y-3">
                                <?php foreach ($outcomes as $index => $outcome): 
                                    $is_invalid = in_array($index, $invalidated_outcomes);
                                    $percentage = round(($prices[$index] ?? 0) * 100);
                                ?>
                                    <div>
                                        <div class="flex justify-between items-center mb-1 text-xs">
                                            <span class="font-medium <?php echo $is_invalid ? 'text-gray-400 line-through' : 'text-gray-700'; ?>">
                                                <?php echo htmlspecialchars($outcome); ?>
                                            </span>
                                            <?php if ($is_invalid): ?>
                                                <span class="font-bold text-red-500 text-[11px]">Invalidated</span>
                                            <?php else: ?>
                                                <span class="font-bold font-mono text-indigo-600"><?php echo format_percentage($prices[$index] ?? 0); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="w-full bg-gray-100 rounded-full h-2 overflow-hidden">
                                            <div class="<?php echo $is_invalid ? 'bg-gray-300' : 'bg-gradient-to-r from-indigo-500 to-purple-500'; ?> h-2 rounded-full transition-all duration-300" style="width: <?php echo $percentage; ?>%"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="bg-gray-50 px-6 py-3.5 border-t border-gray-100 flex justify-between items-center">
                            <span class="text-[11px] text-gray-500 font-medium"><?php echo count($outcomes); ?> outcomes</span>
                            <a href="market.php?id=<?php echo $market['market_id']; ?>" class="text-xs font-bold text-indigo-600 group-hover:text-indigo-700 flex items-center gap-1">
                                View & Forecast &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-16 bg-white rounded-2xl border border-dashed border-gray-200 p-8">
                <span class="text-4xl">📊</span>
                <h3 class="mt-3 text-base font-bold text-gray-800">No active prediction markets right now</h3>
                <p class="text-xs text-gray-500 max-w-sm mx-auto mt-1">
                    There are currently no open questions accepting predictions.
                </p>
                <?php if ($is_admin): ?>
                    <button type="button" onclick="switchHomeTab('create')" class="mt-4 inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow transition">
                        + Create First Market
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Admin discreet creation helper card below the open markets list -->
        <?php if ($is_admin): ?>
            <div class="mt-10 p-5 bg-gradient-to-r from-indigo-50/70 to-purple-50/70 border border-indigo-100 rounded-2xl flex flex-col sm:flex-row justify-between items-center gap-3 text-xs shadow-sm">
                <div class="flex items-center space-x-3">
                    <div class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold text-base">
                        ⚡
                    </div>
                    <div>
                        <p class="font-bold text-gray-900 text-sm">Admin Control: Launch a New Market</p>
                        <p class="text-gray-500">Have a new company milestone, release date, or question you'd like the team to predict?</p>
                    </div>
                </div>
                <button type="button" onclick="switchHomeTab('create')" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-sm transition shrink-0">
                    Go to Create Market &rarr;
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 2: Resolved Markets -->
    <div id="tab-panel-resolved" class="hidden space-y-6">
        <?php if (!empty($resolved_markets)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($resolved_markets as $market): 
                    $outcomes = json_decode($market['outcomes'], true);
                    $winning_idx = $market['winning_outcome_index'];
                    $resolved_date = !empty($market['resolution_date']) ? date("M j, Y", strtotime($market['resolution_date'])) : 'Concluded';
                ?>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 flex flex-col justify-between overflow-hidden opacity-95 hover:opacity-100 transition">
                        <div class="p-6">
                            <div class="flex justify-between items-start gap-2 mb-2">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200 uppercase tracking-wider">
                                    Resolved
                                </span>
                                <span class="text-[11px] text-gray-400"><?php echo $resolved_date; ?></span>
                            </div>

                            <h3 class="text-base font-bold text-gray-900 mb-3 leading-snug">
                                <a href="market.php?id=<?php echo $market['market_id']; ?>" class="hover:text-indigo-600">
                                    <?php echo htmlspecialchars($market['market_question']); ?>
                                </a>
                            </h3>

                            <div class="space-y-2 text-xs">
                                <?php foreach ($outcomes as $index => $outcome): 
                                    $is_winner = ($index === $winning_idx);
                                ?>
                                    <div class="flex items-center justify-between p-2 rounded-lg <?php echo $is_winner ? 'bg-green-50 border border-green-200 font-bold text-green-900' : 'bg-gray-50 text-gray-400 line-through'; ?>">
                                        <span><?php echo htmlspecialchars($outcome); ?></span>
                                        <?php if ($is_winner): ?>
                                            <span class="inline-flex items-center text-[10px] bg-green-600 text-white px-2 py-0.5 rounded-full uppercase tracking-wider">
                                                Winner (Paid 1.00 C)
                                            </span>
                                        <?php else: ?>
                                            <span class="text-[11px] text-gray-400">0.00 C</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="bg-gray-50 px-6 py-3 border-t border-gray-100 text-right">
                            <a href="market.php?id=<?php echo $market['market_id']; ?>" class="text-xs font-semibold text-gray-600 hover:text-indigo-600">
                                View Resolution Details &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-16 bg-white rounded-2xl border border-dashed border-gray-200 p-8">
                <span class="text-4xl">🏁</span>
                <h3 class="mt-3 text-base font-bold text-gray-800">No resolved markets yet</h3>
                <p class="text-xs text-gray-500 max-w-sm mx-auto mt-1">
                    Once an active prediction question reaches its resolution date and is closed by an admin, results will appear here.
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 3: Create Market (Admin Only) -->
    <?php if ($is_admin): ?>
        <div id="tab-panel-create" class="hidden">
            <div class="max-w-3xl mx-auto bg-white p-6 sm:p-8 rounded-2xl shadow-md border border-gray-200">
                
                <!-- Mode Switcher: Single vs Batch -->
                <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-gray-100">
                    <div>
                        <h2 class="text-xl font-bold text-gray-900">Create Prediction Markets</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Launch single questions or bulk-create series (such as festival lineups or nominees).</p>
                    </div>
                    <div class="inline-flex rounded-xl bg-gray-100 p-1 text-xs font-bold self-start sm:self-auto">
                        <button type="button" id="btn-mode-single" onclick="switchCreateMode('single')" class="px-4 py-2 rounded-lg transition bg-white text-indigo-700 shadow-xs">
                            Single Market
                        </button>
                        <button type="button" id="btn-mode-batch" onclick="switchCreateMode('batch')" class="px-4 py-2 rounded-lg transition text-gray-600 hover:text-gray-900 flex items-center gap-1">
                            <span>⚡</span> Batch Series (Lineups)
                        </button>
                    </div>
                </div>

                <!-- MODE 1: Single Market Form -->
                <form id="form-single-market" action="index.php" method="POST" class="space-y-5 text-sm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="create_market" value="1">

                    <div>
                        <label for="market_question" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                            Market Question <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="market_question" id="market_question" required placeholder="e.g. Will Feature X ship to production before the end of Q3?" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        <p class="text-[11px] text-gray-400 mt-1">Make questions verifiable with an unambiguous resolution condition.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="category" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                                Category / Series <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="text" name="category" id="category" list="admin_categories_list" placeholder="e.g. Glastonbury 2025, Product Roadmap" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        </div>
                        <div>
                            <label for="b_value" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                                Liquidity Parameter (b)
                            </label>
                            <input type="number" name="b_value" id="b_value" min="1" required value="100" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        </div>
                    </div>

                    <div>
                        <label for="outcomes" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                            Outcomes (comma-separated) <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="outcomes" id="outcomes" required placeholder="e.g. Yes, No  OR  Sprint 12, Sprint 13, Sprint 14+" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        <p class="text-[11px] text-gray-400 mt-1">Enter 2 or more mutually exclusive outcomes separated by commas.</p>
                    </div>

                    <div class="pt-3">
                        <button type="submit" class="w-full py-3 px-4 border border-transparent rounded-xl shadow-sm text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition">
                            Create &amp; Open Market
                        </button>
                    </div>
                </form>

                <!-- MODE 2: Batch / Series Creator (Lineups, Nominees, Metric milestones) -->
                <form id="form-batch-market" action="index.php" method="POST" class="space-y-5 text-sm hidden">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="create_batch_markets" value="1">

                    <div class="p-4 rounded-xl bg-indigo-50/70 border border-indigo-100 text-xs text-indigo-900 space-y-1">
                        <p class="font-bold flex items-center gap-1.5">
                            <span>💡</span> Bulk Series Creator
                        </p>
                        <p class="text-indigo-700">
                            Creates an individual binary (Yes / No) market for each candidate item, grouped under the chosen Series category. Perfect for festival lineups (artists), award nominees, or product target lists.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="batch_category" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                                Series / Category Name <span class="text-rose-500">*</span>
                            </label>
                            <input type="text" name="batch_category" id="batch_category" required placeholder="e.g. Glastonbury 2025" list="admin_categories_list" oninput="updateBatchPreview()" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        </div>
                        <div>
                            <label for="batch_b_value" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                                Liquidity Parameter (b) per Market
                            </label>
                            <input type="number" name="batch_b_value" id="batch_b_value" min="1" required value="100" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        </div>
                    </div>

                    <div>
                        <label for="batch_template" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                            Question Template <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="batch_template" id="batch_template" required value="Will {item} appear on the 2025 Glastonbury lineup?" oninput="updateBatchPreview()" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition">
                        <p class="text-[11px] text-gray-400 mt-1">Use <code class="bg-gray-100 px-1.5 py-0.5 rounded font-mono text-indigo-600 font-bold">{item}</code> where each artist or candidate name should be inserted.</p>
                    </div>

                    <div>
                        <label for="batch_items" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1.5">
                            Candidates List (one per line or comma-separated) <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="batch_items" id="batch_items" rows="5" required placeholder="Dua Lipa&#10;Fred Again&#10;Massive Attack&#10;The Cure&#10;Oasis" oninput="updateBatchPreview()" class="block w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:bg-white text-gray-900 transition font-mono text-xs"></textarea>
                    </div>

                    <!-- Live Preview of Generated Markets -->
                    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-700 uppercase tracking-wider">Series Preview (<span id="batch_preview_count">0</span> markets)</span>
                            <span class="text-[11px] text-gray-400 font-mono">Outcomes: Yes, No</span>
                        </div>
                        <div id="batch_preview_list" class="max-h-40 overflow-y-auto space-y-1.5 text-xs text-gray-600 divide-y divide-gray-200/60 pt-1">
                            <p class="text-gray-400 italic">Enter candidates above to preview questions...</p>
                        </div>
                    </div>

                    <div class="pt-3">
                        <button type="submit" id="btn-submit-batch" class="w-full py-3 px-4 border border-transparent rounded-xl shadow-sm text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition">
                            Launch Entire Series &rarr;
                        </button>
                    </div>
                </form>

                <datalist id="admin_categories_list">
                    <?php foreach ($open_categories as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['category']); ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function switchHomeTab(tab) {
    const btnOpen = document.getElementById('tab-btn-open');
    const btnResolved = document.getElementById('tab-btn-resolved');
    const btnCreate = document.getElementById('tab-btn-create');

    const panelOpen = document.getElementById('tab-panel-open');
    const panelResolved = document.getElementById('tab-panel-resolved');
    const panelCreate = document.getElementById('tab-panel-create');

    const activeClasses = ['bg-white', 'text-indigo-700', 'shadow', 'font-bold'];
    const inactiveClasses = ['text-gray-600'];

    [btnOpen, btnResolved, btnCreate].forEach(btn => {
        if (!btn) return;
        activeClasses.forEach(cls => btn.classList.remove(cls));
        inactiveClasses.forEach(cls => btn.classList.add(cls));
    });

    [panelOpen, panelResolved, panelCreate].forEach(panel => {
        if (!panel) return;
        panel.classList.add('hidden');
    });

    if (tab === 'create' && panelCreate && btnCreate) {
        inactiveClasses.forEach(cls => btnCreate.classList.remove(cls));
        activeClasses.forEach(cls => btnCreate.classList.add(cls));
        panelCreate.classList.remove('hidden');
    } else if (tab === 'resolved' && panelResolved && btnResolved) {
        inactiveClasses.forEach(cls => btnResolved.classList.remove(cls));
        activeClasses.forEach(cls => btnResolved.classList.add(cls));
        panelResolved.classList.remove('hidden');
    } else {
        inactiveClasses.forEach(cls => btnOpen.classList.remove(cls));
        activeClasses.forEach(cls => btnOpen.classList.add(cls));
        panelOpen.classList.remove('hidden');
    }
}

function switchCreateMode(mode) {
    const btnSingle = document.getElementById('btn-mode-single');
    const btnBatch = document.getElementById('btn-mode-batch');
    const formSingle = document.getElementById('form-single-market');
    const formBatch = document.getElementById('form-batch-market');

    if (mode === 'batch') {
        btnBatch.classList.add('bg-white', 'text-indigo-700', 'shadow-xs');
        btnBatch.classList.remove('text-gray-600');
        btnSingle.classList.remove('bg-white', 'text-indigo-700', 'shadow-xs');
        btnSingle.classList.add('text-gray-600');

        formSingle.classList.add('hidden');
        formBatch.classList.remove('hidden');
        updateBatchPreview();
    } else {
        btnSingle.classList.add('bg-white', 'text-indigo-700', 'shadow-xs');
        btnSingle.classList.remove('text-gray-600');
        btnBatch.classList.remove('bg-white', 'text-indigo-700', 'shadow-xs');
        btnBatch.classList.add('text-gray-600');

        formBatch.classList.add('hidden');
        formSingle.classList.remove('hidden');
    }
}

function updateBatchPreview() {
    const templateInput = document.getElementById('batch_template');
    const itemsInput = document.getElementById('batch_items');
    const previewList = document.getElementById('batch_preview_list');
    const countSpan = document.getElementById('batch_preview_count');
    const submitBtn = document.getElementById('btn-submit-batch');

    if (!templateInput || !itemsInput || !previewList) return;

    const template = templateInput.value.trim();
    const rawItems = itemsInput.value.split(/[\r\n,]+/);
    const items = [...new Set(rawItems.map(s => s.trim()).filter(Boolean))];

    countSpan.textContent = items.length;
    previewList.innerHTML = '';

    if (items.length === 0) {
        previewList.innerHTML = '<p class="text-gray-400 italic">Enter candidates above to preview questions...</p>';
        submitBtn.textContent = 'Launch Entire Series';
        return;
    }

    submitBtn.textContent = `Launch Entire Series (${items.length} Markets) \u2192`;

    items.forEach((item, idx) => {
        const q = template.includes('{item}') ? template.replace('{item}', item) : `${template} - ${item}`;
        const div = document.createElement('div');
        div.className = 'py-1 flex items-center justify-between gap-2';
        div.innerHTML = `<span class="font-medium text-gray-800"><span class="text-indigo-600 font-mono text-[11px] mr-1.5">#${idx+1}</span>${escapeHtml(q)}</span><span class="text-[10px] text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded font-bold">Yes/No</span>`;
        previewList.appendChild(div);
    });
}

function escapeHtml(str) {
    return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function toggleSeriesView(view) {
    const board = document.getElementById('series-view-board');
    const cards = document.getElementById('series-view-cards');
    const btnBoard = document.getElementById('btn-view-board');
    const btnCards = document.getElementById('btn-view-cards');

    if (view === 'cards') {
        board.classList.add('hidden');
        cards.classList.remove('hidden');
        btnCards.classList.add('bg-white', 'text-indigo-700', 'shadow-xs');
        btnCards.classList.remove('text-gray-600');
        btnBoard.classList.remove('bg-white', 'text-indigo-700', 'shadow-xs');
        btnBoard.classList.add('text-gray-600');
    } else {
        cards.classList.add('hidden');
        board.classList.remove('hidden');
        btnBoard.classList.add('bg-white', 'text-indigo-700', 'shadow-xs');
        btnBoard.classList.remove('text-gray-600');
        btnCards.classList.remove('bg-white', 'text-indigo-700', 'shadow-xs');
        btnCards.classList.add('text-gray-600');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const initialTab = urlParams.get('tab');
    if (initialTab === 'create' || initialTab === 'resolved') {
        switchHomeTab(initialTab);
    }
    if (urlParams.get('mode') === 'batch') {
        switchCreateMode('batch');
    }
});
</script>

<?php require_once 'footer.php'; ?>