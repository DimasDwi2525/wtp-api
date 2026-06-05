import unittest

from app.models.predictive_alert import (
    calculatePredictiveAlert,
    linearSlope,
)


class PredictiveAlertTest(unittest.TestCase):
    def testLinearSlopeDetectsIncreasingTrend(self):
        self.assertGreater(linearSlope([10, 11, 12, 13]), 0)

    def testPredictionReturnsNormalWhenHistoryInsufficient(self):
        prediction = calculatePredictiveAlert(
            value=10,
            history=[9, 9.5],
            standardMax=20,
            minimumHistoryPoints=5,
        )

        self.assertEqual("normal", prediction["risk_level"])
        self.assertEqual(0, prediction["risk_score"])

    def testPredictionTriggersWhenProjectedAboveMax(self):
        prediction = calculatePredictiveAlert(
            value=18,
            history=[10, 12, 14, 15, 16, 17],
            standardMax=19,
            minimumHistoryPoints=5,
            horizonSteps=3,
        )

        self.assertIn(prediction["risk_level"], ["medium", "high", "critical"])
        self.assertIn("projected_above_max", prediction["signals"]["triggered"])

    def testPredictionTriggersWhenApproachingMax(self):
        prediction = calculatePredictiveAlert(
            value=95,
            history=[80, 82, 85, 88, 91, 93],
            standardMax=100,
            minimumHistoryPoints=5,
            horizonSteps=1,
        )

        self.assertIn(prediction["risk_level"], ["low", "medium", "high"])
        self.assertIn("near_max_limit", prediction["signals"]["triggered"])

    def testPredictionTriggersWhenProjectedBelowMin(self):
        prediction = calculatePredictiveAlert(
            value=6.8,
            history=[7.4, 7.3, 7.2, 7.1, 7.0, 6.9],
            standardMin=6.5,
            minimumHistoryPoints=5,
            horizonSteps=4,
        )

        self.assertIn(prediction["risk_level"], ["medium", "high", "critical"])
        self.assertIn("projected_below_min", prediction["signals"]["triggered"])


if __name__ == "__main__":
    unittest.main()
