import unittest

from app.models.process_correlation_optimizer import (
    calculateLaggedCorrelation,
    calculateProcessCorrelationInsights,
    pearsonCorrelation,
    riskLevelForCorrelation,
)


class ProcessCorrelationOptimizerTest(unittest.TestCase):
    def testPearsonCorrelationDetectsPositiveCorrelation(self):
        score = pearsonCorrelation([1, 2, 3, 4], [2, 4, 6, 8])

        self.assertAlmostEqual(1.0, score)

    def testPearsonCorrelationDetectsNegativeCorrelation(self):
        score = pearsonCorrelation([1, 2, 3, 4], [8, 6, 4, 2])

        self.assertAlmostEqual(-1.0, score)

    def testLaggedCorrelationUsesFutureTargetStep(self):
        source = {
            "2025-01-01": 1,
            "2025-01-02": 2,
            "2025-01-03": 3,
        }
        target = {
            "2025-01-01": 10,
            "2025-01-02": 2,
            "2025-01-03": 4,
            "2025-01-04": 6,
        }

        result = calculateLaggedCorrelation(source, target, lagSteps=1)

        self.assertEqual(3, result["sample_count"])
        self.assertAlmostEqual(1.0, result["correlation_score"])

    def testRiskLevelForCorrelation(self):
        self.assertEqual("normal", riskLevelForCorrelation(0.2))
        self.assertEqual("low", riskLevelForCorrelation(0.5))
        self.assertEqual("medium", riskLevelForCorrelation(0.7))
        self.assertEqual("high", riskLevelForCorrelation(0.86))

    def testCalculateInsightsFiltersBySampleAndScore(self):
        records = []
        for day in range(1, 41):
            date = f"2025-01-{day:02d}" if day <= 31 else f"2025-02-{day - 31:02d}"
            records.append(
                {
                    "log_date": date,
                    "area": "A",
                    "asset": "A1",
                    "parameter": "cond",
                    "value": float(day),
                }
            )
            records.append(
                {
                    "log_date": date,
                    "area": "B",
                    "asset": "B1",
                    "parameter": "turbidity",
                    "value": float(day * 2),
                }
            )

        insights = calculateProcessCorrelationInsights(
            records,
            pairs=[
                {
                    "source_area": "A",
                    "source_asset": "A1",
                    "source_parameter": "cond",
                    "target_area": "B",
                    "target_asset": "B1",
                    "target_parameter": "turbidity",
                    "scenario": "test_pair",
                }
            ],
            minSamples=30,
            minScore=0.5,
            maxLagSteps=0,
        )

        self.assertEqual(1, len(insights))
        self.assertEqual("high", insights[0]["risk_level"])


if __name__ == "__main__":
    unittest.main()
