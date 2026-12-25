<?php
$app_slug = 'prdct';
$page_title = 'API & Endpoints - PRDCT';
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
                PRDCT runs server-rendered PHP views backed by an LMSR pricing library (<code class="bg-gray-200 px-2 py-0.5 text-sm">lmsr.php</code>) and JSON probability history endpoints.
            </p>
        </div>

        <div class="bg-brand-dark text-brand-light p-6 md:p-8 messy-border space-y-3">
            <h3 class="font-display font-black text-xl uppercase text-brand-orange">Session &amp; Isolation</h3>
            <ul class="space-y-2 text-sm text-gray-300 list-disc list-inside">
                <li><strong>Session Cookie:</strong> Scoped strictly to <code class="text-white">/prdct/</code> under <code class="text-white">prdct_session</code> (HttpOnly, SameSite=Lax).</li>
                <li><strong>Database Prefix:</strong> All 8 tables are prefixed with <code class="text-white">prdct_</code>.</li>
            </ul>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white p-6 messy-border space-y-2">
                <h4 class="font-display font-black uppercase text-brand-orange">Probability History (JSON)</h4>
                <code class="block text-xs bg-gray-100 p-2">GET /prdct/get_prediction_history.php?market_id=&lt;id&gt;</code>
                <p class="text-xs text-gray-600">Returns timestamped LMSR probability time-series data for Chart.js visualization.</p>
            </div>
            <div class="bg-white p-6 messy-border space-y-2">
                <h4 class="font-display font-black uppercase text-brand-orange">Authentication &amp; Market Actions</h4>
                <code class="block text-xs bg-gray-100 p-2">POST /prdct/send_login_link.php &amp; login_verify.php</code>
                <code class="block text-xs bg-gray-100 p-2">POST /prdct/resolve_market.php &amp; invalidate_outcome.php</code>
                <p class="text-xs text-gray-600">Handles passwordless magic-link login and admin market lifecycle resolution.</p>
            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/_doc_footer.php'; ?>
