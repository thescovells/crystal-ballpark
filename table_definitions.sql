-- SQL definitions for the prdct prediction market application

-- Per the functional specification, the system requires tables for
-- users, their wallets, the markets themselves, and user portfolios.

-- Table to store user information
CREATE TABLE IF NOT EXISTS `prdct_users` (
  `user_id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table to store user wallet balances
-- A new wallet is created with a default balance when a user joins.
CREATE TABLE IF NOT EXISTS `prdct_wallets` (
  `wallet_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `balance` DECIMAL(15, 2) NOT NULL DEFAULT 1000.00,
  `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`)
);

-- Table to store the prediction markets
CREATE TABLE IF NOT EXISTS `prdct_markets` (
  `market_id` INT AUTO_INCREMENT PRIMARY KEY,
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
  INDEX (`category`)
);

-- Table to track the shares owned by each user in each market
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
);

-- Table to store single-use login tokens for passwordless authentication
CREATE TABLE IF NOT EXISTS `prdct_login_tokens` (
  `token_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `token_hash` VARCHAR(255) NOT NULL UNIQUE,
  `expires_at` TIMESTAMP NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `prdct_users`(`user_id`)
);

-- Table to log all trades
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
);

-- Table to store user-submitted market proposals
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
);

-- Table to store series trading competitions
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