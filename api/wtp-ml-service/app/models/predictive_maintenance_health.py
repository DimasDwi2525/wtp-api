from __future__ import annotations

import math
from statistics import mean, pstdev
from typing import Any


MODEL_KEY = "water_quality_predictive_maintenance_health"


def linearSlope(values: list[float]) -> float:
    if len(values) < 2:
        return 0.0

    xMean = (len(values) - 1) / 2
    yMean = sum(values) / len(values)
    numerator = sum((index - xMean) * (value - yMean) for index, value in enumerate(values))
    denominator = sum((index - xMean) ** 2 for index in range(len(values)))

    if denominator == 0:
        return 0.0

    return numerator / denominator


def relativeSlope(values: list[float]) -> float:
    if not values:
        return 0.0

    baseline = abs(mean(values)) or 1.0

    return linearSlope(values) / baseline


def coefficientOfVariation(values: list[float]) -> float:
    if len(values) < 2:
        return 0.0

    average = abs(mean(values))
    if average == 0:
        return 0.0

    return pstdev(values) / average


def healthRiskLevel(healthScore: int) -> str:
    if healthScore <= 19:
        return "critical"
    if healthScore <= 39:
        return "high"
    if healthScore <= 59:
        return "medium"
    if healthScore <= 79:
        return "low"

    return "normal"


def estimateCondition(signals: list[str]) -> str:
    if "delta_p_increasing" in signals and ("flow_decreasing" in signals or "permeate_decreasing" in signals):
        return "possible early fouling or clogging"

    if "reject_increasing" in signals and ("permeate_decreasing" in signals or "flow_decreasing" in signals):
        return "possible efficiency degradation"

    if "high_volatility" in signals:
        return "unstable operation or possible instrument issue"

    if signals:
        return "performance needs review"

    return "stable"


def calculateHealthScore(
    deltaPValues: list[float],
    flowValues: list[float] | None = None,
    permeateValues: list[float] | None = None,
    rejectValues: list[float] | None = None,
    minimumSamples: int = 14,
    volatilityThreshold: float = 0.25,
) -> dict[str, Any]:
    flowValues = flowValues or []
    permeateValues = permeateValues or []
    rejectValues = rejectValues or []
    cleanDeltaP = cleanValues(deltaPValues)
    cleanFlow = cleanValues(flowValues)
    cleanPermeate = cleanValues(permeateValues)
    cleanReject = cleanValues(rejectValues)
    sampleCount = max(len(cleanDeltaP), len(cleanFlow), len(cleanPermeate), len(cleanReject))

    if sampleCount < minimumSamples:
        return {
            "model_key": MODEL_KEY,
            "health_score": 100,
            "risk_level": "normal",
            "confidence": 0.2,
            "estimated_condition": "insufficient data",
            "signals": {
                "triggered": [],
                "sample_count": sampleCount,
                "delta_p_slope": 0.0,
                "flow_slope": 0.0,
                "permeate_slope": 0.0,
                "reject_slope": 0.0,
                "volatility": 0.0,
            },
            "reason": "Insufficient historical pressure data for maintenance health scoring.",
        }

    deltaPSlope = relativeSlope(cleanDeltaP)
    flowSlope = relativeSlope(cleanFlow)
    permeateSlope = relativeSlope(cleanPermeate)
    rejectSlope = relativeSlope(cleanReject)
    volatility = max(
        coefficientOfVariation(cleanDeltaP),
        coefficientOfVariation(cleanFlow),
        coefficientOfVariation(cleanPermeate),
        coefficientOfVariation(cleanReject),
    )

    healthScore = 100
    triggeredSignals: list[str] = []

    if deltaPSlope > 0.01:
        healthScore -= 25
        triggeredSignals.append("delta_p_increasing")

    if cleanFlow and flowSlope < -0.01:
        healthScore -= 25
        triggeredSignals.append("flow_decreasing")

    if cleanPermeate and permeateSlope < -0.01:
        healthScore -= 20
        triggeredSignals.append("permeate_decreasing")

    if cleanReject and rejectSlope > 0.01:
        healthScore -= 15
        triggeredSignals.append("reject_increasing")

    if volatility >= volatilityThreshold:
        healthScore -= 10
        triggeredSignals.append("high_volatility")

    healthScore = max(0, min(100, healthScore))
    confidence = min(0.95, 0.35 + (sampleCount / 120) + ((100 - healthScore) / 200))

    return {
        "model_key": MODEL_KEY,
        "health_score": healthScore,
        "risk_level": healthRiskLevel(healthScore),
        "confidence": round(confidence, 4),
        "estimated_condition": estimateCondition(triggeredSignals),
        "signals": {
            "triggered": triggeredSignals,
            "sample_count": sampleCount,
            "delta_p_slope": round(deltaPSlope, 6),
            "flow_slope": round(flowSlope, 6),
            "permeate_slope": round(permeateSlope, 6),
            "reject_slope": round(rejectSlope, 6),
            "volatility": round(volatility, 6),
        },
        "reason": buildReason(triggeredSignals),
    }


def cleanValues(values: list[float]) -> list[float]:
    return [float(value) for value in values if value is not None and not math.isnan(float(value))]


def buildReason(signals: list[str]) -> str:
    if not signals:
        return "Pressure and flow indicators remain stable within the selected history window."

    return "Maintenance health score reduced by " + ", ".join(signals) + "."


def buildRecommendedAction(asset: str, riskLevelValue: str, estimatedCondition: str) -> dict[str, Any]:
    if riskLevelValue == "normal":
        return {
            "summary": "Asset health trend is stable.",
            "steps": [],
        }

    return {
        "summary": f"Review {asset} health trend: {estimatedCondition}.",
        "steps": [
            "Compare delta pressure trend with product flow or permeate trend.",
            "Verify pressure and flow instrument readings before maintenance decision.",
            "Review recent operating mode, cleaning history, and abnormal sampling notes.",
            "Prepare cleaning or inspection plan if the trend continues on the next input cycle.",
        ],
    }
