from __future__ import annotations

import math
from statistics import mean, median, pstdev
from typing import Any


MODEL_KEY = "water_quality_anomaly_detection"


def riskLevel(score: int) -> str:
    if score >= 81:
        return "critical"
    if score >= 61:
        return "high"
    if score >= 41:
        return "medium"
    if score >= 21:
        return "low"

    return "normal"


def robustZScore(value: float, history: list[float]) -> float:
    if not history:
        return 0.0

    center = median(history)
    deviations = [abs(item - center) for item in history]
    mad = median(deviations)

    if mad == 0:
        standardDeviation = pstdev(history) if len(history) > 1 else 0.0
        if standardDeviation == 0:
            return 0.0 if value == center else 6.0

        return abs((value - mean(history)) / standardDeviation)

    return abs(0.6745 * (value - center) / mad)


def ewma(history: list[float], alpha: float = 0.3) -> float:
    if not history:
        return 0.0

    current = history[0]
    for value in history[1:]:
        current = (alpha * value) + ((1 - alpha) * current)

    return current


def ewmaDeviationScore(value: float, history: list[float]) -> float:
    if len(history) < 2:
        return 0.0

    baseline = ewma(history)
    standardDeviation = pstdev(history)

    if standardDeviation == 0:
        return 0.0 if value == baseline else 6.0

    return abs((value - baseline) / standardDeviation)


def isolationForestScore(value: float, history: list[float]) -> float | None:
    try:
        from sklearn.ensemble import IsolationForest
    except ImportError:
        return None

    if len(history) < 10:
        return None

    trainingRows = [[item] for item in history]
    model = IsolationForest(contamination="auto", random_state=42)
    model.fit(trainingRows)
    prediction = model.predict([[value]])[0]

    return 1.0 if prediction == -1 else 0.0


def calculateAnomalyPrediction(
    value: float,
    history: list[float],
    minimumHistoryPoints: int = 5,
) -> dict[str, Any]:
    cleanHistory = [item for item in history if not math.isnan(item)]

    if len(cleanHistory) < minimumHistoryPoints:
        return {
            "model_key": MODEL_KEY,
            "risk_score": 0,
            "risk_level": "normal",
            "confidence": 0.2,
            "signals": {
                "robust_z_score": 0.0,
                "ewma_deviation_score": 0.0,
                "isolation_forest_anomaly": None,
            },
            "reason": "Insufficient historical data for anomaly detection.",
        }

    robustScore = robustZScore(value, cleanHistory)
    ewmaScore = ewmaDeviationScore(value, cleanHistory)
    isolationScore = isolationForestScore(value, cleanHistory)

    riskScore = 0
    triggeredSignals: list[str] = []

    if robustScore >= 3.5:
        riskScore += 40
        triggeredSignals.append("robust_z_score")

    if ewmaScore >= 3.0:
        riskScore += 30
        triggeredSignals.append("ewma_deviation")

    if isolationScore == 1.0:
        riskScore += 30
        triggeredSignals.append("isolation_forest")

    riskScore = min(riskScore, 100)
    confidence = min(0.95, 0.35 + (len(cleanHistory) / 100) + (riskScore / 200))

    return {
        "model_key": MODEL_KEY,
        "risk_score": riskScore,
        "risk_level": riskLevel(riskScore),
        "confidence": round(confidence, 4),
        "signals": {
            "robust_z_score": round(robustScore, 4),
            "ewma_deviation_score": round(ewmaScore, 4),
            "isolation_forest_anomaly": isolationScore,
            "triggered": triggeredSignals,
        },
        "reason": buildReason(riskScore, triggeredSignals),
    }


def buildReason(riskScore: int, triggeredSignals: list[str]) -> str:
    if riskScore == 0:
        return "Latest value is consistent with recent historical pattern."

    return "Latest value is anomalous based on " + ", ".join(triggeredSignals) + "."


def buildRecommendedAction(parameter: str, riskLevelValue: str) -> dict[str, Any]:
    if riskLevelValue == "normal":
        return {
            "summary": "No immediate action required.",
            "steps": [],
        }

    return {
        "summary": "Review anomalous parameter before operational adjustment.",
        "steps": [
            "Repeat manual sampling for the same area and parameter.",
            "Check instrument condition and calibration history.",
            "Compare with SOP Rule Engine recommendation for compliance context.",
            f"Escalate {parameter} review to chemist or supervisor if anomaly persists.",
        ],
    }
