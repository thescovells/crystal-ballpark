<?php
if (ob_get_level() === 0) {
    ob_start();
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';
require_once 'lmsr.php';

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session_init.php';
}

// Handle user switching for admins
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['revert_admin']) && isset($_SESSION['original_admin_id'])) {
    $_SESSION['user_id'] = (int)$_SESSION['original_admin_id'];
    unset($_SESSION['original_admin_id']);
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_user'])) {
    // Check if the current session is an admin OR an impersonating admin
    $can_switch = false;
    if (isset($_SESSION['original_admin_id'])) {
        $can_switch = true;
    } else {
        $admin_check_stmt = $conn->prepare("SELECT role FROM prdct_users WHERE user_id = ?");
        $admin_check_stmt->bind_param("i", $_SESSION['user_id']);
        $admin_check_stmt->execute();
        $result = $admin_check_stmt->get_result();
        $current_user_role = $result->fetch_assoc()['role'] ?? 'user';
        $admin_check_stmt->close();
        if ($current_user_role === 'admin') {
            $can_switch = true;
        }
    }

    if ($can_switch) {
        if (!isset($_SESSION['original_admin_id'])) {
            $_SESSION['original_admin_id'] = $_SESSION['user_id'];
        }
        $target_user_id = (int)$_POST['user_id'];
        if ($target_user_id === (int)$_SESSION['original_admin_id']) {
            unset($_SESSION['original_admin_id']);
        }
        $_SESSION['user_id'] = $target_user_id;
    }
    header("Location: index.php");
    exit();
}


