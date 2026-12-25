# Crystal Ballpark — Multi-Tenant LMSR Prediction Market

**Crystal Ballpark** is an open-source, multi-tenant play-money team prediction market built by [TheScovells](https://scovell.xyz/), powered by the Logarithmic Market Scoring Rule (LMSR). Teams forecast launches, campaigns, and strategic outcomes inside isolated workspaces with live probability curves, trade reasoning feeds, competitions, portfolios, and leaderboards.

> **The Unscrapable Insight:** In meetings, optimistic forecasts cost nothing and skeptics stay quiet. Giving a team a play-money prediction market with automated LMSR odds rewards the people who actually know what's going to happen—and surfaces hidden risks weeks early.

- **Live App:** [scovell.xyz/crystal-ballpark](https://scovell.xyz/crystal-ballpark/)
- **Category:** Cognitive Jamming
- **All Tools:** [scovell.xyz/tools-database](https://scovell.xyz/tools-database/)
- **Source Code License:** GPL 3.0
- **Written & Visual Content License:** CC BY-SA 4.0

---

## Key Features

- **Workspace Multi-Tenancy:** Create private team workspaces, invite colleagues via unique invite codes, switch workspaces seamlessly, and maintain isolated wallets, markets, proposals, competitions, and workspace-scoped admin permissions.
- **Automated LMSR Market Maker (`lmsr.php`):** Continuous liquidity for multi-outcome markets with live Chart.js probability history (`get_prediction_history.php`).
- **Portfolios, Competitions & Leaderboards:** Track holdings, trade reasoning, category competitions, and net-worth rankings scoped to the active workspace.
- **Community Market Proposals (`propose_market.php`):** Any workspace member can propose new markets for workspace admin approval.
- **Workspace Admin Dashboard (`admin.php`):** Create/resolve markets, invalidate eliminated outcomes mid-flight, manage workspace member wallets, and run series competitions.
- **Passwordless Magic Links & Security Hardening:** `crystal_ballpark_session` cookie scoped strictly to `/crystal-ballpark/` (`HttpOnly`, `SameSite=Lax`, `Secure`), plus per-session CSRF protection on all state-changing `POST` endpoints.

---

## Self-Hosting & Deployment

- **Requirements:** PHP 8.1+ (`mysqli`) and MySQL 8.0+ / MariaDB 10.4+.
- **Database Setup:** Execute `table_definitions.sql` to create the `prdct_*` tables (table prefix preserved for backward compatibility).
- **Configuration:**
  - Inside `scovell.xyz`, `db_connect.php` automatically loads `../api/db-config.php`.
  - For standalone hosting, copy `config.example.php` to `config.local.php` and define `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
- **First Run:** Sign in via Magic Link at `/crystal-ballpark/login.php`; users without an existing workspace automatically receive a personal workspace with Admin access.
