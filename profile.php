<?php
require_once __DIR__ . '/db_connect.php';

// Redirect to login if unauthenticated
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$success_msg = null;
$error_msg = null;

// Handle display name update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    require_csrf('profile.php');
    $raw_name = trim($_POST['name'] ?? '');
    
    if (mb_strlen($raw_name) > 100) {
        $error_msg = "Display name cannot exceed 100 characters.";
    } else {
        $update_stmt = $conn->prepare("UPDATE prdct_users SET name = ? WHERE user_id = ?");
        $update_stmt->bind_param("si", $raw_name, $user_id);
        
        if ($update_stmt->execute()) {
            $success_msg = "Your display name has been updated successfully!";
        } else {
            $error_msg = "Failed to update profile: " . $conn->error;
        }
        $update_stmt->close();
    }
}

// Include header (which fetches latest $current_user and $current_wallet)
require_once 'header.php';

// Prepare values for display
$current_name = $current_user['name'] ?? '';
$email_prefix = explode('@', $current_user['email'])[0];
$fallback_name = ucwords(str_replace(['.', '_', '-'], ' ', $email_prefix));
$effective_name = !empty(trim($current_name)) ? $current_name : $fallback_name;
$member_since = !empty($current_user['created_at']) ? date('M d, Y', strtotime($current_user['created_at'])) : 'Unknown';
?>

