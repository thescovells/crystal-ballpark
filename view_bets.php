<?php
require_once __DIR__ . '/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$admin_id = (int)$_SESSION['user_id'];
$active_workspace_id = cb_get_active_workspace_id($conn, $admin_id);

if (!is_workspace_admin($conn, $admin_id, $active_workspace_id)) {
    header("Location: index.php");
    exit();
}

if (!isset($_GET['user_id'])) {
    die("User ID not specified.");
}

$target_user_id = (int)$_GET['user_id'];

// Verify target user is a member of the active workspace
if (!is_workspace_member($conn, $target_user_id, $active_workspace_id)) {
    die("User is not a member of this workspace.");
}

// Fetch user's details
$user_stmt = $conn->prepare("SELECT user_id, name, email FROM prdct_users WHERE user_id = ?");
$user_stmt->bind_param("i", $target_user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if (!$user) {
    die("User not found.");
}

// Fetch user's bets scoped to active workspace
$bets = [];
$bets_query = "
    SELECT t.trade_type, t.num_shares, t.trade_cost, t.trade_time, m.market_question, m.outcomes, t.outcome_index
    FROM prdct_trades t
    JOIN prdct_markets m ON t.market_id = m.market_id
    WHERE t.user_id = ? AND m.workspace_id = ?
    ORDER BY t.trade_time DESC
";
$bets_stmt = $conn->prepare($bets_query);
$bets_stmt->bind_param("ii", $target_user_id, $active_workspace_id);
$bets_stmt->execute();
$bets_result = $bets_stmt->get_result();
while ($row = $bets_result->fetch_assoc()) {
    $bets[] = $row;
}
$bets_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Bets - Crystal Ballpark</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 text-gray-800">

    <header class="bg-white shadow-md">
        <div class="container mx-auto px-4 py-2 flex justify-between items-center">
            <a href="index.php" class="text-2xl font-bold text-indigo-600">Crystal Ballpark</a>
            <div class="flex items-center space-x-4">
                <a href="admin.php" class="text-sm text-gray-500 hover:text-gray-700">Admin Dashboard</a>
                <a href="logout.php" class="text-sm text-gray-500 hover:text-gray-700">Logout</a>
            </div>
        </div>
    </header>

    <div class="container mx-auto p-4">
        <h1 class="text-3xl font-bold mb-6">Predictions for <?php echo htmlspecialchars($user['email']); ?></h1>

        <div class="bg-white p-6 rounded-lg shadow-md overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Market</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outcome</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Shares</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Credits</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Time</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($bets as $bet): ?>
                        <?php $outcomes_arr = json_decode($bet['outcomes'], true) ?: []; ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?php echo htmlspecialchars($bet['market_question']); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($outcomes_arr[$bet['outcome_index']] ?? 'Unknown'); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars(ucfirst($bet['trade_type'])); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo round($bet['num_shares'], 2); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-800"><?php echo number_format($bet['trade_cost'], 2); ?> Credits</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($bet['trade_time']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>
