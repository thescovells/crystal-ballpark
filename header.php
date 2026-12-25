<?php
if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/lmsr.php';

// If no user is logged in, redirect to login page.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Initialize and validate active workspace (auto-provisions personal workspace if user has none)
$workspace_ctx = cb_init_workspace($conn, $user_id);
$active_workspace = $workspace_ctx['workspace'];
$active_workspace_id = (int)$active_workspace['id'];
$workspace_role = $workspace_ctx['role'];
$user_workspaces = $workspace_ctx['workspaces'];
$is_workspace_admin = ($workspace_role === 'admin');

// Handle user switching for workspace admins
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['revert_admin']) && isset($_SESSION['original_admin_id'])) {
    require_csrf('index.php');
    $_SESSION['user_id'] = (int)$_SESSION['original_admin_id'];
    unset($_SESSION['original_admin_id']);
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_user'])) {
    require_csrf('index.php');
    $can_switch = false;
    if (isset($_SESSION['original_admin_id'])) {
        $can_switch = is_workspace_admin($conn, (int)$_SESSION['original_admin_id'], $active_workspace_id);
    } elseif ($is_workspace_admin) {
        $can_switch = true;
    }

    if ($can_switch) {
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        if ($target_user_id > 0 && is_workspace_member($conn, $target_user_id, $active_workspace_id)) {
            if (!isset($_SESSION['original_admin_id'])) {
                $_SESSION['original_admin_id'] = $user_id;
            }
            if ($target_user_id === (int)$_SESSION['original_admin_id']) {
                unset($_SESSION['original_admin_id']);
            }
            $_SESSION['user_id'] = $target_user_id;
        }
    }
    header("Location: index.php");
    exit();
}

