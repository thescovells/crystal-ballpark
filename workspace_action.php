<?php
/**
 * Crystal Ballpark — Workspace Switch, Create, and Join-by-Invite Handler
 */
require_once __DIR__ . '/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_csrf('index.php');

$user_id = (int)$_SESSION['user_id'];
cb_ensure_schema_upgrades($conn);

$action = trim((string)($_POST['workspace_action'] ?? ''));

if ($action === 'switch') {
    $target_ws_id = (int)($_POST['workspace_id'] ?? 0);
    if ($target_ws_id > 0 && is_workspace_member($conn, $user_id, $target_ws_id)) {
        $_SESSION['active_workspace_id'] = $target_ws_id;
        // Clear impersonation when switching workspaces
        if (isset($_SESSION['original_admin_id'])) {
            $_SESSION['user_id'] = (int)$_SESSION['original_admin_id'];
            unset($_SESSION['original_admin_id']);
        }
        cb_ensure_user_wallet($conn, $target_ws_id, (int)$_SESSION['user_id']);
        header("Location: index.php");
        exit();
    }
    header("Location: index.php?error=" . urlencode("You do not have access to that workspace."));
    exit();
}

if ($action === 'create') {
    $ws_name = trim((string)($_POST['workspace_name'] ?? ''));
    $default_balance = (float)($_POST['default_balance'] ?? 1000.00);
    if ($ws_name === '') {
        header("Location: index.php?error=" . urlencode("Please enter a workspace name."));
        exit();
    }
    if ($default_balance < 10 || $default_balance > 1000000) {
        $default_balance = 1000.00;
    }

    $actor_id = isset($_SESSION['original_admin_id']) ? (int)$_SESSION['original_admin_id'] : $user_id;
    $ws = cb_create_workspace($conn, $actor_id, $ws_name, $default_balance);
    if (isset($_SESSION['original_admin_id'])) {
        $_SESSION['user_id'] = $actor_id;
        unset($_SESSION['original_admin_id']);
    }
    $_SESSION['active_workspace_id'] = (int)$ws['id'];

    header("Location: index.php?success=" . urlencode("Workspace \"{$ws['name']}\" created! Share invite code {$ws['invite_code']} with your team."));
    exit();
}

if ($action === 'join') {
    $code = strtoupper(trim((string)($_POST['invite_code'] ?? '')));
    if ($code === '') {
        header("Location: index.php?error=" . urlencode("Please enter a workspace invite code."));
        exit();
    }

    $stmt = $conn->prepare("SELECT id, name, default_balance FROM prdct_workspaces WHERE UPPER(invite_code) = ? LIMIT 1");
    $stmt->bind_param("s", $code);
    $stmt->execute();
    $ws = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$ws) {
        header("Location: index.php?error=" . urlencode("No workspace found with invite code \"{$code}\"."));
        exit();
    }

    $ws_id = (int)$ws['id'];
    $actor_id = isset($_SESSION['original_admin_id']) ? (int)$_SESSION['original_admin_id'] : $user_id;
    if (isset($_SESSION['original_admin_id'])) {
        $_SESSION['user_id'] = $actor_id;
        unset($_SESSION['original_admin_id']);
    }

    $ins = $conn->prepare("INSERT IGNORE INTO prdct_workspace_members (workspace_id, user_id, role) VALUES (?, ?, 'member')");
    $ins->bind_param("ii", $ws_id, $actor_id);
    $ins->execute();
    $ins->close();

    cb_ensure_user_wallet($conn, $ws_id, $actor_id, (float)$ws['default_balance']);
    $_SESSION['active_workspace_id'] = $ws_id;

    header("Location: index.php?success=" . urlencode("Joined workspace \"{$ws['name']}\" successfully!"));
    exit();
}

header("Location: index.php");
exit();
