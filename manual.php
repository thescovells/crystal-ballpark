<?php
$app_slug = 'crystal-ballpark';
$page_title = 'Trader & Admin Manual - Crystal Ballpark';
require_once __DIR__ . '/_doc_header.php';
?>

<main class="flex-grow">
    <section class="px-6 py-16 md:py-24 max-w-5xl mx-auto space-y-12">
        <div class="space-y-4">
            <span class="inline-block bg-brand-dark text-brand-orange text-xs font-black uppercase tracking-widest px-3 py-1">Trader &amp; Admin Guide</span>
            <h2 class="font-display font-black text-4xl md:text-6xl tracking-tighter uppercase leading-none">
                Manual &amp; Rules
            </h2>
            <p class="text-xl text-gray-700 font-medium max-w-3xl">
                How to create or join a workspace on Crystal Ballpark, trade shares, propose new questions, and administer markets and competitions.
            </p>
        </div>

        <div class="bg-white p-8 messy-border space-y-4">
            <div class="flex items-center gap-4">
                <span class="bg-brand-orange text-white font-display font-black text-xl px-3 py-1">01</span>
                <h3 class="font-display font-black text-2xl uppercase">Sign In &amp; Choose Your Workspace</h3>
            </div>
            <ul class="space-y-2.5 text-gray-700 text-sm leading-relaxed list-disc list-inside">
                <li><strong>Magic Link Login:</strong> Visit <a href="/crystal-ballpark/login.php" class="text-brand-orange underline font-semibold">/crystal-ballpark/login.php</a> and enter your email. First-time sign-ins automatically receive a personal workspace with Admin access and a starting bankroll.</li>
                <li><strong>Workspaces &amp; Invite Codes:</strong> Use the workspace switcher in the top bar to switch teams, create a new workspace, or join a colleague&rsquo;s workspace with their invite code.</li>
                <li><strong>Built-in Visual Guide:</strong> Once signed in, see the in-app <a href="/crystal-ballpark/help.php" class="text-brand-orange underline font-semibold">Interactive Help Guide</a> with annotated walkthroughs.</li>
            </ul>
        </div>

        <div class="bg-white p-8 messy-border-alt space-y-4">
            <div class="flex items-center gap-4">
                <span class="bg-brand-dark text-brand-orange font-display font-black text-xl px-3 py-1">02</span>
                <h3 class="font-display font-black text-2xl uppercase">Trading Shares (LMSR Pricing)</h3>
            </div>
            <ul class="space-y-2.5 text-gray-700 text-sm leading-relaxed list-disc list-inside">
                <li><strong>Buy &amp; Sell Anytime:</strong> Each outcome share pays out 1 credit if that outcome wins and 0 if it loses. Buying shares nudges the probability up; selling locks in profits or cuts losses early.</li>
                <li><strong>Share Your Reasoning:</strong> Add a brief rationale when placing a trade so colleagues can see why the odds moved.</li>
                <li><strong>Track Portfolio &amp; Competitions:</strong> Check your open positions in <em>Portfolio</em>, view series standings in <em>Competitions</em>, and climb the workspace <em>Leaderboard</em>.</li>
            </ul>
        </div>

        <div class="bg-white p-8 messy-border space-y-4">
            <div class="flex items-center gap-4">
                <span class="bg-brand-orange text-white font-display font-black text-xl px-3 py-1">03</span>
                <h3 class="font-display font-black text-2xl uppercase">Workspace Admin Controls</h3>
            </div>
            <ul class="space-y-2.5 text-gray-700 text-sm leading-relaxed list-disc list-inside">
                <li><strong>Create &amp; Approve Markets:</strong> Launch new markets directly or review community submissions from <em>Propose Market</em> inside <code class="bg-gray-100 px-1.5 py-0.5 text-xs">/crystal-ballpark/admin.php</code>.</li>
                <li><strong>Invalidate or Resolve:</strong> Eliminate ruled-out outcomes mid-market or resolve the winning outcome to settle payouts automatically within your workspace.</li>
            </ul>
        </div>

        <div class="pt-4 flex flex-wrap gap-4">
            <a href="/crystal-ballpark/" class="bg-brand-dark text-brand-light px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border hover:bg-brand-orange transition-colors">
                Open Crystal Ballpark &rarr;
            </a>
            <a href="/crystal-ballpark/api.php" class="bg-white text-brand-dark px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border-alt hover:bg-gray-100 transition-colors">
                API &amp; Endpoints
            </a>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/_doc_footer.php'; ?>
