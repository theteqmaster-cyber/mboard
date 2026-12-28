#!/usr/bin/env python3
"""
pdf_export.py — Pure-Python, Zero-Dependency A4 Vector PDF 1.4 Generator for mBoard.

Modeled directly on Zwanane's print-ready PDF engine (metadata header card,
continuation headers, `Page X of Y` footers, and Teqmaster closing colophon),
rebranded to mBoard Diary Studio.

Mathematical pipeline (100% transparent):
  1. Scan all strokes, shapes & text to compute exact content bounds [minX, maxX, minY, maxY].
  2. Fit horizontal width = max(marginSpan, actualContentSpan) cleanly across A4 printable width
     so spillover past the red margins auto-zooms out without ever clipping ink.
  3. Slice top-to-bottom into A4 page chunks with anti-split zero-ink gap detection
     so handwritten lines and equations break cleanly between pages.
  4. Render faint ink-friendly diary rules & red margins + infinite-resolution vector ink curves.
"""

from __future__ import annotations

import datetime
import math
import re
import zlib
from typing import Any, Dict, List, Optional, Tuple

PAGE_W = 595.28  # A4 Portrait width in pt
PAGE_H = 841.89  # A4 Portrait height in pt
MARGIN_L = 36.0
MARGIN_R = 36.0
CONTENT_W = PAGE_W - MARGIN_L - MARGIN_R  # 523.28 pt
FOOTER_RESERVE = 58.0

APP_VERSION = "2.1.0"
COLOPHON_QUOTE = "It is foolish to fear what we have yet to see and feel."

# mBoard Diary Studio Print Palette (warm amber + deep ink slate)
ACCENT = (0.706, 0.478, 0.165)         # #B47A2A Warm Diary Amber
ACCENT_SOFT = (0.988, 0.969, 0.933)    # #FCF7EE Whisper Cream
ACCENT_SEC = (0.106, 0.141, 0.196)     # #1B2432 Deep Fountain Slate
WHITE = (1.0, 1.0, 1.0)
INK_PRIMARY = (0.09, 0.12, 0.18)
INK_SECONDARY = (0.28, 0.33, 0.41)
INK_MUTED = (0.45, 0.49, 0.56)
BORDER_COLOR = (0.85, 0.83, 0.79)
# Faint ink-friendly rules & margins (visible on screen/sharing, gentle on printer ink)
FAINT_RULE = (0.83, 0.88, 0.94)        # Soft sky-blue notebook rule
FAINT_GRID = (0.87, 0.90, 0.94)        # Soft graph grid
FAINT_MARGIN = (0.91, 0.71, 0.73)      # Subtle rose-red margin line
PAPER_SLICE_BG = (0.996, 0.992, 0.982) # Ultra-light warm ivory


def _f(v: float) -> str:
    return f"{v:.2f}"


def _rgb_fill(c: Tuple[float, float, float]) -> str:
    return f"{c[0]:.3f} {c[1]:.3f} {c[2]:.3f} rg"


def _rgb_stroke(c: Tuple[float, float, float]) -> str:
    return f"{c[0]:.3f} {c[1]:.3f} {c[2]:.3f} RG"


def _parse_hex_rgb(hex_str: str, fallback: Tuple[float, float, float] = (0.106, 0.141, 0.196)) -> Tuple[float, float, float]:
    s = str(hex_str or "").strip().lstrip("#")
    if len(s) == 3:
        s = "".join(ch * 2 for ch in s)
    if len(s) == 6:
        try:
            r = int(s[0:2], 16) / 255.0
            g = int(s[2:4], 16) / 255.0
            b = int(s[4:6], 16) / 255.0
            return (r, g, b)
        except ValueError:
            pass
    return fallback


def _blend_on_paper(c: Tuple[float, float, float], alpha: float) -> Tuple[float, float, float]:
    a = max(0.0, min(1.0, alpha))
    return (
        c[0] * a + PAPER_SLICE_BG[0] * (1.0 - a),
        c[1] * a + PAPER_SLICE_BG[1] * (1.0 - a),
        c[2] * a + PAPER_SLICE_BG[2] * (1.0 - a),
    )


def _sanitize_ascii(text: str) -> str:
    s = str(text or "")
    replacements = {
        "\u2014": "--",
        "\u2013": "-",
        "\u2018": "'",
        "\u2019": "'",
        "\u201c": '"',
        "\u201d": '"',
        "\u2022": "|",
        "\u2026": "...",
        "\u00a0": " ",
        "\u2192": "->",
        "\u2190": "<-",
    }
    for k, v in replacements.items():
        s = s.replace(k, v)
    out = []
    for ch in s:
        code = ord(ch)
        if 32 <= code <= 126:
            out.append(ch)
        elif ch in ("\n", "\r", "\t"):
            out.append(" ")
    return "".join(out)


def _escape_pdf(text: str) -> str:
    s = _sanitize_ascii(text)
    return s.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")


def _measure_text(text: str, size: float, bold: bool = False) -> float:
    s = _sanitize_ascii(text)
    factor = 0.56 if bold else 0.52
    total = 0.0
    for ch in s:
        if ch in "ilI.,:;!'|[]() ":
            total += size * 0.28
        elif ch in "mwMW@%#":
            total += size * 0.78
        elif ch.isupper():
            total += size * (0.66 if bold else 0.61)
        else:
            total += size * factor
    return total


def _truncate_text(text: str, max_w: float, size: float, bold: bool = False) -> str:
    s = _sanitize_ascii(text)
    if _measure_text(s, size, bold) <= max_w:
        return s
    while len(s) > 3 and _measure_text(s + "...", size, bold) > max_w:
        s = s[:-1]
    return s + "..."


