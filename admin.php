<?php
require_once __DIR__ . '/header.php'; // Contains session start, workspace init, and user validation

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

// Double-check workspace admin status
if (!$is_workspace_admin) {
    safe_redirect("index.php");
}

// Enforce CSRF on all state-changing POST requests in admin.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('admin.php');
}

// Handle adding funds to a workspace member's wallet
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_funds'])) {
    $user_to_update = (int)$_POST['user_id'];
    $amount_to_add = (float)$_POST['amount'];

    if ($amount_to_add > 0 && is_workspace_member($conn, $user_to_update, $active_workspace_id)) {
        cb_ensure_user_wallet($conn, $active_workspace_id, $user_to_update, (float)$active_workspace['default_balance']);
        $update_wallet_stmt = $conn->prepare("UPDATE prdct_wallets SET balance = balance + ? WHERE user_id = ? AND workspace_id = ?");
        $update_wallet_stmt->bind_param("dii", $amount_to_add, $user_to_update, $active_workspace_id);
        $update_wallet_stmt->execute();
        $update_wallet_stmt->close();
    }

    safe_redirect("admin.php?tab=users");
}

// Handle updating a workspace member's display name by admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user_name'])) {
    $user_to_update = (int)$_POST['user_id'];
    $new_name = trim($_POST['name'] ?? '');

    if (is_workspace_member($conn, $user_to_update, $active_workspace_id)) {
        $update_name_stmt = $conn->prepare("UPDATE prdct_users SET name = ? WHERE user_id = ?");
        $update_name_stmt->bind_param("si", $new_name, $user_to_update);
        $update_name_stmt->execute();
        $update_name_stmt->close();
    }

    safe_redirect("admin.php?tab=users");
}

