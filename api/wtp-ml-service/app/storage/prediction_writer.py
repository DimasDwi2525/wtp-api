from __future__ import annotations

import json
from typing import Any


def writePrediction(connection, payload: dict[str, Any]) -> None:
    sql = """
        insert into ml_prediction_results (
            model_key,
            model_version,
            prediction_type,
            source_table,
            source_id,
            area,
            asset,
            parameter,
            risk_level,
            confidence,
            prediction_json,
            recommended_action_json,
            requires_human_confirmation,
            predicted_at,
            created_at,
            updated_at
        ) values (
            %(model_key)s,
            %(model_version)s,
            %(prediction_type)s,
            %(source_table)s,
            %(source_id)s,
            %(area)s,
            %(asset)s,
            %(parameter)s,
            %(risk_level)s,
            %(confidence)s,
            %(prediction_json)s,
            %(recommended_action_json)s,
            %(requires_human_confirmation)s,
            %(predicted_at)s,
            now(),
            now()
        )
    """

    writablePayload = {
        **payload,
        "prediction_json": json.dumps(payload.get("prediction_json", {})),
        "recommended_action_json": json.dumps(payload.get("recommended_action_json", {})),
    }

    with connection.cursor() as cursor:
        cursor.execute(sql, writablePayload)
