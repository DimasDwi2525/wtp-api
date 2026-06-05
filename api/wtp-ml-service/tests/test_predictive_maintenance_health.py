import unittest

from app.models.predictive_maintenance_health import (
    calculateHealthScore,
    healthRiskLevel,
    linearSlope,
)


class PredictiveMaintenanceHealthTest(unittest.TestCase):
    def testLinearSlopeDetectsIncreasingDeltaP(self):
        self.assertGreater(linearSlope([1, 2, 3, 4]), 0)

    def testLinearSlopeDetectsDecreasingFlow(self):
        self.assertLess(linearSlope([10, 9, 8, 7]), 0)

    def testHealthScoreGoodWhenStable(self):
        prediction = calculateHealthScore(
            deltaPValues=[1.0] * 20,
            flowValues=[100.0] * 20,
            permeateValues=[90.0] * 20,
            rejectValues=[10.0] * 20,
            minimumSamples=14,
        )

        self.assertEqual(100, prediction["health_score"])
        self.assertEqual("normal", prediction["risk_level"])

    def testHealthScoreDropsWhenDeltaPIncreasesAndFlowDecreases(self):
        prediction = calculateHealthScore(
            deltaPValues=[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14],
            flowValues=[100, 98, 96, 94, 92, 90, 88, 86, 84, 82, 80, 78, 76, 74],
            permeateValues=[90, 88, 86, 84, 82, 80, 78, 76, 74, 72, 70, 68, 66, 64],
            rejectValues=[10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23],
            minimumSamples=14,
        )

        self.assertLess(prediction["health_score"], 60)
        self.assertIn("delta_p_increasing", prediction["signals"]["triggered"])
        self.assertIn("flow_decreasing", prediction["signals"]["triggered"])
        self.assertIn("permeate_decreasing", prediction["signals"]["triggered"])
        self.assertIn("reject_increasing", prediction["signals"]["triggered"])

    def testRiskLevelMapping(self):
        self.assertEqual("normal", healthRiskLevel(100))
        self.assertEqual("low", healthRiskLevel(79))
        self.assertEqual("medium", healthRiskLevel(59))
        self.assertEqual("high", healthRiskLevel(39))
        self.assertEqual("critical", healthRiskLevel(19))

    def testInsufficientDataReturnsLowConfidenceNormal(self):
        prediction = calculateHealthScore(
            deltaPValues=[1, 2],
            flowValues=[100, 99],
            minimumSamples=14,
        )

        self.assertEqual("normal", prediction["risk_level"])
        self.assertEqual(0.2, prediction["confidence"])
        self.assertEqual("insufficient data", prediction["estimated_condition"])


if __name__ == "__main__":
    unittest.main()
