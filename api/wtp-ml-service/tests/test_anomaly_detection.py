import unittest

from app.models.anomaly_detection import (
    buildRecommendedAction,
    calculateAnomalyPrediction,
    riskLevel,
    robustZScore,
)


class AnomalyDetectionTest(unittest.TestCase):
    def testRiskLevelMapping(self):
        self.assertEqual("normal", riskLevel(0))
        self.assertEqual("low", riskLevel(21))
        self.assertEqual("medium", riskLevel(41))
        self.assertEqual("high", riskLevel(61))
        self.assertEqual("critical", riskLevel(81))

    def testRobustZScoreDetectsLargeDeviation(self):
        history = [10, 10.1, 10.2, 9.9, 10.0, 10.1]

        self.assertGreater(robustZScore(20, history), 3.5)

    def testPredictionReturnsNormalWhenHistoryInsufficient(self):
        prediction = calculateAnomalyPrediction(10, [10, 10.1], minimumHistoryPoints=5)

        self.assertEqual("normal", prediction["risk_level"])
        self.assertEqual(0, prediction["risk_score"])
        self.assertIn("Insufficient", prediction["reason"])

    def testPredictionReturnsAnomalyForExtremeValue(self):
        history = [10, 10.1, 10.2, 9.9, 10.0, 10.1, 10.2, 9.8]
        prediction = calculateAnomalyPrediction(25, history, minimumHistoryPoints=5)

        self.assertIn(prediction["risk_level"], ["medium", "high", "critical"])
        self.assertGreaterEqual(prediction["risk_score"], 40)
        self.assertIn("robust_z_score", prediction["signals"]["triggered"])

    def testRecommendedActionRequiresHumanReviewForAnomaly(self):
        action = buildRecommendedAction("cond", "high")

        self.assertGreater(len(action["steps"]), 0)
        self.assertIn("Review", action["summary"])


if __name__ == "__main__":
    unittest.main()
