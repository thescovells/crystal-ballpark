<?php
$app_slug = 'crystal-ballpark';
$page_title = 'About Crystal Ballpark';
require_once __DIR__ . '/_doc_header.php';
?>

<main class="flex-grow">
    <section class="px-6 py-16 md:py-24 max-w-5xl mx-auto space-y-16">
        <div class="space-y-4">
            <span class="inline-block bg-brand-orange text-white text-xs font-black uppercase tracking-widest px-3 py-1">Cognitive Jamming &middot; Prediction Markets</span>
            <h2 class="font-display font-black text-4xl md:text-6xl tracking-tighter uppercase leading-none">
                Put play money where <span class="text-brand-orange">your forecast is.</span>
            </h2>
            <p class="text-xl text-gray-700 font-medium max-w-3xl">
                Crystal Ballpark is a multi-tenant play-money prediction market powered by Robin Hanson&rsquo;s Logarithmic Market Scoring Rule (LMSR), complete with isolated team workspaces, live probability charts, trade reasoning feeds, competitions, portfolios, and leaderboards.
            </p>
        </div>

        <div class="bg-brand-dark text-brand-light p-8 md:p-10 messy-border space-y-4">
            <h3 class="text-xs font-black uppercase tracking-[0.2em] text-brand-orange">The Unscrapable Insight</h3>
            <p class="text-2xl md:text-3xl font-display font-bold leading-snug">
                &ldquo;In meetings, optimistic forecasts cost nothing and skeptics stay quiet. Giving a team a play-money prediction market with automated LMSR odds rewards the people who actually know what&rsquo;s going to happen—and surfaces hidden risks weeks early.&rdquo;
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            <div class="bg-white p-6 messy-border space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">01</div>
                <h4 class="font-display font-bold text-xl uppercase">Automated LMSR Market Maker</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Every market is always liquid—no need to wait for a counterparty. Buy or sell outcome shares anytime while prices dynamically update to reflect the crowd&rsquo;s implied probability.
                </p>
            </div>

            <div class="bg-white p-6 messy-border-alt space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">02</div>
                <h4 class="font-display font-bold text-xl uppercase">Private Team Workspaces</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Create dedicated workspaces for each team or project, invite teammates with a short invite code, and keep wallets, markets, proposals, and leaderboards completely isolated.
                </p>
            </div>

            <div class="bg-white p-6 messy-border space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">03</div>
                <h4 class="font-display font-bold text-xl uppercase">Proposals, Series Competitions &amp; Leaderboards</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Team members can propose new markets for workspace admin approval, compete across category-based series competitions, and track net worth on the workspace leaderboard.
                </p>
            </div>

            <div class="bg-white p-6 messy-border-alt space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">04</div>
                <h4 class="font-display font-bold text-xl uppercase">Clean Market Resolution &amp; Payouts</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Workspace admins can invalidate eliminated outcomes mid-market or resolve winning outcomes with automatic wallet payouts across all shareholders.
                </p>
            </div>
        </div>

        <div class="pt-4 flex flex-wrap gap-4">
            <a href="/crystal-ballpark/" class="bg-brand-dark text-brand-light px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border hover:bg-brand-orange transition-colors">
                Explore Markets &rarr;
            </a>
            <a href="/crystal-ballpark/manual.php" class="bg-white text-brand-dark px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border-alt hover:bg-gray-100 transition-colors">
                Read Trader Manual
            </a>
            <a href="https://github.com/thescovells/crystal-ballpark" target="_blank" rel="noopener noreferrer" class="bg-white text-brand-dark px-8 py-4 font-bold text-sm uppercase tracking-widest border-2 border-brand-dark hover:bg-brand-dark hover:text-white transition-colors">
                View Source on GitHub
            </a>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/_doc_footer.php'; ?>