<div class="max-w-4xl mx-auto py-4 px-2 sm:px-4">
    <!-- Header Section -->
    <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-gray-200 pb-6">
        <div>
            <h1 class="text-3xl font-extrabold text-gray-900 tracking-tight">Account &amp; Profile</h1>
            <p class="text-sm text-gray-500 mt-1">Manage your public forecaster identity and account settings</p>
        </div>
        <div class="flex items-center space-x-3">
            <a href="portfolio.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 shadow-sm transition">
                <svg class="w-4 h-4 mr-1.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"></path></svg>
                My Portfolio
            </a>
            <a href="leaderboard.php" class="inline-flex items-center px-4 py-2 border border-indigo-200 rounded-lg text-sm font-medium text-indigo-700 bg-indigo-50 hover:bg-indigo-100 transition shadow-sm">
                <svg class="w-4 h-4 mr-1.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                Leaderboard
            </a>
        </div>
    </div>

    <?php if ($success_msg): ?>
        <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 flex items-start space-x-3 text-emerald-800 shadow-sm">
            <svg class="w-5 h-5 text-emerald-500 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
            </svg>
            <div>
                <p class="font-semibold"><?php echo htmlspecialchars($success_msg); ?></p>
                <p class="text-xs text-emerald-600 mt-0.5">Your updated name is now active in the header, leaderboard, market activity, and team insights.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 flex items-start space-x-3 text-rose-800 shadow-sm">
            <svg class="w-5 h-5 text-rose-500 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
            </svg>
            <div>
                <p class="font-semibold"><?php echo htmlspecialchars($error_msg); ?></p>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Main Form Column -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-gray-50 to-white">
                    <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                        Personal Identity
                    </h2>
                    <p class="text-xs text-gray-500 mt-0.5">Customize how colleagues and other forecasters see your predictions.</p>
                </div>

                <form action="profile.php" method="POST" class="p-6 space-y-6">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_profile">

                    <!-- Display Name Field -->
                    <div>
                        <label for="name_input" class="block text-sm font-semibold text-gray-800 mb-1">
                            Display Name
                        </label>
                        <div class="relative rounded-lg shadow-sm">
                            <input 
                                type="text" 
                                name="name" 
                                id="name_input" 
                                value="<?php echo htmlspecialchars($current_name); ?>" 
                                placeholder="e.g. <?php echo htmlspecialchars($fallback_name); ?>"
                                maxlength="100"
                                class="block w-full rounded-lg border-gray-300 pl-4 pr-16 py-2.5 text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm transition"
                                oninput="updateLivePreview(this.value)"
                            >
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <span id="char_counter" class="text-xs text-gray-400 font-mono"><?php echo strlen($current_name); ?>/100</span>
                            </div>
                        </div>
                        <p class="mt-1.5 text-xs text-gray-500">
                            Enter your full name or nickname. If left blank, it defaults to <span class="font-medium text-gray-700"><?php echo htmlspecialchars($fallback_name); ?></span>.
                        </p>
                    </div>

                    <!-- Live Identity Preview -->
                    <div class="p-4 rounded-xl bg-indigo-50/50 border border-indigo-100">
                        <span class="text-xs font-semibold text-indigo-900 uppercase tracking-wider block mb-2">Live Preview in Activity &amp; Theses</span>
                        <div class="flex items-center space-x-3 bg-white p-3 rounded-lg border border-indigo-100 shadow-2xs">
                            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-indigo-500 to-purple-600 text-white flex items-center justify-center font-bold text-sm shadow-sm" id="preview_avatar">
                                <?php echo strtoupper(substr($effective_name, 0, 1)); ?>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-bold text-gray-900 truncate" id="preview_name">
                                    <?php echo htmlspecialchars($effective_name); ?>
                                </p>
                                <p class="text-xs text-gray-500">
                                    Forecaster &bull; Just now
                                </p>
                            </div>
                            <span class="text-xs font-semibold text-indigo-600 bg-indigo-50 px-2 py-0.5 rounded">You</span>
                        </div>
                    </div>

                    <!-- Email Address (Read-only) -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-800 mb-1">
                            Email Address
                        </label>
                        <div class="relative rounded-lg shadow-sm">
                            <input 
                                type="email" 
                                value="<?php echo htmlspecialchars($current_user['email']); ?>" 
                                readonly 
                                class="block w-full rounded-lg border-gray-200 bg-gray-50 pl-4 pr-10 py-2.5 text-gray-500 sm:text-sm cursor-not-allowed"
                            >
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                            </div>
                        </div>
                        <p class="mt-1.5 text-xs text-gray-400 flex items-center gap-1">
                            <span>Email is locked because it is used for magic-link authentication.</span>
                        </p>
                    </div>

                    <!-- Submit Button -->
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between">
                        <a href="index.php" class="text-sm text-gray-500 hover:text-gray-700 transition font-medium">
                            &larr; Back to Markets
                        </a>
                        <button 
                            type="submit" 
                            class="inline-flex items-center px-5 py-2.5 border border-transparent rounded-lg shadow-sm text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150"
                        >
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Side Account Details Column -->
        <div class="space-y-6">
            <!-- Account Overview Card -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6">
                <h3 class="text-sm font-bold uppercase tracking-wider text-gray-400 mb-4">Account Overview</h3>
                
                <div class="space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <span class="text-sm text-gray-500">Active Workspace</span>
                        <span class="text-sm font-semibold text-gray-800 truncate max-w-[150px]"><?php echo htmlspecialchars($active_workspace['name']); ?></span>
                    </div>

                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <span class="text-sm text-gray-500">Workspace Role</span>
                        <?php if ($is_workspace_admin): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-purple-100 text-purple-800">
                                Workspace Admin
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">
                                Forecaster
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <span class="text-sm text-gray-500">Member Since</span>
                        <span class="text-sm font-medium text-gray-800"><?php echo $member_since; ?></span>
                    </div>

                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <span class="text-sm text-gray-500">Available Balance</span>
                        <span class="text-sm font-mono font-bold text-gray-900"><?php echo number_format($current_wallet['balance'], 2); ?> Credits</span>
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-500">User ID</span>
                        <span class="text-xs font-mono bg-gray-100 text-gray-600 px-2 py-0.5 rounded">#<?php echo $user_id; ?></span>
                    </div>
                </div>

                <div class="mt-6 pt-5 border-t border-gray-100">
                    <a href="portfolio.php" class="w-full flex items-center justify-center py-2 px-3 border border-indigo-100 rounded-lg text-xs font-semibold text-indigo-700 bg-indigo-50/70 hover:bg-indigo-100 transition">
                        View Complete Portfolio &amp; Holdings &rarr;
                    </a>
                </div>
            </div>

            <!-- Forecasting Tips Card -->
            <div class="bg-gradient-to-br from-indigo-900 to-purple-900 rounded-2xl p-6 text-white shadow-md">
                <div class="flex items-center gap-2 mb-2">
                    <span class="text-lg">💡</span>
                    <h4 class="font-bold text-sm text-white">Forecaster Tip</h4>
                </div>
                <p class="text-xs text-indigo-200 leading-relaxed">
                    Setting your real full name helps teammates recognize your research rationales and theses in <strong>Team Insights</strong> on active markets!
                </p>
            </div>
        </div>
    </div>
</div>

<script>
function updateLivePreview(name) {
    const trimmed = name.trim();
    const fallback = <?php echo json_encode($fallback_name); ?>;
    const finalName = trimmed.length > 0 ? trimmed : fallback;
    
    document.getElementById('preview_name').textContent = finalName;
    document.getElementById('preview_avatar').textContent = finalName.charAt(0).toUpperCase();
    document.getElementById('char_counter').textContent = name.length + '/100';
}
</script>
<?php
require_once 'footer.php';
?>