// Handle proposal approval & market launch (scoped to active workspace)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_proposal'])) {
    $proposal_id = (int)$_POST['proposal_id'];
    $question = trim($_POST['market_question'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $b_value = max(1, (int)($_POST['b_value'] ?? 100));
    $feedback = trim($_POST['admin_feedback'] ?? '');
    
    $outcomes_raw = explode(',', $_POST['outcomes'] ?? '');
    $outcomes = array_values(array_filter(array_map('trim', $outcomes_raw)));
    if (count($outcomes) < 2) {
        $outcomes = ['Yes', 'No'];
    }

    if (!empty($question) && count($outcomes) >= 2) {
        $cat_val = !empty($category) ? $category : null;
        $outcomes_json = json_encode($outcomes);
        $shares_json = json_encode(array_fill(0, count($outcomes), 0));
        
        // Verify proposal belongs to active workspace and find author
        $prop_query = $conn->prepare("SELECT user_id FROM prdct_proposals WHERE proposal_id = ? AND workspace_id = ?");
        $prop_query->bind_param("ii", $proposal_id, $active_workspace_id);
        $prop_query->execute();
        $prop_row = $prop_query->get_result()->fetch_assoc();
        $prop_query->close();

        if ($prop_row) {
            $creator_id = !empty($prop_row['user_id']) ? (int)$prop_row['user_id'] : (int)$current_user['user_id'];

            $create_stmt = $conn->prepare("INSERT INTO prdct_markets (workspace_id, creator_user_id, market_question, category, outcomes, b_value, outstanding_shares) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $create_stmt->bind_param("iisssis", $active_workspace_id, $creator_id, $question, $cat_val, $outcomes_json, $b_value, $shares_json);
            $create_stmt->execute();
            $new_market_id = $create_stmt->insert_id;
            $create_stmt->close();

            $fb_val = !empty($feedback) ? $feedback : null;
            $upd_stmt = $conn->prepare("UPDATE prdct_proposals SET status = 'approved', created_market_id = ?, admin_feedback = ? WHERE proposal_id = ? AND workspace_id = ?");
            $upd_stmt->bind_param("isii", $new_market_id, $fb_val, $proposal_id, $active_workspace_id);
            $upd_stmt->execute();
            $upd_stmt->close();
        }
    }

    safe_redirect("admin.php?tab=proposals&success=" . urlencode("Market successfully launched from proposal!"));
}

// Handle proposal rejection (scoped to active workspace)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_proposal'])) {
    $proposal_id = (int)$_POST['proposal_id'];
    $feedback = trim($_POST['admin_feedback'] ?? '');

    $fb_val = !empty($feedback) ? $feedback : null;
    $upd_stmt = $conn->prepare("UPDATE prdct_proposals SET status = 'rejected', admin_feedback = ? WHERE proposal_id = ? AND workspace_id = ?");
    $upd_stmt->bind_param("sii", $fb_val, $proposal_id, $active_workspace_id);
    $upd_stmt->execute();
    $upd_stmt->close();

    safe_redirect("admin.php?tab=proposals&info=" . urlencode("Proposal marked as declined."));
}

// Handle creating a new competition (scoped to active workspace)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['create_competition']) || (isset($_POST['action']) && $_POST['action'] === 'create_competition'))) {
    try {
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $prize_1st = trim($_POST['prize_first'] ?? $_POST['prize_1st'] ?? '');
        $prize_2nd = trim($_POST['prize_second'] ?? $_POST['prize_2nd'] ?? '');
        $prize_3rd = trim($_POST['prize_third'] ?? $_POST['prize_3rd'] ?? '');
        $prizes_text = trim($_POST['prize_notes'] ?? $_POST['prizes_text'] ?? '');
        $min_wager = max(0, (float)($_POST['min_wager_credits'] ?? 100));
        $min_markets = max(1, (int)($_POST['min_markets_count'] ?? 2));
        
        $starts_at_raw = trim($_POST['starts_at'] ?? '');
        $starts_at = !empty($starts_at_raw) ? date('Y-m-d H:i:s', strtotime($starts_at_raw)) : date('Y-m-d H:i:s');
        
        $ends_at_raw = trim($_POST['ends_at'] ?? '');
        $ends_at = !empty($ends_at_raw) ? date('Y-m-d H:i:s', strtotime($ends_at_raw)) : null;
        $created_by = (int)$current_user['user_id'];

        if (empty($title) || empty($category)) {
            throw new Exception("Competition title and target series category are required.");
        }

        $c_stmt = $conn->prepare("
            INSERT INTO prdct_competitions 
            (workspace_id, title, category, description, prize_1st, prize_2nd, prize_3rd, prizes_text, min_wager_credits, min_markets_count, starts_at, ends_at, status, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)
        ");
        if (!$c_stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        $c_stmt->bind_param("isssssssdissi", $active_workspace_id, $title, $category, $description, $prize_1st, $prize_2nd, $prize_3rd, $prizes_text, $min_wager, $min_markets, $starts_at, $ends_at, $created_by);

        if (!$c_stmt->execute()) {
            throw new Exception("Database execute error: " . $c_stmt->error);
        }
        $c_stmt->close();

        safe_redirect("admin.php?tab=competitions&success=" . urlencode("Trading Competition \"{$title}\" launched successfully!"));
    } catch (Exception $e) {
        safe_redirect("admin.php?tab=competitions&error=" . urlencode("Could not save competition: " . $e->getMessage()));
    }
}

// Handle editing an existing competition (scoped to active workspace)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['edit_competition']) || (isset($_POST['action']) && $_POST['action'] === 'edit_competition'))) {
    try {
        $comp_id = (int)($_POST['competition_id'] ?? $_POST['id'] ?? 0);
        if ($comp_id <= 0) {
            throw new Exception("Invalid competition ID.");
        }

        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = trim($_POST['status'] ?? 'active');
        if (!in_array($status, ['active', 'completed', 'cancelled'])) {
            $status = 'active';
        }

        $prize_1st = trim($_POST['prize_first'] ?? $_POST['prize_1st'] ?? '');
        $prize_2nd = trim($_POST['prize_second'] ?? $_POST['prize_2nd'] ?? '');
        $prize_3rd = trim($_POST['prize_third'] ?? $_POST['prize_3rd'] ?? '');
        $prizes_text = trim($_POST['prize_notes'] ?? $_POST['prizes_text'] ?? '');
        
        $min_wager = max(0, (float)($_POST['min_wager_credits'] ?? 100));
        $min_markets = max(1, (int)($_POST['min_markets_count'] ?? 2));
        
        $starts_at_raw = trim($_POST['starts_at'] ?? '');
        $starts_at = !empty($starts_at_raw) ? date('Y-m-d H:i:s', strtotime($starts_at_raw)) : date('Y-m-d H:i:s');
        
        $ends_at_raw = trim($_POST['ends_at'] ?? '');
        $ends_at = !empty($ends_at_raw) ? date('Y-m-d H:i:s', strtotime($ends_at_raw)) : null;

        if (empty($title) || empty($category)) {
            throw new Exception("Competition title and target series category are required.");
        }

        $upd_stmt = $conn->prepare("
            UPDATE prdct_competitions 
            SET title = ?, category = ?, description = ?, prize_1st = ?, prize_2nd = ?, prize_3rd = ?, prizes_text = ?, min_wager_credits = ?, min_markets_count = ?, starts_at = ?, ends_at = ?, status = ?
            WHERE competition_id = ? AND workspace_id = ?
        ");
        if (!$upd_stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        $upd_stmt->bind_param("sssssssdisssii", $title, $category, $description, $prize_1st, $prize_2nd, $prize_3rd, $prizes_text, $min_wager, $min_markets, $starts_at, $ends_at, $status, $comp_id, $active_workspace_id);

        if (!$upd_stmt->execute()) {
            throw new Exception("Database execute error: " . $upd_stmt->error);
        }
        $upd_stmt->close();

        safe_redirect("admin.php?tab=competitions&success=" . urlencode("Competition \"{$title}\" updated successfully!"));
    } catch (Exception $e) {
        safe_redirect("admin.php?tab=competitions&error=" . urlencode("Could not update competition: " . $e->getMessage()));
    }
}

// Handle updating competition status (scoped to active workspace)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['update_competition_status']) || (isset($_POST['action']) && $_POST['action'] === 'update_competition_status'))) {
    try {
        $comp_id = (int)($_POST['competition_id'] ?? $_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        if ($comp_id > 0 && in_array($status, ['active', 'completed', 'cancelled'])) {
            $upd_comp = $conn->prepare("UPDATE prdct_competitions SET status = ? WHERE competition_id = ? AND workspace_id = ?");
            if ($upd_comp) {
                $upd_comp->bind_param("sii", $status, $comp_id, $active_workspace_id);
                $upd_comp->execute();
                $upd_comp->close();
            }
        }
        safe_redirect("admin.php?tab=competitions&info=" . urlencode("Competition status updated to {$status}."));
    } catch (Exception $e) {
        safe_redirect("admin.php?tab=competitions&error=" . urlencode("Status update error: " . $e->getMessage()));
    }
}

// Handle deleting competition (scoped to active workspace)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['delete_competition']) || (isset($_POST['action']) && $_POST['action'] === 'delete_competition'))) {
    try {
        $comp_id = (int)($_POST['competition_id'] ?? $_POST['id'] ?? 0);
        if ($comp_id > 0) {
            $del_comp = $conn->prepare("DELETE FROM prdct_competitions WHERE competition_id = ? AND workspace_id = ?");
            if ($del_comp) {
                $del_comp->bind_param("ii", $comp_id, $active_workspace_id);
                $del_comp->execute();
                $del_comp->close();
            }
        }
        safe_redirect("admin.php?tab=competitions&info=" . urlencode("Competition removed."));
    } catch (Exception $e) {
        safe_redirect("admin.php?tab=competitions&error=" . urlencode("Delete error: " . $e->getMessage()));
    }
}

// --- Data Fetching (scoped to active workspace) ---

// 1. Fetch workspace members and their workspace wallet balances
$all_users = [];
$users_stmt = $conn->prepare("
    SELECT u.user_id, u.name, u.email, COALESCE(w.balance, ?) AS balance
    FROM prdct_workspace_members wm
    JOIN prdct_users u ON wm.user_id = u.user_id
    LEFT JOIN prdct_wallets w ON u.user_id = w.user_id AND w.workspace_id = wm.workspace_id
    WHERE wm.workspace_id = ?
    ORDER BY COALESCE(NULLIF(u.name, ''), u.email)
");
$ws_default_bal = (float)($active_workspace['default_balance'] ?? 1000.00);
$users_stmt->bind_param("di", $ws_default_bal, $active_workspace_id);
$users_stmt->execute();
$users_result = $users_stmt->get_result();
while ($row = $users_result->fetch_assoc()) {
    $all_users[] = $row;
}
$users_stmt->close();

// 1b. Fetch workspace proposals
$all_proposals = [];
$pending_proposals = [];
$reviewed_proposals = [];
try {
    $prop_stmt = $conn->prepare("
        SELECT p.*, u.name as user_name, u.email as user_email, m.market_question as active_question 
        FROM prdct_proposals p 
        LEFT JOIN prdct_users u ON p.user_id = u.user_id 
        LEFT JOIN prdct_markets m ON p.created_market_id = m.market_id 
        WHERE p.workspace_id = ?
        ORDER BY p.created_at DESC
    ");
    if ($prop_stmt) {
        $prop_stmt->bind_param("i", $active_workspace_id);
        $prop_stmt->execute();
        $prop_res = $prop_stmt->get_result();
        while ($row = $prop_res->fetch_assoc()) {
            $all_proposals[] = $row;
            if ($row['status'] === 'pending') {
                $pending_proposals[] = $row;
            } else {
                $reviewed_proposals[] = $row;
            }
        }
        $prop_stmt->close();
    }
} catch (Exception $e) {}

// 1c. Fetch workspace competitions
$all_competitions = [];
$comp_query_error = null;
try {
    $comp_stmt = $conn->prepare("SELECT * FROM prdct_competitions WHERE workspace_id = ? ORDER BY created_at DESC");
    if ($comp_stmt) {
        $comp_stmt->bind_param("i", $active_workspace_id);
        $comp_stmt->execute();
        $comp_res = $comp_stmt->get_result();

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

        $users_map = [];
        foreach ($all_users as $u) {
            $users_map[(int)$u['user_id']] = $u;
        }

        while ($row = $comp_res->fetch_assoc()) {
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

            $cb = (int)($row['created_by'] ?? 0);
            $row['creator_name'] = $users_map[$cb]['name'] ?? 'Admin';
            $row['creator_email'] = $users_map[$cb]['email'] ?? '';
            
            $all_competitions[] = $row;
        }
        $comp_stmt->close();
    } else {
        $comp_query_error = $conn->error;
    }
} catch (Exception $e) {
    $comp_query_error = $e->getMessage();
}

// Fetch unique categories for competition creation (scoped to active workspace)
$available_categories = [];
try {
    $cats_stmt = $conn->prepare("SELECT DISTINCT category FROM prdct_markets WHERE workspace_id = ? AND category IS NOT NULL AND category != '' ORDER BY category ASC");
    if ($cats_stmt) {
        $cats_stmt->bind_param("i", $active_workspace_id);
        $cats_stmt->execute();
        $cats_res = $cats_stmt->get_result();
        while ($row = $cats_res->fetch_assoc()) {
            $available_categories[] = $row['category'];
        }
        $cats_stmt->close();
    }
} catch (Exception $e) {}

// 2. Fetch all holdings data in active workspace
$holdings_by_user = [];
$holdings_by_market = [];

$holdings_stmt = $conn->prepare("
    SELECT
        p.user_id,
        u.name as user_name,
        p.market_id,
        m.market_question,
        p.outcome_index,
        m.outcomes,
        p.num_shares
    FROM
        prdct_portfolios p
    JOIN
        prdct_users u ON p.user_id = u.user_id
    JOIN
        prdct_markets m ON p.market_id = m.market_id
    WHERE
        m.workspace_id = ? AND p.num_shares > 0.0001
    ORDER BY
        u.name, m.market_question, p.outcome_index
");
$holdings_stmt->bind_param("i", $active_workspace_id);
$holdings_stmt->execute();
$holdings_result = $holdings_stmt->get_result();
if ($holdings_result) {
    while ($row = $holdings_result->fetch_assoc()) {
        $outcomes_array = json_decode($row['outcomes'], true);
        $outcome_text = $outcomes_array[$row['outcome_index']] ?? 'Unknown Outcome';

        $holdings_by_user[$row['user_id']]['user_name'] = $row['user_name'];
        $holdings_by_user[$row['user_id']]['markets'][$row['market_id']]['market_question'] = $row['market_question'];
        $holdings_by_user[$row['user_id']]['markets'][$row['market_id']]['holdings'][] = [
            'outcome' => $outcome_text,
            'shares' => $row['num_shares']
        ];

        $holdings_by_market[$row['market_id']]['market_question'] = $row['market_question'];
        $holdings_by_market[$row['market_id']]['users'][$row['user_id']]['user_name'] = $row['user_name'];
        $holdings_by_market[$row['market_id']]['users'][$row['user_id']]['holdings'][] = [
            'outcome' => $outcome_text,
            'shares' => $row['num_shares']
        ];
    }
}
$holdings_stmt->close();

?>

<div class="container mx-auto p-4">
    <h1 class="text-3xl font-bold mb-6">Admin Dashboard</h1>

    <?php if (isset($_GET['success'])): ?>
        <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2">
            <span class="font-bold">✓</span>
            <span><?php echo htmlspecialchars($_GET['success']); ?></span>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-center gap-2">
            <span class="font-bold">⚠️</span>
            <span><?php echo htmlspecialchars($_GET['error']); ?></span>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['info'])): ?>
        <div class="mb-6 p-4 rounded-xl bg-gray-50 border border-gray-200 text-gray-700 flex items-center gap-2">
            <span>ℹ️</span>
            <span><?php echo htmlspecialchars($_GET['info']); ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($comp_query_error)): ?>
        <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 flex items-center gap-2 text-sm">
            <span class="font-bold">⚠️ Competition Query Error:</span>
            <span><?php echo htmlspecialchars($comp_query_error); ?></span>
        </div>
    <?php endif; ?>

    <div class="w-full">
        <div class="mb-4 border-b border-gray-200">
            <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="adminTab" role="tablist">
                <li class="mr-2" role="presentation">
                    <button class="inline-block p-4 border-b-2 rounded-t-lg" id="users-tab" type="button" role="tab">Users & Balances</button>
                </li>
                <li class="mr-2" role="presentation">
                    <button class="inline-block p-4 border-b-2 rounded-t-lg flex items-center gap-1.5" id="proposals-tab" type="button" role="tab">
                        <span>Market Proposals</span>
                        <?php if (count($pending_proposals) > 0): ?>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-rose-500 text-white"><?php echo count($pending_proposals); ?></span>
                        <?php endif; ?>
                    </button>
                </li>
                <li class="mr-2" role="presentation">
                    <button class="inline-block p-4 border-b-2 rounded-t-lg" id="by-user-tab" type="button" role="tab">Holdings by User</button>
                </li>
                <li class="mr-2" role="presentation">
                    <button class="inline-block p-4 border-b-2 rounded-t-lg" id="by-market-tab" type="button" role="tab">Holdings by Market</button>
                </li>
                <li class="mr-2" role="presentation">
                    <button class="inline-block p-4 border-b-2 rounded-t-lg flex items-center gap-1.5" id="competitions-tab" type="button" role="tab">
                        <span>🏆 Competitions</span>
                        <?php 
                        $active_comps_count = 0;
                        foreach ($all_competitions as $c) {
                            if ($c['status'] === 'active') $active_comps_count++;
                        }
                        if ($active_comps_count > 0): 
                        ?>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-amber-500 text-white"><?php echo $active_comps_count; ?></span>
                        <?php endif; ?>
                    </button>
                </li>
            </ul>
        </div>
        <div id="adminTabContent">
            <!-- Users & Balances Tab -->
            <div class="hidden p-4 rounded-lg bg-white shadow-md" id="users" role="tabpanel">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance (Credits)</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($all_users as $user): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <form action="admin.php" method="POST" class="flex items-center space-x-2">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                        <input type="hidden" name="update_user_name" value="1">
                                        <div class="space-y-0.5">
                                            <div class="flex items-center space-x-1.5">
                                                <input 
                                                    type="text" 
                                                    name="name" 
                                                    value="<?php echo htmlspecialchars($user['name']); ?>" 
                                                    placeholder="Enter display name..." 
                                                    class="text-sm font-medium text-gray-900 border border-gray-300 rounded px-2 py-1 w-48 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                                                >
                                                <button type="submit" class="text-xs bg-gray-100 hover:bg-indigo-50 hover:text-indigo-600 text-gray-700 font-medium px-2 py-1 rounded transition border border-gray-200">
                                                    Save
                                                </button>
                                            </div>
                                            <div class="text-xs text-gray-500 pl-1"><?php echo htmlspecialchars($user['email']); ?></div>
                                        </div>
                                    </form>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-800"><?php echo number_format($user['balance'], 2); ?> Credits</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <form action="admin.php" method="POST" class="inline-flex items-center">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                        <input type="number" name="amount" step="10" class="w-24 text-sm rounded-md border-gray-300" placeholder="Credits">
                                        <button type="submit" name="add_funds" class="ml-2 text-sm text-white bg-indigo-600 hover:bg-indigo-700 rounded-md px-3 py-1">Grant Credits</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Market Proposals Tab -->
            <div class="hidden p-6 rounded-2xl bg-white shadow-md space-y-8" id="proposals" role="tabpanel">
                <!-- Pending Proposals Section -->
                <div>
                    <div class="flex items-center justify-between pb-4 border-b border-gray-100 mb-6">
                        <div>
                            <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                                <span>Pending Proposals</span>
                                <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-amber-100 text-amber-800">
                                    <?php echo count($pending_proposals); ?> awaiting review
                                </span>
                            </h2>
                            <p class="text-xs text-gray-500 mt-0.5">Review user-submitted prediction questions, customize parameters, and launch directly to active markets.</p>
                        </div>
                    </div>

                    <?php if (empty($pending_proposals)): ?>
                        <div class="text-center py-10 bg-gray-50 rounded-xl border border-dashed border-gray-200">
                            <span class="text-3xl">✨</span>
                            <p class="text-sm font-semibold text-gray-700 mt-2">No pending proposals</p>
                            <p class="text-xs text-gray-400 mt-0.5">All user-suggested markets have been reviewed.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-6">
                            <?php foreach ($pending_proposals as $prop): 
                                $raw_outcomes = json_decode($prop['outcomes'] ?? '', true);
                                $p_outcomes = is_array($raw_outcomes) ? $raw_outcomes : ['Yes', 'No'];
                                $author_name = !empty($prop['user_name']) ? $prop['user_name'] : explode('@', $prop['user_email'])[0];
                            ?>
                                <div class="bg-gray-50/70 border border-gray-200 rounded-xl p-6 transition hover:border-indigo-200">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-gray-200/80 mb-4">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-xs font-semibold text-gray-700">
                                                Suggested by <strong class="text-gray-900"><?php echo htmlspecialchars($author_name); ?></strong> (<?php echo htmlspecialchars($prop['user_email']); ?>)
                                            </span>
                                            <span class="text-gray-300">&bull;</span>
                                            <span class="text-xs text-gray-400"><?php echo date('M d, Y H:i', strtotime($prop['created_at'])); ?></span>
                                        </div>
                                        <?php if (!empty($prop['category'])): ?>
                                            <span class="text-[10px] font-bold uppercase tracking-wider bg-indigo-100 text-indigo-800 px-2.5 py-0.5 rounded self-start sm:self-auto">
                                                <?php echo htmlspecialchars($prop['category']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Editable Launch Form -->
                                    <form action="admin.php" method="POST" class="space-y-4">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="proposal_id" value="<?php echo $prop['proposal_id']; ?>">

                                        <div>
                                            <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                                                Market Question
                                            </label>
                                            <input 
                                                type="text" 
                                                name="market_question" 
                                                value="<?php echo htmlspecialchars($prop['market_question']); ?>" 
                                                required 
                                                class="w-full text-sm font-medium text-gray-900 border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                            >
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                            <div>
                                                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                                                    Category / Series
                                                </label>
                                                <input 
                                                    type="text" 
                                                    name="category" 
                                                    value="<?php echo htmlspecialchars($prop['category'] ?? ''); ?>" 
                                                    placeholder="e.g. Glastonbury 2025" 
                                                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2"
                                                >
                                            </div>
                                            <div>
                                                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                                                    Outcomes (comma-separated)
                                                </label>
                                                <input 
                                                    type="text" 
                                                    name="outcomes" 
                                                    value="<?php echo htmlspecialchars(implode(', ', $p_outcomes)); ?>" 
                                                    required 
                                                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2"
                                                >
                                            </div>
                                            <div>
                                                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                                                    Liquidity Parameter (b)
                                                </label>
                                                <input 
                                                    type="number" 
                                                    name="b_value" 
                                                    min="1" 
                                                    value="100" 
                                                    required 
                                                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2"
                                                >
                                            </div>
                                        </div>

                                        <?php if (!empty($prop['rationale'])): ?>
                                            <div class="bg-white p-3 rounded-lg border border-gray-200 text-xs text-gray-600">
                                                <span class="font-bold text-gray-700">Proposer Note / Source:</span>
                                                <p class="mt-0.5"><?php echo nl2br(htmlspecialchars($prop['rationale'])); ?></p>
                                            </div>
                                        <?php endif; ?>

                                        <div>
                                            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">
                                                Admin Note / Feedback to User (optional)
                                            </label>
                                            <input 
                                                type="text" 
                                                name="admin_feedback" 
                                                placeholder="e.g. Great question! Adjusted wording slightly for clarity."
                                                class="w-full text-xs border border-gray-200 rounded-lg px-3 py-1.5"
                                            >
                                        </div>

                                        <div class="pt-2 flex items-center justify-between gap-4 border-t border-gray-200/80">
                                            <button 
                                                type="submit" 
                                                name="reject_proposal" 
                                                onclick="return confirm('Are you sure you want to decline this proposal?');"
                                                class="text-xs font-semibold text-rose-600 hover:text-rose-800 bg-rose-50 hover:bg-rose-100 px-3 py-2 rounded-lg border border-rose-200 transition"
                                            >
                                                ✕ Decline Proposal
                                            </button>
                                            <button 
                                                type="submit" 
                                                name="approve_proposal" 
                                                class="inline-flex items-center px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow transition"
                                            >
                                                ✓ Approve &amp; Launch Market
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Previously Reviewed Proposals Section -->
                <?php if (!empty($reviewed_proposals)): ?>
                    <div class="pt-8 border-t border-gray-200">
                        <h3 class="text-base font-bold text-gray-800 mb-4">Proposal History (<?php echo count($reviewed_proposals); ?>)</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left font-semibold text-gray-500 uppercase">Status</th>
                                        <th class="px-4 py-2 text-left font-semibold text-gray-500 uppercase">Question</th>
                                        <th class="px-4 py-2 text-left font-semibold text-gray-500 uppercase">Category</th>
                                        <th class="px-4 py-2 text-left font-semibold text-gray-500 uppercase">Proposer</th>
                                        <th class="px-4 py-2 text-left font-semibold text-gray-500 uppercase">Date</th>
                                        <th class="px-4 py-2 text-left font-semibold text-gray-500 uppercase">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white">
                                    <?php foreach ($reviewed_proposals as $prop): 
                                        $is_app = ($prop['status'] === 'approved');
                                    ?>
                                        <tr>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <?php if ($is_app): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">Approved</span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">Declined</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 font-medium text-gray-900 max-w-xs truncate">
                                                <?php echo htmlspecialchars($prop['market_question']); ?>
                                            </td>
                                            <td class="px-4 py-3 text-gray-500">
                                                <?php echo htmlspecialchars($prop['category'] ?? '-'); ?>
                                            </td>
                                            <td class="px-4 py-3 text-gray-600">
                                                <?php echo htmlspecialchars($prop['user_name'] ?: $prop['user_email']); ?>
                                            </td>
                                            <td class="px-4 py-3 text-gray-400 whitespace-nowrap">
                                                <?php echo date('M d, Y', strtotime($prop['created_at'])); ?>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <?php if ($is_app && !empty($prop['created_market_id'])): ?>
                                                    <a href="market.php?id=<?php echo $prop['created_market_id']; ?>" class="text-indigo-600 hover:text-indigo-800 font-semibold underline">
                                                        View Market #<?php echo $prop['created_market_id']; ?> &rarr;
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-gray-400">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Holdings by User Tab -->
            <div class="hidden p-4 rounded-lg bg-white shadow-md" id="by-user" role="tabpanel">
                <div class="space-y-8">
                    <?php if (empty($holdings_by_user)): ?>
                        <p class="text-gray-500">No holdings found.</p>
                    <?php else: ?>
                        <?php foreach ($holdings_by_user as $user_id => $user_data): 
                            $u_markets = (isset($user_data['markets']) && is_array($user_data['markets'])) ? $user_data['markets'] : [];
                        ?>
                            <div class="border-b pb-8 mb-8">
                                <h3 class="text-xl font-bold text-gray-800 mb-4"><?php echo htmlspecialchars($user_data['user_name'] ?? 'User #' . $user_id); ?></h3>
                                <div class="space-y-4">
                                    <?php foreach ($u_markets as $market_id => $market_data): 
                                        $m_holdings = (isset($market_data['holdings']) && is_array($market_data['holdings'])) ? $market_data['holdings'] : [];
                                    ?>
                                        <div class="pl-4">
                                            <h4 class="font-semibold text-gray-700"><?php echo htmlspecialchars($market_data['market_question'] ?? ''); ?></h4>
                                            <ul class="list-disc pl-6 mt-2 text-sm">
                                                <?php foreach ($m_holdings as $holding): ?>
                                                    <li>
                                                        <span class="font-medium"><?php echo round($holding['shares'] ?? 0, 2); ?></span> shares of <span class="font-semibold text-indigo-600"><?php echo htmlspecialchars($holding['outcome'] ?? ''); ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Holdings by Market Tab -->
            <div class="hidden p-4 rounded-lg bg-white shadow-md" id="by-market" role="tabpanel">
                <div class="space-y-8">
                     <?php if (empty($holdings_by_market)): ?>
                        <p class="text-gray-500">No holdings found.</p>
                    <?php else: ?>
                        <?php foreach ($holdings_by_market as $market_id => $market_data): 
                            $m_users = (isset($market_data['users']) && is_array($market_data['users'])) ? $market_data['users'] : [];
                        ?>
                            <div class="border-b pb-8 mb-8">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                                    <h3 class="text-xl font-bold text-gray-800"><?php echo htmlspecialchars($market_data['market_question'] ?? ''); ?></h3>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <a href="market.php?id=<?php echo $market_id; ?>" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 rounded-lg transition">
                                            View Market &rarr;
                                        </a>
                                        <form action="delete_market.php" method="POST" onsubmit="return confirm('WARNING: Are you sure you want to permanently delete this market? Forecasters who placed bets will be refunded their credits.');" class="inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="market_id" value="<?php echo $market_id; ?>">
                                            <button type="submit" name="delete_market" class="text-xs font-semibold text-red-600 hover:text-red-800 bg-red-50 hover:bg-red-100 px-3 py-1.5 rounded-lg transition">
                                                🗑️ Delete Market
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                <div class="space-y-4">
                                    <?php foreach ($m_users as $user_id => $user_data): 
                                        $u_holdings = (isset($user_data['holdings']) && is_array($user_data['holdings'])) ? $user_data['holdings'] : [];
                                    ?>
                                        <div class="pl-4">
                                            <h4 class="font-semibold text-gray-700"><?php echo htmlspecialchars($user_data['user_name'] ?? 'User #' . $user_id); ?></h4>
                                            <ul class="list-disc pl-6 mt-2 text-sm">
                                                <?php foreach ($u_holdings as $holding): ?>
                                                    <li>
                                                        <span class="font-medium"><?php echo round($holding['shares'] ?? 0, 2); ?></span> shares of <span class="font-semibold text-indigo-600"><?php echo htmlspecialchars($holding['outcome'] ?? ''); ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Trading Competitions Tab -->
            <div class="hidden space-y-8" id="competitions" role="tabpanel">
                <!-- Launch Competition Form Card -->
                <div class="bg-white rounded-2xl p-6 sm:p-8 shadow-sm border border-gray-200">
                    <div class="flex items-start justify-between gap-4 mb-6 border-b border-gray-100 pb-5">
                        <div>
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 mb-2">
                                <span>🏆 Series Trading Tournament</span>
                            </div>
                            <h2 class="text-2xl font-bold text-gray-900">Launch a Trading Competition</h2>
                            <p class="text-sm text-gray-500 mt-1">
                                Launch a competitive trading leaderboard tied to a specific market series (e.g. Glastonbury Lineup, Q3 Tech Earnings). Forecasters wager their standard credits and compete for prizes based on highest net gains within that series!
                            </p>
                        </div>
                    </div>

                    <form action="admin.php" method="POST" class="space-y-6">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="create_competition">
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="comp_title" class="block text-sm font-semibold text-gray-700 mb-1">Competition Title <span class="text-rose-500">*</span></label>
                                <input type="text" id="comp_title" name="title" required placeholder="e.g. Glastonbury 2026 Lineup Forecaster Showdown" class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none text-sm transition">
                            </div>

                            <div>
                                <label for="comp_category" class="block text-sm font-semibold text-gray-700 mb-1">Target Series / Category <span class="text-rose-500">*</span></label>
                                <div class="relative">
                                    <input type="text" id="comp_category" name="category" list="series-options" required placeholder="Select or type category name" class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none text-sm transition">
                                    <datalist id="series-options">
                                        <?php foreach ($available_categories as $cat): ?>
                                            <option value="<?php echo htmlspecialchars($cat); ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <p class="text-xs text-gray-400 mt-1">Only trades and holdings on markets matching this series count towards competition PnL.</p>
                            </div>
                        </div>

                        <div>
                            <label for="comp_desc" class="block text-sm font-semibold text-gray-700 mb-1">Competition Description & Rules Summary</label>
                            <textarea id="comp_desc" name="description" rows="2" placeholder="Briefly describe the theme, schedule, and why participants should join..." class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none text-sm transition"></textarea>
                        </div>

                        <!-- Prizes Configuration -->
                        <div class="p-5 rounded-xl bg-gradient-to-r from-amber-50/70 via-orange-50/40 to-yellow-50/70 border border-amber-200">
                            <h3 class="text-base font-bold text-amber-900 mb-1 flex items-center gap-2">
                                <span>🎁 Prize Distribution</span>
                            </h3>
                            <p class="text-xs text-amber-700 mb-4">Set custom rewards for top forecasters (vouchers, gift cards, company trophies, or team perks).</p>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                                <div>
                                    <label for="prize_first" class="block text-xs font-bold text-amber-900 mb-1 flex items-center gap-1.5">
                                        <span>🥇 1st Place Prize</span>
                                    </label>
                                    <input type="text" id="prize_first" name="prize_first" placeholder="e.g. $100 Amazon Voucher" class="w-full px-3.5 py-2 rounded-lg border border-amber-300 bg-white focus:ring-2 focus:ring-amber-500 outline-none text-sm">
                                </div>
                                <div>
                                    <label for="prize_second" class="block text-xs font-bold text-amber-900 mb-1 flex items-center gap-1.5">
                                        <span>🥈 2nd Place Prize</span>
                                    </label>
                                    <input type="text" id="prize_second" name="prize_second" placeholder="e.g. $50 Uber Eats Voucher" class="w-full px-3.5 py-2 rounded-lg border border-amber-300 bg-white focus:ring-2 focus:ring-amber-500 outline-none text-sm">
                                </div>
                                <div>
                                    <label for="prize_third" class="block text-xs font-bold text-amber-900 mb-1 flex items-center gap-1.5">
                                        <span>🥉 3rd Place Prize</span>
                                    </label>
                                    <input type="text" id="prize_third" name="prize_third" placeholder="e.g. Desk Trophy + $25 Voucher" class="w-full px-3.5 py-2 rounded-lg border border-amber-300 bg-white focus:ring-2 focus:ring-amber-500 outline-none text-sm">
                                </div>
                            </div>

                            <div>
                                <label for="prize_notes" class="block text-xs font-semibold text-amber-800 mb-1">Additional Prize Notes / Payout Terms</label>
                                <input type="text" id="prize_notes" name="prize_notes" placeholder="e.g. Winners will be contacted on Slack by HR to receive electronic vouchers." class="w-full px-3.5 py-2 rounded-lg border border-amber-300 bg-white focus:ring-2 focus:ring-amber-500 outline-none text-xs">
                            </div>
                        </div>

                        <!-- Qualification Criteria & Timing -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div>
                                <label for="min_wager_credits" class="block text-xs font-bold text-gray-700 mb-1">Min Credits Wagered</label>
                                <div class="relative">
                                    <input type="number" id="min_wager_credits" name="min_wager_credits" min="0" step="10" value="100" class="w-full pl-8 pr-3 py-2 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                                    <span class="absolute left-3 top-2 text-xs font-bold text-gray-400">₵</span>
                                </div>
                                <p class="text-[11px] text-gray-400 mt-1">Total wagered across series to qualify.</p>
                            </div>

                            <div>
                                <label for="min_markets_count" class="block text-xs font-bold text-gray-700 mb-1">Min Markets Traded</label>
                                <input type="number" id="min_markets_count" name="min_markets_count" min="1" step="1" value="2" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                                <p class="text-[11px] text-gray-400 mt-1">Prevents 1-market "all in" gambles.</p>
                            </div>

                            <div>
                                <label for="starts_at" class="block text-xs font-bold text-gray-700 mb-1">Competition Starts At</label>
                                <input type="datetime-local" id="starts_at" name="starts_at" value="<?php echo date('Y-m-d\TH:i'); ?>" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs focus:ring-2 focus:ring-amber-500 outline-none">
                                <p class="text-[11px] text-gray-400 mt-1">Trades before this do not count.</p>
                            </div>

                            <div>
                                <label for="ends_at" class="block text-xs font-bold text-gray-700 mb-1">Competition Deadline (Ends At)</label>
                                <input type="datetime-local" id="ends_at" name="ends_at" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs focus:ring-2 focus:ring-amber-500 outline-none">
                                <p class="text-[11px] text-gray-400 mt-1">Leaderboard snapshot & closure date.</p>
                            </div>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit" name="create_competition" value="1" class="px-6 py-3 rounded-xl bg-gradient-to-r from-amber-500 to-amber-600 hover:from-amber-600 hover:to-amber-700 text-white font-bold text-sm shadow-md hover:shadow-lg transition flex items-center gap-2 cursor-pointer">
                                <span>🏆 Launch Competition</span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Existing Competitions List -->
                <div class="bg-white rounded-2xl p-6 sm:p-8 shadow-sm border border-gray-200">
                    <h3 class="text-xl font-bold text-gray-900 mb-4 flex items-center gap-2">
                        <span>📋 All Competitions</span>
                        <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-gray-100 text-gray-600"><?php echo count($all_competitions); ?></span>
                    </h3>

                    <?php if (empty($all_competitions)): ?>
                        <div class="text-center py-12 border-2 border-dashed border-gray-200 rounded-2xl">
                            <div class="text-4xl mb-2">🏆</div>
                            <h4 class="font-bold text-gray-700 text-base">No competitions launched yet</h4>
                            <p class="text-sm text-gray-400 mt-1">Use the form above to launch your first series trading competition.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach ($all_competitions as $comp): 
                                $cid = (int)($comp['competition_id'] ?? $comp['id'] ?? 0);
                            ?>
                                <?php 
                                $status_colors = [
                                    'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'completed' => 'bg-blue-50 text-blue-700 border-blue-200',
                                    'cancelled' => 'bg-gray-100 text-gray-600 border-gray-200',
                                ];
                                $status_badge_class = $status_colors[$comp['status']] ?? 'bg-gray-100 text-gray-700 border-gray-200';
                                ?>
                                <div class="border border-gray-200 rounded-2xl p-5 hover:border-gray-300 transition bg-white flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                                    <div class="space-y-2 flex-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold uppercase tracking-wide border <?php echo $status_badge_class; ?>">
                                                ● <?php echo htmlspecialchars($comp['status']); ?>
                                            </span>
                                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                Series: <?php echo htmlspecialchars($comp['category']); ?>
                                            </span>
                                            <span class="text-xs text-gray-400">
                                                <?php echo (int)$comp['total_series_markets']; ?> markets (<?php echo (int)$comp['open_series_markets']; ?> open)
                                            </span>
                                        </div>

                                        <h4 class="text-lg font-bold text-gray-900 truncate">
                                            <?php echo htmlspecialchars($comp['title']); ?>
                                        </h4>

                                        <?php if (!empty($comp['description'])): ?>
                                            <p class="text-xs text-gray-600 line-clamp-2"><?php echo htmlspecialchars($comp['description']); ?></p>
                                        <?php endif; ?>

                                        <!-- Prizes & Rules summary chips -->
                                        <div class="flex flex-wrap items-center gap-3 pt-1 text-xs">
                                            <?php if (!empty($comp['prize_first'])): ?>
                                                <span class="font-medium text-amber-700 bg-amber-50 px-2 py-1 rounded-md border border-amber-200">🥇 <?php echo htmlspecialchars($comp['prize_first']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($comp['prize_second'])): ?>
                                                <span class="font-medium text-slate-700 bg-slate-100 px-2 py-1 rounded-md border border-slate-200">🥈 <?php echo htmlspecialchars($comp['prize_second']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($comp['prize_third'])): ?>
                                                <span class="font-medium text-amber-800 bg-orange-50 px-2 py-1 rounded-md border border-orange-200">🥉 <?php echo htmlspecialchars($comp['prize_third']); ?></span>
                                            <?php endif; ?>
                                            <span class="text-gray-400">|</span>
                                            <span class="text-gray-500">Min wager: <strong><?php echo number_format($comp['min_wager_credits'], 0); ?> credits</strong></span>
                                            <span class="text-gray-500">Min markets: <strong><?php echo (int)$comp['min_markets_count']; ?></strong></span>
                                            <?php if (!empty($comp['ends_at'])): ?>
                                                <span class="text-gray-500">Ends: <strong><?php echo date('M j, Y H:i', strtotime($comp['ends_at'])); ?></strong></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Action buttons -->
                                    <div class="flex flex-wrap items-center gap-2 shrink-0 border-t lg:border-t-0 pt-3 lg:pt-0">
                                        <a href="competitions.php?id=<?php echo $cid; ?>" class="px-3.5 py-2 rounded-xl text-xs font-bold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition flex items-center gap-1.5">
                                            <span>📊 Standings</span>
                                        </a>

                                        <button type="button" onclick='openEditModal(<?php echo htmlspecialchars(json_encode($comp), ENT_QUOTES, 'UTF-8'); ?>)' class="px-3.5 py-2 rounded-xl text-xs font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition flex items-center gap-1.5">
                                            <span>✏️ Edit</span>
                                        </button>

                                        <?php if ($comp['status'] === 'active'): ?>
                                            <form action="admin.php" method="POST" class="inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="update_competition_status">
                                                <input type="hidden" name="competition_id" value="<?php echo $cid; ?>">
                                                <input type="hidden" name="status" value="completed">
                                                <button type="submit" onclick="return confirm('Complete this competition and freeze the final standings?');" class="px-3 py-2 rounded-xl text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition">
                                                    🏁 Mark Completed
                                                </button>
                                            </form>
                                            <form action="admin.php" method="POST" class="inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="update_competition_status">
                                                <input type="hidden" name="competition_id" value="<?php echo $cid; ?>">
                                                <input type="hidden" name="status" value="cancelled">
                                                <button type="submit" onclick="return confirm('Cancel this competition?');" class="px-3 py-2 rounded-xl text-xs font-bold text-gray-600 bg-gray-50 hover:bg-gray-100 border border-gray-200 transition">
                                                    🛑 Cancel
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form action="admin.php" method="POST" class="inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="update_competition_status">
                                                <input type="hidden" name="competition_id" value="<?php echo $cid; ?>">
                                                <input type="hidden" name="status" value="active">
                                                <button type="submit" class="px-3 py-2 rounded-xl text-xs font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition">
                                                    🔄 Re-activate
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <form action="admin.php" method="POST" class="inline" onsubmit="return confirm('Are you sure you want to delete this competition? (Market trading history will not be affected).');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_competition">
                                            <input type="hidden" name="competition_id" value="<?php echo $cid; ?>">
                                            <button type="submit" class="p-2 rounded-xl text-xs font-bold text-red-600 bg-red-50 hover:bg-red-100 border border-red-200 transition" title="Delete Competition">
                                                🗑️
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Competition Modal -->
<div id="editCompModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-gray-200">
        <div class="sticky top-0 bg-white/95 backdrop-blur-xs px-6 py-4 border-b border-gray-100 flex items-center justify-between z-10">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center font-bold text-base">
                    ✏️
                </div>
                <div>
                    <h3 class="font-bold text-lg text-gray-900 leading-tight">Edit Trading Competition</h3>
                    <p class="text-xs text-gray-500">Update tournament title, series, prizes, qualification criteria, or dates.</p>
                </div>
            </div>
            <button type="button" onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600 text-2xl font-light w-8 h-8 flex items-center justify-center rounded-xl hover:bg-gray-100 transition">&times;</button>
        </div>
        
        <form action="admin.php" method="POST" class="p-6 space-y-6">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="edit_competition">
            <input type="hidden" name="competition_id" id="edit_comp_id" value="">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Competition Title <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" name="title" id="edit_title" required class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Target Series / Category <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" name="category" id="edit_category" list="series-options" required class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Status
                    </label>
                    <select name="status" id="edit_status" class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none bg-white transition">
                        <option value="active">🟢 Active</option>
                        <option value="completed">🏁 Completed</option>
                        <option value="cancelled">🛑 Cancelled</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Description & Rules Summary
                    </label>
                    <textarea name="description" id="edit_description" rows="3" placeholder="Briefly describe the competition rules and schedule..." class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition"></textarea>
                </div>
            </div>

            <!-- Prizes Box -->
            <div class="p-5 bg-gradient-to-br from-amber-50/70 to-orange-50/40 rounded-2xl border border-amber-200/80 space-y-4">
                <div class="flex items-center gap-2">
                    <span class="text-base">🏆</span>
                    <h4 class="text-xs font-bold text-amber-900 uppercase tracking-wider">Tournament Prizes</h4>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-amber-800 mb-1">🥇 1st Place Prize</label>
                        <input type="text" name="prize_first" id="edit_prize_first" placeholder="e.g. $100 Voucher" class="w-full text-xs border border-amber-300/80 rounded-xl px-3 py-2 bg-white outline-none focus:ring-2 focus:ring-amber-500">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">🥈 2nd Place Prize</label>
                        <input type="text" name="prize_second" id="edit_prize_second" placeholder="e.g. $50 Voucher" class="w-full text-xs border border-gray-300 rounded-xl px-3 py-2 bg-white outline-none focus:ring-2 focus:ring-amber-500">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-orange-800 mb-1">🥉 3rd Place Prize</label>
                        <input type="text" name="prize_third" id="edit_prize_third" placeholder="e.g. $25 Voucher" class="w-full text-xs border border-orange-300/80 rounded-xl px-3 py-2 bg-white outline-none focus:ring-2 focus:ring-amber-500">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-gray-600 mb-1">Prize Claim & Award Instructions (Optional)</label>
                    <input type="text" name="prize_notes" id="edit_prize_notes" placeholder="e.g. Vouchers emailed upon series resolution" class="w-full text-xs border border-gray-300 rounded-xl px-3 py-2 bg-white outline-none focus:ring-2 focus:ring-amber-500">
                </div>
            </div>

            <!-- Qualification Criteria -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Min Wager (Credits)
                    </label>
                    <input type="number" step="1" min="0" name="min_wager_credits" id="edit_min_wager_credits" class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition">
                    <p class="text-[11px] text-gray-400 mt-1">Total wagered on this series required to qualify.</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Min Distinct Markets Traded
                    </label>
                    <input type="number" step="1" min="1" name="min_markets_count" id="edit_min_markets_count" class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition">
                    <p class="text-[11px] text-gray-400 mt-1">Prevents single-market all-in bets.</p>
                </div>
            </div>

            <!-- Schedule -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Start Time
                    </label>
                    <input type="datetime-local" name="starts_at" id="edit_starts_at" class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition">
                    <p class="text-[11px] text-gray-400 mt-1">Trades placed before this time are excluded from PnL.</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Closing / End Deadline (Optional)
                    </label>
                    <input type="datetime-local" name="ends_at" id="edit_ends_at" class="w-full text-sm border border-gray-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-amber-500 outline-none transition">
                    <p class="text-[11px] text-gray-400 mt-1">Leave empty if ongoing until market resolution.</p>
                </div>
            </div>

            <!-- Actions -->
            <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                <button type="button" onclick="closeEditModal()" class="px-5 py-2.5 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-100 transition">
                    Cancel
                </button>
                <button type="submit" class="px-6 py-2.5 rounded-xl text-sm font-bold text-white bg-amber-600 hover:bg-amber-700 shadow-sm transition">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function formatForDatetimeLocal(dtStr) {
    if (!dtStr) return '';
    const cleanStr = dtStr.replace(' ', 'T');
    const d = new Date(cleanStr);
    if (isNaN(d.getTime())) return '';
    const pad = (n) => n < 10 ? '0' + n : n;
    const year = d.getFullYear();
    const month = pad(d.getMonth() + 1);
    const day = pad(d.getDate());
    const hours = pad(d.getHours());
    const minutes = pad(d.getMinutes());
    return `${year}-${month}-${day}T${hours}:${minutes}`;
}

function openEditModal(comp) {
    if (!comp) return;
    document.getElementById('edit_comp_id').value = comp.competition_id || comp.id || '';
    document.getElementById('edit_title').value = comp.title || '';
    document.getElementById('edit_category').value = comp.category || '';
    document.getElementById('edit_status').value = comp.status || 'active';
    document.getElementById('edit_description').value = comp.description || '';
    document.getElementById('edit_prize_first').value = comp.prize_first || comp.prize_1st || '';
    document.getElementById('edit_prize_second').value = comp.prize_second || comp.prize_2nd || '';
    document.getElementById('edit_prize_third').value = comp.prize_third || comp.prize_3rd || '';
    document.getElementById('edit_prize_notes').value = comp.prize_notes || comp.prizes_text || '';
    document.getElementById('edit_min_wager_credits').value = comp.min_wager_credits !== undefined ? comp.min_wager_credits : 100;
    document.getElementById('edit_min_markets_count').value = comp.min_markets_count !== undefined ? comp.min_markets_count : 2;
    document.getElementById('edit_starts_at').value = formatForDatetimeLocal(comp.starts_at);
    document.getElementById('edit_ends_at').value = formatForDatetimeLocal(comp.ends_at);

    const modal = document.getElementById('editCompModal');
    if (modal) {
        modal.classList.remove('hidden');
    }
}

function closeEditModal() {
    const modal = document.getElementById('editCompModal');
    if (modal) {
        modal.classList.add('hidden');
    }
}

const modalEl = document.getElementById('editCompModal');
if (modalEl) {
    modalEl.addEventListener('click', function(e) {
        if (e.target === modalEl) {
            closeEditModal();
        }
    });
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeEditModal();
    }
});

document.addEventListener('DOMContentLoaded', function () {
    const tabs = [
        { trigger: document.getElementById('users-tab'), content: document.getElementById('users'), id: 'users' },
        { trigger: document.getElementById('proposals-tab'), content: document.getElementById('proposals'), id: 'proposals' },
        { trigger: document.getElementById('by-user-tab'), content: document.getElementById('by-user'), id: 'by-user' },
        { trigger: document.getElementById('by-market-tab'), content: document.getElementById('by-market'), id: 'by-market' },
        { trigger: document.getElementById('competitions-tab'), content: document.getElementById('competitions'), id: 'competitions' }
    ];
    
    const activeClasses = 'border-indigo-500 text-indigo-600';
    const inactiveClasses = 'border-transparent text-gray-500 hover:text-gray-600 hover:border-gray-300';

    function switchTab(activeTab) {
        tabs.forEach(tab => {
            if (tab.trigger === activeTab.trigger) {
                tab.trigger.classList.remove(...inactiveClasses.split(' '));
                tab.trigger.classList.add(...activeClasses.split(' '));
                tab.content.classList.remove('hidden');
                tab.trigger.setAttribute('aria-selected', 'true');
            } else {
                tab.trigger.classList.remove(...activeClasses.split(' '));
                tab.trigger.classList.add(...inactiveClasses.split(' '));
                tab.content.classList.add('hidden');
                tab.trigger.setAttribute('aria-selected', 'false');
            }
        });
        
        // Update URL for state persistence
        const url = new URL(window.location);
        url.searchParams.set('tab', activeTab.id);
        window.history.pushState({}, '', url);
    }

    tabs.forEach(tab => {
        if(tab.trigger) {
            tab.trigger.addEventListener('click', (e) => {
                e.preventDefault();
                switchTab(tab);
            });
        }
    });

    // Switch to tab based on URL parameter
    const urlParams = new URLSearchParams(window.location.search);
    const requestedTabId = urlParams.get('tab') || 'users';
    const initialTab = tabs.find(t => t.id === requestedTabId) || tabs[0];
    
    switchTab(initialTab);

    // Auto-open edit modal if edit_comp_id is provided in URL
    const editCompId = urlParams.get('edit_comp_id');
    if (editCompId) {
        const allComps = <?php echo json_encode($all_competitions); ?>;
        const targetComp = allComps.find(c => String(c.competition_id || c.id) === String(editCompId));
        if (targetComp) {
            const compTab = tabs.find(t => t.id === 'competitions') || tabs[4];
            switchTab(compTab);
            openEditModal(targetComp);
        }
    }
});
</script>

<?php require_once 'footer.php'; ?>