def _wrap_text(text: str, max_w: float, size: float, bold: bool = False) -> List[str]:
    words = _sanitize_ascii(text).split()
    if not words:
        return [""]
    lines: List[str] = []
    cur = ""
    for w in words:
        cand = (cur + " " + w).strip()
        if cur and _measure_text(cand, size, bold) > max_w:
            lines.append(cur)
            cur = w
        else:
            cur = cand
    if cur:
        lines.append(cur)
    return lines


def _format_iso_date(raw: str) -> str:
    s = str(raw or "").strip()
    if not s:
        return datetime.datetime.now().strftime("%b %d, %Y | %H:%M")
    try:
        clean = s.replace("Z", "")
        dt = datetime.datetime.fromisoformat(clean[:19])
        return dt.strftime("%a, %b %d, %Y | %H:%M")
    except Exception:
        return s[:19].replace("T", " ")


def compute_board_content_bounds(
    items: List[Dict[str, Any]],
    margin_left: float,
    margin_right: float,
    frame: Optional[Dict[str, float]] = None,
) -> Dict[str, float]:
    """Computes exact bounding box of all ink/shapes/text plus horizontal export span."""
    min_x = float("inf")
    max_x = float("-inf")
    min_y = float("inf")
    max_y = float("-inf")

    for it in items:
        itype = it.get("type")
        if itype == "stroke":
            hw = max(1.5, float(it.get("width") or 2.8) * 0.6)
            for pt in it.get("points") or []:
                if isinstance(pt, (list, tuple)) and len(pt) >= 2:
                    px, py = float(pt[0]), float(pt[1])
                    if px - hw < min_x:
                        min_x = px - hw
                    if px + hw > max_x:
                        max_x = px + hw
                    if py - hw < min_y:
                        min_y = py - hw
                    if py + hw > max_y:
                        max_y = py + hw
        elif itype == "shape":
            hw = max(2.0, float(it.get("width") or 2.8) * 0.6)
            x1, y1 = float(it.get("x1", 0.0)), float(it.get("y1", 0.0))
            x2, y2 = float(it.get("x2", 0.0)), float(it.get("y2", 0.0))
            min_x = min(min_x, x1 - hw, x2 - hw)
            max_x = max(max_x, x1 + hw, x2 + hw)
            min_y = min(min_y, y1 - hw, y2 - hw)
            max_y = max(max_y, y1 + hw, y2 + hw)
        elif itype == "text":
            tx, ty = float(it.get("x", 0.0)), float(it.get("y", 0.0))
            txt = str(it.get("text") or "")
            fs = float(it.get("fontSize") or 20.0)
            lines = txt.splitlines() or [txt]
            est_w = max(140.0 if it.get("sticky") else 40.0, max(_measure_text(ln, fs) for ln in lines) + 28.0)
            est_h = max(70.0 if it.get("sticky") else fs * 1.4, len(lines) * fs * 1.45 + 26.0)
            min_x = min(min_x, tx)
            max_x = max(max_x, tx + est_w)
            min_y = min(min_y, ty)
            max_y = max(max_y, ty + est_h)

    m_left = float(margin_left)
    m_right = float(margin_right)
    if m_right <= m_left + 80.0:
        m_left, m_right = 36.0, 924.0

    has_content = min_x < float("inf") and max_x > float("-inf")
    pad_x = 24.0
    pad_y = 28.0

    if not has_content:
        fx = float((frame or {}).get("x", m_left))
        fy = float((frame or {}).get("y", 72.0))
        fh = float((frame or {}).get("h", 540.0))
        return {
            "has_content": 0.0,
            "export_left": m_left,
            "export_right": m_right,
            "used_width": max(240.0, m_right - m_left),
            "min_y": fy,
            "max_y": fy + fh,
            "margin_left": m_left,
            "margin_right": m_right,
        }

    # Include red margins as baseline floor, expanding cleanly whenever writing overflows margins!
    export_left = min(m_left - 12.0, min_x - pad_x)
    export_right = max(m_right + 12.0, max_x + pad_x)
    used_width = max(240.0, export_right - export_left)

    return {
        "has_content": 1.0,
        "export_left": export_left,
        "export_right": export_right,
        "used_width": used_width,
        "min_y": min_y - pad_y,
        "max_y": max_y + pad_y,
        "margin_left": m_left,
        "margin_right": m_right,
    }


def _collect_item_y_intervals(items: List[Dict[str, Any]]) -> List[Tuple[float, float]]:
    """Collects vertical [y0, y1] intervals of every ink segment/shape/text for anti-split slicing."""
    intervals: List[Tuple[float, float]] = []
    for it in items:
        itype = it.get("type")
        if itype == "stroke":
            hw = max(1.5, float(it.get("width") or 2.8) * 0.6)
            pts = it.get("points") or []
            if len(pts) == 1 and len(pts[0]) >= 2:
                y = float(pts[0][1])
                intervals.append((y - hw, y + hw))
            else:
                for i in range(len(pts) - 1):
                    p0, p1 = pts[i], pts[i + 1]
                    if len(p0) >= 2 and len(p1) >= 2:
                        y0, y1 = float(p0[1]), float(p1[1])
                        intervals.append((min(y0, y1) - hw, max(y0, y1) + hw))
        elif itype == "shape":
            y1, y2 = float(it.get("y1", 0.0)), float(it.get("y2", 0.0))
            intervals.append((min(y1, y2) - 2.0, max(y1, y2) + 2.0))
        elif itype == "text":
            ty = float(it.get("y", 0.0))
            txt = str(it.get("text") or "")
            fs = float(it.get("fontSize") or 20.0)
            lines = txt.splitlines() or [txt]
            est_h = max(70.0 if it.get("sticky") else fs * 1.4, len(lines) * fs * 1.45 + 24.0)
            intervals.append((ty, ty + est_h))
    return intervals


