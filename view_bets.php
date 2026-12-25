<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';
require_once __DIR__ . '/session_init.php';

// If no user is logged in, or if the user is not an admin, redirect to login page.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['user_id'];

// Fetch current user's details and role
$user_stmt = $conn->prepare("SELECT * FROM prdct_users WHERE user_id = ?");
$user_stmt->bind_param("i", $admin_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$current_user = $user_result->fetch_assoc();
$user_stmt->close();

if ($current_user['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

if (!isset($_GET['user_id'])) {
    die("User ID not specified.");
}

$user_id = (int)$_GET['user_id'];

// Fetch user's details
$user_stmt = $conn->prepare("SELECT * FROM prdct_users WHERE user_id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user = $user_result->fetch_assoc();
$user_stmt->close();

// Fetch user's bets
$bets = [];
$bets_query = "SELECT t.trade_type, t.num_shares, t.trade_cost, t.trade_time, m.market_question, m.outcomes, t.outcome_index FROM prdct_trades t JOIN prdct_markets m ON t.market_id = m.market_id WHERE t.user_id = ? ORDER BY t.trade_time DESC";
$bets_stmt = $conn->prepare($bets_query);
$bets_stmt->bind_param("i", $user_id);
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
    <title>View Bets - prdct</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 text-gray-800">

    <header class="bg-white shadow-md">
        <div class="container mx-auto px-4 py-2 flex justify-between items-center">
            <a href="index.php" class="text-2xl font-bold text-indigo-600">prdct</a>
            <div class="flex items-center space-x-4">
                <a href="admin.php" class="text-sm text-gray-500 hover:text-gray-700">Admin Dashboard</a>
                <a href="logout.php" class="text-sm text-gray-500 hover:text-gray-700">Logout</a>
            </div>
        </div>
    </header>

    <div class="container mx-auto p-4">
        <h1 class="text-3xl font-bold mb-6">Predictions for <?php echo htmlspecialchars($user['email']); ?></h1>

        <div class="bg-white p-6 rounded-lg shadow-md">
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
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?php echo htmlspecialchars($bet['market_question']); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars(json_decode($bet['outcomes'])[$bet['outcome_index']]); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars(ucfirst($bet['trade_type'])); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo round($bet['num_shares'], 2); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-800"><?php echo number_format($bet['trade_cost'], 2); ?> Credits</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo $bet['trade_time']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>
