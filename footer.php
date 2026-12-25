    </div>

    <footer class="bg-gray-900 text-gray-400 border-t-4 border-[#ff4500] py-6 px-6 mt-auto text-xs">
        <div class="max-w-7xl mx-auto flex flex-col sm:flex-row justify-between items-center gap-3">
            <div>
                Built with joyful friction by <a href="/" class="text-white font-semibold hover:text-[#ff4500]">TheScovells</a>
                &middot; Code: GPL 3.0 &middot; Content: CC BY-SA 4.0
            </div>
            <div class="flex flex-wrap gap-4 uppercase tracking-wider text-[11px] font-semibold">
                <a href="/crystal-ballpark/about.php" class="hover:text-white">About</a>
                <a href="/crystal-ballpark/manual.php" class="hover:text-white">Manual</a>
                <a href="/crystal-ballpark/api.php" class="hover:text-white">API</a>
                <a href="/tools-database/" class="hover:text-white">All Tools</a>
                <a href="/help.php?app=crystal-ballpark" class="hover:text-white">Get Help</a>
                <a href="/privacy.php" class="hover:text-white">Privacy</a>
                <a href="https://github.com/thescovells/crystal-ballpark" target="_blank" rel="noopener noreferrer" class="text-[#ff4500] hover:text-white">GitHub</a>
            </div>
        </div>
    </footer>

    <script>
        const mobileMenuButton = document.getElementById('mobile-menu-button');
        const mobileMenu = document.getElementById('mobile-menu');

        if (mobileMenuButton && mobileMenu) {
            mobileMenuButton.addEventListener('click', () => {
                mobileMenu.classList.toggle('hidden');
            });
        }
    </script>
</body>
</html>
