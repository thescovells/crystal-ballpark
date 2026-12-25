<?php
require_once __DIR__ . '/db_connect.php';

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email']) && isset($_POST['name'])) {
    require_csrf('signup.php');
    cb_ensure_schema_upgrades($conn);

    $email = filter_var(trim((string)$_POST['email']), FILTER_VALIDATE_EMAIL);
    $name = trim((string)$_POST['name']);
    $invite_code = strtoupper(trim((string)($_POST['invite_code'] ?? '')));

    if (!$email) {
        $error = "Please enter a valid email address.";
    } elseif ($name === '' || mb_strlen($name) > 100) {
        $error = "Please enter a valid display name (up to 100 characters).";
    } else {
        $email = strtolower($email);

        // Check if user already exists
        $user_stmt = $conn->prepare("SELECT user_id FROM prdct_users WHERE email = ?");
        $user_stmt->bind_param("s", $email);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();

        if ($user_result->num_rows > 0) {
            $error = "A user with this email address already exists. Please log in instead.";
        } else {
            // Create new user
            $new_user_stmt = $conn->prepare("INSERT INTO prdct_users (name, email, role) VALUES (?, ?, 'user')");
            $new_user_stmt->bind_param("ss", $name, $email);
            if ($new_user_stmt->execute()) {
                $user_id = (int)$new_user_stmt->insert_id;
                $new_user_stmt->close();

                // If invite code was supplied, join that workspace; otherwise auto-create personal workspace
                $joined_ws = false;
                if ($invite_code !== '') {
                    $ws_stmt = $conn->prepare("SELECT id, default_balance FROM prdct_workspaces WHERE UPPER(invite_code) = ? LIMIT 1");
                    $ws_stmt->bind_param("s", $invite_code);
                    $ws_stmt->execute();
                    $ws = $ws_stmt->get_result()->fetch_assoc();
                    $ws_stmt->close();
                    if ($ws) {
                        $ws_id = (int)$ws['id'];
                        $mem = $conn->prepare("INSERT IGNORE INTO prdct_workspace_members (workspace_id, user_id, role) VALUES (?, ?, 'member')");
                        $mem->bind_param("ii", $ws_id, $user_id);
                        $mem->execute();
                        $mem->close();
                        cb_ensure_user_wallet($conn, $ws_id, $user_id, (float)$ws['default_balance']);
                        $_SESSION['active_workspace_id'] = $ws_id;
                        $joined_ws = true;
                    }
                }
                if (!$joined_ws) {
                    cb_init_workspace($conn, $user_id);
                }

                // Forward to send_login_link.php with CSRF token
                echo "<!DOCTYPE html><html><body><form id='redirect' action='send_login_link.php' method='post'>" .
                     csrf_field() .
                     "<input type='hidden' name='email' value='" . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "'>" .
                     "</form><script>document.getElementById('redirect').submit();</script></body></html>";
                exit();
            } else {
                $error = "Error creating your account. Please try again.";
            }
        }
        $user_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - Crystal Ballpark</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 flex items-center justify-center min-h-screen px-4">
    <div class="w-full max-w-md">
        <div class="bg-white p-8 rounded-lg shadow-md">
            <h1 class="text-3xl font-bold mb-6 text-center text-indigo-600">Create Your Crystal Ballpark Account</h1>

            <?php if ($success): ?>
                <div class="mb-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg text-sm">
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg text-sm">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form action="signup.php" method="POST">
                <?php echo csrf_field(); ?>
                <div class="mb-4">
                    <label for="name" class="block text-sm font-medium text-gray-700">Your Name</label>
                    <input type="text" name="name" id="name" required maxlength="100" class="mt-1 block w-full px-3 py-2 bg-white border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                </div>
                <div class="mb-4">
                    <label for="email" class="block text-sm font-medium text-gray-700">Email Address</label>
                    <input type="email" name="email" id="email" required class="mt-1 block w-full px-3 py-2 bg-white border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                </div>
                <div class="mb-4">
                    <label for="invite_code" class="block text-sm font-medium text-gray-700">Workspace Invite Code <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="text" name="invite_code" id="invite_code" placeholder="Leave blank to create your own workspace" class="mt-1 block w-full px-3 py-2 bg-white border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm uppercase">
                </div>
                <button type="submit" class="w-full inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                    Sign Up &amp; Get Login Link
                </button>
            </form>
            <p class="mt-4 text-center text-sm text-gray-600">
                Already have an account? <a href="login.php" class="font-medium text-indigo-600 hover:text-indigo-500">Log in here</a>.
            </p>
        </div>
    </div>
</body>
</html>
