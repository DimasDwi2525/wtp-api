from __future__ import annotations


SHIFT_ORDER = {
    "shift pagi": 1,
    "shift 1": 1,
    "shift siang": 2,
    "shift 2": 2,
    "shift malam": 3,
    "shift 3": 3,
}


def normalizeShiftOrder(shift: str | None) -> int:
    if shift is None:
        return 0

    return SHIFT_ORDER.get(str(shift).strip().lower(), 0)
