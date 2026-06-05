from __future__ import annotations

import argparse
from datetime import datetime, timedelta
from typing import Any

from app.config import loadConfig
from app.db import connectPostgres, fetchRows
from app.features.water_quality_features import buildParameterRecords
from app.models.process_correlation_optimizer import (
    MODEL_KEY,
    buildRecommendedAction,
    calculateProcessCorrelationInsights,
)
from app.storage.prediction_writer import writePrediction


SOURCE_TABLE = "log_sheet_ro_process"


def run(dateText: str | None = None) -> int:
    config = loadConfig()
    targetDate = datetime.strptime(dateText, "%Y-%m-%d").date() if dateText else datetime.now().date()
    periodStart = targetDate - timedelta(days=config.processCorrelationHistoryDays)

    with connectPostgres(config.database) as connection:
        rows = fetchRoProcessRows(connection, periodStart.isoformat(), targetDate.isoformat())
        records = buildParameterRecords(rows, SOURCE_TABLE)
        insights = calculateProcessCorrelationInsights(
            records,
            minSamples=config.processCorrelationMinSamples,
            minScore=config.processCorrelationMinScore,
            maxLagSteps=config.processCorrelationMaxLagSteps,
        )

        for insight in insights:
            writePrediction(
                connection,
                {
                    "model_key": MODEL_KEY,
                    "model_version": config.processCorrelationModelVersion,
                    "prediction_type": "process_correlation_optimizer",
                    "source_table": SOURCE_TABLE,
                    "source_id": f"{targetDate.isoformat()}:{insight['scenario']}",
                    "area": insight["target_area"],
                    "asset": insight["target_asset"],
                    "parameter": insight["target_parameter"],
                    "risk_level": insight["risk_level"],
                    "confidence": insight["confidence"],
                    "prediction_json": {
                        **insight,
                        "period_start": periodStart.isoformat(),
                        "period_end": targetDate.isoformat(),
                    },
                    "recommended_action_json": buildRecommendedAction(insight),
                    "requires_human_confirmation": True,
                    "predicted_at": datetime.now().isoformat(timespec="seconds"),
                },
            )

        connection.commit()

    return 0


def fetchRoProcessRows(connection, startDate: str, endDate: str) -> list[dict[str, Any]]:
    sql = """
        select source.*, coalesce(msrp.location_name, source.lokasi) as location_name
        from log_sheet_ro_process source
        left join master_standard_ro_process msrp on msrp.loc_id = source.lokasi
        where source.log_date::date >= %s
          and source.log_date::date <= %s
        order by source.log_date asc
    """

    return fetchRows(connection, sql, [startDate, endDate])


def main() -> int:
    parser = argparse.ArgumentParser(description="Run WTP process correlation optimizer.")
    parser.add_argument("--date", help="Target end date in YYYY-MM-DD format. Defaults to today.")
    args = parser.parse_args()

    return run(args.date)


if __name__ == "__main__":
    raise SystemExit(main())
