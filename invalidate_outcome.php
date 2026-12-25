<?php
require_once __DIR__ . '/db_connect.php';

// --- Security Check ---
if (!isset($_SESSION['user_id'])) {
    header("Location: /crystal-ballpark/login.php");
    exit();
}

// --- Input Validation ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['market_id']) || !isset($_POST['outcome_index'])) {
    header("Location: /crystal-ballpark/");
    exit();
}

require_csrf('/crystal-ballpark/');

$user_id = (int)$_SESSION['user_id'];
$active_workspace_id = cb_get_active_workspace_id($conn, $user_id);

if (!is_workspace_admin($conn, $user_id, $active_workspace_id)) {
    header("Location: /crystal-ballpark/index.php?error=" . urlencode("You are not authorized to perform this action."));
    exit();
}

$market_id = (int)$_POST['market_id'];
$outcome_to_invalidate = (int)$_POST['outcome_index'];

$conn->begin_transaction();
try {
    // Lock the market row (scoped to active workspace)
    $market_stmt = $conn->prepare("SELECT invalidated_outcomes FROM prdct_markets WHERE market_id = ? AND workspace_id = ? FOR UPDATE");
    $market_stmt->bind_param("ii", $market_id, $active_workspace_id);
    $market_stmt->execute();
    $market_res = $market_stmt->get_result();

    if ($market_res->num_rows === 0) {
        throw new Exception("Market not found in this workspace.");
    }

    $market_data = $market_res->fetch_assoc();
    $market_stmt->close();

    $invalidated_outcomes = !empty($market_data['invalidated_outcomes']) ? json_decode($market_data['invalidated_outcomes'], true) : [];

    if (!in_array($outcome_to_invalidate, $invalidated_outcomes)) {
        $invalidated_outcomes[] = $outcome_to_invalidate;
    }

    sort($invalidated_outcomes);
    $new_invalidated_json = json_encode($invalidated_outcomes);

    $update_stmt = $conn->prepare("UPDATE prdct_markets SET invalidated_outcomes = ? WHERE market_id = ? AND workspace_id = ?");
    $update_stmt->bind_param("sii", $new_invalidated_json, $market_id, $active_workspace_id);
    $update_stmt->execute();
    $update_stmt->close();

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    header("Location: /crystal-ballpark/market.php?id=$market_id&error=" . urlencode($e->getMessage()));
    exit();
}

header("Location: /crystal-ballpark/market.php?id=$market_id&success=" . urlencode("Outcome successfully invalidated."));
exit();
