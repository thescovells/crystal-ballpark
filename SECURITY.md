# Security Policy — Crystal Ballpark

## Supported Versions

Crystal Ballpark (`2.x`, multi-tenant edition) receives active security updates on `main`.

## Security Controls

- **Session Isolation:** PHP sessions use the dedicated cookie name `crystal_ballpark_session`, scoped strictly to `/crystal-ballpark/` with `HttpOnly`, `SameSite=Lax`, and `Secure` (on HTTPS).
- **CSRF Protection:** All state-changing `POST` endpoints enforce per-session cryptographic CSRF tokens verified with `hash_equals()`.
- **Multi-Tenant Authorization:** Every market, wallet, proposal, competition, portfolio, and leaderboard query is scoped to the authenticated user's validated `active_workspace_id`, and administrative actions verify `prdct_workspace_members.role = 'admin'` for that workspace.
- **Prepared Statements & Output Escaping:** All database queries use parameterized `mysqli` prepared statements, and user-generated text is escaped with `htmlspecialchars()`.
- **Web Server Hardening:** `.htaccess` disables directory indexing, blocks `.git`/`.env`/`.vscode`, denies direct HTTP access to `config*.php`, `db_connect.php`, `session_init.php`, `*.sql`, `*.sqlite*`, `*.md`, and `*.log`, and sets `X-Content-Type-Options`, `X-Frame-Options`, and `Referrer-Policy` headers.

## Reporting a Vulnerability

Please report security issues privately via GitHub Security Advisories at <https://github.com/thescovells/crystal-ballpark/security> or contact TheScovells directly. Do not open public issues for undisclosed vulnerabilities.
