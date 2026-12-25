<?php
/**
 * Crystal Ballpark — Strict Cross-App Session Isolation (/crystal-ballpark/),
 * Per-Session CSRF Protection, and Multi-Tenant Workspace Helpers.
 */
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_name('crystal_ballpark_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/crystal-ballpark/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// --- CSRF Token Helpers ---

if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(?string $token = null): bool {
        $submitted = $token ?? (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $expected = (string)($_SESSION['csrf_token'] ?? '');
        if ($submitted === '' || $expected === '') {
            return false;
        }
        return hash_equals($expected, $submitted);
    }
}

if (!function_exists('require_csrf')) {
    function require_csrf(?string $redirect_on_fail = null): void {
        if (!verify_csrf()) {
            if ($redirect_on_fail !== null) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                $sep = (strpos($redirect_on_fail, '?') !== false) ? '&' : '?';
                header("Location: " . $redirect_on_fail . $sep . "error=" . urlencode("Session security check failed (CSRF). Please try again."));
                exit();
            }
            http_response_code(403);
            die("Invalid or missing CSRF security token. Please go back, refresh, and try again.");
        }
    }
}

// --- Multi-Tenant Schema & Workspace Helpers ---

if (!function_exists('cb_generate_invite_code')) {
    function cb_generate_invite_code(): string {
        return strtoupper(bin2hex(random_bytes(5)));
    }
}

if (!function_exists('cb_slugify')) {
    function cb_slugify(string $text): string {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim((string)$slug, '-');
        return $slug !== '' ? substr($slug, 0, 120) : 'workspace';
    }
}

