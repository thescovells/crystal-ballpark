<?php
require_once __DIR__ . '/db_connect.php';

// 1. Security and Input Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['resolve_market'])) {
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
$winning_outcome_index = isset($_POST['winning_outcome_index']) ? (int)$_POST['winning_outcome_index'] : -1;

if ($market_id <= 0 || $winning_outcome_index < 0) {
    die("Invalid market or outcome specified.");
}

// Verify the current user is a workspace admin
if (!is_workspace_admin($conn, $user_id, $active_workspace_id)) {
    die("You are not authorized to perform this action in this workspace.");
}

// 2. Database Transaction for Resolution
$conn->begin_transaction();

try {
    // Lock the market row (scoped to active workspace) to prevent concurrent resolutions
    $market_stmt = $conn->prepare("SELECT status FROM prdct_markets WHERE market_id = ? AND workspace_id = ? FOR UPDATE");
    $market_stmt->bind_param("ii", $market_id, $active_workspace_id);
    $market_stmt->execute();
    $market_result = $market_stmt->get_result();

    if ($market_result->num_rows === 0) {
        throw new Exception("Market not found in this workspace.");
    }
    $market = $market_result->fetch_assoc();
    $market_stmt->close();

    if ($market['status'] !== 'open') {
        throw new Exception("This market has already been resolved.");
    }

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

    // Pay out each winner's workspace wallet
    foreach ($winners as $winner) {
        $payout_amount = (float)$winner['num_shares'] * 1.00;
        $winner_uid = (int)$winner['user_id'];

        $update_wallet_stmt = $conn->prepare(
            "UPDATE prdct_wallets SET balance = balance + ? WHERE user_id = ? AND workspace_id = ?"
        );
        $update_wallet_stmt->bind_param("dii", $payout_amount, $winner_uid, $active_workspace_id);
        $update_wallet_stmt->execute();
        $update_wallet_stmt->close();
    }

    // Update the market to resolved status
    $resolve_stmt = $conn->prepare(
        "UPDATE prdct_markets SET status = 'resolved', winning_outcome_index = ?, resolution_date = CURRENT_TIMESTAMP WHERE market_id = ? AND workspace_id = ?"
    );
    $resolve_stmt->bind_param("iii", $winning_outcome_index, $market_id, $active_workspace_id);
    $resolve_stmt->execute();
    $resolve_stmt->close();

    $conn->commit();

    $success_message = "Market successfully resolved. Payouts (1.00 Credit per winning share) have been distributed to winners.";
    header("Location: market.php?id=$market_id&success=" . urlencode($success_message));
    exit();
} catch (Exception $e) {
    $conn->rollback();
    $error_message = "Error resolving market: " . $e->getMessage();
    header("Location: market.php?id=$market_id&error=" . urlencode($error_message));
    exit();
}