def compute_page_slices(
    min_y: float,
    max_y: float,
    first_page_world_h: float,
    next_page_world_h: float,
    items: List[Dict[str, Any]],
) -> List[Tuple[float, float]]:
    """
    Slices [min_y .. max_y] top-to-bottom into page ranges [(y_top, y_bottom), ...].
    Inspects the bottom 12% of each slice to snap breaks cleanly onto zero-ink horizontal gaps
    so handwritten lines and equations are not cut in half across PDF pages.
    """
    if max_y <= min_y + 1.0:
        return [(min_y, min_y + max(100.0, first_page_world_h))]

    intervals = _collect_item_y_intervals(items)
    slices: List[Tuple[float, float]] = []
    cursor = min_y
    page_idx = 0
    max_pages = 80

    while cursor < max_y - 0.5 and page_idx < max_pages:
        avail_h = first_page_world_h if page_idx == 0 else next_page_world_h
        avail_h = max(80.0, avail_h)
        nominal_cut = cursor + avail_h

        if nominal_cut >= max_y:
            slices.append((cursor, max_y))
            break

        # Search bottom 12% band for cleanest zero-ink cut line (closest to nominal_cut)
        band_start = nominal_cut - avail_h * 0.12
        best_cut = nominal_cut
        best_crossings = 10**9
        steps = 24
        for s in range(steps + 1):
            cand_y = nominal_cut - (avail_h * 0.12) * (s / steps)
            if cand_y <= cursor + avail_h * 0.5:
                break
            crossings = 0
            for iv0, iv1 in intervals:
                if iv0 <= cand_y <= iv1:
                    crossings += 1
                    if crossings >= best_crossings:
                        break
            if crossings < best_crossings:
                best_crossings = crossings
                best_cut = cand_y
                if crossings == 0:
                    break

        if best_cut <= cursor + 20.0:
            best_cut = nominal_cut
        slices.append((cursor, best_cut))
        cursor = best_cut
        page_idx += 1

    return slices or [(min_y, max_y)]


