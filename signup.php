<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email']) && isset($_POST['name'])) {
    $email = $_POST['email'];
    $name = $_POST['name'];

    // Check if user already exists
    $user_stmt = $conn->prepare("SELECT * FROM prdct_users WHERE email = ?");
    $user_stmt->bind_param("s", $email);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();

    if ($user_result->num_rows > 0) {
        $error = "A user with this email address already exists. Please <a href='login.php'>log in</a>.";
    } else {
        // Create new user
        $new_user_stmt = $conn->prepare("INSERT INTO prdct_users (name, email, role) VALUES (?, ?, 'user')");
        $new_user_stmt->bind_param("ss", $name, $email);
        if ($new_user_stmt->execute()) {
            $user_id = $new_user_stmt->insert_id;
            $new_user_stmt->close();

            // Create wallet for new user
            $new_wallet_stmt = $conn->prepare("INSERT INTO prdct_wallets (user_id) VALUES (?)");
            $new_wallet_stmt->bind_param("i", $user_id);
            $new_wallet_stmt->execute();
            $new_wallet_stmt->close();

            // Forward to send_login_link.php to send the link
            // We'll use a little trick to POST the email to the next page
            echo "<form id='redirect' action='send_login_link.php' method='post'>
                    <input type='hidden' name='email' value='" . htmlspecialchars($email) . "'>
                  </form>
                  <script type='text/javascript'>
                    document.getElementById('redirect').submit();
                  </script>";
            exit();

        } else {
            $error = "Error creating your account. Please try again.";
        }
    }
    $user_stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - prdct</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 flex items-center justify-center h-screen">
    <div class="w-full max-w-md">
        <div class="bg-white p-8 rounded-lg shadow-md">
            <h1 class="text-3xl font-bold mb-6 text-center text-indigo-600">Create Your prdct Account</h1>
            
            <?php if ($success): ?>
                <div class="mb-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                    <?php echo $success; ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <form action="signup.php" method="POST">
                <div class="mb-4">
                    <label for="name" class="block text-sm font-medium text-gray-700">Your Name</label>
                    <input type="text" name="name" id="name" required class="mt-1 block w-full px-3 py-2 bg-white border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                </div>
                <div class="mb-4">
                    <label for="email" class="block text-sm font-medium text-gray-700">Email Address</label>
                    <input type="email" name="email" id="email" required class="mt-1 block w-full px-3 py-2 bg-white border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                </div>
                <button type="submit" class="w-full inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                    Sign Up & Get Login Link
                </button>
            </form>
            <p class="mt-4 text-center text-sm text-gray-600">
                Already have an account? <a href="login.php" class="font-medium text-indigo-600 hover:text-indigo-500">Log in here</a>.
            </p>
        </div>
    </div>
</body>
</html>
