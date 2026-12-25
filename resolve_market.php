<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';
require_once __DIR__ . '/session_init.php';

// 1. Security and Input Validation
// --------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['resolve_market'])) {
    die("Invalid request method.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$market_id = isset($_POST['market_id']) ? (int)$_POST['market_id'] : 0;
$winning_outcome_index = isset($_POST['winning_outcome_index']) ? (int)$_POST['winning_outcome_index'] : -1;

if ($market_id <= 0 || $winning_outcome_index < 0) {
    die("Invalid market or outcome specified.");
}

// Verify the current user is an admin
$admin_check_stmt = $conn->prepare("SELECT role FROM prdct_users WHERE user_id = ?");
$admin_check_stmt->bind_param("i", $user_id);
$admin_check_stmt->execute();
$result = $admin_check_stmt->get_result();
$current_user_role = $result->fetch_assoc()['role'];
$admin_check_stmt->close();

if ($current_user_role !== 'admin') {
    die("You are not authorized to perform this action.");
}


// 2. Database Transaction for Resolution
// --------------------------------------
$conn->begin_transaction();

try {
    // Lock the market row to prevent concurrent resolutions
    $market_stmt = $conn->prepare("SELECT status FROM prdct_markets WHERE market_id = ? FOR UPDATE");
    $market_stmt->bind_param("i", $market_id);
    $market_stmt->execute();
    $market_result = $market_stmt->get_result();

    if ($market_result->num_rows === 0) {
        throw new Exception("Market not found.");
    }
    $market = $market_result->fetch_assoc();

    // Ensure the market is not already resolved
    if ($market['status'] !== 'open') {
        throw new Exception("This market has already been resolved.");
    }
    $market_stmt->close();

    // Find all winning shareholders
    $winners_stmt = $conn->prepare(
        "SELECT user_id, num_shares FROM prdct_portfolios WHERE market_id = ? AND outcome_index = ?"
    );
    $winners_stmt->bind_param("ii", $market_id, $winning_outcome_index);
    $winners_stmt->execute();
    $winners_result = $winners_stmt->get_result();
    
    $winners = [];
    while ($row = $winners_result->fetch_assoc()) {
        $winners[] = $row;
    }
    $winners_stmt->close();

    // Pay out each winner
    foreach ($winners as $winner) {
        $payout_amount = $winner['num_shares'] * 1.00; // Each share pays out $1

        $update_wallet_stmt = $conn->prepare(
            "UPDATE prdct_wallets SET balance = balance + ? WHERE user_id = ?"
        );
        $update_wallet_stmt->bind_param("di", $payout_amount, $winner['user_id']);
        $update_wallet_stmt->execute();
        $update_wallet_stmt->close();
    }

    // Update the market to resolved status
    $resolve_stmt = $conn->prepare(
        "UPDATE prdct_markets SET status = 'resolved', winning_outcome_index = ?, resolution_date = CURRENT_TIMESTAMP WHERE market_id = ?"
    );
    $resolve_stmt->bind_param("ii", $winning_outcome_index, $market_id);
    $resolve_stmt->execute();
    $resolve_stmt->close();

    // Commit the transaction
    $conn->commit();

    // Redirect back to the market page with a success message
    $success_message = "Market successfully resolved. Payouts (1.00 Credit per winning share) have been distributed to winners.";
    header("Location: market.php?id=$market_id&success=" . urlencode($success_message));
    exit();

} catch (Exception $e) {
    // If anything goes wrong, roll back the entire transaction
    $conn->rollback();
    $error_message = "Error resolving market: " . $e->getMessage();
    header("Location: market.php?id=$market_id&error=" . urlencode($error_message));
    exit();
}
?>
