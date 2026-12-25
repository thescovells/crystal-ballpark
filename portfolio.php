<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'header.php'; // Includes db_connect.php, lmsr.php, and session/user validation

// Fetch all of the user's holdings, joined with market data
$stmt = $conn->prepare("
    SELECT
        p.market_id,
        p.outcome_index,
        p.num_shares,
        m.market_question,
        m.outcomes,
        m.outstanding_shares,
        m.b_value,
        m.status,
        m.winning_outcome_index,
        m.invalidated_outcomes
    FROM
        prdct_portfolios p
    JOIN
        prdct_markets m ON p.market_id = m.market_id
    WHERE
        p.user_id = ? AND p.num_shares > 0
    ORDER BY
        m.created_at DESC, p.outcome_index ASC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$holdings_by_market = [];
while ($row = $result->fetch_assoc()) {
    // Initialize the market array if it's the first time we see this market_id
    if (!isset($holdings_by_market[$row['market_id']])) {
        $holdings_by_market[$row['market_id']] = [
            'market_question' => $row['market_question'],
            'status' => $row['status'],
            'winning_outcome_index' => $row['winning_outcome_index'],
            'shares' => [],
            'total_value' => 0
        ];
        // Calculate prices once per market including invalidated outcomes
        $outstanding_shares = json_decode($row['outstanding_shares'], true);
        $outcomes = json_decode($row['outcomes'], true);
        $invalidated_outcomes = !empty($row['invalidated_outcomes']) ? json_decode($row['invalidated_outcomes'], true) : [];
        $prices = get_current_prices($outstanding_shares, $row['b_value'], $invalidated_outcomes);
        $holdings_by_market[$row['market_id']]['prices'] = $prices;
        $holdings_by_market[$row['market_id']]['outcomes'] = $outcomes;
        $holdings_by_market[$row['market_id']]['invalidated_outcomes'] = $invalidated_outcomes;
    }

    // Add the specific share holding to this market
    $holdings_by_market[$row['market_id']]['shares'][] = [
        'outcome_index' => $row['outcome_index'],
        'num_shares' => $row['num_shares']
    ];
}
$stmt->close();

$total_portfolio_value = 0;

?>

<div class="container mx-auto p-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">My Portfolio</h1>
            <p class="text-sm text-gray-500 mt-0.5">Overview of your predictions, active positions, and credit allocation</p>
        </div>
        <a href="profile.php" class="inline-flex items-center text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 px-3.5 py-2 rounded-lg shadow-2xs transition self-start sm:self-auto">
            <svg class="w-4 h-4 mr-1.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
            Edit Profile &amp; Name
        </a>
    </div>

    <div id="portfolio-summary" class="bg-white p-6 rounded-lg shadow-md mb-8">
        <!-- Summary content will be injected here by JavaScript -->
    </div>

    <div class="space-y-6">
        <?php if (empty($holdings_by_market)): ?>
            <p class="text-gray-500 text-center">You do not currently hold any shares in any market.</p>
        <?php else: ?>
            <?php 
            $total_portfolio_value = 0;
            foreach ($holdings_by_market as $market_id => $market_data): 
                $is_resolved = $market_data['status'] === 'resolved';
            ?>
                <div class="bg-white p-6 rounded-lg shadow-md">
                    <div class="flex justify-between items-start">
                        <a href="market.php?id=<?php echo $market_id; ?>" class="text-xl font-bold text-indigo-600 hover:underline"><?php echo htmlspecialchars($market_data['market_question']); ?></a>
                        <?php if ($is_resolved): ?>
                            <span class="ml-4 text-xs font-bold bg-yellow-400 text-yellow-800 py-1 px-3 rounded-full">RESOLVED</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mt-4 space-y-3">
                        <?php
                        $market_total_value = 0;
                        foreach ($market_data['shares'] as $share) {
                            $outcome_label = htmlspecialchars($market_data['outcomes'][$share['outcome_index']]);
                            
                            if ($is_resolved) {
                                $is_winner = $share['outcome_index'] == $market_data['winning_outcome_index'];
                                $payout_per_share = $is_winner ? 1.00 : 0;
                                $final_value = $share['num_shares'] * $payout_per_share;
                                ?>
                                <div class="flex justify-between items-center border-t pt-3 <?php if (!$is_winner) echo 'opacity-50'; ?>">
                                    <div>
                                        <p class="font-semibold"><?php echo $outcome_label; ?>
                                            <?php if ($is_winner): ?>
                                                <span class="ml-2 text-xs font-bold bg-green-500 text-white py-0.5 px-2 rounded-full">WINNER</span>
                                            <?php else: ?>
                                                <span class="ml-2 text-xs font-bold bg-gray-400 text-white py-0.5 px-2 rounded-full">LOST</span>
                                            <?php endif; ?>
                                        </p>
                                        <p class="text-sm text-gray-500"><?php echo round($share['num_shares'], 2); ?> shares</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-semibold"><?php echo number_format($final_value, 2); ?> Credits</p>
                                        <p class="text-sm text-gray-500">Payout Collected</p>
                                    </div>
                                </div>
                                <?php
                            } else {
                                // Logic for OPEN markets
                                $price = $market_data['prices'][$share['outcome_index']] ?? 0;
                                $current_value = $share['num_shares'] * $price;
                                $market_total_value += $current_value;
                                ?>
                                <div class="flex justify-between items-center border-t pt-3">
                                    <div>
                                        <p class="font-semibold"><?php echo $outcome_label; ?></p>
                                        <p class="text-sm text-gray-500"><?php echo round($share['num_shares'], 2); ?> shares @ <?php 
                                            echo format_percentage($price);
                                        ?> probability</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-semibold text-indigo-600"><?php echo number_format($current_value, 2); ?> Credits</p>
                                        <p class="text-xs text-gray-500">Current Value</p>
                                    </div>
                                </div>
                                <?php 
                            }
                        }
                        
                        if (!$is_resolved) {
                            $total_portfolio_value += $market_total_value;
                        }
                        ?>
                    </div>
                    <?php if (!$is_resolved): ?>
                    <div class="flex justify-end items-center border-t mt-4 pt-2 font-bold">
                        <span>Market Value:</span>
                        <span class="ml-2 text-indigo-700"><?php echo number_format($market_total_value, 2); ?> Credits</span>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // The total value now only includes OPEN markets, calculated in the PHP loop.
    const totalValue = <?php echo $total_portfolio_value; ?>;
    const summaryDiv = document.getElementById('portfolio-summary');
    
    let summaryHTML = `
        <h2 class="text-2xl font-bold mb-2">Open Portfolio Value</h2>
        <p class="text-4xl font-bold text-indigo-600">${totalValue.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})} Credits</p>
        <p class="text-sm text-gray-500 mt-1">Estimated real-time value of your open market predictions based on current probabilities.</p>
    `;
    
    summaryDiv.innerHTML = summaryHTML;
});
</script>

<?php
require_once 'footer.php';
?>
