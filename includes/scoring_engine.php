<?php
/**
 * GreenScore adaptive weighted scoring engine.
 * Category points and weights are loaded from assessment_category_config.
 */
final class GreenScoreScoringEngine
{
    public const MAX_TREND_ADJUSTMENT = 5.0;
    public const TREND_FACTOR = 0.10;

    /**
     * @param array<string,string> $selections Category key => RED|AMBER|GREEN
     * @param array<string,array<string,mixed>> $configuration Category key => config row
     * @param array<string,string>|null $baseline Previous category levels, if available
     */
    public static function calculate(array $selections, array $configuration, ?array $baseline = null): array
    {
        if (count($selections) !== 10) {
            throw new InvalidArgumentException('Exactly ten category selections are required.');
        }

        $weightedTotal = 0.0;
        $totalWeight = 0.0;
        $green = $amber = $red = 0;
        $categoryDetails = [];

        foreach ($selections as $key => $level) {
            if (!isset($configuration[$key])) {
                throw new InvalidArgumentException('Missing scoring configuration for category: ' . $key);
            }
            if (!in_array($level, ['RED', 'AMBER', 'GREEN'], true)) {
                throw new InvalidArgumentException('Invalid assessment level for category: ' . $key);
            }

            $config = $configuration[$key];
            $weight = (float) $config['weight'];
            if ($weight <= 0) {
                throw new InvalidArgumentException('Category weights must be greater than zero.');
            }

            $points = match ($level) {
                'GREEN' => (float) $config['green_points'],
                'AMBER' => (float) $config['amber_points'],
                default => (float) $config['red_points'],
            };

            $weightedTotal += $points * $weight;
            $totalWeight += $weight;
            if ($level === 'GREEN') $green++;
            elseif ($level === 'AMBER') $amber++;
            else $red++;

            $categoryDetails[$key] = [
                'level' => $level,
                'points' => $points,
                'weight' => $weight,
                'weighted_points' => $points * $weight,
            ];
        }

        $rawScore = $totalWeight > 0 ? ($weightedTotal / ($totalWeight * 10)) * 100 : 0.0;
        $baselineScore = null;
        $trendAdjustment = 0.0;

        if ($baseline !== null && count($baseline) === 10) {
            $baselineWeighted = 0.0;
            $baselineWeight = 0.0;
            foreach ($configuration as $key => $config) {
                if (!isset($baseline[$key]) || !in_array($baseline[$key], ['RED', 'AMBER', 'GREEN'], true)) {
                    continue;
                }
                $level = $baseline[$key];
                $points = match ($level) {
                    'GREEN' => (float) $config['green_points'],
                    'AMBER' => (float) $config['amber_points'],
                    default => (float) $config['red_points'],
                };
                $weight = (float) $config['weight'];
                $baselineWeighted += $points * $weight;
                $baselineWeight += $weight;
            }
            if ($baselineWeight > 0) {
                $baselineScore = ($baselineWeighted / ($baselineWeight * 10)) * 100;
                $trendAdjustment = max(-self::MAX_TREND_ADJUSTMENT,
                    min(self::MAX_TREND_ADJUSTMENT, ($rawScore - $baselineScore) * self::TREND_FACTOR));
            }
        }

        $adjustedScore = max(0.0, min(100.0, $rawScore + $trendAdjustment));

        return [
            'raw_score' => round($rawScore, 2),
            'baseline_score' => $baselineScore === null ? null : round($baselineScore, 2),
            'trend_adjustment' => round($trendAdjustment, 2),
            'total_score' => (int) round($adjustedScore),
            'green_count' => $green,
            'amber_count' => $amber,
            'red_count' => $red,
            'categories' => $categoryDetails,
        ];
    }

    public static function getAward(int $score): array
    {
        if ($score >= 80) return ['Certificate of Gold 🥇', '🥇', "Outstanding! You're leading the way in sustainability."];
        if ($score >= 65) return ['Certificate of Silver 🥈', '🥈', "Great job! You're making a positive environmental impact."];
        if ($score > 50) return ['Certificate of Bronze 🥉', '🥉', 'Nice effort! Keep building sustainable habits.'];
        if ($score >= 41) return ['Certificate of Participation 👏', '🌟', "You're almost there! Just a few more changes will go a long way."];
        if ($score >= 26) return ['Certificate of Participation 👏', '💪', "You're making progress. Small steps matter — keep going!"];
        return ['Certificate of Participation 👏', '🌱', "Every journey starts somewhere — you've taken that first step!"];
    }
}