if (!function_exists('cb_ensure_schema_upgrades')) {
    function cb_ensure_schema_upgrades(mysqli $conn): void {
        static $executed = false;
        if ($executed) {
            return;
        }
        $executed = true;

        try {
            // 1. Ensure prdct_workspaces table exists
            $conn->query("
                CREATE TABLE IF NOT EXISTS `prdct_workspaces` (
                  `id` INT AUTO_INCREMENT PRIMARY KEY,
                  `name` VARCHAR(150) NOT NULL,
                  `slug` VARCHAR(150) NOT NULL UNIQUE,
                  `invite_code` VARCHAR(32) NOT NULL UNIQUE,
                  `default_balance` DECIMAL(12, 2) NOT NULL DEFAULT 1000.00,
                  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            // 2. Ensure prdct_workspace_members table exists
            $conn->query("
                CREATE TABLE IF NOT EXISTS `prdct_workspace_members` (
                  `workspace_id` INT NOT NULL,
                  `user_id` INT NOT NULL,
                  `role` ENUM('admin', 'member') NOT NULL DEFAULT 'member',
                  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`workspace_id`, `user_id`),
                  INDEX (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            // 3. Ensure workspace_id column exists on prdct_wallets and update unique index
            $w_col = $conn->query("SHOW COLUMNS FROM `prdct_wallets` LIKE 'workspace_id'");
            if ($w_col && $w_col->num_rows === 0) {
                $conn->query("ALTER TABLE `prdct_wallets` ADD COLUMN `workspace_id` INT NOT NULL DEFAULT 1 AFTER `wallet_id`");
            }
            // Check existing indexes on prdct_wallets to drop single-column UNIQUE on user_id and ensure UNIQUE(workspace_id, user_id)
            $idx_res = $conn->query("SHOW INDEX FROM `prdct_wallets`");
            if ($idx_res) {
                $indexes = [];
                while ($row = $idx_res->fetch_assoc()) {
                    $key_name = $row['Key_name'];
                    $indexes[$key_name]['non_unique'] = (int)$row['Non_unique'];
                    $indexes[$key_name]['cols'][(int)$row['Seq_in_index']] = $row['Column_name'];
                }
                $has_composite_uq = false;
                $has_user_idx = false;
                $single_user_uqs_to_drop = [];
                foreach ($indexes as $key_name => $meta) {
                    if ($key_name === 'PRIMARY') continue;
                    ksort($meta['cols']);
                    $cols = array_values($meta['cols']);
                    if ($meta['non_unique'] === 0 && $cols === ['workspace_id', 'user_id']) {
                        $has_composite_uq = true;
                    } elseif ($cols === ['user_id'] && $meta['non_unique'] === 1) {
                        $has_user_idx = true;
                    } elseif ($cols === ['user_id'] && $meta['non_unique'] === 0) {
                        $single_user_uqs_to_drop[] = $key_name;
                    }
                }
                if (!$has_user_idx && !empty($single_user_uqs_to_drop)) {
                    $conn->query("ALTER TABLE `prdct_wallets` ADD INDEX `idx_prdct_wallets_user_id` (`user_id`)");
                }
                foreach ($single_user_uqs_to_drop as $drop_key) {
                    $safe_key = preg_replace('/[^a-zA-Z0-9_]/', '', $drop_key);
                    if ($safe_key !== '') {
                        $conn->query("ALTER TABLE `prdct_wallets` DROP INDEX `{$safe_key}`");
                    }
                }
                if (!$has_composite_uq) {
                    $conn->query("ALTER TABLE `prdct_wallets` ADD UNIQUE KEY `uq_wallet_workspace_user` (`workspace_id`, `user_id`)");
                }
            }

            // 4. Ensure workspace_id on prdct_markets, prdct_proposals, prdct_competitions
            foreach (['prdct_markets' => 'market_id', 'prdct_proposals' => 'proposal_id', 'prdct_competitions' => 'competition_id'] as $tbl => $after_col) {
                $tbl_exists = $conn->query("SHOW TABLES LIKE '{$tbl}'");
                if ($tbl_exists && $tbl_exists->num_rows > 0) {
                    $col_chk = $conn->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'workspace_id'");
                    if ($col_chk && $col_chk->num_rows === 0) {
                        $conn->query("ALTER TABLE `{$tbl}` ADD COLUMN `workspace_id` INT NOT NULL DEFAULT 1 AFTER `{$after_col}`, ADD INDEX (`workspace_id`)");
                    }
                }
            }

            // 5. Backfill default workspace if none exists and enroll existing users
            $ws_cnt_res = $conn->query("SELECT COUNT(*) AS cnt FROM `prdct_workspaces`");
            $ws_cnt = $ws_cnt_res ? (int)($ws_cnt_res->fetch_assoc()['cnt'] ?? 0) : 0;
            if ($ws_cnt === 0) {
                $inv = cb_generate_invite_code();
                $ins = $conn->prepare("INSERT IGNORE INTO `prdct_workspaces` (`id`, `name`, `slug`, `invite_code`, `default_balance`) VALUES (1, 'Default Workspace', 'default', ?, 1000.00)");
                if ($ins) {
                    $ins->bind_param("s", $inv);
                    $ins->execute();
                    $ins->close();
                }
                $conn->query("
                    INSERT IGNORE INTO `prdct_workspace_members` (`workspace_id`, `user_id`, `role`)
                    SELECT 1, `user_id`, CASE WHEN `role` = 'admin' THEN 'admin' ELSE 'member' END FROM `prdct_users`
                ");
            }
        } catch (Throwable $e) {
            error_log("Crystal Ballpark schema upgrade warning: " . $e->getMessage());
        }
    }
}

if (!function_exists('cb_ensure_user_wallet')) {
    function cb_ensure_user_wallet(mysqli $conn, int $workspace_id, int $user_id, ?float $default_balance = null): array {
        $stmt = $conn->prepare("SELECT * FROM prdct_wallets WHERE workspace_id = ? AND user_id = ? LIMIT 1");
        $stmt->bind_param("ii", $workspace_id, $user_id);
        $stmt->execute();
        $wallet = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($wallet) {
            return $wallet;
        }

        if ($default_balance === null) {
            $ws_stmt = $conn->prepare("SELECT default_balance FROM prdct_workspaces WHERE id = ?");
            $ws_stmt->bind_param("i", $workspace_id);
            $ws_stmt->execute();
            $ws_row = $ws_stmt->get_result()->fetch_assoc();
            $ws_stmt->close();
            $default_balance = isset($ws_row['default_balance']) ? (float)$ws_row['default_balance'] : 1000.00;
        }

        $ins = $conn->prepare("INSERT IGNORE INTO prdct_wallets (workspace_id, user_id, balance) VALUES (?, ?, ?)");
        $ins->bind_param("iid", $workspace_id, $user_id, $default_balance);
        $ins->execute();
        $ins->close();

        $stmt = $conn->prepare("SELECT * FROM prdct_wallets WHERE workspace_id = ? AND user_id = ? LIMIT 1");
        $stmt->bind_param("ii", $workspace_id, $user_id);
        $stmt->execute();
        $wallet = $stmt->get_result()->fetch_assoc() ?: ['wallet_id' => 0, 'workspace_id' => $workspace_id, 'user_id' => $user_id, 'balance' => $default_balance];
        $stmt->close();

        return $wallet;
    }
}

if (!function_exists('cb_create_workspace')) {
    function cb_create_workspace(mysqli $conn, int $creator_user_id, string $name, float $default_balance = 1000.00): array {
        $clean_name = trim($name);
        if ($clean_name === '') {
            $clean_name = 'My Workspace';
        }
        if (mb_strlen($clean_name) > 150) {
            $clean_name = mb_substr($clean_name, 0, 150);
        }
        $default_balance = max(1.00, $default_balance);

        $base_slug = cb_slugify($clean_name);
        $slug = $base_slug;
        $attempt = 0;
        while ($attempt < 10) {
            $chk = $conn->prepare("SELECT id FROM prdct_workspaces WHERE slug = ? LIMIT 1");
            $chk->bind_param("s", $slug);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();
            if (!$exists) {
                break;
            }
            $attempt++;
            $slug = $base_slug . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
        }

        $invite_code = cb_generate_invite_code();
        $ins = $conn->prepare("INSERT INTO prdct_workspaces (name, slug, invite_code, default_balance) VALUES (?, ?, ?, ?)");
        $ins->bind_param("sssd", $clean_name, $slug, $invite_code, $default_balance);
        $ins->execute();
        $ws_id = (int)$ins->insert_id;
        $ins->close();

        $mem = $conn->prepare("INSERT IGNORE INTO prdct_workspace_members (workspace_id, user_id, role) VALUES (?, ?, 'admin')");
        $mem->bind_param("ii", $ws_id, $creator_user_id);
        $mem->execute();
        $mem->close();

        cb_ensure_user_wallet($conn, $ws_id, $creator_user_id, $default_balance);

        return [
            'id' => $ws_id,
            'name' => $clean_name,
            'slug' => $slug,
            'invite_code' => $invite_code,
            'default_balance' => $default_balance,
            'role' => 'admin',
        ];
    }
}

if (!function_exists('cb_get_user_workspaces')) {
    function cb_get_user_workspaces(mysqli $conn, int $user_id): array {
        $stmt = $conn->prepare("
            SELECT w.id, w.name, w.slug, w.invite_code, w.default_balance, w.created_at, wm.role
            FROM prdct_workspace_members wm
            JOIN prdct_workspaces w ON w.id = wm.workspace_id
            WHERE wm.user_id = ?
            ORDER BY w.id ASC
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $row['id'] = (int)$row['id'];
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }
}

if (!function_exists('cb_init_workspace')) {
    function cb_init_workspace(mysqli $conn, int $user_id): array {
        cb_ensure_schema_upgrades($conn);

        $workspaces = cb_get_user_workspaces($conn, $user_id);

        if (empty($workspaces)) {
            // Auto-create personal workspace with role='admin' and wallet with default_balance
            $u_stmt = $conn->prepare("SELECT name, email FROM prdct_users WHERE user_id = ? LIMIT 1");
            $u_stmt->bind_param("i", $user_id);
            $u_stmt->execute();
            $u_row = $u_stmt->get_result()->fetch_assoc();
            $u_stmt->close();

            $label = trim((string)($u_row['name'] ?? ''));
            if ($label === '' && !empty($u_row['email'])) {
                $label = ucwords(str_replace(['.', '_', '-'], ' ', explode('@', $u_row['email'])[0]));
            }
            $ws_name = ($label !== '' ? $label . "'s Workspace" : 'Personal Workspace');
            $created = cb_create_workspace($conn, $user_id, $ws_name, 1000.00);
            $workspaces = [$created];
        }

        $requested_id = isset($_SESSION['active_workspace_id']) ? (int)$_SESSION['active_workspace_id'] : 0;
        $active = null;
        foreach ($workspaces as $ws) {
            if ((int)$ws['id'] === $requested_id) {
                $active = $ws;
                break;
            }
        }
        if ($active === null) {
            $active = $workspaces[0];
        }

        $_SESSION['active_workspace_id'] = (int)$active['id'];
        cb_ensure_user_wallet($conn, (int)$active['id'], $user_id, (float)$active['default_balance']);

        return [
            'workspace'  => $active,
            'role'       => $active['role'],
            'workspaces' => $workspaces,
        ];
    }
}

if (!function_exists('cb_get_active_workspace_id')) {
    function cb_get_active_workspace_id(mysqli $conn, int $user_id): int {
        $ctx = cb_init_workspace($conn, $user_id);
        return (int)$ctx['workspace']['id'];
    }
}

if (!function_exists('is_workspace_admin')) {
    function is_workspace_admin(mysqli $conn, int $user_id, int $workspace_id): bool {
        $stmt = $conn->prepare("SELECT role FROM prdct_workspace_members WHERE workspace_id = ? AND user_id = ? LIMIT 1");
        $stmt->bind_param("ii", $workspace_id, $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return ($row && $row['role'] === 'admin');
    }
}

if (!function_exists('is_workspace_member')) {
    function is_workspace_member(mysqli $conn, int $user_id, int $workspace_id): bool {
        $stmt = $conn->prepare("SELECT 1 FROM prdct_workspace_members WHERE workspace_id = ? AND user_id = ? LIMIT 1");
        $stmt->bind_param("ii", $workspace_id, $user_id);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}
