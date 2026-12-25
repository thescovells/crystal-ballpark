<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';
require_once __DIR__ . '/session_init.php';

// 1. Security and Input Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['delete_market'])) {
    die("Invalid request method.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$market_id = isset($_POST['market_id']) ? (int)$_POST['market_id'] : 0;

if ($market_id <= 0) {
    die("Invalid market specified.");
}

// Verify the current user is an admin
$admin_check_stmt = $conn->prepare("SELECT role FROM prdct_users WHERE user_id = ?");
$admin_check_stmt->bind_param("i", $user_id);
$admin_check_stmt->execute();
$result = $admin_check_stmt->get_result();
$current_user_role = $result->num_rows > 0 ? $result->fetch_assoc()['role'] : 'user';
$admin_check_stmt->close();

if ($current_user_role !== 'admin') {
    die("You are not authorized to perform this action.");
}

// 2. Database Transaction for Deletion & Safe Refunds
$conn->begin_transaction();

try {
    // Lock the market row
    $market_stmt = $conn->prepare("SELECT market_id, market_question FROM prdct_markets WHERE market_id = ? FOR UPDATE");
    $market_stmt->bind_param("i", $market_id);
    $market_stmt->execute();
    $market_res = $market_stmt->get_result();

    if ($market_res->num_rows === 0) {
        throw new Exception("Market not found.");
    }
    $market = $market_res->fetch_assoc();
    $market_question = $market['market_question'];
    $market_stmt->close();

    // Check if any trades were placed on this market
    $trades_check_stmt = $conn->prepare("
        SELECT user_id, 
               SUM(CASE WHEN trade_type = 'buy' THEN trade_cost ELSE -trade_cost END) AS net_spent
        FROM prdct_trades 
        WHERE market_id = ? 
        GROUP BY user_id
    ");
    $trades_check_stmt->bind_param("i", $market_id);
    $trades_check_stmt->execute();
    $trades_res = $trades_check_stmt->get_result();

    $refunds_count = 0;
    $total_refunded = 0.0;

    while ($refund_row = $trades_res->fetch_assoc()) {
        $trader_id = (int)$refund_row['user_id'];
        $net_spent = (float)$refund_row['net_spent'];

        // If user has a positive net spend on this market, refund it back to their wallet
        if ($net_spent > 0) {
            $update_wallet_stmt = $conn->prepare("UPDATE prdct_wallets SET balance = balance + ? WHERE user_id = ?");
            $update_wallet_stmt->bind_param("di", $net_spent, $trader_id);
            $update_wallet_stmt->execute();
            $update_wallet_stmt->close();

            $refunds_count++;
            $total_refunded += $net_spent;
        }
    }
    $trades_check_stmt->close();

    // Remove portfolios (shares held in this market)
    $del_portfolios = $conn->prepare("DELETE FROM prdct_portfolios WHERE market_id = ?");
    $del_portfolios->bind_param("i", $market_id);
    $del_portfolios->execute();
    $del_portfolios->close();

    // Remove trade logs for this market
    $del_trades = $conn->prepare("DELETE FROM prdct_trades WHERE market_id = ?");
    $del_trades->bind_param("i", $market_id);
    $del_trades->execute();
    $del_trades->close();

    // Unlink any user proposals that resulted in this market
    $unlink_proposals = $conn->prepare("UPDATE prdct_proposals SET created_market_id = NULL WHERE created_market_id = ?");
    $unlink_proposals->bind_param("i", $market_id);
    $unlink_proposals->execute();
    $unlink_proposals->close();

    // Finally, delete the market itself
    $del_market = $conn->prepare("DELETE FROM prdct_markets WHERE market_id = ?");
    $del_market->bind_param("i", $market_id);
    $del_market->execute();
    $del_market->close();

    $conn->commit();

    $msg = "Market \"$market_question\" was successfully deleted.";
    if ($refunds_count > 0) {
        $msg .= " Refunded a total of " . number_format($total_refunded, 2) . " credits across $refunds_count forecaster(s).";
    }

    header("Location: index.php?info=" . urlencode($msg));
    exit();

} catch (Exception $e) {
    $conn->rollback();
    die("Error deleting market: " . htmlspecialchars($e->getMessage()));
}
