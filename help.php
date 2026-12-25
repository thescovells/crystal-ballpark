<?php
require_once 'header.php';
?>

<div class="max-w-5xl mx-auto space-y-12 py-4">

    <!-- Hero Header -->
    <div class="bg-gradient-to-r from-indigo-700 via-purple-700 to-indigo-900 text-white rounded-3xl p-8 sm:p-12 shadow-xl relative overflow-hidden">
        <div class="relative z-10 max-w-2xl">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/20 backdrop-blur-md text-xs font-semibold mb-4 text-indigo-100">
                <span>📘</span> User Guide &amp; Knowledge Base
            </div>
            <h1 class="text-3xl sm:text-5xl font-black tracking-tight leading-tight mb-4">
                How does <span class="bg-clip-text text-transparent bg-gradient-to-r from-pink-300 to-amber-200">Crystal Ballpark</span> work?
            </h1>
            <p class="text-sm sm:text-base text-indigo-100 leading-relaxed mb-6">
                <strong>Crystal Ballpark</strong> is our team's collective intelligence platform. By forecasting project milestones, event lineups, and company questions with virtual credits, we turn distributed intuition into real-time, accurate probability signals.
            </p>
            <div class="flex flex-wrap gap-3">
                <a href="#quickstart" class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-white text-indigo-900 hover:bg-indigo-50 shadow-md transition inline-flex items-center gap-1.5">
                    <span>🚀</span> Make Your First Prediction
                </a>
                <a href="#lineup-guide" class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-indigo-800/80 hover:bg-indigo-800 text-white border border-indigo-400/30 transition inline-flex items-center gap-1.5">
                    <span>🏷️</span> Lineups &amp; Series Guide
                </a>
                <a href="#faq" class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-indigo-800/80 hover:bg-indigo-800 text-white border border-indigo-400/30 transition inline-flex items-center gap-1.5">
                    <span>❓</span> FAQs
                </a>
            </div>
        </div>

        <!-- Decorative background shapes -->
        <div class="absolute -right-16 -bottom-16 w-80 h-80 bg-white/10 rounded-full blur-2xl pointer-events-none"></div>
        <div class="absolute right-24 top-10 w-48 h-48 bg-purple-400/20 rounded-full blur-xl pointer-events-none"></div>
    </div>

    <!-- Core Value Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200 space-y-2">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl font-bold">
                🎯
            </div>
            <h3 class="text-base font-bold text-gray-900">Quantified Conviction</h3>
            <p class="text-xs text-gray-600 leading-relaxed">
                Rather than binary surveys or loud opinions, forecasters back their perspective with virtual Credits, revealing how strongly the team actually feels.
            </p>
        </div>
        <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200 space-y-2">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl font-bold">
                📊
            </div>
            <h3 class="text-base font-bold text-gray-900">Real-Time Odds</h3>
            <p class="text-xs text-gray-600 leading-relaxed">
                Prices adjust automatically. If new information emerges, colleagues make predictions and the consensus percentage moves instantly to reflect reality.
            </p>
        </div>
        <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200 space-y-2">
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl font-bold">
                💡
            </div>
            <h3 class="text-base font-bold text-gray-900">Shared Wisdom</h3>
            <p class="text-xs text-gray-600 leading-relaxed">
                Share rationale and context behind your predictions. Colleagues can read domain arguments in the Team Insights tab to discover blind spots.
            </p>
        </div>
    </div>

    <!-- SECTION: Quickstart Walkthrough -->
    <div id="quickstart" class="bg-white rounded-3xl shadow-sm border border-gray-200 p-6 sm:p-10 space-y-8">
        <div>
            <div class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-md mb-2">
                <span>Step-By-Step</span>
            </div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Make Your First Prediction in 4 Simple Steps</h2>
            <p class="text-sm text-gray-500 mt-1">Anyone on the team can participate in under 30 seconds. Here is how the loop works:</p>
        </div>

        <div class="space-y-12">
            <!-- Step 1 -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center">
                <div class="lg:col-span-6 space-y-3">
                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-indigo-600 text-white font-bold text-sm">
                        1
                    </div>
                    <h3 class="text-xl font-bold text-gray-900">Find a Market &amp; Review the Consensus</h3>
                    <p class="text-xs sm:text-sm text-gray-600 leading-relaxed">
                        On the <a href="index.php" class="text-indigo-600 font-semibold underline">Markets page</a>, browse through active questions. Each question displays its current consensus odds:
                    </p>
                    <ul class="text-xs text-gray-600 space-y-1.5 pl-4 list-disc">
                        <li><strong>75% Yes:</strong> The team estimates a 75 in 100 chance the event occurs.</li>
                        <li><strong>Underpriced or Overpriced?</strong> If you believe an outcome is much more (or less) likely than what the crowd currently predicts, that's your forecasting opportunity!</li>
                    </ul>
                    <p class="text-xs text-gray-500 italic">
                        Click on any question card or click <strong>Forecast &rarr;</strong> to open the market page.
                    </p>
                </div>

                <!-- Mockup Visual of a Market Card -->
                <div class="lg:col-span-6 bg-gray-50 p-5 rounded-2xl border border-gray-200 shadow-sm">
                    <div class="text-[11px] font-bold text-indigo-600 uppercase tracking-wider mb-1">🏷️ Glastonbury 2025 Series</div>
                    <h4 class="text-base font-bold text-gray-900 mb-3">Will Olivia Rodrigo headline the Pyramid Stage?</h4>
                    <div class="space-y-2 bg-white p-3.5 rounded-xl border border-gray-200">
                        <div class="flex justify-between text-xs font-semibold text-gray-700">
                            <span>Yes</span>
                            <span class="font-bold text-indigo-600 font-mono">68%</span>
                        </div>
                        <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                            <div class="bg-indigo-600 h-2.5 rounded-full" style="width: 68%;"></div>
                        </div>
                        <div class="flex justify-between items-center pt-2 text-xs">
                            <span class="text-gray-400">b=100 &bull; 8 Traders</span>
                            <span class="px-2.5 py-1 text-[11px] font-bold bg-indigo-50 text-indigo-600 rounded-md">Forecast &rarr;</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 2 -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center border-t border-gray-100 pt-10">
                <div class="lg:col-span-5 space-y-4">
                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-indigo-600 text-white font-bold text-sm">
                        2
                    </div>
                    <h3 class="text-xl font-bold text-gray-900">Enter Your Stake in the Action Console</h3>
                    <p class="text-xs sm:text-sm text-gray-600 leading-relaxed">
                        On the market page, look at the <strong>Make Prediction</strong> console on the right side:
                    </p>

                    <div class="space-y-2.5 text-xs text-gray-700">
                        <div class="flex items-start gap-2">
                            <span class="text-indigo-600 font-bold">1.</span>
                            <span><strong>Target Outcome:</strong> Select which outcome you think will occur (e.g. <em>Yes</em> or <em>No</em>).</span>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="text-indigo-600 font-bold">2.</span>
                            <span><strong>Amount to Invest:</strong> Click a quick chip (<strong>+10, +25, +50, +100, Max</strong>) or type any amount of Credits.</span>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="text-indigo-600 font-bold">3.</span>
                            <span><strong>Live Simulation:</strong> See your potential payout (every winning share pays <strong>1.00 Credit</strong>), projected ROI %, and how your order will shift the consensus.</span>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="text-indigo-600 font-bold">4.</span>
                            <span><strong>Forecasting Rationale (Optional):</strong> Share why you believe this to educate teammates in Team Insights.</span>
                        </div>
                    </div>
                </div>

                <!-- Native HTML/Tailwind Action Console Mockup -->
                <div class="lg:col-span-7">
                    <div class="bg-gray-900 rounded-2xl p-2.5 sm:p-4 shadow-2xl border border-gray-800">
                        <!-- Browser Window Bar -->
                        <div class="flex items-center justify-between px-2 sm:px-3 py-1.5 border-b border-gray-800 mb-3 text-xs text-gray-400">
                            <div class="flex items-center gap-1.5">
                                <div class="w-2.5 h-2.5 rounded-full bg-red-500"></div>
                                <div class="w-2.5 h-2.5 rounded-full bg-yellow-500"></div>
                                <div class="w-2.5 h-2.5 rounded-full bg-green-500"></div>
                                <span class="font-mono text-[11px] text-gray-400 ml-2 hidden sm:inline">Crystal Ballpark &mdash; Forecast Action Console</span>
                            </div>
                            <span class="text-[10px] bg-indigo-900/80 text-indigo-300 font-semibold px-2 py-0.5 rounded">Live UI Preview</span>
                        </div>

                        <!-- The Action Console Card -->
                        <div class="bg-white rounded-xl p-4 sm:p-6 text-gray-900 space-y-4 shadow-sm border border-gray-100">
                            <!-- Action Tabs -->
                            <div class="flex border-b border-gray-200 pb-1">
                                <div class="flex-1 pb-2 text-center text-xs sm:text-sm font-bold border-b-2 border-indigo-600 text-indigo-600">
                                    Make Prediction
                                </div>
                                <div class="flex-1 pb-2 text-center text-xs sm:text-sm font-medium text-gray-400">
                                    Close Position (Sell)
                                </div>
                            </div>

                            <!-- Available Balance Pill -->
                            <div class="p-2.5 sm:p-3 bg-indigo-50/80 border border-indigo-100 rounded-xl flex justify-between items-center text-xs">
                                <span class="text-indigo-900 font-medium">Available Balance:</span>
                                <span class="text-xs sm:text-sm font-bold text-indigo-900 font-mono">1,000.00 Credits</span>
                            </div>

                            <!-- Target Outcome (Callout 1) -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider">Target Outcome</label>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-600 bg-indigo-50 px-1.5 py-0.5 rounded">
                                        <span>❶</span> Select outcome
                                    </span>
                                </div>
                                <div class="w-full flex items-center justify-between bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-xs sm:text-sm font-medium text-gray-800">
                                    <span>Olivia Rodrigo (34.0%)</span>
                                    <span class="text-gray-400">&darr;</span>
                                </div>
                            </div>

                            <!-- Amount to Invest (Callout 2) -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider">Amount to Invest</label>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-600 bg-indigo-50 px-1.5 py-0.5 rounded">
                                        <span>❷</span> Enter Credits
                                    </span>
                                </div>
                                <div class="w-full bg-white border-2 border-indigo-500 rounded-lg px-3 py-2 text-sm sm:text-base font-bold text-gray-900 flex justify-between items-center shadow-xs">
                                    <span>50</span>
                                    <span class="text-xs text-indigo-600 font-bold font-mono">Credits</span>
                                </div>
                            </div>

                            <!-- Quick Chips -->
                            <div>
                                <div class="flex items-center justify-between text-[11px] text-gray-500 mb-1.5">
                                    <span>Quick Amounts:</span>
                                    <span class="text-indigo-600 hover:underline cursor-pointer">Or enter shares directly</span>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="px-2.5 py-1 text-xs font-semibold bg-gray-100 text-gray-700 rounded-md border border-gray-200">+10</span>
                                    <span class="px-2.5 py-1 text-xs font-semibold bg-gray-100 text-gray-700 rounded-md border border-gray-200">+25</span>
                                    <span class="px-2.5 py-1 text-xs font-bold bg-indigo-100 text-indigo-800 rounded-md border border-indigo-300 ring-1 ring-indigo-400">+50</span>
                                    <span class="px-2.5 py-1 text-xs font-semibold bg-gray-100 text-gray-700 rounded-md border border-gray-200">+100</span>
                                    <span class="px-2.5 py-1 text-xs font-semibold bg-indigo-50 text-indigo-700 rounded-md border border-indigo-200">Max</span>
                                </div>
                            </div>

                            <!-- Live Simulation Card (Callout 3) -->
                            <div class="p-3 sm:p-3.5 bg-gradient-to-br from-gray-50 to-indigo-50/40 border-2 border-indigo-200 rounded-xl space-y-2 text-xs">
                                <div class="flex items-center justify-between border-b border-indigo-100 pb-1 mb-1">
                                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-indigo-900">Live Forecast Simulation</span>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-700 bg-indigo-100 px-1.5 py-0.5 rounded">
                                        <span>❸</span> Real-time math
                                    </span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-gray-600">Total Investment:</span>
                                    <span class="font-bold text-gray-900 font-mono">50.00 Credits</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-gray-600">Potential Payout (if right):</span>
                                    <span class="font-bold text-emerald-700 font-mono">147.06 Credits</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-gray-600">Net Profit / Return:</span>
                                    <span class="font-bold text-emerald-600 font-mono">+97.06 Credits (+194.1%)</span>
                                </div>
                                <div class="border-t border-indigo-100 pt-1.5 flex justify-between items-center">
                                    <span class="text-gray-600">Consensus Shift:</span>
                                    <span class="font-bold text-indigo-600 font-mono">34.0% &rarr; 41.5%</span>
                                </div>
                                <div class="flex justify-between items-center text-gray-500 text-[11px]">
                                    <span>Avg. Cost / Share:</span>
                                    <span class="font-mono font-semibold">0.34 Credits</span>
                                </div>
                            </div>

                            <!-- Forecasting Thesis (Callout 4) -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider">
                                        Forecasting Rationale <span class="text-gray-400 font-normal lowercase">(optional)</span>
                                    </label>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-600 bg-indigo-50 px-1.5 py-0.5 rounded">
                                        <span>❹</span> Shared thesis
                                    </span>
                                </div>
                                <div class="w-full rounded-lg border border-gray-300 p-2.5 text-xs text-gray-700 bg-gray-50 italic">
                                    "Confirmed on the European tour schedule leak; fits the open Friday headline slot."
                                </div>
                            </div>

                            <!-- Confirm Button (Callout 5) -->
                            <div class="pt-1">
                                <div class="w-full py-3 px-4 rounded-xl text-xs sm:text-sm font-bold text-white bg-indigo-600 shadow-md text-center flex items-center justify-center gap-2">
                                    <span>Confirm Prediction</span>
                                    <span class="text-[11px] bg-white/20 px-2 py-0.5 rounded">❺ 1-click submit</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="text-center text-xs text-gray-400 mt-2.5">
                        Interactive UI walkthrough: Exact replica of the live Forecast Console with callouts for each field.
                    </p>
                </div>
            </div>

            <!-- Step 3 & 4 (2 Columns) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 border-t border-gray-100 pt-10">
                <!-- Step 3 -->
                <div class="space-y-3 p-6 rounded-2xl bg-indigo-50/50 border border-indigo-100">
                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-indigo-600 text-white font-bold text-sm">
                        3
                    </div>
                    <h3 class="text-lg font-bold text-gray-900">Confirm &amp; Watch the Market Shift</h3>
                    <p class="text-xs text-gray-600 leading-relaxed">
                        Click <strong>Confirm Prediction</strong>. Your trade is executed against the platform's automated liquidity pool.
                    </p>
                    <p class="text-xs text-gray-600 leading-relaxed">
                        Because you bought shares in that outcome, its market probability ticks upward for the whole company! Your shares are stored safely in <a href="portfolio.php" class="text-indigo-600 font-semibold underline">My Portfolio</a>.
                    </p>
                </div>

                <!-- Step 4 -->
                <div class="space-y-3 p-6 rounded-2xl bg-emerald-50/50 border border-emerald-100">
                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-emerald-600 text-white font-bold text-sm">
                        4
                    </div>
                    <h3 class="text-lg font-bold text-gray-900">Two Ways to Win Credits</h3>
                    <div class="space-y-2 text-xs text-gray-700">
                        <div class="p-2.5 rounded-lg bg-white border border-emerald-200">
                            <span class="font-bold text-emerald-800">A. Hold to Resolution:</span>
                            <p class="text-[11px] text-gray-600 mt-0.5">When the event concludes and is resolved, every winning share pays out <strong>1.00 Credit</strong> straight into your wallet balance.</p>
                        </div>
                        <div class="p-2.5 rounded-lg bg-white border border-emerald-200">
                            <span class="font-bold text-emerald-800">B. Take Profit Early:</span>
                            <p class="text-[11px] text-gray-600 mt-0.5">If you bought early at 20% and the odds rise to 70%, switch to <strong>Close Position (Sell)</strong> anytime to sell your shares for immediate profit.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- SECTION: Lineups & Candidate Series Guide -->
    <div id="lineup-guide" class="bg-white rounded-3xl shadow-sm border border-gray-200 p-6 sm:p-10 space-y-6">
        <div>
            <div class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-purple-700 bg-purple-50 px-2.5 py-1 rounded-md mb-2">
                <span>Core Concept</span>
            </div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Festival Lineups, Awards &amp; Series</h2>
            <p class="text-sm text-gray-500 mt-1">Understanding the difference between independent candidate slates and multiple choice.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Binary Series Card -->
            <div class="p-6 rounded-2xl bg-indigo-50/40 border-2 border-indigo-200 space-y-4 flex flex-col">
                <div class="flex items-center justify-between">
                    <span class="px-2.5 py-1 text-xs font-bold rounded-lg bg-indigo-600 text-white">Lineup Series (Independent)</span>
                    <span class="text-xs font-bold text-indigo-700">Multiple Winners Possible</span>
                </div>
                <h4 class="text-base font-bold text-gray-900">e.g. Festival Poster, Product Release Slate</h4>
                <p class="text-xs text-gray-600 leading-relaxed">
                    At a festival like Glastonbury, <strong>multiple artists can all appear on the lineup</strong>. Dua Lipa playing does <em>not</em> prevent Fred again.. from also playing.
                </p>
                <div class="bg-white p-3.5 rounded-xl border border-indigo-100 text-xs space-y-2">
                    <div class="font-bold text-indigo-900 flex items-center justify-between">
                        <span>Lineup Consensus Board</span>
                        <span class="text-[11px] text-indigo-500 font-normal">Sorted by Yes %</span>
                    </div>
                    <div class="space-y-1.5 font-mono text-[11px]">
                        <div class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                            <span>1. Dua Lipa</span>
                            <span class="font-bold text-emerald-700">84% Yes</span>
                        </div>
                        <div class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                            <span>2. Fred again..</span>
                            <span class="font-bold text-emerald-700">72% Yes</span>
                        </div>
                        <div class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                            <span>3. The Cure</span>
                            <span class="font-bold text-amber-700">45% Yes</span>
                        </div>
                    </div>
                </div>
                <p class="text-xs text-indigo-900 mt-auto pt-2 border-t border-indigo-100 font-medium">
                    ✅ <strong>How it's built:</strong> Each candidate is created as their own <strong>Binary (Yes/No)</strong> market, linked under the same Category tag.
                </p>
            </div>

            <!-- Mutually Exclusive Card -->
            <div class="p-6 rounded-2xl bg-amber-50/40 border-2 border-amber-200 space-y-4 flex flex-col">
                <div class="flex items-center justify-between">
                    <span class="px-2.5 py-1 text-xs font-bold rounded-lg bg-amber-600 text-white">Single Market (Multiple Choice)</span>
                    <span class="text-xs font-bold text-amber-800">Exactly 1 Winner (Sum = 100%)</span>
                </div>
                <h4 class="text-base font-bold text-gray-900">e.g. Which team wins the Championship?</h4>
                <p class="text-xs text-gray-600 leading-relaxed">
                    In a single multiple choice market, <strong>probabilities strictly sum to 100%</strong>. Exactly one outcome wins (1.00 credit payout), and all others are losers (0 payout).
                </p>
                <div class="bg-white p-3.5 rounded-xl border border-amber-100 text-xs space-y-2">
                    <div class="font-bold text-amber-900 flex items-center justify-between">
                        <span>Mutually Exclusive Outcomes</span>
                        <span class="text-[11px] text-amber-600 font-normal">Must equal 100%</span>
                    </div>
                    <div class="space-y-1.5 font-mono text-[11px]">
                        <div class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                            <span>Team A</span>
                            <span class="font-bold text-indigo-600">55%</span>
                        </div>
                        <div class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                            <span>Team B</span>
                            <span class="font-bold text-indigo-600">30%</span>
                        </div>
                        <div class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                            <span>Team C</span>
                            <span class="font-bold text-indigo-600">15%</span>
                        </div>
                    </div>
                </div>
                <p class="text-xs text-amber-900 mt-auto pt-2 border-t border-amber-100 font-medium">
                    ⚠️ <strong>Rule:</strong> Never use Multiple Choice if more than one outcome can be true simultaneously!
                </p>
            </div>
        </div>
    </div>

    <!-- SECTION: Payouts & Mechanics -->
    <div class="bg-white rounded-3xl shadow-sm border border-gray-200 p-6 sm:p-10 space-y-6">
        <div>
            <div class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-md mb-2">
                <span>Economics</span>
            </div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Credits, Payouts &amp; Market Math</h2>
            <p class="text-sm text-gray-500 mt-1">Clear rules governing your wallet balance and position payouts.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-5 rounded-2xl bg-gray-50 border border-gray-200 space-y-2">
                <div class="text-2xl">🪙</div>
                <h4 class="text-sm font-bold text-gray-900">Virtual Credits</h4>
                <p class="text-xs text-gray-600 leading-relaxed">
                    No real money is ever involved. Every new forecaster starts with a 1,000 Credit bankroll to make predictions.
                </p>
            </div>
            <div class="p-5 rounded-2xl bg-gray-50 border border-gray-200 space-y-2">
                <div class="text-2xl">💵</div>
                <h4 class="text-sm font-bold text-gray-900">1.00 Payout Rule</h4>
                <p class="text-xs text-gray-600 leading-relaxed">
                    When a market resolves, every share in the winning outcome automatically pays exactly <strong>1.00 Credit</strong>.
                </p>
            </div>
            <div class="p-5 rounded-2xl bg-gray-50 border border-gray-200 space-y-2">
                <div class="text-2xl">🛡️</div>
                <h4 class="text-sm font-bold text-gray-900">Zero Debt Guarantee</h4>
                <p class="text-xs text-gray-600 leading-relaxed">
                    You can never lose more Credits than you staked. There are no margin calls or negative balances.
                </p>
            </div>
            <div class="p-5 rounded-2xl bg-gray-50 border border-gray-200 space-y-2">
                <div class="text-2xl">🔄</div>
                <h4 class="text-sm font-bold text-gray-900">Continuous Liquidity</h4>
                <p class="text-xs text-gray-600 leading-relaxed">
                    Powered by the LMSR algorithm, there is always a counterparty. You can buy or sell immediately at any time.
                </p>
            </div>
        </div>
    </div>

    <!-- SECTION: Frequently Asked Questions -->
    <div id="faq" class="bg-white rounded-3xl shadow-sm border border-gray-200 p-6 sm:p-10 space-y-6">
        <div>
            <div class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-md mb-2">
                <span>Got Questions?</span>
            </div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Frequently Asked Questions</h2>
            <p class="text-sm text-gray-500 mt-1">Quick answers to common questions about using Crystal Ballpark.</p>
        </div>

        <div class="divide-y divide-gray-200">
            <!-- FAQ 1 -->
            <div class="py-4">
                <button type="button" class="faq-toggle w-full text-left flex justify-between items-center text-sm sm:text-base font-bold text-gray-900 focus:outline-none">
                    <span>What does a 70% consensus probability actually mean?</span>
                    <span class="faq-icon text-indigo-600 text-lg transition-transform duration-200">+</span>
                </button>
                <div class="faq-content hidden mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                    It represents the collective belief of all colleagues who have placed predictions. In financial and betting terms, a share in that outcome costs roughly 0.70 Credits. If you buy at 0.70 and it wins, you receive 1.00 Credit (a ~43% return).
                </div>
            </div>

            <!-- FAQ 2 -->
            <div class="py-4">
                <button type="button" class="faq-toggle w-full text-left flex justify-between items-center text-sm sm:text-base font-bold text-gray-900 focus:outline-none">
                    <span>Why did the price change while I was placing my order?</span>
                    <span class="faq-icon text-indigo-600 text-lg transition-transform duration-200">+</span>
                </button>
                <div class="faq-content hidden mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                    In an automated market maker, every prediction updates the consensus. If you place a large prediction relative to the market liquidity (the liquidity parameter <em>b</em>), the price per share increases slightly as your order fills. The Action Console previews this exact average cost and consensus shift before you confirm.
                </div>
            </div>

            <!-- FAQ 3 -->
            <div class="py-4">
                <button type="button" class="faq-toggle w-full text-left flex justify-between items-center text-sm sm:text-base font-bold text-gray-900 focus:outline-none">
                    <span>Can I suggest a new question for the team to forecast?</span>
                    <span class="faq-icon text-indigo-600 text-lg transition-transform duration-200">+</span>
                </button>
                <div class="faq-content hidden mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                    Yes! Click the <strong>💡 Propose</strong> tab in the navigation bar. You can specify a question, suggest an existing or new series tag, and define resolution criteria. Administrators review submissions and approve them into live markets with one click.
                </div>
            </div>

            <!-- FAQ 4 -->
            <div class="py-4">
                <button type="button" class="faq-toggle w-full text-left flex justify-between items-center text-sm sm:text-base font-bold text-gray-900 focus:outline-none">
                    <span>How is the Leaderboard calculated?</span>
                    <span class="faq-icon text-indigo-600 text-lg transition-transform duration-200">+</span>
                </button>
                <div class="faq-content hidden mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                    The <a href="leaderboard.php" class="text-indigo-600 font-semibold underline">Leaderboard</a> tracks three metrics:
                    <ol class="list-decimal pl-5 mt-1.5 space-y-1">
                        <li><strong>Total Portfolio Value:</strong> Your liquid wallet Credits + the current market value of all your active share positions.</li>
                        <li><strong>Win Rate:</strong> The percentage of resolved markets where you held winning shares.</li>
                        <li><strong>Signal Contribution:</strong> Total number of predictions submitted across the system.</li>
                    </ol>
                </div>
            </div>

            <!-- FAQ 5 -->
            <div class="py-4">
                <button type="button" class="faq-toggle w-full text-left flex justify-between items-center text-sm sm:text-base font-bold text-gray-900 focus:outline-none">
                    <span>How do Series Trading Competitions work?</span>
                    <span class="faq-icon text-indigo-600 text-lg transition-transform duration-200">+</span>
                </button>
                <div class="faq-content hidden mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed space-y-2">
                    <p>Trading Competitions are special, time-bounded events tied to a specific market series (e.g. Festival Lineups, Industry Summits). Everyone competes using their standard credit wallet without needing special tokens.</p>
                    <ul class="list-disc pl-5 space-y-1">
                        <li><strong>Qualification:</strong> To prevent 1-market gambles, competitions specify a minimum total wagered and minimum distinct markets predicted across that series.</li>
                        <li><strong>Scoring:</strong> Rankings are based on <em>Net Gain (PnL)</em> within that series during the competition window (sells + resolved payouts + current open position value − total wagered).</li>
                        <li><strong>Prizes:</strong> Top qualifying forecasters win rewards (1st, 2nd, and 3rd place prizes such as vouchers, gift cards, or company trophies) configured by administrators.</li>
                    </ul>
                </div>
            </div>

            <!-- FAQ 6 -->
            <div class="py-4">
                <button type="button" class="faq-toggle w-full text-left flex justify-between items-center text-sm sm:text-base font-bold text-gray-900 focus:outline-none">
                    <span>What happens if an outcome becomes impossible (e.g. artist cancels tour)?</span>
                    <span class="faq-icon text-indigo-600 text-lg transition-transform duration-200">+</span>
                </button>
                <div class="faq-content hidden mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                    In multi-choice markets, admins can officially invalidate specific outcomes. Any shares held in the invalidated outcome are refunded at their fair market price, and the remaining probability redistributes across the active candidates. In binary lineup markets, the market simply resolves to <strong>No</strong>.
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom CTA Banner -->
    <div class="bg-gradient-to-r from-gray-900 to-indigo-950 text-white rounded-3xl p-8 sm:p-10 text-center space-y-4 shadow-lg">
        <h3 class="text-2xl sm:text-3xl font-black">Ready to test your instincts?</h3>
        <p class="text-xs sm:text-sm text-gray-300 max-w-xl mx-auto">
            Explore company questions, test your domain conviction against the crowd, and help uncover the real probability of future events.
        </p>
        <div class="pt-2 flex flex-wrap justify-center gap-3">
            <a href="index.php" class="px-6 py-3 rounded-xl text-sm font-bold bg-indigo-600 hover:bg-indigo-500 text-white shadow-md transition">
                Explore Open Markets &rarr;
            </a>
            <a href="propose_market.php" class="px-6 py-3 rounded-xl text-sm font-bold bg-white/10 hover:bg-white/20 text-white border border-white/20 transition">
                💡 Propose a Question
            </a>
        </div>
    </div>

</div>

<!-- FAQ Accordion Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const toggles = document.querySelectorAll('.faq-toggle');
    toggles.forEach(toggle => {
        toggle.addEventListener('click', function() {
            const content = this.nextElementSibling;
            const icon = this.querySelector('.faq-icon');
            const isExpanded = !content.classList.contains('hidden');

            // Close all
            document.querySelectorAll('.faq-content').forEach(c => c.classList.add('hidden'));
            document.querySelectorAll('.faq-icon').forEach(i => {
                i.textContent = '+';
                i.classList.remove('rotate-45');
            });

            if (!isExpanded) {
                content.classList.remove('hidden');
                icon.textContent = '✕';
            }
        });
    });
});
</script>

<?php
require_once 'footer.php';
?>
