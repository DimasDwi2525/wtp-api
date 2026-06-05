from __future__ import annotations

import math
from statistics import mean
from typing import Any


MODEL_KEY = "water_quality_process_correlation_optimizer"


DEFAULT_CORRELATION_PAIRS = [
    {
        "source_area": "Sea Water (Before Clarifier)",
        "source_asset": "PROC01",
        "source_parameter": "cond",
        "target_area": "Clarifier (Outlet)",
        "target_asset": "PROC02",
        "target_parameter": "turbidity",
        "scenario": "raw_water_conductivity_to_clarifier_turbidity",
    },
    {
        "source_area": "Sea Water (Before Clarifier)",
        "source_asset": "PROC01",
        "source_parameter": "turbidity",
        "target_area": "Clarifier (Outlet)",
        "target_asset": "PROC02",
        "target_parameter": "turbidity",
        "scenario": "raw_water_turbidity_to_clarifier_turbidity",
    },
    {
        "source_area": "Clarifier (Outlet)",
        "source_asset": "PROC02",
        "source_parameter": "turbidity",
        "target_area": "WWTP INLET",
        "target_asset": "PROC05",
        "target_parameter": "turbidity",
        "scenario": "clarifier_turbidity_to_wwtp_inlet_turbidity",
    },
    {
        "source_area": "AC Tower Recirculation water",
        "source_asset": "PROC03",
        "source_parameter": "coc",
        "target_area": "MCTower Basin water",
        "target_asset": "PROC04",
        "target_parameter": "cond",
        "scenario": "ac_tower_coc_to_mc_tower_conductivity",
    },
    {
        "source_area": "WWTP INLET",
        "source_asset": "PROC05",
        "source_parameter": "cond",
        "target_area": "WWTP outlet",
        "target_asset": "PROC06",
        "target_parameter": "cond",
        "scenario": "wwtp_inlet_conductivity_to_outlet_conductivity",
    },
    {
        "source_area": "WWTP INLET",
        "source_asset": "PROC05",
        "source_parameter": "ph",
        "target_area": "WWTP outlet",
        "target_asset": "PROC06",
        "target_parameter": "ph",
        "scenario": "wwtp_inlet_ph_to_outlet_ph",
    },
]


def pearsonCorrelation(leftValues: list[float], rightValues: list[float]) -> float | None:
    if len(leftValues) != len(rightValues) or len(leftValues) < 2:
        return None

    leftMean = mean(leftValues)
    rightMean = mean(rightValues)
    numerator = sum((left - leftMean) * (right - rightMean) for left, right in zip(leftValues, rightValues))
    leftDenominator = math.sqrt(sum((left - leftMean) ** 2 for left in leftValues))
    rightDenominator = math.sqrt(sum((right - rightMean) ** 2 for right in rightValues))

    if leftDenominator == 0 or rightDenominator == 0:
        return None

    return numerator / (leftDenominator * rightDenominator)


def buildDailyAverageSeries(records: list[dict[str, Any]]) -> dict[tuple[str, str, str], dict[str, float]]:
    groupedValues: dict[tuple[str, str, str], dict[str, list[float]]] = {}

    for record in records:
        logDate = record.get("log_date")
        if hasattr(logDate, "date"):
            dateKey = logDate.date().isoformat()
        else:
            dateKey = str(logDate)[:10]

        key = (str(record.get("area")), str(record.get("asset")), str(record.get("parameter")))
        groupedValues.setdefault(key, {}).setdefault(dateKey, []).append(float(record["value"]))

    averaged: dict[tuple[str, str, str], dict[str, float]] = {}
    for key, valuesByDate in groupedValues.items():
        averaged[key] = {
            dateKey: sum(values) / len(values)
            for dateKey, values in valuesByDate.items()
            if values
        }

    return averaged


def calculateLaggedCorrelation(
    sourceSeries: dict[str, float],
    targetSeries: dict[str, float],
    lagSteps: int,
) -> dict[str, Any]:
    sourceDates = sorted(sourceSeries)
    targetDates = sorted(targetSeries)
    targetIndexByDate = {dateKey: index for index, dateKey in enumerate(targetDates)}
    sourceValues: list[float] = []
    targetValues: list[float] = []

    for sourceDate in sourceDates:
        if sourceDate not in targetIndexByDate:
            continue

        targetIndex = targetIndexByDate[sourceDate] + lagSteps
        if targetIndex >= len(targetDates):
            continue

        targetDate = targetDates[targetIndex]
        sourceValues.append(sourceSeries[sourceDate])
        targetValues.append(targetSeries[targetDate])

    correlation = pearsonCorrelation(sourceValues, targetValues)

    return {
        "correlation_score": correlation,
        "sample_count": len(sourceValues),
        "lag_steps": lagSteps,
    }


