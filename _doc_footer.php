<?php
/**
 * Crystal Ballpark — Public Documentation Footer
 */
$app_slug = 'crystal-ballpark';
?>
    <footer class="bg-brand-dark text-gray-400 py-12 px-6 border-t-8 border-brand-orange mt-auto">
        <div class="max-w-6xl mx-auto">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-8 mb-10">
                <div>
                    <h3 class="font-display font-black text-xl text-white uppercase tracking-tighter mb-2">Crystal Ballpark</h3>
                    <p class="text-sm max-w-md">Multi-tenant play-money LMSR prediction markets for teams to forecast launches, campaigns, and strategic bets with real skin in the game.</p>
                </div>

                <div class="flex flex-col gap-3 md:items-end">
                    <?php require_once __DIR__ . '/../components/footer-links.php'; ?>
                    <div class="flex flex-wrap gap-6 text-xs font-bold uppercase tracking-wider">
                        <a href="/about.php" class="text-gray-400 hover:text-brand-orange transition-colors">About TheScovells</a>
                        <a href="https://github.com/thescovells/crystal-ballpark" target="_blank" rel="noopener noreferrer" class="text-brand-orange hover:text-white transition-colors">Fork on GitHub &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="pt-8 border-t border-white/10 flex flex-col md:flex-row justify-between items-center gap-4 text-[10px] uppercase tracking-widest font-bold">
                <p>Built with joyful friction by <a href="/" class="text-white hover:text-brand-orange transition-colors">TheScovells</a></p>
                <p class="text-white/40 text-center md:text-right">&copy; <?= date('Y') ?> Code: GPL 3.0 &middot; Written &amp; Visual Content: CC BY-SA 4.0</p>
            </div>
        </div>
    </footer>

<?php require_once __DIR__ . '/../components/foot.php'; ?>
