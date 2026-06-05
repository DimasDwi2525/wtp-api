from __future__ import annotations

import argparse
from collections import defaultdict
from datetime import datetime, timedelta
from typing import Any

from app.config import loadConfig
from app.db import connectPostgres, fetchRows
from app.models.predictive_maintenance_health import (
    MODEL_KEY,
    buildRecommendedAction,
    calculateHealthScore,
)
from app.storage.prediction_writer import writePrediction


SOURCE_TABLES = {
    "log_sheet_swro_uf_pressure": {
        "asset_type": "SWRO_UF",
        "flow_column": "prod_flow",
        "permeate_column": "permeate_avg_m3",
    },
    "log_sheet_bwro_pressure": {
        "asset_type": "BWRO",
        "flow_column": None,
        "permeate_column": "permit_m3",
    },
}


def run(dateText: str | None = None) -> int:
    config = loadConfig()
    targetDate = datetime.strptime(dateText, "%Y-%m-%d").date() if dateText else datetime.now().date()
    periodStart = targetDate - timedelta(days=config.maintenanceHistoryDays)

    with connectPostgres(config.database) as connection:
        for sourceTable, tableConfig in SOURCE_TABLES.items():
            rows = fetchPressureRows(connection, sourceTable, periodStart.isoformat(), targetDate.isoformat())
            rowsByAsset = groupRowsByAsset(rows)

            for asset, assetRows in rowsByAsset.items():
                deltaPValues = collectValues(assetRows, "delta_p")
                flowValues = collectValues(assetRows, tableConfig["flow_column"])
                permeateValues = collectValues(assetRows, tableConfig["permeate_column"])
                rejectValues = collectValues(assetRows, "reject_m3")
                prediction = calculateHealthScore(
                    deltaPValues,
                    flowValues=flowValues,
                    permeateValues=permeateValues,
                    rejectValues=rejectValues,
                    minimumSamples=config.maintenanceMinSamples,
                    volatilityThreshold=config.maintenanceVolatilityThreshold,
                )

                if prediction["risk_level"] == "normal" and not config.writeNormalPredictions:
                    continue

                writePrediction(
                    connection,
                    {
                        "model_key": MODEL_KEY,
                        "model_version": config.maintenanceModelVersion,
                        "prediction_type": "predictive_maintenance_health",
                        "source_table": sourceTable,
                        "source_id": f"{targetDate.isoformat()}:{asset}",
                        "area": tableConfig["asset_type"],
                        "asset": asset,
                        "parameter": "health_score",
                        "risk_level": prediction["risk_level"],
                        "confidence": prediction["confidence"],
                        "prediction_json": {
                            **prediction,
                            "asset": asset,
                            "asset_type": tableConfig["asset_type"],
                            "period_start": periodStart.isoformat(),
                            "period_end": targetDate.isoformat(),
                        },
                        "recommended_action_json": buildRecommendedAction(
                            asset,
                            prediction["risk_level"],
                            prediction["estimated_condition"],
                        ),
                        "requires_human_confirmation": True,
                        "predicted_at": datetime.now().isoformat(timespec="seconds"),
                    },
                )

        connection.commit()

    return 0


def fetchPressureRows(connection, sourceTable: str, startDate: str, endDate: str) -> list[dict[str, Any]]:
    sql = f"""
        select *
        from {sourceTable}
        where log_date::date >= %s
          and log_date::date <= %s
        order by log_date asc
    """

    return fetchRows(connection, sql, [startDate, endDate])


def groupRowsByAsset(rows: list[dict[str, Any]]) -> dict[str, list[dict[str, Any]]]:
    grouped: dict[str, list[dict[str, Any]]] = defaultdict(list)

    for row in rows:
        asset = row.get("location_code") or "unknown"
        grouped[str(asset)].append(row)

    return grouped


def collectValues(rows: list[dict[str, Any]], column: str | None) -> list[float]:
    if column is None:
        return []

    values: list[float] = []
    for row in rows:
        value = row.get(column)
        if value is None:
            continue

        try:
            values.append(float(value))
        except (TypeError, ValueError):
            continue

    return values


def main() -> int:
    parser = argparse.ArgumentParser(description="Run WTP predictive maintenance health scoring.")
    parser.add_argument("--date", help="Target end date in YYYY-MM-DD format. Defaults to today.")
    args = parser.parse_args()

    return run(args.date)


if __name__ == "__main__":
    raise SystemExit(main())