def findBestLaggedCorrelation(
    sourceSeries: dict[str, float],
    targetSeries: dict[str, float],
    maxLagSteps: int = 3,
) -> dict[str, Any]:
    bestResult: dict[str, Any] = {
        "correlation_score": None,
        "sample_count": 0,
        "lag_steps": 0,
    }

    for lagStep in range(maxLagSteps + 1):
        result = calculateLaggedCorrelation(sourceSeries, targetSeries, lagStep)
        score = result["correlation_score"]
        bestScore = bestResult["correlation_score"]

        if score is None:
            continue

        if bestScore is None or abs(score) > abs(bestScore):
            bestResult = result

    return bestResult


def riskLevelForCorrelation(score: float | None) -> str:
    if score is None:
        return "normal"

    absoluteScore = abs(score)
    if absoluteScore >= 0.85:
        return "high"
    if absoluteScore >= 0.70:
        return "medium"
    if absoluteScore >= 0.50:
        return "low"

    return "normal"


def calculateProcessCorrelationInsights(
    records: list[dict[str, Any]],
    pairs: list[dict[str, str]] | None = None,
    minSamples: int = 30,
    minScore: float = 0.5,
    maxLagSteps: int = 3,
) -> list[dict[str, Any]]:
    seriesByKey = buildDailyAverageSeries(records)
    insights: list[dict[str, Any]] = []

    for pair in pairs or DEFAULT_CORRELATION_PAIRS:
        sourceKey = (pair["source_area"], pair["source_asset"], pair["source_parameter"])
        targetKey = (pair["target_area"], pair["target_asset"], pair["target_parameter"])
        sourceSeries = seriesByKey.get(sourceKey, {})
        targetSeries = seriesByKey.get(targetKey, {})
        result = findBestLaggedCorrelation(sourceSeries, targetSeries, maxLagSteps=maxLagSteps)
        score = result["correlation_score"]
        sampleCount = result["sample_count"]

        if score is None or sampleCount < minSamples or abs(score) < minScore:
            continue

        insights.append(
            {
                "model_key": MODEL_KEY,
                "scenario": pair["scenario"],
                "source_area": pair["source_area"],
                "source_asset": pair["source_asset"],
                "source_parameter": pair["source_parameter"],
                "target_area": pair["target_area"],
                "target_asset": pair["target_asset"],
                "target_parameter": pair["target_parameter"],
                "correlation_method": "pearson_lagged_daily_average",
                "correlation_score": round(score, 4),
                "correlation_direction": "positive" if score >= 0 else "negative",
                "lag_steps": result["lag_steps"],
                "sample_count": sampleCount,
                "risk_level": riskLevelForCorrelation(score),
                "confidence": calculateConfidence(abs(score), sampleCount),
                "reason": buildReason(score, result["lag_steps"]),
            }
        )

    return insights


def calculateConfidence(absoluteScore: float, sampleCount: int) -> float:
    return round(min(0.95, 0.35 + (absoluteScore * 0.35) + (sampleCount / 300)), 4)


def buildReason(score: float, lagSteps: int) -> str:
    direction = "same direction" if score >= 0 else "opposite direction"

    if lagSteps == 0:
        return f"Parameters move in the {direction} on the same daily input period."

    return f"Source parameter tends to be followed by target parameter movement in the {direction} after {lagSteps} input step(s)."


def buildRecommendedAction(insight: dict[str, Any]) -> dict[str, Any]:
    return {
        "summary": "Review upstream and downstream relationship before changing operating set point.",
        "steps": [
            f"Compare {insight['source_parameter']} at {insight['source_area']} with {insight['target_parameter']} at {insight['target_area']}.",
            "Check whether the relationship is also visible in the latest shift or daily sample.",
            "Review chemical dosing, sampling quality, and instrument condition for the related process areas.",
            "Use this correlation as AI Agent context, not as automatic dosing control.",
        ],
    }
