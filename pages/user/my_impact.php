<?php
require_once __DIR__ . '/../../includes/init.php';
require_once ROOT_PATH . '/includes/connect_db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/pages/auth/login.php');
    exit();
}

$b       = BASE_URL;
$user_id = (int) $_SESSION['user_id'];

$stmt = mysqli_prepare($link,
    "SELECT
        COUNT(*)           AS total,
        SUM(green_count)   AS green,
        SUM(donation_cost) AS donation
     FROM green_calculator_results
     WHERE user_id = ? AND submitted_at >= '2026-01-01'"
);
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$row      = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$total    = (int)   ($row['total']    ?? 0);
$green    = (int)   ($row['green']    ?? 0);
$donation = (float) ($row['donation'] ?? 0);
mysqli_stmt_close($stmt);

$levels = [
    2   => ['green_starter',             '🌱 Green Starter'],
    5   => ['eco_explorer',              '🌿 Eco Explorer'],
    10  => ['climate_cadet',             '🎖 Climate Cadet'],
    15  => ['forest_friend',             '🌳 Forest Friend'],
    20  => ['carbon_cutter',             '✂️ Carbon Cutter'],
    25  => ['renewable_rookie',          '⚡ Renewable Rookie'],
    30  => ['sustainability_scout',      '🧭 Sustainability Scout'],
    40  => ['leaf_leader',               '🍃 Leaf Leader'],
    50  => ['green_visionary',           '👁 Green Visionary'],
    60  => ['eco_hero',                  '🦸 Eco Hero'],
    70  => ['planet_paladin',            '🪐 Planet Paladin'],
    80  => ['guardian_of_earth',         '🛡 Guardian of Earth'],
    90  => ['green_warrior',             '🌟 Green Warrior'],
    100 => ['champion_of_sustainability','🏆 Champion of Sustainability'],
];

$badgeSlug  = 'green_starter';
$badge      = '🌱 Green Starter';
$badgeLevel = 1;

ksort($levels);
foreach ($levels as $threshold => [$slug, $label]) {
    if ($green >= $threshold) {
        $badgeSlug  = $slug;
        $badge      = $label;
        $badgeLevel++;
    } else {
        break;
    }
}

$greenPercent = min(100, (int) round(($green / 100) * 100));

$badgeText = match ($badgeSlug) {
    'champion_of_sustainability' => "You've reached the highest honour in sustainability! 🌍👑",
    'green_warrior'              => "You're a fierce champion of the environment! 🌿⚔️",
    'guardian_of_earth'          => "Defending the Earth one choice at a time. 🛡️",
    'planet_paladin'             => "You've pledged loyalty to the planet! 🌎",
    'eco_hero'                   => "Heroic actions, greener future! 🦸",
    'green_visionary'            => "You envision a cleaner world and act on it! 👁🌱",
    'leaf_leader'                => "A natural-born leader in the green movement. 🍃",
    'sustainability_scout'       => "Navigating the path to sustainability. 🧭",
    'renewable_rookie'           => "Just getting started with renewables. ⚡",
    'carbon_cutter'              => "Cutting down emissions daily. ✂️",
    'forest_friend'              => "Nature thanks you for your dedication! 🌳",
    'climate_cadet'              => "In training to save the planet! 🎖️",
    'eco_explorer'               => "Exploring the world of sustainability. 🌍",
    'green_starter'              => "Great start — keep growing green habits! 🌱",
    default                      => "Welcome to your green journey! Let's grow together. 🌱✨",
};
// Baseline vs Latest Assessment Comparison (2026 onwards)
$comparisonStmt = mysqli_prepare($link,
    "SELECT
        (SELECT COUNT(*)
         FROM green_calculator_results
         WHERE user_id = ? AND submitted_at >= '2026-01-01'
        ) AS assessment_count,

        (SELECT total_score
         FROM green_calculator_results
         WHERE user_id = ? AND submitted_at >= '2026-01-01'
         ORDER BY submitted_at ASC, id ASC
         LIMIT 1
        ) AS baseline_score,

        (SELECT total_score
         FROM green_calculator_results
         WHERE user_id = ? AND submitted_at >= '2026-01-01'
         ORDER BY submitted_at DESC, id DESC
         LIMIT 1
        ) AS latest_score"
);

