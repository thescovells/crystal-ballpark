<?php
require_once __DIR__ . '/db_connect.php';

// 1. Security and Input Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['delete_market'])) {
    die("Invalid request method.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_csrf('index.php');

$user_id = (int)$_SESSION['user_id'];
$active_workspace_id = cb_get_active_workspace_id($conn, $user_id);
$market_id = isset($_POST['market_id']) ? (int)$_POST['market_id'] : 0;

if ($market_id <= 0) {
    die("Invalid market specified.");
}

// Verify the current user is a workspace admin
if (!is_workspace_admin($conn, $user_id, $active_workspace_id)) {
    die("You are not authorized to perform this action in this workspace.");
}

// 2. Database Transaction for Deletion & Safe Refunds
$conn->begin_transaction();

try {
    // Lock the market row (scoped to active workspace)
    $market_stmt = $conn->prepare("SELECT market_id, market_question FROM prdct_markets WHERE market_id = ? AND workspace_id = ? FOR UPDATE");
    $market_stmt->bind_param("ii", $market_id, $active_workspace_id);
    $market_stmt->execute();
    $market_res = $market_stmt->get_result();

    if ($market_res->num_rows === 0) {
        throw new Exception("Market not found in this workspace.");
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

        if ($net_spent > 0) {
            $update_wallet_stmt = $conn->prepare("UPDATE prdct_wallets SET balance = balance + ? WHERE user_id = ? AND workspace_id = ?");
            $update_wallet_stmt->bind_param("dii", $net_spent, $trader_id, $active_workspace_id);
            $update_wallet_stmt->execute();
            $update_wallet_stmt->close();

            $refunds_count++;
            $total_refunded += $net_spent;
        }
    }
    $trades_check_stmt->close();

    // Remove portfolios
    $del_portfolios = $conn->prepare("DELETE FROM prdct_portfolios WHERE market_id = ?");
    $del_portfolios->bind_param("i", $market_id);
    $del_portfolios->execute();
    $del_portfolios->close();

    // Remove trade logs
    $del_trades = $conn->prepare("DELETE FROM prdct_trades WHERE market_id = ?");
    $del_trades->bind_param("i", $market_id);
    $del_trades->execute();
    $del_trades->close();

    // Unlink any user proposals that resulted in this market
    $unlink_proposals = $conn->prepare("UPDATE prdct_proposals SET created_market_id = NULL WHERE created_market_id = ? AND workspace_id = ?");
    $unlink_proposals->bind_param("ii", $market_id, $active_workspace_id);
    $unlink_proposals->execute();
    $unlink_proposals->close();

    // Finally, delete the market itself
    $del_market = $conn->prepare("DELETE FROM prdct_markets WHERE market_id = ? AND workspace_id = ?");
    $del_market->bind_param("ii", $market_id, $active_workspace_id);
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
