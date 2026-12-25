<?php
require_once __DIR__ . '/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$active_workspace_id = cb_get_active_workspace_id($conn, $user_id);
$success_msg = null;
$error_msg = null;

// Handle proposal submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_proposal'])) {
    require_csrf('propose_market.php');
    $question = trim($_POST['market_question'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $outcome_type = $_POST['outcome_type'] ?? 'binary';
    $rationale = trim($_POST['rationale'] ?? '');

    if ($outcome_type === 'binary') {
        $outcomes = ['Yes', 'No'];
    } else {
        $raw_outcomes = explode(',', $_POST['custom_outcomes'] ?? '');
        $outcomes = array_values(array_filter(array_map('trim', $raw_outcomes)));
    }

    if (empty($question)) {
        $error_msg = "Please enter a market question.";
    } elseif (count($outcomes) < 2) {
        $error_msg = "Please specify at least 2 distinct outcomes.";
    } else {
        $cat_val = !empty($category) ? $category : null;
        $outcomes_json = json_encode($outcomes);
        $stmt = $conn->prepare("INSERT INTO prdct_proposals (workspace_id, user_id, category, market_question, outcomes, rationale, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->bind_param("iissss", $active_workspace_id, $user_id, $cat_val, $question, $outcomes_json, $rationale);
        
        if ($stmt->execute()) {
            $success_msg = "Your market proposal has been submitted! Workspace administrators will review and launch it.";
        } else {
            $error_msg = "Failed to submit proposal: " . $conn->error;
        }
        $stmt->close();
    }
}

require_once 'header.php';

// Fetch distinct categories for suggestions (scoped to active workspace)
$existing_categories = [];
try {
    $c_stmt = $conn->prepare("SELECT DISTINCT category FROM prdct_markets WHERE workspace_id = ? AND category IS NOT NULL AND category != '' UNION SELECT DISTINCT category FROM prdct_proposals WHERE workspace_id = ? AND category IS NOT NULL AND category != '' ORDER BY category ASC");
    if ($c_stmt) {
        $c_stmt->bind_param("ii", $active_workspace_id, $active_workspace_id);
        $c_stmt->execute();
        $c_res = $c_stmt->get_result();
        while ($row = $c_res->fetch_assoc()) {
            $existing_categories[] = $row['category'];
        }
        $c_stmt->close();
    }
} catch (Exception $e) {}

// Fetch user's proposals in active workspace
$my_proposals = [];
$prop_stmt = $conn->prepare("
    SELECT p.*, m.status as market_status 
    FROM prdct_proposals p 
    LEFT JOIN prdct_markets m ON p.created_market_id = m.market_id 
    WHERE p.user_id = ? AND p.workspace_id = ?
    ORDER BY p.created_at DESC
");
$prop_stmt->bind_param("ii", $user_id, $active_workspace_id);
$prop_stmt->execute();
$prop_res = $prop_stmt->get_result();
while ($row = $prop_res->fetch_assoc()) {
    $my_proposals[] = $row;
}
$prop_stmt->close();
?>

<div class="max-w-4xl mx-auto py-4 px-2 sm:px-4 space-y-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-200 pb-6">
        <div>
            <h1 class="text-3xl font-extrabold text-gray-900 tracking-tight flex items-center gap-2.5">
                <span>💡</span> Propose a Prediction Market
            </h1>
            <p class="text-sm text-gray-500 mt-1">Have an idea or question your team should forecast? Submit a proposal for review.</p>
        </div>
        <a href="index.php" class="text-sm text-indigo-600 hover:text-indigo-800 font-medium inline-flex items-center gap-1 self-start sm:self-auto">
            &larr; Back to Active Markets
        </a>
    </div>

    <?php if ($success_msg): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 flex items-start space-x-3 text-emerald-800 shadow-sm">
            <svg class="w-5 h-5 text-emerald-500 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
            </svg>
            <div>
                <p class="font-semibold"><?php echo htmlspecialchars($success_msg); ?></p>
                <p class="text-xs text-emerald-600 mt-0.5">Track the status of your proposal in the "My Proposals" section below.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 flex items-start space-x-3 text-rose-800 shadow-sm">
            <svg class="w-5 h-5 text-rose-500 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
            </svg>
            <div>
                <p class="font-semibold"><?php echo htmlspecialchars($error_msg); ?></p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Proposal Form Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-gray-50 to-white">
            <h2 class="text-lg font-bold text-gray-900">New Market Proposal</h2>
            <p class="text-xs text-gray-500 mt-0.5">Fill in the details below. Quality proposals have clear, verifiable resolution criteria.</p>
        </div>

        <form action="propose_market.php" method="POST" class="p-6 space-y-6">
            <?php echo csrf_field(); ?>
            <!-- Market Question -->
            <div>
                <label for="market_question" class="block text-sm font-semibold text-gray-800 mb-1">
                    Market Question <span class="text-rose-500">*</span>
                </label>
                <input 
                    type="text" 
                    name="market_question" 
                    id="market_question" 
                    required 
                    placeholder="e.g. Will Dua Lipa headline Glastonbury 2025?  OR  Will Feature X ship in Q3?"
                    class="block w-full rounded-xl border-gray-300 py-2.5 px-3.5 text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-sm"
                >
                <p class="mt-1 text-xs text-gray-500">Phrase as a specific question that can clearly resolve to an outcome by a future date.</p>
            </div>

            <!-- Category / Series Section -->
            <div class="space-y-2">
                <label for="category" class="block text-sm font-semibold text-gray-800">
                    Category / Series <span class="text-gray-400 font-normal">(optional)</span>
                </label>
                <div class="relative">
                    <input 
                        type="text" 
                        name="category" 
                        id="category" 
                        list="categories_list"
                        placeholder="Type a new series name or click an existing one below..."
                        class="block w-full rounded-xl border-gray-300 py-2.5 px-3.5 text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-sm"
                    >
                    <datalist id="categories_list">
                        <?php foreach ($existing_categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <!-- Existing Series Badges -->
                <div class="pt-1">
                    <div class="text-xs font-semibold text-gray-500 mb-1.5 flex items-center gap-1.5">
                        <span>🏷️ Existing Series in System:</span>
                        <?php if (!empty($existing_categories)): ?>
                            <span class="text-[11px] text-gray-400 font-normal">(click to auto-fill)</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($existing_categories)): ?>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($existing_categories as $cat): ?>
                                <button 
                                    type="button" 
                                    onclick="setCategory('<?php echo htmlspecialchars(addslashes($cat)); ?>')"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-medium bg-gray-100 hover:bg-indigo-50 text-gray-700 hover:text-indigo-700 border border-gray-200 hover:border-indigo-200 transition cursor-pointer"
                                    title="Click to select '<?php echo htmlspecialchars($cat); ?>'"
                                >
                                    <span>🏷️</span>
                                    <span><?php echo htmlspecialchars($cat); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-xs text-gray-400 italic">No series created yet. Type any name in the box above to create the first series!</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Outcome Structure Section -->
            <div class="space-y-3 pt-2 border-t border-gray-100">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                    <div>
                        <label class="block text-sm font-semibold text-gray-800">
                            Outcome Structure <span class="text-rose-500">*</span>
                        </label>
                        <p class="text-xs text-gray-500">Choose how forecasters trade and how this question resolves.</p>
                    </div>
                </div>

                <!-- Visual Explanatory Choice Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Binary (Yes / No) Card -->
                    <label class="relative flex flex-col p-4 bg-white border-2 rounded-xl cursor-pointer hover:border-indigo-300 transition duration-150 has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-50/20 has-[:checked]:ring-1 has-[:checked]:ring-indigo-600">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <input type="radio" name="outcome_type" value="binary" checked onclick="toggleOutcomeInput(false)" class="text-indigo-600 focus:ring-indigo-500">
                                <span class="font-bold text-sm text-gray-900">Binary (Yes / No)</span>
                            </div>
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-green-100 text-green-800">Most Popular</span>
                        </div>
                        <p class="text-xs text-gray-600 leading-relaxed mb-3">
                            Best for single events, milestones, or candidate appearances. Resolves to <strong>Yes</strong> (event happens) or <strong>No</strong> (does not happen).
                        </p>
                        <div class="mt-auto pt-2.5 border-t border-gray-100 text-[11px] text-indigo-800 bg-indigo-50/60 -mx-4 -mb-4 p-3 rounded-b-xl">
                            💡 <strong>Lineup & Slate Rule:</strong> If multiple candidates can occur at the same time (e.g. 5 artists all playing at Glastonbury), each candidate must be their own individual <strong>Binary market</strong> under the same Series tag!
                        </div>
                    </label>

                    <!-- Multiple Choice Card -->
                    <label class="relative flex flex-col p-4 bg-white border-2 rounded-xl cursor-pointer hover:border-indigo-300 transition duration-150 has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-50/20 has-[:checked]:ring-1 has-[:checked]:ring-indigo-600">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <input type="radio" name="outcome_type" value="custom" onclick="toggleOutcomeInput(true)" class="text-indigo-600 focus:ring-indigo-500">
                                <span class="font-bold text-sm text-gray-900">Multiple Choice</span>
                            </div>
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-amber-100 text-amber-800">1 Winner Only</span>
                        </div>
                        <p class="text-xs text-gray-600 leading-relaxed mb-3">
                            Provide 2+ outcomes that <strong>sum to 100%</strong>. Forecasters trade which single outcome is the sole winner.
                        </p>
                        <div class="mt-auto pt-2.5 border-t border-gray-100 text-[11px] text-amber-900 bg-amber-50/70 -mx-4 -mb-4 p-3 rounded-b-xl">
                            ⚠️ <strong>Mutually Exclusive:</strong> Only <strong>ONE</strong> outcome can possibly win (e.g. "Which team wins the cup?" or "Which quarter will we ship?"). If more than one option can be true, use Binary instead.
                        </div>
                    </label>
                </div>

                <!-- Custom Outcomes Input Box (Hidden when Binary) -->
                <div id="custom_outcomes_box" class="hidden mt-3 p-4 bg-amber-50/50 border border-amber-200 rounded-xl space-y-2">
                    <label for="custom_outcomes" class="block text-xs font-bold text-gray-800 uppercase tracking-wider">
                        Enter Outcomes (comma-separated) <span class="text-rose-500">*</span>
                    </label>
                    <input 
                        type="text" 
                        name="custom_outcomes" 
                        id="custom_outcomes" 
                        placeholder="e.g. Before Sept 1, Sept 1-15, Sept 16-30, Later / Never"
                        class="block w-full rounded-lg border-gray-300 py-2 px-3 text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-sm bg-white"
                    >
                    <p class="text-[11px] text-gray-500">
                        Specify at least 2 distinct mutually exclusive options. When the market resolves, exactly one outcome pays out 1.00 credit per share, while all other outcomes pay 0.
                    </p>
                </div>
            </div>

            <!-- Rationale & Resolution Source -->
            <div>
                <label for="rationale" class="block text-sm font-semibold text-gray-800 mb-1">
                    Context, Rationale &amp; Resolution Source <span class="text-gray-400 font-normal">(optional)</span>
                </label>
                <textarea 
                    name="rationale" 
                    id="rationale" 
                    rows="3" 
                    placeholder="Where should the admin verify the result? (e.g. 'Official festival website line-up release', 'GitHub release tags', 'SEC filing', etc.)"
                    class="block w-full rounded-xl border-gray-300 py-2.5 px-3.5 text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-sm"
                ></textarea>
            </div>

            <!-- Submit -->
            <div class="pt-4 border-t border-gray-100 flex items-center justify-end">
                <button 
                    type="submit" 
                    name="submit_proposal" 
                    class="inline-flex items-center px-6 py-2.5 border border-transparent rounded-xl shadow-sm text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition"
                >
                    Submit Proposal for Review &rarr;
                </button>
            </div>
        </form>
    </div>

    <!-- My Past Proposals -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-gray-900">Your Submitted Proposals</h3>
                <p class="text-xs text-gray-500 mt-0.5">Track the review status of questions you've suggested.</p>
            </div>
            <span class="text-xs font-semibold px-2.5 py-1 bg-gray-100 text-gray-700 rounded-full">
                <?php echo count($my_proposals); ?> submitted
            </span>
        </div>

        <?php if (!empty($my_proposals)): ?>
            <div class="divide-y divide-gray-100">
                <?php foreach ($my_proposals as $prop): 
                    $p_outcomes = json_decode($prop['outcomes'], true) ?: [];
                ?>
                    <div class="p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-gray-50/70 transition">
                        <div class="space-y-1.5 flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <?php if (!empty($prop['category'])): ?>
                                    <span class="text-[10px] font-bold uppercase tracking-wider bg-indigo-50 text-indigo-700 border border-indigo-100 px-2 py-0.5 rounded">
                                        <?php echo htmlspecialchars($prop['category']); ?>
                                    </span>
                                <?php endif; ?>
                                <span class="text-xs text-gray-400">
                                    Submitted <?php echo date('M d, Y', strtotime($prop['created_at'])); ?>
                                </span>
                            </div>
                            <h4 class="text-sm font-bold text-gray-900">
                                <?php echo htmlspecialchars($prop['market_question']); ?>
                            </h4>
                            <div class="text-xs text-gray-500">
                                Outcomes: <span class="font-medium text-gray-700"><?php echo htmlspecialchars(implode(', ', $p_outcomes)); ?></span>
                            </div>
                            <?php if (!empty($prop['rationale'])): ?>
                                <p class="text-xs text-gray-500 italic bg-gray-50 p-2 rounded-lg border border-gray-100">
                                    "<?php echo htmlspecialchars($prop['rationale']); ?>"
                                </p>
                            <?php endif; ?>
                            <?php if (!empty($prop['admin_feedback'])): ?>
                                <p class="text-xs text-indigo-700 bg-indigo-50/60 p-2 rounded-lg border border-indigo-100">
                                    <strong>Admin Feedback:</strong> <?php echo htmlspecialchars($prop['admin_feedback']); ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div class="flex-shrink-0 self-start sm:self-center">
                            <?php if ($prop['status'] === 'pending'): ?>
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                    ⏳ Under Review
                                </span>
                            <?php elseif ($prop['status'] === 'approved'): ?>
                                <div class="flex flex-col items-end gap-1">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        ✓ Approved &amp; Live
                                    </span>
                                    <?php if (!empty($prop['created_market_id'])): ?>
                                        <a href="market.php?id=<?php echo $prop['created_market_id']; ?>" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 underline">
                                            Go to Market &rarr;
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                                    ✕ Declined
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="p-8 text-center text-gray-500 text-sm">
                You haven't proposed any markets yet. Have an idea? Fill out the form above!
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function setCategory(cat) {
    const input = document.getElementById('category');
    if (input) {
        input.value = cat;
        input.focus();
    }
}

function toggleOutcomeInput(showCustom) {
    const box = document.getElementById('custom_outcomes_box');
    const input = document.getElementById('custom_outcomes');
    if (showCustom) {
        box.classList.remove('hidden');
        input.setAttribute('required', 'required');
    } else {
        box.classList.add('hidden');
        input.removeAttribute('required');
    }
}
</script>

<?php require_once 'footer.php'; ?>
