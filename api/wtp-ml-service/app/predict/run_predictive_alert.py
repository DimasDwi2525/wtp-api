from __future__ import annotations

import argparse
from collections import defaultdict
from datetime import datetime, timedelta
from typing import Any

from app.config import loadConfig
from app.db import connectPostgres, fetchRows
from app.features.water_quality_features import SOURCE_TABLES, buildParameterRecords, buildStandardSelect
from app.models.predictive_alert import MODEL_KEY, buildRecommendedAction, calculatePredictiveAlert
from app.storage.prediction_writer import writePrediction


def run(dateText: str | None = None) -> int:
    config = loadConfig()
    targetDate = datetime.strptime(dateText, "%Y-%m-%d").date() if dateText else datetime.now().date()
    historyStart = targetDate - timedelta(days=config.historyDays)

    with connectPostgres(config.database) as connection:
        for sourceTable in SOURCE_TABLES:
            historicalRows = fetchSourceRows(connection, sourceTable, historyStart.isoformat(), targetDate.isoformat(), includeTarget=False)
            targetRows = fetchSourceRows(connection, sourceTable, targetDate.isoformat(), targetDate.isoformat(), includeTarget=True)

            historicalRecords = buildParameterRecords(historicalRows, sourceTable)
            targetRecords = buildParameterRecords(targetRows, sourceTable)
            historyByKey = groupHistory(historicalRecords)

            for record in targetRecords:
                key = (record["area"], record["asset"], record["parameter"])
                history = historyByKey.get(key, [])
                prediction = calculatePredictiveAlert(
                    record["value"],
                    history,
                    standardMin=record.get("standard_min"),
                    standardMax=record.get("standard_max"),
                    minimumHistoryPoints=config.minimumHistoryPoints,
                    horizonSteps=config.predictiveAlertHorizonSteps,
                )

                if prediction["risk_level"] == "normal" and not config.writeNormalPredictions:
                    continue

                writePrediction(
                    connection,
                    {
                        "model_key": MODEL_KEY,
                        "model_version": config.predictiveAlertModelVersion,
                        "prediction_type": "predictive_alert",
                        "source_table": record["source_table"],
                        "source_id": record["source_id"],
                        "area": record["area"],
                        "asset": record["asset"],
                        "parameter": record["parameter"],
                        "risk_level": prediction["risk_level"],
                        "confidence": prediction["confidence"],
                        "prediction_json": {
                            **prediction,
                            "value": record["value"],
                            "log_date": serializeValue(record.get("log_date")),
                            "shift": record.get("shift"),
                            "history_points": len(history),
                            "horizon_steps": config.predictiveAlertHorizonSteps,
                        },
                        "recommended_action_json": buildRecommendedAction(record["parameter"], prediction["risk_level"]),
                        "requires_human_confirmation": True,
                        "predicted_at": datetime.now().isoformat(timespec="seconds"),
                    },
                )

        connection.commit()

    return 0


def fetchSourceRows(connection, sourceTable: str, startDate: str, endDate: str, includeTarget: bool) -> list[dict[str, Any]]:
    tableConfig = SOURCE_TABLES[sourceTable]
    operator = "<=" if includeTarget else "<"
    joinSql = tableConfig["join"]
    standardSelect = buildStandardSelect(sourceTable)
    sql = f"""
        select source.*, coalesce(location_name, source.lokasi) as location_name, {standardSelect}
        from {sourceTable} source
        {joinSql}
        where source.{tableConfig["date_column"]}::date >= %s
          and source.{tableConfig["date_column"]}::date {operator} %s
        order by source.{tableConfig["date_column"]} asc
    """

    return fetchRows(connection, sql, [startDate, endDate])


def groupHistory(records: list[dict[str, Any]]) -> dict[tuple[Any, Any, Any], list[float]]:
    grouped: dict[tuple[Any, Any, Any], list[float]] = defaultdict(list)

    for record in records:
        key = (record["area"], record["asset"], record["parameter"])
        grouped[key].append(record["value"])

    return grouped


def serializeValue(value: Any) -> Any:
    if hasattr(value, "isoformat"):
        return value.isoformat()

    return value


def main() -> int:
    parser = argparse.ArgumentParser(description="Run WTP predictive alert predictions.")
    parser.add_argument("--date", help="Target date in YYYY-MM-DD format. Defaults to today.")
    args = parser.parse_args()

    return run(args.date)


if __name__ == "__main__":
    raise SystemExit(main())