// Fetch current user's details
$user_stmt = $conn->prepare("SELECT * FROM prdct_users WHERE user_id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$current_user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if (!$current_user) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Fetch current user's workspace-scoped wallet
$current_wallet = cb_ensure_user_wallet($conn, $active_workspace_id, $user_id, (float)$active_workspace['default_balance']);

// Count active competitions in this workspace
$active_competitions_count = 0;
try {
    $c_stmt = $conn->prepare("SELECT COUNT(*) as c FROM prdct_competitions WHERE workspace_id = ? AND status = 'active'");
    if ($c_stmt) {
        $c_stmt->bind_param("i", $active_workspace_id);
        $c_stmt->execute();
        $c_res = $c_stmt->get_result();
        $active_competitions_count = (int)($c_res->fetch_assoc()['c'] ?? 0);
        $c_stmt->close();
    }
} catch (Exception $e) {}

// Count pending proposals in this workspace for workspace admin notifications
$pending_proposals_count = 0;
if ($is_workspace_admin) {
    try {
        $p_stmt = $conn->prepare("SELECT COUNT(*) as c FROM prdct_proposals WHERE workspace_id = ? AND status = 'pending'");
        if ($p_stmt) {
            $p_stmt->bind_param("i", $active_workspace_id);
            $p_stmt->execute();
            $p_res = $p_stmt->get_result();
            $pending_proposals_count = (int)($p_res->fetch_assoc()['c'] ?? 0);
            $p_stmt->close();
        }
    } catch (Exception $e) {}
}

// Helper to get formatted display name (safe fallback if name not set)
if (!function_exists('get_user_display_name')) {
    function get_user_display_name($name, $email) {
        $trimmed = trim($name ?? '');
        if (!empty($trimmed)) {
            return htmlspecialchars($trimmed);
        }
        $parts = explode('@', (string)$email);
        return htmlspecialchars(ucwords(str_replace(['.', '_', '-'], ' ', $parts[0] ?? '')));
    }
}

// Fetch workspace members for the workspace admin switcher
$all_users = [];
$is_admin_or_impersonating = ($is_workspace_admin || (isset($_SESSION['original_admin_id']) && is_workspace_admin($conn, (int)$_SESSION['original_admin_id'], $active_workspace_id)));
if ($is_admin_or_impersonating) {
    $all_u_stmt = $conn->prepare("
        SELECT u.user_id, u.email, u.name
        FROM prdct_users u
        JOIN prdct_workspace_members wm ON u.user_id = wm.user_id
        WHERE wm.workspace_id = ?
        ORDER BY COALESCE(NULLIF(u.name, ''), u.email)
    ");
    $all_u_stmt->bind_param("i", $active_workspace_id);
    $all_u_stmt->execute();
    $all_users_result = $all_u_stmt->get_result();
    while ($row = $all_users_result->fetch_assoc()) {
        $all_users[] = $row;
    }
    $all_u_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crystal Ballpark - Prediction Market</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@700&display=swap" rel="stylesheet">
    <style>
        .logo-font {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>
<body class="bg-gray-100 text-gray-800 min-h-screen flex flex-col">

    <?php $app_slug = 'crystal-ballpark'; require_once __DIR__ . '/../components/brand-bar.php'; ?>

    <?php if (isset($_SESSION['original_admin_id'])): ?>
    <div class="bg-amber-500 text-white px-4 py-2 text-sm font-medium shadow-sm flex flex-col sm:flex-row justify-between items-center gap-2">
        <div class="flex items-center space-x-2">
            <span class="bg-amber-700 text-white text-xs px-2 py-0.5 rounded font-bold uppercase tracking-wider">Impersonation Mode</span>
            <span>Viewing as <strong><?php echo htmlspecialchars($current_user['email']); ?></strong></span>
        </div>
        <form action="index.php" method="POST" class="inline-flex items-center space-x-2">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="revert_admin" value="1">
            <button type="submit" class="bg-amber-800 hover:bg-amber-900 text-white font-semibold py-1 px-3 rounded text-xs transition duration-150 shadow-sm">
                &larr; Exit to Admin Account
            </button>
        </form>
    </div>
    <?php endif; ?>

<?php
$current_script = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($current_script === 'market.php' || empty($current_script)) {
    $current_script = 'index.php';
}

if (!function_exists('get_nav_link_class')) {
    function get_nav_link_class($page, $current_script) {
        $is_active = ($page === $current_script);
        if ($is_active) {
            return 'text-sm font-bold text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-lg border border-indigo-200 transition shadow-xs';
        }
        return 'text-sm font-medium text-gray-600 hover:text-indigo-600 hover:bg-gray-50 px-3 py-1.5 rounded-lg transition';
    }
}

if (!function_exists('get_mobile_nav_class')) {
    function get_mobile_nav_class($page, $current_script) {
        $is_active = ($page === $current_script);
        if ($is_active) {
            return 'block px-3 py-2 rounded-md text-base font-bold text-indigo-700 bg-indigo-50 border-l-4 border-indigo-600';
        }
        return 'block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-gray-900 hover:bg-gray-50';
    }
}
?>
    <header class="bg-white shadow-lg sticky top-0 z-20">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center h-16 gap-2">
            <div class="flex items-center gap-3 min-w-0">
                <a href="index.php" class="logo-font text-xl lg:text-2xl font-bold tracking-tighter bg-clip-text text-transparent bg-gradient-to-r from-indigo-500 to-purple-500 whitespace-nowrap">Crystal Ballpark</a>

                <!-- Workspace Switcher & Manage Trigger -->
                <div class="hidden sm:flex items-center gap-1.5 pl-3 border-l border-gray-200">
                    <form action="workspace_action.php" method="POST" class="inline-flex items-center">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="workspace_action" value="switch">
                        <select name="workspace_id" onchange="this.form.submit()" aria-label="Active Workspace" class="text-xs font-semibold text-gray-700 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-lg px-2.5 py-1.5 max-w-[160px] truncate focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                            <?php foreach ($user_workspaces as $ws): ?>
                                <option value="<?php echo (int)$ws['id']; ?>" <?php echo ((int)$ws['id'] === $active_workspace_id) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($ws['name']); ?><?php echo ($ws['role'] === 'admin') ? ' ★' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <button type="button" onclick="openWorkspaceModal()" title="Create or Join Workspace / View Invite Code" class="inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs font-bold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition">
                        +
                    </button>
                </div>
            </div>

            <!-- Desktop Menu -->
            <div class="hidden md:flex items-center space-x-1 lg:space-x-2">
                <a href="index.php" class="<?php echo get_nav_link_class('index.php', $current_script); ?>">Markets</a>
                <?php if ($is_workspace_admin): ?>
                    <a href="admin.php" class="<?php echo get_nav_link_class('admin.php', $current_script); ?> inline-flex items-center gap-1.5">
                        <span>Admin</span>
                        <?php if ($pending_proposals_count > 0): ?>
                            <span class="px-1.5 py-0.2 bg-rose-500 text-white rounded-full text-[10px] font-bold" title="<?php echo $pending_proposals_count; ?> pending market proposals">
                                <?php echo $pending_proposals_count; ?>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                <a href="competitions.php" class="<?php echo get_nav_link_class('competitions.php', $current_script); ?> inline-flex items-center gap-1">
                    <span>🏆</span> Competitions
                    <?php if ($active_competitions_count > 0): ?>
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" title="<?php echo $active_competitions_count; ?> active competition(s)"></span>
                    <?php endif; ?>
                </a>
                <a href="leaderboard.php" class="<?php echo get_nav_link_class('leaderboard.php', $current_script); ?>">Leaderboard</a>
                <a href="portfolio.php" class="<?php echo get_nav_link_class('portfolio.php', $current_script); ?>">Portfolio</a>
                <a href="propose_market.php" class="<?php echo get_nav_link_class('propose_market.php', $current_script); ?> inline-flex items-center gap-1">
                    <span>💡</span> Propose
                </a>
                <a href="help.php" class="<?php echo get_nav_link_class('help.php', $current_script); ?>">Help</a>

                <?php if ($is_admin_or_impersonating): ?>
                    <form action="index.php" method="POST" class="flex items-center ml-1">
                        <?php echo csrf_field(); ?>
                        <select name="user_id" onchange="this.form.submit()" class="text-xs rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 max-w-[120px] truncate">
                            <option value="">Switch user...</option>
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo (int)$user['user_id']; ?>" <?php echo ((int)$user['user_id'] === $user_id) ? 'selected' : ''; ?>>
                                    <?php
                                        $u_name = trim($user['name'] ?? '');
                                        echo htmlspecialchars(!empty($u_name) ? "{$u_name}" : explode('@', $user['email'])[0]);
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="switch_user" value="1">
                    </form>
                <?php endif; ?>

                <a href="profile.php" class="text-right group block ml-2 pl-2 border-l border-gray-200" title="Account & Profile Settings">
                    <p class="text-xs font-semibold text-gray-800 group-hover:text-indigo-600 transition flex items-center justify-end gap-1">
                        <span class="max-w-[100px] truncate"><?php echo get_user_display_name($current_user['name'] ?? '', $current_user['email']); ?></span>
                        <svg class="w-3 h-3 text-gray-400 group-hover:text-indigo-500 transition shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                    </p>
                    <p class="text-[11px] text-gray-500">Balance: <span class="font-bold text-gray-700 font-mono"><?php echo number_format((float)$current_wallet['balance'], 2); ?></span></p>
                </a>

                <a href="logout.php" class="text-xs font-medium text-gray-400 hover:text-rose-600 hover:bg-rose-50 px-2 py-1 rounded transition" title="Log Out">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                </a>
            </div>

            <!-- Mobile Menu Button -->
            <div class="md:hidden">
                <button id="mobile-menu-button" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-500">
                    <span class="sr-only">Open main menu</span>
                    <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Mobile Menu -->
    <div id="mobile-menu" class="md:hidden hidden border-t border-gray-100">
        <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3">
            <!-- Mobile Workspace Switcher -->
            <div class="px-3 py-2 bg-indigo-50/60 rounded-lg mb-2 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Workspace</span>
                    <button type="button" onclick="openWorkspaceModal()" class="text-xs font-bold text-indigo-600 hover:underline">+ Create / Join</button>
                </div>
                <form action="workspace_action.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="workspace_action" value="switch">
                    <select name="workspace_id" onchange="this.form.submit()" class="w-full text-sm font-semibold rounded-md border-gray-300 shadow-sm bg-white py-1.5 px-2">
                        <?php foreach ($user_workspaces as $ws): ?>
                            <option value="<?php echo (int)$ws['id']; ?>" <?php echo ((int)$ws['id'] === $active_workspace_id) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ws['name']); ?><?php echo ($ws['role'] === 'admin') ? ' (Admin)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <a href="profile.php" class="block px-3 py-2 rounded-md hover:bg-gray-50 group border-b border-gray-100 mb-1">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-800 group-hover:text-indigo-600">
                        <?php echo get_user_display_name($current_user['name'] ?? '', $current_user['email']); ?>
                    </p>
                    <span class="text-xs font-medium text-indigo-600">Edit Profile &rarr;</span>
                </div>
                <p class="text-xs text-gray-500 mt-0.5">Balance: <span class="font-bold text-gray-700 font-mono"><?php echo number_format((float)$current_wallet['balance'], 2); ?> Credits</span></p>
            </a>
            <a href="index.php" class="<?php echo get_mobile_nav_class('index.php', $current_script); ?>">Markets</a>
            <?php if ($is_workspace_admin): ?>
                <a href="admin.php" class="<?php echo get_mobile_nav_class('admin.php', $current_script); ?> flex items-center justify-between">
                    <span>Admin Dashboard</span>
                    <?php if ($pending_proposals_count > 0): ?>
                        <span class="px-2 py-0.5 bg-rose-500 text-white rounded-full text-xs font-bold"><?php echo $pending_proposals_count; ?> pending</span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            <?php if ($is_admin_or_impersonating): ?>
                <form action="index.php" method="POST" class="block px-3 py-2">
                    <?php echo csrf_field(); ?>
                    <select name="user_id" onchange="this.form.submit()" class="w-full text-sm rounded-md border-gray-300 shadow-sm">
                        <option value="">Switch user...</option>
                        <?php foreach ($all_users as $user): ?>
                            <option value="<?php echo (int)$user['user_id']; ?>" <?php echo ((int)$user['user_id'] === $user_id) ? 'selected' : ''; ?>>
                                <?php
                                    $u_name = trim($user['name'] ?? '');
                                    echo htmlspecialchars(!empty($u_name) ? "{$u_name} ({$user['email']})" : $user['email']);
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="switch_user" value="1">
                </form>
            <?php endif; ?>
            <a href="competitions.php" class="<?php echo get_mobile_nav_class('competitions.php', $current_script); ?> flex items-center justify-between">
                <span>🏆 Competitions</span>
                <?php if ($active_competitions_count > 0): ?>
                    <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800"><?php echo $active_competitions_count; ?> Live</span>
                <?php endif; ?>
            </a>
            <a href="propose_market.php" class="<?php echo get_mobile_nav_class('propose_market.php', $current_script); ?>">💡 Propose a Market</a>
            <a href="leaderboard.php" class="<?php echo get_mobile_nav_class('leaderboard.php', $current_script); ?>">Leaderboard</a>
            <a href="portfolio.php" class="<?php echo get_mobile_nav_class('portfolio.php', $current_script); ?>">My Portfolio</a>
            <a href="help.php" class="<?php echo get_mobile_nav_class('help.php', $current_script); ?>">Help &amp; Guide</a>
            <a href="profile.php" class="<?php echo get_mobile_nav_class('profile.php', $current_script); ?>">Profile Settings</a>
            <a href="logout.php" class="block px-3 py-2 rounded-md text-base font-medium text-rose-600 hover:bg-rose-50">Logout</a>
        </div>
    </div>
</header>

<!-- Workspace Create / Join / Invite Modal -->
<div id="workspace-modal" class="fixed inset-0 z-50 hidden bg-gray-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden border border-gray-200">
        <div class="px-6 py-4 bg-gradient-to-r from-indigo-600 to-purple-600 text-white flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold">Workspaces</h3>
                <p class="text-xs text-indigo-100">Active: <?php echo htmlspecialchars($active_workspace['name']); ?> (<?php echo $is_workspace_admin ? 'Admin' : 'Member'; ?>)</p>
            </div>
            <button type="button" onclick="closeWorkspaceModal()" class="text-white/80 hover:text-white text-xl font-bold leading-none">&times;</button>
        </div>

        <div class="p-6 space-y-6">
            <!-- Current Workspace Invite Code -->
            <div class="p-4 rounded-xl bg-indigo-50 border border-indigo-100">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-indigo-700">Invite Teammates to <?php echo htmlspecialchars($active_workspace['name']); ?></p>
                        <p class="text-xs text-gray-600 mt-0.5">Share this invite code so colleagues can join this workspace:</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <code id="ws-invite-code" class="px-3 py-1.5 rounded-lg bg-white border border-indigo-200 font-mono text-sm font-bold text-indigo-800 tracking-wider"><?php echo htmlspecialchars($active_workspace['invite_code']); ?></code>
                        <button type="button" onclick="copyInviteCode()" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 text-white hover:bg-indigo-700 transition">Copy</button>
                    </div>
                </div>
            </div>

            <!-- Join Workspace by Invite Code -->
            <form action="workspace_action.php" method="POST" class="space-y-3 border-t border-gray-100 pt-4">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="workspace_action" value="join">
                <h4 class="text-sm font-bold text-gray-900">Join an Existing Workspace</h4>
                <div class="flex gap-2">
                    <input type="text" name="invite_code" required placeholder="Enter invite code (e.g. A1B2C3D4E5)" class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-gray-900 hover:bg-gray-800 text-white text-sm font-semibold transition">Join</button>
                </div>
            </form>

            <!-- Create New Workspace -->
            <form action="workspace_action.php" method="POST" class="space-y-3 border-t border-gray-100 pt-4">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="workspace_action" value="create">
                <h4 class="text-sm font-bold text-gray-900">Create a New Workspace</h4>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="workspace_name" required maxlength="150" placeholder="Workspace name (e.g. Product Team)" class="sm:col-span-2 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <input type="number" name="default_balance" value="1000" min="10" max="1000000" step="10" title="Starting credit balance for members" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <p class="text-[11px] text-gray-500">Second box sets the default starting credit balance for each new member (default: 1000).</p>
                <button type="submit" class="w-full py-2 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold transition">Create Workspace</button>
            </form>
        </div>
    </div>
</div>

<script>
function openWorkspaceModal() {
    const m = document.getElementById('workspace-modal');
    if (m) m.classList.remove('hidden');
}
function closeWorkspaceModal() {
    const m = document.getElementById('workspace-modal');
    if (m) m.classList.add('hidden');
}
function copyInviteCode() {
    const el = document.getElementById('ws-invite-code');
    if (el && navigator.clipboard) {
        navigator.clipboard.writeText(el.textContent.trim());
    }
}
</script>

    <div class="container mx-auto p-4">
