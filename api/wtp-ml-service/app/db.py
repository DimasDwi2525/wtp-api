from __future__ import annotations

from contextlib import contextmanager
from typing import Any, Iterable

from app.config import DatabaseConfig


def _importPsycopg2() -> Any:
    try:
        import psycopg2
        import psycopg2.extras
    except ImportError as exc:
        raise RuntimeError(
            "psycopg2-binary is required for PostgreSQL access. Install dependencies from requirements.txt."
        ) from exc

    return psycopg2


@contextmanager
def connectPostgres(config: DatabaseConfig):
    psycopg2 = _importPsycopg2()
    connection = psycopg2.connect(
        host=config.host,
        port=config.port,
        dbname=config.database,
        user=config.username,
        password=config.password,
        cursor_factory=psycopg2.extras.RealDictCursor,
    )

    try:
        yield connection
    finally:
        connection.close()


def fetchRows(connection, sql: str, params: Iterable[Any]) -> list[dict[str, Any]]:
    with connection.cursor() as cursor:
        cursor.execute(sql, list(params))
        return [dict(row) for row in cursor.fetchall()]
