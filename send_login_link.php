<?php
require_once __DIR__ . '/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    require_csrf('login.php');
    cb_ensure_schema_upgrades($conn);

    $email = filter_var(trim((string)$_POST['email']), FILTER_VALIDATE_EMAIL);
    if (!$email) {
        header("Location: login.php?error=" . urlencode("Please enter a valid email address."));
        exit();
    }
    $email = strtolower($email);

    // Find user by email
    $user_stmt = $conn->prepare("SELECT user_id FROM prdct_users WHERE email = ?");
    $user_stmt->bind_param("s", $email);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();

    if ($user_result->num_rows > 0) {
        $user = $user_result->fetch_assoc();
        $user_id = (int)$user['user_id'];
    } else {
        // First registered user becomes admin automatically
        $countRes = $conn->query("SELECT COUNT(*) AS cnt FROM prdct_users");
        $role = ($countRes && (int)$countRes->fetch_assoc()['cnt'] === 0) ? 'admin' : 'user';

        $email_prefix = explode('@', $email)[0];
        $name_from_email = ucwords(str_replace(['.', '_', '-'], ' ', $email_prefix));
        $new_user_stmt = $conn->prepare("INSERT INTO prdct_users (name, email, role) VALUES (?, ?, ?)");
        $new_user_stmt->bind_param("sss", $name_from_email, $email, $role);
        $new_user_stmt->execute();
        $user_id = (int)$new_user_stmt->insert_id;
        $new_user_stmt->close();

        // Provision personal workspace + workspace-scoped wallet immediately
        cb_init_workspace($conn, $user_id);
    }
    $user_stmt->close();

    // Generate a unique, secure token
    $token = bin2hex(random_bytes(32));
    $token_hash = hash('sha256', $token);
    $expires_at = date('Y-m-d H:i:s', time() + (15 * 60));

    $token_stmt = $conn->prepare("INSERT INTO prdct_login_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)");
    $token_stmt->bind_param("iss", $user_id, $token_hash, $expires_at);
    $token_stmt->execute();
    $token_stmt->close();

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'] ?? 'scovell.xyz';
    $path = rtrim(dirname($_SERVER['PHP_SELF']), '/');
    $login_link = "{$protocol}://{$host}{$path}/login_verify.php?token=" . urlencode($token);

    $to = $email;
    $subject = "Your Crystal Ballpark Magic Login Link";
    $message = "Click this link to log in to Crystal Ballpark on scovell.xyz:\n\n{$login_link}\n\nThis link is valid for 15 minutes.";
    $headers = "From: Crystal Ballpark <no-reply@scovell.xyz>\r\n" .
               "Reply-To: no-reply@scovell.xyz\r\n" .
               "X-Mailer: PHP/" . phpversion();

    if (@mail($to, $subject, $message, $headers)) {
        $success = "A login link has been sent to your email address.";
        header("Location: login.php?success=" . urlencode($success));
    } else {
        $error = "Failed to send login link. Please try again later.";
        header("Location: login.php?error=" . urlencode($error));
    }
    exit();
}

header('Location: login.php');
exit();
