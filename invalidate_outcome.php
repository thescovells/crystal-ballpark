<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';
// Remove header.php to prevent HTML output which breaks the redirect
// require_once 'header.php'; 

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session_init.php';
}

// --- Security Check ---
if (!isset($_SESSION['user_id'])) {
    header("Location: /prdct/login.php");
    exit();
}

// Verify admin role
$admin_check_stmt = $conn->prepare("SELECT role FROM prdct_users WHERE user_id = ?");
$admin_check_stmt->bind_param("i", $_SESSION['user_id']);
$admin_check_stmt->execute();
$result = $admin_check_stmt->get_result();
$current_user_role = $result->fetch_assoc()['role'] ?? 'user';
$admin_check_stmt->close();

if ($current_user_role !== 'admin') {
    header("Location: /prdct/login.php");
    exit();
}

// --- Input Validation ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['market_id']) || !isset($_POST['outcome_index'])) {
    // If the request is not a POST or parameters are missing, do nothing.
    header("Location: /prdct/");
    exit();
}

$market_id = (int)$_POST['market_id'];
$outcome_to_invalidate = (int)$_POST['outcome_index'];

$conn->begin_transaction();
try {
    // Lock the market row to prevent race conditions
    $market_stmt = $conn->prepare("SELECT invalidated_outcomes FROM prdct_markets WHERE market_id = ? FOR UPDATE");
    $market_stmt->bind_param("i", $market_id);
    $market_stmt->execute();
    $market_res = $market_stmt->get_result();
    
    if ($market_res->num_rows === 0) {
        throw new Exception("Market not found.");
    }
    
    $market_data = $market_res->fetch_assoc();
    $market_stmt->close();

    // Get current invalidated outcomes, or initialize an empty array
    $invalidated_outcomes = !empty($market_data['invalidated_outcomes']) ? json_decode($market_data['invalidated_outcomes'], true) : [];

    // Add the new outcome to the array if it's not already there
    if (!in_array($outcome_to_invalidate, $invalidated_outcomes)) {
        $invalidated_outcomes[] = $outcome_to_invalidate;
    }

    // Sort for consistency, though not strictly necessary
    sort($invalidated_outcomes);

    // Encode back to JSON
    $new_invalidated_json = json_encode($invalidated_outcomes);

    // Update the database
    $update_stmt = $conn->prepare("UPDATE prdct_markets SET invalidated_outcomes = ? WHERE market_id = ?");
    $update_stmt->bind_param("si", $new_invalidated_json, $market_id);
    $update_stmt->execute();
    $update_stmt->close();

    // Commit the transaction
    $conn->commit();

} catch (Exception $e) {
    $conn->rollback();
    // Handle error - maybe redirect with an error message
    // For now, just redirecting to the market page.
    header("Location: /prdct/market.php?id=$market_id&error=" . urlencode($e->getMessage()));
    exit();
}

// --- Redirect back to the market page ---
// Redirect with a success message
header("Location: /prdct/market.php?id=$market_id&success=" . urlencode("Outcome successfully invalidated."));
exit();

?>