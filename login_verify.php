<?php
require_once __DIR__ . '/db_connect.php';

if (!isset($_GET['token']) || trim((string)$_GET['token']) === '') {
    header("Location: login.php?error=" . urlencode("Login token not provided."));
    exit();
}

$token = trim((string)$_GET['token']);
$token_hash = hash('sha256', $token);

$token_stmt = $conn->prepare("SELECT token_id, user_id, expires_at FROM prdct_login_tokens WHERE token_hash = ?");
$token_stmt->bind_param("s", $token_hash);
$token_stmt->execute();
$token_result = $token_stmt->get_result();

if ($token_result->num_rows > 0) {
    $token_data = $token_result->fetch_assoc();
    $token_id = (int)$token_data['token_id'];

    // Delete the token immediately (whether expired or valid) using a prepared statement
    $del_stmt = $conn->prepare("DELETE FROM prdct_login_tokens WHERE token_id = ?");
    $del_stmt->bind_param("i", $token_id);
    $del_stmt->execute();
    $del_stmt->close();

    if (strtotime($token_data['expires_at']) < time()) {
        $error = "Login link has expired. Please request a new one.";
        header("Location: login.php?error=" . urlencode($error));
        exit();
    }

    session_regenerate_id(true);
    $uid = (int)$token_data['user_id'];
    $_SESSION['user_id'] = $uid;
    // Initialize/validate active workspace & wallet for this user
    cb_init_workspace($conn, $uid);

    header("Location: index.php");
    exit();
}

$token_stmt->close();
$error = "Invalid login link. Please try again.";
header("Location: login.php?error=" . urlencode($error));
exit();