class _MBoardPdfWriter:
    def __init__(self) -> None:
        self.pages: List[List[str]] = []

    def _draw_rect(self, ops: List[str], x: float, y: float, w: float, h: float, fill: Optional[Tuple[float, float, float]] = None) -> None:
        if fill is None:
            return
        ops.append(f"q {_rgb_fill(fill)} {_f(x)} {_f(y)} {_f(w)} {_f(h)} re f Q")

    def _draw_rounded_rect(
        self,
        ops: List[str],
        x: float,
        y: float,
        w: float,
        h: float,
        r: float,
        fill: Optional[Tuple[float, float, float]] = None,
        stroke: Optional[Tuple[float, float, float]] = None,
        line_w: float = 0.8,
    ) -> None:
        rad = min(r, w * 0.5, h * 0.5)
        k = rad * 0.55228475
        ops.append("q")
        if fill is not None:
            ops.append(_rgb_fill(fill))
        if stroke is not None:
            ops.append(f"{_rgb_stroke(stroke)} {_f(line_w)} w")
        ops.append(f"{_f(x + rad)} {_f(y)} m")
        ops.append(f"{_f(x + w - rad)} {_f(y)} l")
        ops.append(f"{_f(x + w - rad + k)} {_f(y)} {_f(x + w)} {_f(y + rad - k)} {_f(x + w)} {_f(y + rad)} c")
        ops.append(f"{_f(x + w)} {_f(y + h - rad)} l")
        ops.append(f"{_f(x + w)} {_f(y + h - rad + k)} {_f(x + w - rad + k)} {_f(y + h)} {_f(x + w - rad)} {_f(y + h)} c")
        ops.append(f"{_f(x + rad)} {_f(y + h)} l")
        ops.append(f"{_f(x + rad - k)} {_f(y + h)} {_f(x)} {_f(y + h - rad + k)} {_f(x)} {_f(y + h - rad)} c")
        ops.append(f"{_f(x)} {_f(y + rad)} l")
        ops.append(f"{_f(x)} {_f(y + rad - k)} {_f(x + rad - k)} {_f(y)} {_f(x + rad)} {_f(y)} c h")
        if fill is not None and stroke is not None:
            ops.append("B")
        elif fill is not None:
            ops.append("f")
        elif stroke is not None:
            ops.append("S")
        ops.append("Q")

    def _draw_line(self, ops: List[str], x1: float, y1: float, x2: float, y2: float, color: Tuple[float, float, float], width: float = 0.7) -> None:
        ops.append(f"q {_rgb_stroke(color)} {_f(width)} w {_f(x1)} {_f(y1)} m {_f(x2)} {_f(y2)} l S Q")

    def _draw_circle(self, ops: List[str], cx: float, cy: float, r: float, fill: Tuple[float, float, float]) -> None:
        k = r * 0.55228475
        ops.append(
            f"q {_rgb_fill(fill)} "
            f"{_f(cx + r)} {_f(cy)} m "
            f"{_f(cx + r)} {_f(cy + k)} {_f(cx + k)} {_f(cy + r)} {_f(cx)} {_f(cy + r)} c "
            f"{_f(cx - k)} {_f(cy + r)} {_f(cx - r)} {_f(cy + k)} {_f(cx - r)} {_f(cy)} c "
            f"{_f(cx - r)} {_f(cy - k)} {_f(cx - k)} {_f(cy - r)} {_f(cx)} {_f(cy - r)} c "
            f"{_f(cx + k)} {_f(cy - r)} {_f(cx + r)} {_f(cy - k)} {_f(cx + r)} {_f(cy)} c f Q"
        )

    def _draw_text(self, ops: List[str], text: str, x: float, y: float, font: str, size: float, color: Tuple[float, float, float]) -> None:
        esc = _escape_pdf(text)
        ops.append(f"BT {_rgb_fill(color)} /{font} {_f(size)} Tf 1 0 0 1 {_f(x)} {_f(y)} Tm ({esc}) Tj ET")

    def _draw_mboard_emblem(self, ops: List[str], x: float, y: float, size: float) -> None:
        # Rounded slate square with warm amber diary curve inside
        self._draw_rounded_rect(ops, x, y, size, size, size * 0.24, fill=ACCENT_SEC)
        pad = size * 0.24
        sw = max(1.3, size * 0.12)
        ops.append(f"q {_rgb_stroke(ACCENT)} {_f(sw)} w 1 J 1 j")
        ops.append(
            f"{_f(x + pad)} {_f(y + pad)} m "
            f"{_f(x + pad)} {_f(y + size - pad)} l "
            f"{_f(x + size * 0.5)} {_f(y + size * 0.45)} l "
            f"{_f(x + size - pad)} {_f(y + size - pad)} l "
            f"{_f(x + size - pad)} {_f(y + pad)} l S Q"
        )

    def _render_first_page_header(
        self,
        ops: List[str],
        title: str,
        doc_type_label: str,
        metadata: List[Tuple[str, str]],
    ) -> float:
        # 1. Dual-segment top accent stripe (6pt)
        self._draw_rect(ops, 0, PAGE_H - 6, PAGE_W * 0.72, 6, fill=ACCENT)
        self._draw_rect(ops, PAGE_W * 0.72, PAGE_H - 6, PAGE_W * 0.28, 6, fill=ACCENT_SEC)

        # 2. Brand row: mBoard emblem + wordmark + right pill
        brand_y = PAGE_H - 40
        self._draw_mboard_emblem(ops, MARGIN_L, brand_y - 2, 22)
        self._draw_text(ops, "mBOARD", MARGIN_L + 30, brand_y + 8, "F2", 13.5, INK_PRIMARY)
        self._draw_text(ops, "DIARY WHITEBOARD STUDIO  |  PRINT & SHARE EDITION", MARGIN_L + 30, brand_y - 2.5, "F1", 7.2, INK_MUTED)

        pill_txt = _sanitize_ascii(doc_type_label).upper()
        pill_w = _measure_text(pill_txt, 8.0, bold=True) + 20
        pill_x = PAGE_W - MARGIN_R - pill_w
        self._draw_rounded_rect(ops, pill_x, brand_y + 1, pill_w, 18, 5, fill=ACCENT_SOFT, stroke=ACCENT, line_w=0.8)
        self._draw_text(ops, pill_txt, pill_x + 10, brand_y + 7, "F2", 8.0, ACCENT)

        self._draw_line(ops, MARGIN_L, brand_y - 11, PAGE_W - MARGIN_R, brand_y - 11, BORDER_COLOR, 0.7)

        # 3. Document Title
        y = brand_y - 32
        title_lines = _wrap_text(title or "Untitled Diary Board", CONTENT_W, 18.0, bold=True)[:2]
        for ln in title_lines:
            self._draw_text(ops, ln, MARGIN_L, y, "F2", 18.0, INK_PRIMARY)
            y -= 21.5
        y += 4

        # 4. Structured 2-Column Metadata Card (matching Zwanane!)
        if metadata:
            rows = math.ceil(len(metadata) / 2)
            card_h = 14.0 + rows * 22.0
            card_bottom = y - card_h
            self._draw_rounded_rect(ops, MARGIN_L, card_bottom, CONTENT_W, card_h, 6, fill=ACCENT_SOFT, stroke=BORDER_COLOR, line_w=0.7)
            self._draw_rect(ops, MARGIN_L, card_bottom, 4.0, card_h, fill=ACCENT)

            col_w = (CONTENT_W - 28.0) / 2.0
            for idx, (lbl, val) in enumerate(metadata):
                col = idx % 2
                row = idx // 2
                cx = MARGIN_L + 14.0 + col * col_w
                cy = y - 12.0 - row * 22.0
                self._draw_text(ops, lbl.upper(), cx, cy, "F2", 6.6, INK_MUTED)
                self._draw_text(ops, _truncate_text(val, col_w - 8.0, 9.0, bold=True), cx, cy - 10.0, "F2", 9.0, INK_PRIMARY)

            y = card_bottom - 14.0
        else:
            y -= 8.0

        return y

    def _render_continuation_header(self, ops: List[str], title: str, doc_type_label: str) -> float:
        self._draw_rect(ops, 0, PAGE_H - 4, PAGE_W * 0.72, 4, fill=ACCENT)
        self._draw_rect(ops, PAGE_W * 0.72, PAGE_H - 4, PAGE_W * 0.28, 4, fill=ACCENT_SEC)

        header_y = PAGE_H - 28
        self._draw_mboard_emblem(ops, MARGIN_L, header_y - 3, 13)
        short_title = _truncate_text(title or "Untitled Diary Board", 300, 9.0, bold=True)
        self._draw_text(ops, f"mBOARD  |  {short_title}", MARGIN_L + 19, header_y, "F2", 9.0, INK_SECONDARY)

        badge = _sanitize_ascii(doc_type_label).upper()
        bw = _measure_text(badge, 7.4, bold=True)
        self._draw_text(ops, badge, PAGE_W - MARGIN_R - bw, header_y, "F2", 7.4, ACCENT)
        self._draw_line(ops, MARGIN_L, header_y - 9, PAGE_W - MARGIN_R, header_y - 9, BORDER_COLOR, 0.6)
        return header_y - 18.0

    def _render_slice_vector(
        self,
        ops: List[str],
        items: List[Dict[str, Any]],
        paper_style: str,
        export_left: float,
        used_width: float,
        slice_top_y: float,
        slice_bottom_y: float,
        box_x: float,
        box_top_pdf_y: float,
        box_w: float,
        box_h: float,
        scale: float,
        margin_left: float,
        margin_right: float,
    ) -> None:
        box_bottom = box_top_pdf_y - box_h
        # Light paper box & hairline frame
        self._draw_rounded_rect(ops, box_x, box_bottom, box_w, box_h, 4, fill=PAPER_SLICE_BG, stroke=BORDER_COLOR, line_w=0.55)

        # World -> PDF coordinate mapping (note: PDF Y increases UPWARD!)
        def wx_to_px(wx: float) -> float:
            return box_x + (wx - export_left) * scale

        def wy_to_py(wy: float) -> float:
            return box_top_pdf_y - (wy - slice_top_y) * scale

        # Clip cleanly inside slice box
        ops.append(f"q {_f(box_x + 0.5)} {_f(box_bottom + 0.5)} {_f(box_w - 1.0)} {_f(box_h - 1.0)} re W n")

        # 1. Faint Print-Friendly Diary Lines / Grid + Subtle Red Margins
        if paper_style == "diary":
            spacing = 36.0
            first_y = math.floor(slice_top_y / spacing) * spacing
            ops.append(f"q {_rgb_stroke(FAINT_RULE)} 0.45 w")
            wy = first_y
            while wy <= slice_bottom_y + spacing:
                py = wy_to_py(wy)
                if box_bottom - 1 <= py <= box_top_pdf_y + 1:
                    ops.append(f"{_f(box_x)} {_f(py)} m {_f(box_x + box_w)} {_f(py)} l")
                wy += spacing
            ops.append("S Q")
        elif paper_style == "grid":
            step = 32.0
            ops.append(f"q {_rgb_stroke(FAINT_GRID)} 0.40 w")
            wx = math.floor(export_left / step) * step
            while wx <= export_left + used_width + step:
                px = wx_to_px(wx)
                if box_x - 1 <= px <= box_x + box_w + 1:
                    ops.append(f"{_f(px)} {_f(box_bottom)} m {_f(px)} {_f(box_top_pdf_y)} l")
                wx += step
            wy = math.floor(slice_top_y / step) * step
            while wy <= slice_bottom_y + step:
                py = wy_to_py(wy)
                if box_bottom - 1 <= py <= box_top_pdf_y + 1:
                    ops.append(f"{_f(box_x)} {_f(py)} m {_f(box_x + box_w)} {_f(py)} l")
                wy += step
            ops.append("S Q")

        # Infinite vertical faint red margin rails (left + right!)
        ops.append(f"q {_rgb_stroke(FAINT_MARGIN)} 0.60 w")
        for mx in (margin_left, margin_right):
            px = wx_to_px(mx)
            if box_x + 1 <= px <= box_x + box_w - 1:
                ops.append(f"{_f(px)} {_f(box_bottom)} m {_f(px)} {_f(box_top_pdf_y)} l")
        ops.append("S Q")

        # 2. Vector Board Items (highlighters first so dark ink stays crisp on top!)
        ordered = [it for it in items if it.get("type") == "stroke" and it.get("tool") == "highlighter"] + [
            it for it in items if not (it.get("type") == "stroke" and it.get("tool") == "highlighter")
        ]

        slice_pad = 40.0
        for it in ordered:
            itype = it.get("type")
            if itype == "stroke":
                pts = it.get("points") or []
                if not pts:
                    continue
                # Quick vertical cull
                ys = [float(p[1]) for p in pts if isinstance(p, (list, tuple)) and len(p) >= 2]
                if not ys or max(ys) < slice_top_y - slice_pad or min(ys) > slice_bottom_y + slice_pad:
                    continue
                is_hl = it.get("tool") == "highlighter"
                base_rgb = _parse_hex_rgb(it.get("color", "#1B2432"))
                rgb = _blend_on_paper(base_rgb, 0.30) if is_hl else base_rgb
                w_world = max(14.0, float(it.get("width") or 3.2) * 5.2) if is_hl else float(it.get("width") or 2.8)
                lw = max(0.55, w_world * scale)

                ops.append(f"q {_rgb_stroke(rgb)} {_f(lw)} w 1 J 1 j")
                p0 = pts[0]
                x0, y0 = wx_to_px(float(p0[0])), wy_to_py(float(p0[1]))
                ops.append(f"{_f(x0)} {_f(y0)} m")
                if len(pts) == 1:
                    ops.append(f"{_f(x0 + 0.3)} {_f(y0)} l")
                elif len(pts) == 2:
                    ops.append(f"{_f(wx_to_px(float(pts[1][0])))} {_f(wy_to_py(float(pts[1][1])))} l")
                else:
                    cur_x, cur_y = x0, y0
                    for i in range(1, len(pts) - 1):
                        cx = wx_to_px(float(pts[i][0]))
                        cy = wy_to_py(float(pts[i][1]))
                        nx = (cx + wx_to_px(float(pts[i + 1][0]))) * 0.5
                        ny = (cy + wy_to_py(float(pts[i + 1][1]))) * 0.5
                        # Exact quadratic -> cubic Bezier elevation
                        c1x = cur_x + (2.0 / 3.0) * (cx - cur_x)
                        c1y = cur_y + (2.0 / 3.0) * (cy - cur_y)
                        c2x = nx + (2.0 / 3.0) * (cx - nx)
                        c2y = ny + (2.0 / 3.0) * (cy - ny)
                        ops.append(f"{_f(c1x)} {_f(c1y)} {_f(c2x)} {_f(c2y)} {_f(nx)} {_f(ny)} c")
                        cur_x, cur_y = nx, ny
                    lx = wx_to_px(float(pts[-1][0]))
                    ly = wy_to_py(float(pts[-1][1]))
                    ops.append(f"{_f(lx)} {_f(ly)} l")
                ops.append("S Q")

            elif itype == "shape":
                x1w, y1w = float(it.get("x1", 0.0)), float(it.get("y1", 0.0))
                x2w, y2w = float(it.get("x2", 0.0)), float(it.get("y2", 0.0))
                if max(y1w, y2w) < slice_top_y - slice_pad or min(y1w, y2w) > slice_bottom_y + slice_pad:
                    continue
                rgb = _parse_hex_rgb(it.get("color", "#1B2432"))
                lw = max(0.65, float(it.get("width") or 2.8) * scale)
                x1, y1 = wx_to_px(x1w), wy_to_py(y1w)
                x2, y2 = wx_to_px(x2w), wy_to_py(y2w)
                sh = str(it.get("shape") or "rect")
                if sh == "rect":
                    rx, ry = min(x1, x2), min(y1, y2)
                    rw, rh = abs(x2 - x1), abs(y2 - y1)
                    self._draw_rounded_rect(ops, rx, ry, rw, rh, min(5.0, rw * 0.2, rh * 0.2), stroke=rgb, line_w=lw)
                elif sh == "ellipse":
                    cx, cy = (x1 + x2) * 0.5, (y1 + y2) * 0.5
                    rx, ry = abs(x2 - x1) * 0.5, abs(y2 - y1) * 0.5
                    kx, ky = rx * 0.55228475, ry * 0.55228475
                    ops.append(
                        f"q {_rgb_stroke(rgb)} {_f(lw)} w "
                        f"{_f(cx + rx)} {_f(cy)} m "
                        f"{_f(cx + rx)} {_f(cy + ky)} {_f(cx + kx)} {_f(cy + ry)} {_f(cx)} {_f(cy + ry)} c "
                        f"{_f(cx - kx)} {_f(cy + ry)} {_f(cx - rx)} {_f(cy + ky)} {_f(cx - rx)} {_f(cy)} c "
                        f"{_f(cx - rx)} {_f(cy - ky)} {_f(cx - kx)} {_f(cy - ry)} {_f(cx)} {_f(cy - ry)} c "
                        f"{_f(cx + kx)} {_f(cy - ry)} {_f(cx + rx)} {_f(cy - ky)} {_f(cx + rx)} {_f(cy)} c S Q"
                    )
                elif sh == "diamond":
                    cx, cy = (x1 + x2) * 0.5, (y1 + y2) * 0.5
                    ops.append(
                        f"q {_rgb_stroke(rgb)} {_f(lw)} w 1 J 1 j "
                        f"{_f(cx)} {_f(max(y1, y2))} m {_f(max(x1, x2))} {_f(cy)} l "
                        f"{_f(cx)} {_f(min(y1, y2))} l {_f(min(x1, x2))} {_f(cy)} l h S Q"
                    )
                else:
                    ops.append(f"q {_rgb_stroke(rgb)} {_f(lw)} w 1 J 1 j {_f(x1)} {_f(y1)} m {_f(x2)} {_f(y2)} l S Q")
                    if sh == "arrow":
                        ang = math.atan2(y2 - y1, x2 - x1)
                        head = max(6.0, lw * 4.2)
                        ops.append(
                            f"q {_rgb_stroke(rgb)} {_f(lw)} w 1 J "
                            f"{_f(x2)} {_f(y2)} m {_f(x2 - head * math.cos(ang - 0.45))} {_f(y2 - head * math.sin(ang - 0.45))} l "
                            f"{_f(x2)} {_f(y2)} m {_f(x2 - head * math.cos(ang + 0.45))} {_f(y2 - head * math.sin(ang + 0.45))} l S Q"
                        )

            elif itype == "text":
                txw, tyw = float(it.get("x", 0.0)), float(it.get("y", 0.0))
                txt = str(it.get("text") or "")
                fs_world = float(it.get("fontSize") or 20.0)
                lines = txt.splitlines() or [txt]
                est_h_world = max(70.0 if it.get("sticky") else fs_world * 1.4, len(lines) * fs_world * 1.45 + 24.0)
                if tyw + est_h_world < slice_top_y - slice_pad or tyw > slice_bottom_y + slice_pad:
                    continue
                fs_pt = max(6.5, min(28.0, fs_world * scale))
                tx = wx_to_px(txw)
                ty_top = wy_to_py(tyw)
                sticky = bool(it.get("sticky", False))
                if sticky:
                    est_w_pt = max(64.0, max(_measure_text(ln, fs_pt) for ln in lines) + 16.0)
                    est_h_pt = max(32.0, len(lines) * fs_pt * 1.38 + 14.0)
                    self._draw_rounded_rect(
                        ops, tx, ty_top - est_h_pt, est_w_pt, est_h_pt, 5,
                        fill=(0.996, 0.953, 0.780), stroke=(0.851, 0.467, 0.024), line_w=0.65,
                    )
                    cur_ty = ty_top - fs_pt - 5.0
                    for ln in lines:
                        self._draw_text(ops, ln, tx + 8.0, cur_ty, "F1", fs_pt, INK_PRIMARY)
                        cur_ty -= fs_pt * 1.38
                else:
                    rgb = _parse_hex_rgb(it.get("color", "#1B2432"))
                    cur_ty = ty_top - fs_pt
                    for ln in lines:
                        self._draw_text(ops, ln, tx, cur_ty, "F1", fs_pt, rgb)
                        cur_ty -= fs_pt * 1.38

        ops.append("Q")  # restore clip

    def _render_colophon(self, ops: List[str], top_y: float) -> None:
        card_h = 84.0
        bottom = top_y - card_h
        self._draw_rounded_rect(ops, MARGIN_L, bottom, CONTENT_W, card_h, 8, fill=ACCENT_SOFT, stroke=ACCENT, line_w=0.85)
        self._draw_rect(ops, MARGIN_L, bottom + card_h - 4, CONTENT_W * 0.68, 4, fill=ACCENT)
        self._draw_rect(ops, MARGIN_L + CONTENT_W * 0.68, bottom + card_h - 4, CONTENT_W * 0.32, 4, fill=ACCENT_SEC)

        self._draw_mboard_emblem(ops, MARGIN_L + 14, bottom + card_h - 34, 19)
        self._draw_text(ops, f"Document generated by mBoard Diary Studio (v{APP_VERSION})", MARGIN_L + 40, bottom + card_h - 21, "F2", 9.4, INK_PRIMARY)
        self._draw_text(ops, "Crafted by mphatic  --  The Teqmaster   |   Zero-Latency Offline Whiteboard & Mobile Slate", MARGIN_L + 40, bottom + card_h - 33, "F1", 8.0, INK_SECONDARY)

        self._draw_line(ops, MARGIN_L + 14, bottom + 36, MARGIN_L + CONTENT_W - 14, bottom + 36, BORDER_COLOR, 0.6)
        quote_str = f'"{COLOPHON_QUOTE}"'
        qw = _measure_text(quote_str, 10.2)
        qx = MARGIN_L + max(14.0, (CONTENT_W - qw) * 0.5)
        self._draw_text(ops, quote_str, qx, bottom + 17, "F3", 10.2, ACCENT)

    def _append_footer(self, ops: List[str], page_num: int, total_pages: int) -> None:
        self._draw_line(ops, MARGIN_L, 44.0, PAGE_W - MARGIN_R, 44.0, BORDER_COLOR, 0.6)
        self._draw_circle(ops, MARGIN_L + 3.0, 31.2, 2.2, ACCENT)
        self._draw_text(ops, "mBoard Diary Studio  |  mphatic -- The Teqmaster", MARGIN_L + 10.0, 28.2, "F1", 7.8, INK_MUTED)
        pstr = f"Page {page_num} of {total_pages}"
        pw = _measure_text(pstr, 8.2, bold=True)
        self._draw_text(ops, pstr, PAGE_W - MARGIN_R - pw, 28.2, "F2", 8.2, INK_SECONDARY)

    def build_bytes(self) -> bytes:
        total_pages = len(self.pages)
        for idx, ops in enumerate(self.pages):
            self._append_footer(ops, idx + 1, total_pages)

        total_objs = 6 + total_pages * 2
        page_obj_ids = [8 + i * 2 for i in range(total_pages)]
        offsets = [0] * (total_objs + 1)
        chunks: List[bytes] = []
        pos = 0

        def write(b: bytes) -> None:
            nonlocal pos
            chunks.append(b)
            pos += len(b)

        def write_obj(oid: int, body: str) -> None:
            offsets[oid] = pos
            write(f"{oid} 0 obj\n{body}\nendobj\n".encode("latin-1"))

        write(b"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n")
        write_obj(1, "<< /Type /Catalog /Pages 2 0 R >>")
        kids = " ".join(f"{pid} 0 R" for pid in page_obj_ids)
        write_obj(2, f"<< /Type /Pages /Kids [{kids}] /Count {total_pages} >>")
        write_obj(3, "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>")
        write_obj(4, "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>")
        write_obj(5, "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>")
        write_obj(6, "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>")

        for i, ops in enumerate(self.pages):
            cid = 7 + i * 2
            pid = 8 + i * 2
            raw_stream = ("\n".join(ops) + "\n").encode("latin-1", errors="replace")
            comp_stream = zlib.compress(raw_stream, level=6)
            offsets[cid] = pos
            write(f"{cid} 0 obj\n<< /Filter /FlateDecode /Length {len(comp_stream)} >>\nstream\n".encode("latin-1"))
            write(comp_stream)
            write(b"\nendstream\nendobj\n")
            write_obj(
                pid,
                f"<< /Type /Page /Parent 2 0 R "
                f"/MediaBox [0 0 {PAGE_W:.2f} {PAGE_H:.2f}] "
                f"/Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R /F4 6 0 R >> >> "
                f"/Contents {cid} 0 R >>",
            )

        xref_off = pos
        write(f"xref\n0 {total_objs + 1}\n".encode("latin-1"))
        write(b"0000000000 65535 f \n")
        for oid in range(1, total_objs + 1):
            write(f"{offsets[oid]:010d} 00000 n \n".encode("latin-1"))
        write(f"trailer\n<< /Size {total_objs + 1} /Root 1 0 R >>\nstartxref\n{xref_off}\n%%EOF\n".encode("latin-1"))
        return b"".join(chunks)