mysqli_stmt_bind_param(
    $comparisonStmt, 'iii',
    $user_id, $user_id, $user_id
);

mysqli_stmt_execute($comparisonStmt);

$comparison = mysqli_fetch_assoc(
    mysqli_stmt_get_result($comparisonStmt)
);

$assessmentCount = (int) $comparison['assessment_count'];
$baselineScore   = (int) ($comparison['baseline_score'] ?? 0);
$latestScore     = (int) ($comparison['latest_score'] ?? 0);
$scoreDifference = $latestScore - $baselineScore;

mysqli_stmt_close($comparisonStmt);$evidenceList = [];

$evidenceStmt = mysqli_prepare($link,
    "SELECT
        ae.original_name,
        ae.category_key,
        ae.status,
        ae.admin_note,
        ae.uploaded_at
     FROM assessment_evidence ae
     WHERE ae.user_id = ?
     ORDER BY ae.uploaded_at DESC"
);

mysqli_stmt_bind_param($evidenceStmt, 'i', $user_id);
mysqli_stmt_execute($evidenceStmt);

$evidenceResult = mysqli_stmt_get_result($evidenceStmt);

while ($evidenceRow = mysqli_fetch_assoc($evidenceResult)) {
    $evidenceList[] = $evidenceRow;
}

mysqli_stmt_close($evidenceStmt);
include ROOT_PATH . '/includes/nav.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include ROOT_PATH . '/includes/head.php'; ?>
    <title>My Impact Report | GreenScore</title>
</head>
<body class="bg-page overlay-60 d-flex flex-column min-vh-100"
      style="background-image: url('<?= $b ?>/assets/images/forest-hero.jpg');">

<div class="container content-wrapper flex-grow-1">
    <h1 class="text-white text-center mb-5">📊 My Sustainability Impact</h1>

    <!-- Report Summary card — explicit dark text since body has no color set -->
    <div class="card-bg p-4 shadow mb-5" style="color: #333;">
        <h3 class="mb-3 text-success">🧾 Report Summary</h3>
        <p><strong>Total Submissions:</strong> <?= $total ?></p>
        <p><strong>Green Answers Earned:</strong> <?= $green ?> / 100</p>
        <p><strong>Total Contributions:</strong> £<?= number_format($donation, 2) ?></p>
        <div class="mb-3">
            <label class="form-label fw-semibold">Your Green Journey Progress</label>
            <div class="progress">
                <div class="progress-bar bg-success"
                     style="width:<?= $greenPercent ?>%;" role="progressbar"
                     aria-valuenow="<?= $greenPercent ?>" aria-valuemin="0" aria-valuemax="100">
                    <?= $greenPercent ?>%
                </div>
            </div>
        </div>
        <p class="fs-5 fw-bold mb-0">
            🏅 Current Badge:
            <span class="text-success">Level <?= $badgeLevel ?> — <?= $badge ?></span>
        </p>
    </div>
