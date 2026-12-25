-- SQL definitions for the Crystal Ballpark (prdct_*) multi-tenant prediction market application
-- Table prefix `prdct_` is preserved for backward compatibility.

-- 1. Workspaces (multi-tenant isolation)
CREATE TABLE IF NOT EXISTS `prdct_workspaces` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `slug` VARCHAR(150) NOT NULL UNIQUE,
  `invite_code` VARCHAR(32) NOT NULL UNIQUE,
  `default_balance` DECIMAL(12, 2) NOT NULL DEFAULT 1000.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Users
CREATE TABLE IF NOT EXISTS `prdct_users` (
  `user_id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Workspace Memberships
CREATE TABLE IF NOT EXISTS `prdct_workspace_members` (
  `workspace_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `role` ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`workspace_id`, `user_id`),
  INDEX (`user_id`),
  FOREIGN KEY (`workspace_id`) REFERENCES `prdct_workspaces`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. User Wallets (scoped per workspace)
CREATE TABLE IF NOT EXISTS `prdct_wallets` (
  `wallet_id` INT AUTO_INCREMENT PRIMARY KEY,
  `workspace_id` INT NOT NULL DEFAULT 1,
  `user_id` INT NOT NULL,
  `balance` DECIMAL(15, 2) NOT NULL DEFAULT 1000.00,
  `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_wallet_workspace_user` (`workspace_id`, `user_id`),
  INDEX (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Prediction Markets (scoped per workspace)
CREATE TABLE IF NOT EXISTS `prdct_markets` (
  `market_id` INT AUTO_INCREMENT PRIMARY KEY,
  `workspace_id` INT NOT NULL DEFAULT 1,
  `creator_user_id` INT NOT NULL,
  `market_question` TEXT NOT NULL,
  `category` VARCHAR(100) DEFAULT NULL,
  `outcomes` JSON NOT NULL,
  `b_value` INT NOT NULL,
  `outstanding_shares` JSON NOT NULL,
  `status` ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
  `resolution_date` TIMESTAMP NULL,
  `winning_outcome_index` INT NULL,
  `invalidated_outcomes` JSON DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`creator_user_id`) REFERENCES `prdct_users`(`user_id`),
  INDEX (`workspace_id`),
  INDEX (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. User Portfolios (shares owned per market; workspace inherited via market_id)
CREATE TABLE IF NOT EXISTS `prdct_portfolios` (
  `portfolio_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `market_id` INT NOT NULL,
  `outcome_index` INT NOT NULL,
  `num_shares` DECIMAL(15, 4) NOT NULL,
  `last_traded` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`),
  FOREIGN KEY (`market_id`) REFERENCES `prdct_markets`(`market_id`),
  UNIQUE KEY `user_market_outcome` (`user_id`, `market_id`, `outcome_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Single-use Login Tokens for Passwordless Authentication
CREATE TABLE IF NOT EXISTS `prdct_login_tokens` (
  `token_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `token_hash` VARCHAR(255) NOT NULL UNIQUE,
  `expires_at` TIMESTAMP NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Trade Logs (workspace inherited via market_id)
CREATE TABLE IF NOT EXISTS `prdct_trades` (
  `trade_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `market_id` INT NOT NULL,
  `outcome_index` INT NOT NULL,
  `trade_type` ENUM('buy', 'sell') NOT NULL,
  `num_shares` DECIMAL(15, 4) NOT NULL,
  `trade_cost` DECIMAL(15, 2) NOT NULL,
  `reasoning` TEXT DEFAULT NULL,
  `trade_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`),
  FOREIGN KEY (`market_id`) REFERENCES `prdct_markets`(`market_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Market Proposals (scoped per workspace)
CREATE TABLE IF NOT EXISTS `prdct_proposals` (
  `proposal_id` INT AUTO_INCREMENT PRIMARY KEY,
  `workspace_id` INT NOT NULL DEFAULT 1,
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
  INDEX (`workspace_id`),
  INDEX (`status`),
  INDEX (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Series Trading Competitions (scoped per workspace)
CREATE TABLE IF NOT EXISTS `prdct_competitions` (
  `competition_id` INT AUTO_INCREMENT PRIMARY KEY,
  `workspace_id` INT NOT NULL DEFAULT 1,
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
  INDEX (`workspace_id`),
  INDEX (`category`),
  INDEX (`status`),
  FOREIGN KEY (`created_by`) REFERENCES `prdct_users`(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default workspace seed (idempotent)
INSERT IGNORE INTO `prdct_workspaces` (`id`, `name`, `slug`, `invite_code`, `default_balance`)
VALUES (1, 'Default Workspace', 'default', SUBSTRING(MD5(CONCAT('default-workspace-', NOW())), 1, 12), 1000.00);