def generate_mboard_pdf(board: Dict[str, Any]) -> Tuple[bytes, int]:
    """Generates a multi-page print-ready A4 PDF from a board payload dict. Returns (pdf_bytes, page_count)."""
    title = str(board.get("title") or "Untitled Diary Board").strip()
    paper_style = str(board.get("paper_style") or "diary").lower()
    origin = str(board.get("origin") or "gateway").lower()
    items = list(board.get("items") or [])
    frame = board.get("frame") if isinstance(board.get("frame"), dict) else None
    margin_left = float(board.get("margin_left", 36.0))
    margin_right = float(board.get("margin_right", 924.0))

    doc_type_label = {
        "diary": "DIARY BOARD",
        "grid": "GRAPH BOARD",
        "blank": "BLANK BOARD",
    }.get(paper_style, "DIARY BOARD")
    paper_label = {
        "diary": "Ruled Diary",
        "grid": "Graph Grid",
        "blank": "Blank Cream",
    }.get(paper_style, "Ruled Diary")
    origin_label = "Mobile Pad" if origin == "mobile" else "Gateway PC"

    bounds = compute_board_content_bounds(items, margin_left, margin_right, frame=frame)
    export_left = bounds["export_left"]
    used_width = bounds["used_width"]
    scale = CONTENT_W / used_width

    # Pre-calculate exact available heights on page 1 vs continuation pages
    # Header height on page 1 with 6 metadata fields (~3 rows): ~208pt -> slice top ~634pt
    dummy = _MBoardPdfWriter()
    meta_placeholder = [
        ("Origin", origin_label),
        ("Paper Style", paper_label),
        ("Items", f"{len(items)} strokes & notes"),
        ("Pages", "1 A4 page"),
        ("Last Updated", _format_iso_date(str(board.get("updated_at") or ""))),
        ("Created", _format_iso_date(str(board.get("created_at") or ""))),
    ]
    tmp_ops: List[str] = []
    p1_top = dummy._render_first_page_header(tmp_ops, title, doc_type_label, meta_placeholder)
    tmp_ops2: List[str] = []
    pn_top = dummy._render_continuation_header(tmp_ops2, title, doc_type_label)

    p1_avail_pt = max(140.0, p1_top - FOOTER_RESERVE)
    pn_avail_pt = max(200.0, pn_top - FOOTER_RESERVE)

    slices = compute_page_slices(
        min_y=bounds["min_y"],
        max_y=bounds["max_y"],
        first_page_world_h=p1_avail_pt / scale,
        next_page_world_h=pn_avail_pt / scale,
        items=items,
    )

    # Check if closing colophon fits cleanly under the final slice; if not, reserve a final colophon page
    last_slice_h_pt = (slices[-1][1] - slices[-1][0]) * scale
    last_avail_pt = p1_avail_pt if len(slices) == 1 else pn_avail_pt
    colophon_needs_new_page = (last_avail_pt - last_slice_h_pt) < 98.0
    total_pages = len(slices) + (1 if colophon_needs_new_page else 0)

    metadata = [
        ("Origin", origin_label),
        ("Paper Style", paper_label),
        ("Items", f"{len(items)} strokes & notes"),
        ("Pages", f"{total_pages} A4 {'page' if total_pages == 1 else 'pages'}"),
        ("Last Updated", _format_iso_date(str(board.get("updated_at") or ""))),
        ("Created", _format_iso_date(str(board.get("created_at") or ""))),
    ]

    writer = _MBoardPdfWriter()
    for idx, (y0, y1) in enumerate(slices):
        ops: List[str] = []
        writer._draw_rect(ops, 0, 0, PAGE_W, PAGE_H, fill=WHITE)
        if idx == 0:
            top_y = writer._render_first_page_header(ops, title, doc_type_label, metadata)
        else:
            top_y = writer._render_continuation_header(ops, title, doc_type_label)

        avail_pt = max(100.0, top_y - FOOTER_RESERVE)
        slice_h_pt = min(avail_pt, max(60.0, (y1 - y0) * scale))

        writer._render_slice_vector(
            ops=ops,
            items=items,
            paper_style=paper_style,
            export_left=export_left,
            used_width=used_width,
            slice_top_y=y0,
            slice_bottom_y=y1,
            box_x=MARGIN_L,
            box_top_pdf_y=top_y,
            box_w=CONTENT_W,
            box_h=slice_h_pt,
            scale=scale,
            margin_left=bounds["margin_left"],
            margin_right=bounds["margin_right"],
        )

        # If final slice and colophon fits below it on same page
        if idx == len(slices) - 1 and not colophon_needs_new_page:
            writer._render_colophon(ops, top_y - slice_h_pt - 12.0)

        writer.pages.append(ops)

    if colophon_needs_new_page:
        ops = []
        writer._draw_rect(ops, 0, 0, PAGE_W, PAGE_H, fill=WHITE)
        top_y = writer._render_continuation_header(ops, title, doc_type_label)
        writer._render_colophon(ops, top_y - 6.0)
        writer.pages.append(ops)

    return (writer.build_bytes(), len(writer.pages))


def safe_pdf_filename(title: str) -> str:
    clean = re.sub(r"[^a-zA-Z0-9_\-\s]", "", str(title or "")).strip()
    clean = re.sub(r"\s+", "_", clean)[:46]
    stamp = datetime.datetime.now().strftime("%Y%m%d_%H%M")
    return f"{clean or 'mBoard_Diary'}_{stamp}.pdf"
