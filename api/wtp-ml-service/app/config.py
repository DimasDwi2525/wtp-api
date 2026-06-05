from __future__ import annotations

import os
from pathlib import Path
from dataclasses import dataclass


@dataclass(frozen=True)
class DatabaseConfig:
    host: str
    port: int
    database: str
    username: str
    password: str


@dataclass(frozen=True)
class AppConfig:
    database: DatabaseConfig
    anomalyModelVersion: str
    predictiveAlertModelVersion: str
    processCorrelationModelVersion: str
    maintenanceModelVersion: str
    historyDays: int
    processCorrelationHistoryDays: int
    maintenanceHistoryDays: int
    minimumHistoryPoints: int
    predictiveAlertHorizonSteps: int
    processCorrelationMinSamples: int
    processCorrelationMinScore: float
    processCorrelationMaxLagSteps: int
    maintenanceMinSamples: int
    maintenanceVolatilityThreshold: float
    writeNormalPredictions: bool


def loadConfig() -> AppConfig:
    loadDotEnv()

    return AppConfig(
        database=DatabaseConfig(
            host=os.getenv("WTP_DB_HOST", "127.0.0.1"),
            port=int(os.getenv("WTP_DB_PORT", "5432")),
            database=os.getenv("WTP_DB_DATABASE", "wtp"),
            username=os.getenv("WTP_DB_USERNAME", ""),
            password=os.getenv("WTP_DB_PASSWORD", ""),
        ),
        anomalyModelVersion=os.getenv("WTP_ANOMALY_MODEL_VERSION", "v1"),
        predictiveAlertModelVersion=os.getenv("WTP_PREDICTIVE_ALERT_MODEL_VERSION", "v1"),
        processCorrelationModelVersion=os.getenv("WTP_PROCESS_CORRELATION_MODEL_VERSION", "v1"),
        maintenanceModelVersion=os.getenv("WTP_MAINTENANCE_MODEL_VERSION", "v1"),
        historyDays=int(os.getenv("WTP_ANOMALY_HISTORY_DAYS", "30")),
        processCorrelationHistoryDays=int(os.getenv("WTP_PROCESS_CORRELATION_HISTORY_DAYS", "90")),
        maintenanceHistoryDays=int(os.getenv("WTP_MAINTENANCE_HISTORY_DAYS", "90")),
        minimumHistoryPoints=int(os.getenv("WTP_ANOMALY_MIN_HISTORY_POINTS", "5")),
        predictiveAlertHorizonSteps=int(os.getenv("WTP_PREDICTIVE_ALERT_HORIZON_STEPS", "3")),
        processCorrelationMinSamples=int(os.getenv("WTP_PROCESS_CORRELATION_MIN_SAMPLES", "30")),
        processCorrelationMinScore=float(os.getenv("WTP_PROCESS_CORRELATION_MIN_SCORE", "0.5")),
        processCorrelationMaxLagSteps=int(os.getenv("WTP_PROCESS_CORRELATION_MAX_LAG_STEPS", "3")),
        maintenanceMinSamples=int(os.getenv("WTP_MAINTENANCE_MIN_SAMPLES", "14")),
        maintenanceVolatilityThreshold=float(os.getenv("WTP_MAINTENANCE_VOLATILITY_THRESHOLD", "0.25")),
        writeNormalPredictions=os.getenv("WTP_ANOMALY_WRITE_NORMAL", "false").lower() == "true",
    )


def loadDotEnv() -> None:
    envPath = Path(__file__).resolve().parents[1] / ".env"

    if not envPath.exists():
        return

    for line in envPath.read_text(encoding="utf-8").splitlines():
        cleanLine = line.strip()

        if not cleanLine or cleanLine.startswith("#") or "=" not in cleanLine:
            continue

        key, value = cleanLine.split("=", 1)
        os.environ.setdefault(key.strip(), value.strip().strip('"').strip("'"))