<!-- Year-over-Year / Baseline Comparison -->
<div class="card-bg p-4 shadow mb-5" style="color: #333;">
    <h3 class="text-success mb-3">📊 Sustainability Score Comparison</h3>

    <?php if ($assessmentCount >= 2): ?>

        <div class="row text-center">
            <div class="col-md-4 mb-3">
                <h6 class="text-secondary">Baseline Score</h6>
                <h2><?= $baselineScore ?></h2>
            </div>

            <div class="col-md-4 mb-3">
                <h6 class="text-secondary">Latest Score</h6>
                <h2 class="text-success"><?= $latestScore ?></h2>
            </div>

            <div class="col-md-4 mb-3">
                <h6 class="text-secondary">Score Difference</h6>
                <h2 class="<?= $scoreDifference >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= $scoreDifference > 0 ? '+' : '' ?><?= $scoreDifference ?>
                </h2>
            </div>
        </div>

        <p class="text-center mb-0">
            <?php if ($scoreDifference > 0): ?>
                Your sustainability score has improved!
            <?php elseif ($scoreDifference < 0): ?>
                Your sustainability score has decreased. Keep improving!
            <?php else: ?>
                Your sustainability score has remained the same.
            <?php endif; ?>
        </p>

    <?php elseif ($assessmentCount === 1): ?>

        <p class="mb-0">
            You have completed one assessment. Complete another assessment
            to see your score improvement.
        </p>

    <?php else: ?>

        <p class="mb-0">
            No assessment data is available for 2026 onwards.
        </p>

    <?php endif; ?>
</div><div class="card-bg p-4 shadow mb-5" style="color: #333;">
    <h3 class="text-success mb-3">📁 Evidence Verification</h3>

    <?php if (empty($evidenceList)): ?>
        <p class="text-secondary mb-0">
            You have not uploaded any evidence yet.
        </p>
    <?php else: ?>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-success">
                    <tr>
                        <th>Evidence</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th>Admin Note</th>
                        <th>Upload Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($evidenceList as $evidence): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($evidence['original_name']) ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($evidence['category_key']) ?>
                            </td>
                            <td>
                                <?php
                                $status = $evidence['status'];

                                $statusClass = match ($status) {
                                    'approved' => 'success',
                                    'rejected' => 'danger',
                                    default => 'warning'
                                };
                                ?>
                                <span class="badge bg-<?= $statusClass ?>">
                                    <?= htmlspecialchars(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td>
                                <?= htmlspecialchars($evidence['admin_note'] ?? 'No note') ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($evidence['uploaded_at']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</div>

    <!-- Action buttons -->
    <div class="text-center d-flex flex-wrap justify-content-center gap-3">
        <a href="<?= $b ?>/pages/calculator/certificate_history.php"
           class="btn btn-lg btn-outline-light fw-bold px-4 py-2 shadow-sm">
            📄 View Certificates
        </a>
        <a href="<?= $b ?>/pages/calculator/green_calculator.php"
           class="btn btn-lg btn-success fw-bold px-4 py-2 shadow-sm">
            🧮 Take the Calculator Again
        </a>
        <a href="<?= $b ?>/pages/user/user_account.php"
           class="btn btn-lg btn-outline-light fw-bold px-4 py-2 shadow-sm">
            👤 Back to My Profile
        </a>
    </div>

    <!-- Badge card — explicit dark text -->
    <div class="card-bg p-4 shadow mt-5 mb-5" style="color: #333;">
        <div class="text-center px-4">
            <h3 class="text-success mb-2">🏆 Your Current Title</h3>
            <p class="text-secondary mb-1" style="font-size: 1rem;">Level <?= $badgeLevel ?></p>
            <h2 class="fw-bold mb-4"><?= $badge ?></h2>
            <?php
            $badgeImage    = ROOT_PATH . "/assets/images/illustrations/{$badgeSlug}.jpg";
            $badgeImageUrl = $b . "/assets/images/illustrations/{$badgeSlug}.jpg";
            if (file_exists($badgeImage)) {
                echo "<div class='d-flex justify-content-center'>
                    <img src='{$badgeImageUrl}'
                         alt='" . htmlspecialchars($badge) . "'
                         class='img-fluid my-3'
                         style='max-width:560px; border-radius:1rem;
                                box-shadow:0 0 16px rgba(0,0,0,0.25);'>
                  </div>";
            }
            ?>
            <p class="lead text-secondary mt-3 mb-0">
                <em><?= htmlspecialchars($badgeText) ?></em>
            </p>
        </div>
    </div>
</div>

<?php include ROOT_PATH . '/includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php mysqli_close($link); ?>