// If no user is logged in, redirect to login page.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch current user's details
$user_stmt = $conn->prepare("SELECT * FROM prdct_users WHERE user_id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$current_user = $user_result->fetch_assoc();
$user_stmt->close();

// Fetch current user's wallet
$wallet_stmt = $conn->prepare("SELECT * FROM prdct_wallets WHERE user_id = ?");
$wallet_stmt->bind_param("i", $user_id);
$wallet_stmt->execute();
$wallet_result = $wallet_stmt->get_result();
$current_wallet = $wallet_result->fetch_assoc();
$wallet_stmt->close();


// Self-healing database migration helper for new features
if (!function_exists('ensure_schema_upgrades')) {
    function ensure_schema_upgrades($conn) {
        static $executed = false;
        if ($executed) return;
        try {
            // 1. Ensure `category` column exists on `prdct_markets`
            $cat_check = $conn->query("SHOW COLUMNS FROM `prdct_markets` LIKE 'category'");
            if ($cat_check && $cat_check->num_rows === 0) {
                $conn->query("ALTER TABLE `prdct_markets` ADD COLUMN `category` VARCHAR(100) DEFAULT NULL AFTER `market_question`, ADD INDEX (`category`)");
            }

            // 2. Ensure `prdct_proposals` table exists
            $table_check = $conn->query("SHOW TABLES LIKE 'prdct_proposals'");
            if ($table_check && $table_check->num_rows === 0) {
                $conn->query("
                    CREATE TABLE IF NOT EXISTS `prdct_proposals` (
                      `proposal_id` INT AUTO_INCREMENT PRIMARY KEY,
                      `user_id` INT NOT NULL,
                      `category` VARCHAR(100) DEFAULT NULL,
                      `market_question` TEXT NOT NULL,
                      `outcomes` JSON NOT NULL,
                      `rationale` TEXT DEFAULT NULL,
                      `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
                      `admin_feedback` TEXT DEFAULT NULL,
                      `created_market_id` INT DEFAULT NULL,
                      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                      FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`),
                      FOREIGN KEY (`created_market_id`) REFERENCES `prdct_markets`(`market_id`) ON DELETE SET NULL,
                      INDEX (`status`),
                      INDEX (`category`)
                    )
                ");
            }

            // 3. Ensure `prdct_competitions` table exists
            $comp_check = $conn->query("SHOW TABLES LIKE 'prdct_competitions'");
            if ($comp_check && $comp_check->num_rows === 0) {
                $conn->query("
                    CREATE TABLE IF NOT EXISTS `prdct_competitions` (
                      `competition_id` INT AUTO_INCREMENT PRIMARY KEY,
                      `title` VARCHAR(255) NOT NULL,
                      `category` VARCHAR(100) NOT NULL,
                      `description` TEXT DEFAULT NULL,
                      `prize_1st` VARCHAR(255) DEFAULT NULL,
                      `prize_2nd` VARCHAR(255) DEFAULT NULL,
                      `prize_3rd` VARCHAR(255) DEFAULT NULL,
                      `prizes_text` TEXT DEFAULT NULL,
                      `min_wager_credits` DECIMAL(10, 2) DEFAULT 100.00,
                      `min_markets_count` INT DEFAULT 3,
                      `starts_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                      `ends_at` TIMESTAMP NULL DEFAULT NULL,
                      `status` ENUM('active', 'completed', 'cancelled') DEFAULT 'active',
                      `created_by` INT NOT NULL,
                      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                      INDEX (`category`),
                      INDEX (`status`),
                      FOREIGN KEY (`created_by`) REFERENCES `prdct_users`(`user_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ");
            } else {
                // Table exists: verify columns and add any missing ones
                $cols_res = $conn->query("SHOW COLUMNS FROM `prdct_competitions`");
                $existing_cols = [];
                if ($cols_res) {
                    while ($c = $cols_res->fetch_assoc()) {
                        $existing_cols[$c['Field']] = true;
                    }
                }
                if (!isset($existing_cols['competition_id']) && isset($existing_cols['id'])) {
                    $conn->query("ALTER TABLE `prdct_competitions` CHANGE `id` `competition_id` INT AUTO_INCREMENT");
                }
                if (!isset($existing_cols['prize_1st']) && isset($existing_cols['prize_first'])) {
                    $conn->query("ALTER TABLE `prdct_competitions` ADD COLUMN `prize_1st` VARCHAR(255) DEFAULT NULL");
                    $conn->query("UPDATE `prdct_competitions` SET `prize_1st` = `prize_first` WHERE `prize_1st` IS NULL");
                }
                if (!isset($existing_cols['prize_2nd']) && isset($existing_cols['prize_second'])) {
                    $conn->query("ALTER TABLE `prdct_competitions` ADD COLUMN `prize_2nd` VARCHAR(255) DEFAULT NULL");
                    $conn->query("UPDATE `prdct_competitions` SET `prize_2nd` = `prize_second` WHERE `prize_2nd` IS NULL");
                }
                if (!isset($existing_cols['prize_3rd']) && isset($existing_cols['prize_third'])) {
                    $conn->query("ALTER TABLE `prdct_competitions` ADD COLUMN `prize_3rd` VARCHAR(255) DEFAULT NULL");
                    $conn->query("UPDATE `prdct_competitions` SET `prize_3rd` = `prize_third` WHERE `prize_3rd` IS NULL");
                }
                if (!isset($existing_cols['prizes_text']) && isset($existing_cols['prize_notes'])) {
                    $conn->query("ALTER TABLE `prdct_competitions` ADD COLUMN `prizes_text` TEXT DEFAULT NULL");
                    $conn->query("UPDATE `prdct_competitions` SET `prizes_text` = `prize_notes` WHERE `prizes_text` IS NULL");
                }
            }
        } catch (Exception $e) {
            // Non-blocking fallback
        }
        $executed = true;
    }
}
ensure_schema_upgrades($conn);

// Count active competitions
$active_competitions_count = 0;
try {
    $c_count_res = $conn->query("SELECT COUNT(*) as c FROM prdct_competitions WHERE status = 'active'");
    if ($c_count_res) {
        $active_competitions_count = (int)($c_count_res->fetch_assoc()['c'] ?? 0);
    }
} catch (Exception $e) {}

// Count pending proposals for admin notifications
$pending_proposals_count = 0;
if ($current_user['role'] === 'admin') {
    try {
        $p_res = $conn->query("SELECT COUNT(*) as c FROM prdct_proposals WHERE status = 'pending'");
        if ($p_res) {
            $pending_proposals_count = (int)($p_res->fetch_assoc()['c'] ?? 0);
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

// Fetch all users for the admin switcher
$all_users = [];
$is_admin_or_impersonating = ($current_user['role'] === 'admin' || isset($_SESSION['original_admin_id']));
if ($is_admin_or_impersonating) {
    $all_users_result = $conn->query("SELECT user_id, email, name FROM prdct_users ORDER BY COALESCE(NULLIF(name, ''), email)");
    while ($row = $all_users_result->fetch_assoc()) {
        $all_users[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>prdct - Prediction Market</title>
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

    <?php $app_slug = 'prdct'; require_once __DIR__ . '/../components/brand-bar.php'; ?>

    <?php if (isset($_SESSION['original_admin_id'])): ?>
    <div class="bg-amber-500 text-white px-4 py-2 text-sm font-medium shadow-sm flex flex-col sm:flex-row justify-between items-center gap-2">
        <div class="flex items-center space-x-2">
            <span class="bg-amber-700 text-white text-xs px-2 py-0.5 rounded font-bold uppercase tracking-wider">Impersonation Mode</span>
            <span>Viewing as <strong><?php echo htmlspecialchars($current_user['email']); ?></strong></span>
        </div>
        <form action="index.php" method="POST" class="inline-flex items-center space-x-2">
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
    <header class="bg-white shadow-lg sticky top-0 z-10">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center h-16">
            <a href="index.php" class="logo-font text-3xl font-bold tracking-tighter bg-clip-text text-transparent bg-gradient-to-r from-indigo-500 to-purple-500">prdct</a>
            
            <!-- Desktop Menu -->
            <div class="hidden md:flex items-center space-x-2 lg:space-x-4">
                <a href="index.php" class="<?php echo get_nav_link_class('index.php', $current_script); ?>">Markets</a>
                <?php if ($is_admin_or_impersonating && $current_user['role'] === 'admin'): ?>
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
                <a href="portfolio.php" class="<?php echo get_nav_link_class('portfolio.php', $current_script); ?>">My Portfolio</a>
                <a href="propose_market.php" class="<?php echo get_nav_link_class('propose_market.php', $current_script); ?> inline-flex items-center gap-1">
                    <span>💡</span> Propose
                </a>
                <a href="help.php" class="<?php echo get_nav_link_class('help.php', $current_script); ?>">Help</a>
                
                <?php if ($is_admin_or_impersonating): ?>
                    <form action="index.php" method="POST" class="flex items-center ml-2">
                        <select name="user_id" onchange="this.form.submit()" class="text-xs rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 max-w-[140px] truncate">
                            <option value="">Switch user...</option>
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo $user['user_id']; ?>" <?php echo ($user['user_id'] == $user_id) ? 'selected' : ''; ?>>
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
                        <span class="max-w-[110px] truncate"><?php echo get_user_display_name($current_user['name'] ?? '', $current_user['email']); ?></span>
                        <svg class="w-3 h-3 text-gray-400 group-hover:text-indigo-500 transition shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                    </p>
                    <p class="text-[11px] text-gray-500">Balance: <span class="font-bold text-gray-700 font-mono"><?php echo number_format($current_wallet['balance'], 2); ?></span></p>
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

    <!-- Mobile Menu, shows/hides based on menu state. -->
    <div id="mobile-menu" class="md:hidden hidden">
        <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3">
            <a href="profile.php" class="block px-3 py-2 rounded-md hover:bg-gray-50 group border-b border-gray-100 mb-1">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-800 group-hover:text-indigo-600">
                        <?php echo get_user_display_name($current_user['name'] ?? '', $current_user['email']); ?>
                    </p>
                    <span class="text-xs font-medium text-indigo-600">Edit Profile &rarr;</span>
                </div>
                <p class="text-xs text-gray-500 mt-0.5">Balance: <span class="font-bold text-gray-700 font-mono"><?php echo number_format($current_wallet['balance'], 2); ?> Credits</span></p>
            </a>
            <a href="index.php" class="<?php echo get_mobile_nav_class('index.php', $current_script); ?>">Markets</a>
            <?php if ($is_admin_or_impersonating): ?>
                <?php if ($current_user['role'] === 'admin'): ?>
                    <a href="admin.php" class="<?php echo get_mobile_nav_class('admin.php', $current_script); ?> flex items-center justify-between">
                        <span>Admin Dashboard</span>
                        <?php if ($pending_proposals_count > 0): ?>
                            <span class="px-2 py-0.5 bg-rose-500 text-white rounded-full text-xs font-bold"><?php echo $pending_proposals_count; ?> pending</span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                <form action="index.php" method="POST" class="block px-3 py-2">
                    <select name="user_id" onchange="this.form.submit()" class="w-full text-sm rounded-md border-gray-300 shadow-sm">
                        <option value="">Switch user...</option>
                        <?php foreach ($all_users as $user): ?>
                            <option value="<?php echo $user['user_id']; ?>" <?php echo ($user['user_id'] == $user_id) ? 'selected' : ''; ?>>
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
            <a href="help.php" class="<?php echo get_mobile_nav_class('help.php', $current_script); ?>">Help & Guide</a>
            <a href="profile.php" class="<?php echo get_mobile_nav_class('profile.php', $current_script); ?>">Profile Settings</a>
            <a href="logout.php" class="block px-3 py-2 rounded-md text-base font-medium text-rose-600 hover:bg-rose-50">Logout</a>
        </div>
    </div>
</header>

    <div class="container mx-auto p-4">