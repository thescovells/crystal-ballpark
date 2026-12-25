# PRDCT — LMSR Team Prediction Market

**PRDCT** is an open-source, play-money team prediction market built by [TheScovells](https://scovell.xyz/), powered by the Logarithmic Market Scoring Rule (LMSR). Teams forecast launches, campaigns, and strategic outcomes with live probability curves, trade reasoning feeds, competitions, portfolios, and leaderboards.

> **The Unscrapable Insight:** In meetings, optimistic forecasts cost nothing and skeptics stay quiet. Giving a team a play-money prediction market with automated LMSR odds rewards the people who actually know what's going to happen—and surfaces hidden risks weeks early.

- **Live App:** [scovell.xyz/prdct](https://scovell.xyz/prdct/)
- **All Tools:** [scovell.xyz/tools-database](https://scovell.xyz/tools-database/)
- **Source Code License:** GPL 3.0
- **Written & Visual Content License:** CC BY-SA 4.0

---

## Key Features

- **Automated LMSR Market Maker (`lmsr.php`):** Continuous liquidity for multi-outcome markets with live Chart.js probability history (`get_prediction_history.php`).
- **Portfolios, Competitions & Leaderboards:** Track holdings, trade reasoning, category competitions, and net-worth rankings.
- **Community Market Proposals (`propose_market.php`):** Any trader can propose new markets for admin approval.
- **Admin Dashboard (`admin.php`):** Create/resolve markets, invalidate eliminated outcomes mid-flight, manage user wallets, and run competitions.
- **Passwordless Magic Links & Strict Isolation:** `prdct_session` cookie scoped strictly to `/prdct/`.

---

## Self-Hosting & Deployment

- **Requirements:** PHP 8.1+ (`mysqli`) and MySQL 8.0+ / MariaDB 10.4+.
- **Database Setup:** Execute `table_definitions.sql` to create the 8 `prdct_*` tables.
- **Configuration:**
  - Inside `scovell.xyz`, `db_connect.php` automatically loads `../api/db-config.php`.
  - For standalone hosting, copy `config.example.php` to `config.local.php` and define `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
- **First Run:** Sign in via Magic Link at `/prdct/login.php`; the first user is automatically promoted to Admin.
