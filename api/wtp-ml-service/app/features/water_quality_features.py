from __future__ import annotations

from typing import Any


WATER_QUALITY_PARAMETERS = [
    "ph",
    "cond",
    "tds",
    "th",
    "sio2",
    "po4",
    "frc",
    "turbidity",
    "temp",
    "coc",
]

SOURCE_TABLES = {
    "log_sheet_wtp": {
        "id_column": "log_id",
        "date_column": "log_date",
        "area_column": "location_name",
        "asset_column": "lokasi",
        "join": "left join master_locations ml on ml.location_code = source.lokasi",
        "standard_alias": "ml",
        "standard_columns": {
            "ph": ("ph_min", "ph_max"),
            "cond": (None, "cond_max"),
            "tds": (None, "tds_max"),
            "th": (None, "th_max"),
            "sio2": (None, "sio2_max"),
            "po4": (None, "po4_max"),
        },
        "parameters": WATER_QUALITY_PARAMETERS,
    },
    "log_sheet_ro_plant": {
        "id_column": "log_id",
        "date_column": "log_date",
        "area_column": "location_name",
        "asset_column": "lokasi",
        "join": "left join master_standard_ro msr on msr.loc_id = source.lokasi",
        "standard_alias": "msr",
        "standard_columns": {
            "ph": ("ph_min", "ph_max"),
            "cond": (None, "cond_max"),
            "th": (None, "th_max"),
            "frc": (None, "frc_max"),
            "turbidity": (None, "turb_max"),
        },
        "parameters": WATER_QUALITY_PARAMETERS,
    },
    "log_sheet_ro_process": {
        "id_column": "log_id",
        "date_column": "log_date",
        "area_column": "location_name",
        "asset_column": "lokasi",
        "join": "left join master_standard_ro_process msrp on msrp.loc_id = source.lokasi",
        "standard_alias": "msrp",
        "standard_columns": {
            "ph": ("ph_min", "ph_max"),
            "cond": (None, "cond_max"),
            "sio2": (None, "sio2_max"),
            "turbidity": (None, "turb_max"),
            "temp": (None, "temp_max"),
        },
        "parameters": WATER_QUALITY_PARAMETERS,
    },
}


def toFloat(value: Any) -> float | None:
    if value is None or value == "":
        return None

    try:
        return float(value)
    except (TypeError, ValueError):
        return None


def buildParameterRecords(rows: list[dict[str, Any]], sourceTable: str) -> list[dict[str, Any]]:
    tableConfig = SOURCE_TABLES[sourceTable]
    records: list[dict[str, Any]] = []

    for row in rows:
        for parameter in tableConfig["parameters"]:
            value = toFloat(row.get(parameter))
            if value is None:
                continue

            records.append(
                {
                    "source_table": sourceTable,
                    "source_id": str(row.get(tableConfig["id_column"])),
                    "log_date": row.get(tableConfig["date_column"]),
                    "shift": row.get("shift"),
                    "area": row.get(tableConfig["area_column"]) or row.get("lokasi"),
                    "asset": row.get(tableConfig["asset_column"]),
                    "parameter": parameter,
                    "value": value,
                    "standard_min": toFloat(row.get(f"standard_{parameter}_min")),
                    "standard_max": toFloat(row.get(f"standard_{parameter}_max")),
                }
            )

    return records


def buildStandardSelect(sourceTable: str) -> str:
    tableConfig = SOURCE_TABLES[sourceTable]
    standardAlias = tableConfig["standard_alias"]
    standardColumns = tableConfig["standard_columns"]
    selectParts: list[str] = []

    for parameter in WATER_QUALITY_PARAMETERS:
        minColumn, maxColumn = standardColumns.get(parameter, (None, None))

        if minColumn:
            selectParts.append(f"{standardAlias}.{minColumn} as standard_{parameter}_min")
        else:
            selectParts.append(f"null as standard_{parameter}_min")

        if maxColumn:
            selectParts.append(f"{standardAlias}.{maxColumn} as standard_{parameter}_max")
        else:
            selectParts.append(f"null as standard_{parameter}_max")

    return ", ".join(selectParts)
