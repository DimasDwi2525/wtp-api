from __future__ import annotations

import math
from statistics import pstdev
from typing import Any

from app.models.anomaly_detection import riskLevel


MODEL_KEY = "water_quality_predictive_alert"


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


def calculatePredictiveAlert(
    value: float,
    history: list[float],
    standardMin: float | None = None,
    standardMax: float | None = None,
    minimumHistoryPoints: int = 5,
    horizonSteps: int = 3,
) -> dict[str, Any]:
    cleanHistory = [item for item in history if not math.isnan(item)]

    if len(cleanHistory) < minimumHistoryPoints:
        return {
            "model_key": MODEL_KEY,
            "risk_score": 0,
            "risk_level": "normal",
            "confidence": 0.2,
            "signals": {
                "trend_slope": 0.0,
                "projected_value": value,
                "standard_min": standardMin,
                "standard_max": standardMax,
                "distance_to_limit_ratio": None,
                "triggered": [],
            },
            "reason": "Insufficient historical data for predictive alert.",
        }

    series = cleanHistory + [value]
    recentWindow = series[-min(len(series), 14) :]
    slope = linearSlope(recentWindow)
    projectedValue = value + (slope * horizonSteps)
    riskScore = 0
    triggeredSignals: list[str] = []

    limitRisk = calculateLimitRisk(value, projectedValue, standardMin, standardMax)
    riskScore += limitRisk["score"]
    triggeredSignals.extend(limitRisk["triggered"])

    volatility = pstdev(cleanHistory) if len(cleanHistory) > 1 else 0.0
    if volatility > 0 and abs(slope) >= volatility:
        riskScore += 20
        triggeredSignals.append("rapid_trend_change")

    riskScore = min(riskScore, 100)
    confidence = min(0.95, 0.35 + (len(cleanHistory) / 120) + (riskScore / 200))

    return {
        "model_key": MODEL_KEY,
        "risk_score": riskScore,
        "risk_level": riskLevel(riskScore),
        "confidence": round(confidence, 4),
        "signals": {
            "trend_slope": round(slope, 4),
            "projected_value": round(projectedValue, 4),
            "standard_min": standardMin,
            "standard_max": standardMax,
            "distance_to_limit_ratio": limitRisk["distance_to_limit_ratio"],
            "triggered": triggeredSignals,
        },
        "reason": buildReason(riskScore, triggeredSignals),
    }


def calculateLimitRisk(
    value: float,
    projectedValue: float,
    standardMin: float | None,
    standardMax: float | None,
) -> dict[str, Any]:
    triggered: list[str] = []
    score = 0
    distanceRatio = None

    if standardMax is not None:
        if projectedValue > standardMax:
            score += 60
            triggered.append("projected_above_max")
        elif value <= standardMax:
            distance = standardMax - value
            denominator = abs(standardMax) if standardMax != 0 else 1
            distanceRatio = distance / denominator

            if distanceRatio <= 0.05 and projectedValue >= value:
                score += 40
                triggered.append("near_max_limit")
            elif distanceRatio <= 0.10 and projectedValue >= value:
                score += 25
                triggered.append("approaching_max_limit")

    if standardMin is not None:
        if projectedValue < standardMin:
            score += 60
            triggered.append("projected_below_min")
        elif value >= standardMin:
            distance = value - standardMin
            denominator = abs(standardMin) if standardMin != 0 else 1
            distanceRatio = distance / denominator

            if distanceRatio <= 0.05 and projectedValue <= value:
                score += 40
                triggered.append("near_min_limit")
            elif distanceRatio <= 0.10 and projectedValue <= value:
                score += 25
                triggered.append("approaching_min_limit")

    return {
        "score": min(score, 80),
        "triggered": triggered,
        "distance_to_limit_ratio": round(distanceRatio, 4) if distanceRatio is not None else None,
    }


def buildReason(riskScore: int, triggeredSignals: list[str]) -> str:
    if riskScore == 0:
        return "Projected value remains within current operating pattern and configured standard."

    return "Predictive alert triggered by " + ", ".join(triggeredSignals) + "."


def buildRecommendedAction(parameter: str, riskLevelValue: str) -> dict[str, Any]:
    if riskLevelValue == "normal":
        return {
            "summary": "No immediate preventive action required.",
            "steps": [],
        }

    return {
        "summary": "Review parameter trend before it reaches the configured operating limit.",
        "steps": [
            f"Monitor {parameter} on the next shift or next manual input cycle.",
            "Compare projected risk with SOP Rule Engine compliance status.",
            "Check upstream process condition and instrument reliability.",
            "Prepare preventive action if the next value continues toward the limit.",
        ],
    }
