<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../includes/scoring_engine.php';

class AdaptiveScoringTest extends TestCase
{
    private function configuration(): array
    {
        $keys = [
            'waste_reduction', 'renewable_energy_usage', 'water_conservation',
            'sustainable_supply_chain', 'eco_friendly_products_services',
            'energy_efficient_infrastructure', 'transportation_sustainability',
            'community_engagement', 'carbon_offsetting', 'transparency_reporting',
        ];
        $config = [];
        foreach ($keys as $key) {
            $config[$key] = [
                'weight' => 1,
                'red_points' => 0,
                'amber_points' => 5,
                'green_points' => 10,
            ];
        }
        return $config;
    }

    private function selections(string $level): array
    {
        return array_fill_keys(array_keys($this->configuration()), $level);
    }

    public function testAllGreenProducesOneHundred(): void
    {
        $result = GreenScoreScoringEngine::calculate($this->selections('GREEN'), $this->configuration());
        $this->assertSame(100, $result['total_score']);
        $this->assertSame(10, $result['green_count']);
    }

    public function testAllAmberProducesFifty(): void
    {
        $result = GreenScoreScoringEngine::calculate($this->selections('AMBER'), $this->configuration());
        $this->assertSame(50, $result['total_score']);
        $this->assertSame(10, $result['amber_count']);
    }

    public function testAllRedProducesZero(): void
    {
        $result = GreenScoreScoringEngine::calculate($this->selections('RED'), $this->configuration());
        $this->assertSame(0, $result['total_score']);
        $this->assertSame(10, $result['red_count']);
    }

    public function testConfiguredWeightsChangeCategoryContribution(): void
    {
        $config = $this->configuration();
        $config['waste_reduction']['weight'] = 3;
        $selections = $this->selections('AMBER');
        $selections['waste_reduction'] = 'GREEN';
        $result = GreenScoreScoringEngine::calculate($selections, $config);
        $this->assertGreaterThan(50, $result['raw_score']);
    }

    public function testImprovementAgainstBaselineAddsBoundedAdjustment(): void
    {
        $current = $this->selections('GREEN');
        $baseline = $this->selections('AMBER');
        $result = GreenScoreScoringEngine::calculate($current, $this->configuration(), $baseline);
        $this->assertSame(50.0, $result['baseline_score']);
        $this->assertSame(5.0, $result['trend_adjustment']);
        $this->assertSame(100, $result['total_score']);
    }

    public function testDeclineAgainstBaselineAppliesNegativeAdjustment(): void
    {
        $current = $this->selections('AMBER');
        $baseline = $this->selections('GREEN');
        $result = GreenScoreScoringEngine::calculate($current, $this->configuration(), $baseline);
        $this->assertSame(100.0, $result['baseline_score']);
        $this->assertSame(-5.0, $result['trend_adjustment']);
        $this->assertSame(45, $result['total_score']);
    }

    public function testNoBaselineDoesNotAdjustScore(): void
    {
        $result = GreenScoreScoringEngine::calculate($this->selections('AMBER'), $this->configuration());
        $this->assertNull($result['baseline_score']);
        $this->assertSame(0.0, $result['trend_adjustment']);
        $this->assertSame(50, $result['total_score']);
    }

    public function testInvalidLevelIsRejected(): void
    {
        $selections = $this->selections('GREEN');
        $selections['waste_reduction'] = 'UNKNOWN';
        $this->expectException(InvalidArgumentException::class);
        GreenScoreScoringEngine::calculate($selections, $this->configuration());
    }
}
