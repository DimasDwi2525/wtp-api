from __future__ import annotations

from app.models.anomaly_detection import MODEL_KEY
from app.models.predictive_alert import MODEL_KEY as PREDICTIVE_ALERT_MODEL_KEY
from app.models.predictive_maintenance_health import MODEL_KEY as MAINTENANCE_MODEL_KEY
from app.models.process_correlation_optimizer import MODEL_KEY as PROCESS_CORRELATION_MODEL_KEY


MODEL_REGISTRY = {
    MODEL_KEY: {
        "name": "Water Quality Anomaly Detection",
        "version": "v1",
        "methods": ["robust_z_score", "ewma", "isolation_forest_optional"],
    },
    PREDICTIVE_ALERT_MODEL_KEY: {
        "name": "Water Quality Predictive Alert",
        "version": "v1",
        "methods": ["linear_trend_projection", "standard_limit_distance"],
    },
    PROCESS_CORRELATION_MODEL_KEY: {
        "name": "Water Quality Process Correlation Optimizer",
        "version": "v1",
        "methods": ["pearson_correlation", "lagged_daily_average_correlation"],
    },
    MAINTENANCE_MODEL_KEY: {
        "name": "Water Quality Predictive Maintenance Health",
        "version": "v1",
        "methods": ["pressure_flow_trend", "asset_health_score"],
    },
}
