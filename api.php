<?php
$app_slug = 'crystal-ballpark';
$page_title = 'API & Endpoints - Crystal Ballpark';
require_once __DIR__ . '/_doc_header.php';
?>

<main class="flex-grow">
    <section class="px-6 py-16 md:py-24 max-w-5xl mx-auto space-y-12">
        <div class="space-y-4">
            <span class="inline-block bg-brand-orange text-white text-xs font-black uppercase tracking-widest px-3 py-1">Endpoints &amp; LMSR Engine</span>
            <h2 class="font-display font-black text-4xl md:text-6xl tracking-tighter uppercase leading-none">
                API &amp; Architecture
            </h2>
            <p class="text-lg text-gray-700 font-medium max-w-3xl">
                Crystal Ballpark runs server-rendered PHP views backed by an LMSR pricing library (<code class="bg-gray-200 px-2 py-0.5 text-sm">lmsr.php</code>), workspace-isolated multi-tenancy, and JSON probability history endpoints.
            </p>
        </div>

        <div class="bg-brand-dark text-brand-light p-6 md:p-8 messy-border space-y-3">
            <h3 class="font-display font-black text-xl uppercase text-brand-orange">Session, CSRF &amp; Multi-Tenant Isolation</h3>
            <ul class="space-y-2 text-sm text-gray-300 list-disc list-inside">
                <li><strong>Session Cookie:</strong> Scoped strictly to <code class="text-white">/crystal-ballpark/</code> under <code class="text-white">crystal_ballpark_session</code> (HttpOnly, SameSite=Lax, Secure on HTTPS).</li>
                <li><strong>CSRF Protection:</strong> Every state-changing <code class="text-white">POST</code> endpoint verifies a per-session cryptographic <code class="text-white">csrf_token</code>.</li>
                <li><strong>Database Prefix:</strong> All 10 tables use the <code class="text-white">prdct_</code> prefix, with <code class="text-white">prdct_workspaces</code> and <code class="text-white">prdct_workspace_members</code> isolating wallets, markets, proposals, and competitions.</li>
            </ul>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white p-6 messy-border space-y-2">
                <h4 class="font-display font-black uppercase text-brand-orange">Probability History (JSON)</h4>
                <code class="block text-xs bg-gray-100 p-2">GET /crystal-ballpark/get_prediction_history.php?market_id=&lt;id&gt;</code>
                <p class="text-xs text-gray-600">Returns workspace-scoped, timestamped LMSR probability time-series data for Chart.js visualization.</p>
            </div>
            <div class="bg-white p-6 messy-border space-y-2">
                <h4 class="font-display font-black uppercase text-brand-orange">Authentication, Workspaces &amp; Market Actions</h4>
                <code class="block text-xs bg-gray-100 p-2">POST /crystal-ballpark/send_login_link.php &amp; login_verify.php</code>
                <code class="block text-xs bg-gray-100 p-2">POST /crystal-ballpark/workspace_action.php</code>
                <code class="block text-xs bg-gray-100 p-2">POST /crystal-ballpark/resolve_market.php &amp; invalidate_outcome.php</code>
                <p class="text-xs text-gray-600">Handles passwordless magic-link login, workspace switch/create/join, and workspace-admin market lifecycle actions.</p>
            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/_doc_footer.php'; ?>
