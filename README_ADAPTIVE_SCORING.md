# GreenScore Adaptive Scoring – implementation notes

## What changed

- The ten assessment categories now have database-managed scoring weights and RED/AMBER/GREEN point values in `assessment_category_config`.
- Each submitted assessment stores all ten category answers in `assessment_category_answers`.
- The original `green_calculator_results` table remains compatible with existing certificate and history pages.
- `assessment_score_details` records the raw weighted score, historical baseline, trend adjustment, and scoring version.
- The latest complete assessment for the same account is used as the baseline. Older assessments created before this feature do not contain category-level history, so the first new assessment becomes the baseline for future comparisons.

## Scoring formula

1. Each category contributes its configured points multiplied by its configured weight.
2. The weighted raw score is normalized to a 0–100 scale.
3. When a previous complete assessment exists, GreenScore compares the current weighted score with that baseline.
4. The trend adjustment is 10% of the score difference, capped between -5 and +5 points.
5. The adjusted score is clamped to 0–100 and used for the existing certificate award bands.

This is a transparent baseline-aware scoring model, not machine learning. The score weights and RED/AMBER/GREEN points can be changed in the database configuration table without editing PHP code.

## Installation

1. Back up the `gradedunit` database.
2. Open phpMyAdmin and select `gradedunit`.
3. Import `database/migrations/2026_11_05_adaptive_scoring.sql`.
4. Deploy the updated PHP files, including `includes/scoring_engine.php` and the updated calculator page.
5. Sign in and submit an assessment. The first new submission establishes the historical baseline; the next complete submission is compared against it.

## Configuration

Edit rows in `assessment_category_config` to change a category's `weight`, `red_points`, `amber_points`, or `green_points`. Keep all weights greater than zero and keep the point values within 0–10 for a 0–100 normalized score.

## Tests

`tests/AdaptiveScoringTest.php` adds eight PHPUnit tests for equal-weight scoring, configurable weights, baseline comparison, adjustment limits, and invalid answers. Run the complete suite using PHPUnit 11.5 in the project environment.
