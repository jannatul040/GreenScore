
<?php
require_once __DIR__ . '/../../includes/init.php';
require_once ROOT_PATH . '/includes/connect_db.php';
require_once ROOT_PATH . '/includes/scoring_engine.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Admins only.');
}

/**
 * Get the categories with approved evidence for one assessment.
 */
function getApprovedEvidenceCategories(
    mysqli $link,
    int $resultId,
    int $userId
): array {
    $stmt = mysqli_prepare(
        $link,
        "SELECT DISTINCT category_key
         FROM assessment_evidence
         WHERE result_id = ? AND user_id = ? AND status = 'approved'"
    );

    mysqli_stmt_bind_param($stmt, 'ii', $resultId, $userId);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $approved = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $approved[$row['category_key']] = true;
    }

    mysqli_stmt_close($stmt);

    return $approved;
}

/**
 * Load the saved category answers for an assessment.
 */
function getAssessmentAnswers(
    mysqli $link,
    int $resultId,
    int $userId
): array {
    $stmt = mysqli_prepare(
        $link,
        "SELECT category_key, selected_level, points, weight
         FROM assessment_category_answers
         WHERE result_id = ? AND user_id = ?"
    );

    mysqli_stmt_bind_param($stmt, 'ii', $resultId, $userId);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $answers = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $answers[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $answers;
}

/**
 * Calculate a weighted raw score.
 * Approved evidence increases the matching category's weight by 25%.
 * The saved original weights and points are never modified.
 */
function calculateEvidenceWeightedRawScore(
    array $answers,
    array $approvedEvidence
): float {
    if (count($answers) !== 10) {
        throw new RuntimeException(
            'The assessment does not contain all ten category answers.'
        );
    }

    $weightedTotal = 0.0;
    $totalWeight = 0.0;

    foreach ($answers as $answer) {
        $key = $answer['category_key'];

        $baseWeight = (float) $answer['weight'];
        $points = (float) $answer['points'];

        $factor = isset($approvedEvidence[$key]) ? 1.25 : 1.00;
        $effectiveWeight = $baseWeight * $factor;

        $weightedTotal += $points * $effectiveWeight;
        $totalWeight += $effectiveWeight;
    }

    if ($totalWeight <= 0) {
        throw new RuntimeException('Invalid assessment weights.');
    }

    return round(
        ($weightedTotal / ($totalWeight * 10)) * 100,
        2
    );
}

/**
 * Recalculate an existing assessment after an evidence review.
 */
function recalculateAssessment(
    mysqli $link,
    int $resultId,
    int $userId
): void {
    $resultStmt = mysqli_prepare(
        $link,
        "SELECT submitted_at
         FROM green_calculator_results
         WHERE id = ? AND user_id = ?"
    );

    mysqli_stmt_bind_param($resultStmt, 'ii', $resultId, $userId);
    mysqli_stmt_execute($resultStmt);

    $resultInfo = mysqli_fetch_assoc(
        mysqli_stmt_get_result($resultStmt)
    );

    mysqli_stmt_close($resultStmt);

    if (!$resultInfo) {
        throw new RuntimeException('Assessment result was not found.');
    }

    // Current assessment answers and approved evidence.
    $answers = getAssessmentAnswers($link, $resultId, $userId);

    $approved = getApprovedEvidenceCategories(
        $link,
        $resultId,
        $userId
    );

    $rawScore = calculateEvidenceWeightedRawScore(
        $answers,
        $approved
    );

    // Find the immediately previous assessment for this user.
    $submittedAt = $resultInfo['submitted_at'];

    $baselineStmt = mysqli_prepare(
        $link,
        "SELECT id
         FROM green_calculator_results
         WHERE user_id = ?
           AND (
               submitted_at < ?
               OR (submitted_at = ? AND id < ?)
           )
         ORDER BY submitted_at DESC, id DESC
         LIMIT 1"
    );

    mysqli_stmt_bind_param(
        $baselineStmt,
        'issi',
        $userId,
        $submittedAt,
        $submittedAt,
        $resultId
    );

    mysqli_stmt_execute($baselineStmt);

    $baselineRow = mysqli_fetch_assoc(
        mysqli_stmt_get_result($baselineStmt)
    );

    mysqli_stmt_close($baselineStmt);

    $baselineScore = null;

    if ($baselineRow) {
        $baselineId = (int) $baselineRow['id'];

        $baselineAnswers = getAssessmentAnswers(
            $link,
            $baselineId,
            $userId
        );

        if (count($baselineAnswers) === 10) {
            $baselineApproved = getApprovedEvidenceCategories(
                $link,
                $baselineId,
                $userId
            );

            $baselineScore = calculateEvidenceWeightedRawScore(
                $baselineAnswers,
                $baselineApproved
            );
        }
    }

    // Apply the existing adaptive trend policy.
    $trendAdjustment = 0.0;

    if ($baselineScore !== null) {
        $trendAdjustment = max(
            -GreenScoreScoringEngine::MAX_TREND_ADJUSTMENT,
            min(
                GreenScoreScoringEngine::MAX_TREND_ADJUSTMENT,
                ($rawScore - $baselineScore)
                    * GreenScoreScoringEngine::TREND_FACTOR
            )
        );
    }

    $total = (int) round(
        max(0, min(100, $rawScore + $trendAdjustment))
    );

    // Recalculate category counts.
    $green = 0;
    $amber = 0;
    $red = 0;

    foreach ($answers as $answer) {
        switch (strtoupper($answer['selected_level'])) {
            case 'GREEN':
                $green++;
                break;

            case 'AMBER':
                $amber++;
                break;

            case 'RED':
                $red++;
                break;
        }
    }

    [$award, $emoji, $message] =
        GreenScoreScoringEngine::getAward($total);

    $shortfall = 100 - $total;
    $cost = $shortfall * 10;

    // Update the existing assessment result.
    $updateStmt = mysqli_prepare(
        $link,
        "UPDATE green_calculator_results
         SET total_score = ?,
             green_count = ?,
             amber_count = ?,
             red_count = ?,
             award_level = ?,
             emoji = ?,
             feedback_message = ?,
             shortfall = ?,
             donation_cost = ?
         WHERE id = ? AND user_id = ?"
    );

    mysqli_stmt_bind_param(
        $updateStmt,
        'iiiisssidii',
        $total,
        $green,
        $amber,
        $red,
        $award,
        $emoji,
        $message,
        $shortfall,
        $cost,
        $resultId,
        $userId
    );

    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    // Update the stored scoring breakdown.
    $detailStmt = mysqli_prepare(
        $link,
        "INSERT INTO assessment_score_details
            (result_id, raw_score, baseline_score,
             trend_adjustment, scoring_version)
         VALUES (?, ?, ?, ?, 'adaptive-evidence-v1')
         ON DUPLICATE KEY UPDATE
            raw_score = VALUES(raw_score),
            baseline_score = VALUES(baseline_score),
            trend_adjustment = VALUES(trend_adjustment),
            scoring_version = 'adaptive-evidence-v1'"
    );

    mysqli_stmt_bind_param(
        $detailStmt,
        'iddd',
        $resultId,
        $rawScore,
        $baselineScore,
        $trendAdjustment
    );

    mysqli_stmt_execute($detailStmt);
    mysqli_stmt_close($detailStmt);
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(
        $_SESSION['csrf_token'] ?? '',
        $_POST['csrf_token'] ?? ''
    )) {
        $error = 'Invalid request token.';
    } else {
        $id = (int) ($_POST['evidence_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $note = trim((string) ($_POST['admin_note'] ?? ''));

        if (
            $id <= 0 ||
            !in_array($status, ['approved', 'rejected'], true)
        ) {
            $error = 'Invalid evidence review request.';
        } else {
            try {
                mysqli_begin_transaction($link);

                // Lock the evidence record during review.
                $findStmt = mysqli_prepare(
                    $link,
                    "SELECT result_id, user_id
                     FROM assessment_evidence
                     WHERE id = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($findStmt, 'i', $id);
                mysqli_stmt_execute($findStmt);

                $evidence = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($findStmt)
                );

                mysqli_stmt_close($findStmt);

                if (!$evidence) {
                    throw new RuntimeException(
                        'Evidence record was not found.'
                    );
                }

                $resultId = (int) $evidence['result_id'];
                $userId = (int) $evidence['user_id'];
                $adminId = (int) $_SESSION['user_id'];

                // Save the administrator's decision.
                $updateEvidence = mysqli_prepare(
                    $link,
                    "UPDATE assessment_evidence
                     SET status = ?,
                         admin_note = ?,
                         reviewed_by = ?,
                         reviewed_at = NOW()
                     WHERE id = ?"
                );

                mysqli_stmt_bind_param(
                    $updateEvidence,
                    'ssii',
                    $status,
                    $note,
                    $adminId,
                    $id
                );

                mysqli_stmt_execute($updateEvidence);
                mysqli_stmt_close($updateEvidence);

                // Recalculate the associated existing assessment.
                recalculateAssessment(
                    $link,
                    $resultId,
                    $userId
                );

                mysqli_commit($link);

                $success =
                    'Evidence review saved and assessment score recalculated.';
            } catch (Throwable $e) {
                mysqli_rollback($link);

                error_log(
                    'GreenScore evidence recalculation failed: '
                    . $e->getMessage()
                );

                $error =
                    'Review could not be completed. Check the server error log.';
            }
        }
    }
}

$rows = mysqli_query(
    $link,
    "SELECT
        e.id,
        e.original_name,
        e.file_size,
        e.status,
        e.admin_note,
        e.uploaded_at,
        c.category_name,
        u.username,
        u.email
     FROM assessment_evidence e
     JOIN assessment_category_config c
        ON c.category_key = e.category_key
     JOIN new_users u
        ON u.id = e.user_id
     ORDER BY
        (e.status = 'pending') DESC,
        e.uploaded_at DESC"
);

include ROOT_PATH . '/includes/nav.php';
?>

<!doctype html>
<html lang="en">
<head>
    <?php include ROOT_PATH . '/includes/head.php'; ?>
    <title>Review Evidence | GreenScore</title>
</head>

<body class="bg-page">

<div class="container content-wrapper">
    <div class="auth-card mx-auto" style="max-width:1100px">

        <h2 class="text-success mb-3">
            Review Sustainability Evidence
        </h2>

        <p class="text-muted">
            Approved evidence increases the weight of its matching
            assessment category by 25%. Rejected and pending evidence
            receive no additional weight.
        </p>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Category</th>
                        <th>File</th>
                        <th>Status</th>
                        <th>Review</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (mysqli_num_rows($rows) === 0): ?>
                    <tr>
                        <td colspan="5">
                            No evidence submitted yet.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php while ($r = mysqli_fetch_assoc($rows)): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($r['username']) ?>
                                <br>
                                <small>
                                    <?= htmlspecialchars($r['email']) ?>
                                </small>
                            </td>

                            <td>
                                <?= htmlspecialchars($r['category_name']) ?>
                            </td>

                            <td>
                                <a href="<?= BASE_URL ?>/pages/user/evidence_download.php?id=<?= (int) $r['id'] ?>">
                                    <?= htmlspecialchars($r['original_name']) ?>
                                </a>
                                <br>
                                <small>
                                    <?= number_format($r['file_size'] / 1024, 1) ?> KB
                                </small>
                            </td>

                            <td>
                                <?= ucfirst(htmlspecialchars($r['status'])) ?>
                            </td>

                            <td>
                                <form method="post"
                                      class="d-flex flex-column gap-2">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input
                                        type="hidden"
                                        name="evidence_id"
                                        value="<?= (int) $r['id'] ?>">

                                    <textarea
                                        class="form-control form-control-sm"
                                        name="admin_note"
                                        rows="2"
                                        maxlength="1000"
                                        placeholder="Reason / review note"><?= htmlspecialchars($r['admin_note'] ?? '') ?></textarea>

                                    <div class="d-flex gap-2">
                                        <button
                                            class="btn btn-success btn-sm"
                                            name="status"
                                            value="approved">
                                            Approve
                                        </button>

                                        <button
                                            class="btn btn-danger btn-sm"
                                            name="status"
                                            value="rejected">
                                            Reject
                                        </button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>
</div>

<?php include ROOT_PATH . '/includes/footer.php'; ?>

</body>
</html>
