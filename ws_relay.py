#!/usr/bin/env python3
"""
ws_relay.py — Zero-Latency LAN WebSocket Relay, Embedded UDP Discovery Beacon (:45459),
and SQLite State Store for mBoard.

Streams real-time strokes from mBoard Pad (Android slate) directly to Desktop mBoard
with TCP_NODELAY and compression disabled (~2-6 ms LAN latency), while exposing
HTTP /health & /boards on :8790 and UDP MBOARD_DISCOVER_V1 on :45459.
"""

import asyncio
import errno
import http
import json
import os
import re
import secrets
import signal
import socket
import sqlite3
import subprocess
import sys
import time
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

import websockets
from urllib.parse import parse_qs, urlparse

from pdf_export import generate_mboard_pdf, safe_pdf_filename

MBOARD_DIR = Path("/var/www/html/mboard")
DATA_DIR = MBOARD_DIR / "data"
DB_PATH = DATA_DIR / "mboard.db"

HOST = "0.0.0.0"
PORT = 8790
UDP_DISCOVERY_PORT = 45459
START_TS = time.time()

DEFAULT_FRAME = {"x": 96.0, "y": 72.0, "w": 960.0, "h": 540.0}

# Cached physical LAN IP + SSID (refreshed every 4s)
_net_cache: Dict[str, Any] = {"ts": 0.0, "lan_ip": "127.0.0.1", "ssid": "", "hostname": "mphatic.local"}


def detect_network_info(force: bool = False) -> Dict[str, str]:
    now = time.time()
    if not force and (now - _net_cache["ts"]) < 4.0:
        return {
            "lan_ip": _net_cache["lan_ip"],
            "ssid": _net_cache["ssid"],
            "hostname": _net_cache["hostname"],
        }

    wifi_ip = ""
    fallback_ip = ""
    try:
        out = subprocess.check_output(
            ["ip", "-o", "-4", "addr", "show", "up"],
            text=True,
            timeout=1.5,
            stderr=subprocess.DEVNULL,
        )
        for line in out.splitlines():
            m = re.match(r"^\d+:\s+(\S+)\s+inet\s+([0-9.]+)/", line.strip())
            if not m:
                continue
            iface, addr = m.group(1), m.group(2)
            if iface == "lo" or re.match(
                r"^(docker|br-|veth|virbr|tun|tap|wg|tailscale|flannel|cni|CloudflareWARP)",
                iface,
                re.I,
            ):
                continue
            if addr.startswith("127.") or addr.startswith("169.254."):
                continue
            oper_file = f"/sys/class/net/{iface}/operstate"
            if os.path.isfile(oper_file):
                try:
                    oper = Path(oper_file).read_text(encoding="utf-8", errors="ignore").strip().lower()
                    if oper in ("down", "dormant", "notpresent"):
                        continue
                except OSError:
                    pass
            if re.match(r"^(wl|wlan|wifi)", iface, re.I):
                wifi_ip = addr
                break
            if not fallback_ip:
                fallback_ip = addr
    except Exception:
        pass

    lan_ip = wifi_ip or fallback_ip or "127.0.0.1"

    ssid = ""
    try:
        ssid = subprocess.check_output(
            ["iwgetid", "-r"],
            text=True,
            timeout=1.0,
            stderr=subprocess.DEVNULL,
        ).strip()
    except Exception:
        pass
    if not ssid:
        try:
            nm = subprocess.check_output(
                ["nmcli", "-t", "-f", "active,ssid", "dev", "wifi"],
                text=True,
                timeout=1.2,
                stderr=subprocess.DEVNULL,
            )
            for row in nm.splitlines():
                if row.startswith("yes:"):
                    ssid = row[4:].strip()
                    break
        except Exception:
            pass

    hostname = "mphatic.local"
    try:
        conf = Path("/etc/avahi/avahi-daemon.conf")
        if conf.is_file():
            m = re.search(r"^\s*host-name\s*=\s*([a-zA-Z0-9_-]+)", conf.read_text(errors="ignore"), re.M)
            if m:
                hostname = m.group(1) + ".local"
    except Exception:
        pass

    _net_cache.update({"ts": now, "lan_ip": lan_ip, "ssid": ssid, "hostname": hostname})
    return {"lan_ip": lan_ip, "ssid": ssid, "hostname": hostname}


class BoardStore:
    def __init__(self, db_path: Path) -> None:
        DATA_DIR.mkdir(parents=True, exist_ok=True)
        try:
            os.chmod(DATA_DIR, 0o777)
        except OSError:
            pass
        self.db_path = db_path
        self.conn = sqlite3.connect(str(db_path), check_same_thread=False)
        self.conn.row_factory = sqlite3.Row
        self.conn.execute("PRAGMA journal_mode=WAL")
        self.conn.execute("PRAGMA synchronous=NORMAL")
        self._init_schema()
        for p in (db_path, Path(str(db_path) + "-wal"), Path(str(db_path) + "-shm")):
            try:
                if p.exists():
                    os.chmod(p, 0o666)
            except OSError:
                pass

        self.items_cache: Dict[str, List[Dict[str, Any]]] = {}
        self.frame_cache: Dict[str, Dict[str, float]] = {}
        self.preview_cache: Dict[str, Dict[str, Any]] = {}
        self.undo_stack: Dict[str, List[List[Dict[str, Any]]]] = {}
        self.redo_stack: Dict[str, List[List[Dict[str, Any]]]] = {}
        self.live_strokes: Dict[str, Dict[str, Any]] = {}
        self.active_board_id: str = self._ensure_default_board()
        self._load_board_into_cache(self.active_board_id)

    def _init_schema(self) -> None:
        self.conn.executescript(
            """
            CREATE TABLE IF NOT EXISTS boards (
                id TEXT PRIMARY KEY,
                title TEXT NOT NULL,
                paper_style TEXT DEFAULT 'diary',
                items_json TEXT DEFAULT '[]',
                frame_json TEXT DEFAULT '',
                origin TEXT NOT NULL DEFAULT 'gateway',
                owner_device_id TEXT NOT NULL DEFAULT '',
                version INTEGER NOT NULL DEFAULT 1,
                margin_left REAL NOT NULL DEFAULT 36.0,
                margin_right REAL NOT NULL DEFAULT 924.0,
                deleted INTEGER NOT NULL DEFAULT 0,
                offline_pending_json TEXT NOT NULL DEFAULT '[]',
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS meta (
                k TEXT PRIMARY KEY,
                v TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS app_reviews (
                id TEXT PRIMARY KEY,
                device_id TEXT DEFAULT '',
                device_name TEXT DEFAULT 'mBoard Pad',
                rating INTEGER NOT NULL,
                topic TEXT DEFAULT 'Writing & Ink',
                message TEXT NOT NULL,
                app_version TEXT DEFAULT '',
                created_at TEXT NOT NULL,
                synced_at TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_mboard_reviews_created
                ON app_reviews(created_at DESC);
            CREATE TABLE IF NOT EXISTS board_reads (
                board_id TEXT PRIMARY KEY,
                board_title TEXT NOT NULL,
                board_version INTEGER NOT NULL DEFAULT 1,
                content_hash TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'draft',
                course_tag TEXT NOT NULL DEFAULT '',
                draft_markdown TEXT NOT NULL DEFAULT '',
                approved_markdown TEXT NOT NULL DEFAULT '',
                diagram_count INTEGER NOT NULL DEFAULT 0,
                tile_count INTEGER NOT NULL DEFAULT 1,
                redo_comment TEXT NOT NULL DEFAULT '',
                model_used TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                approved_at TEXT NOT NULL DEFAULT ''
            );
            """
        )
        # Strictly additive migrations for existing mboard.db databases (zero data loss!)
        existing_cols = {
            str(r["name"])
            for r in self.conn.execute("PRAGMA table_info(boards)").fetchall()
        }
        migrations = [
            ("origin", "TEXT NOT NULL DEFAULT 'gateway'"),
            ("owner_device_id", "TEXT NOT NULL DEFAULT ''"),
            ("version", "INTEGER NOT NULL DEFAULT 1"),
            ("margin_left", "REAL NOT NULL DEFAULT 36.0"),
            ("margin_right", "REAL NOT NULL DEFAULT 924.0"),
            ("deleted", "INTEGER NOT NULL DEFAULT 0"),
            ("offline_pending_json", "TEXT NOT NULL DEFAULT '[]'"),
        ]
        for col_name, col_def in migrations:
            if col_name not in existing_cols:
                self.conn.execute(f"ALTER TABLE boards ADD COLUMN {col_name} {col_def}")
        self.conn.commit()

    def _now(self) -> str:
        return time.strftime("%Y-%m-%dT%H:%M:%S")

    def _ensure_default_board(self) -> str:
        row = self.conn.execute("SELECT v FROM meta WHERE k = 'active_board_id'").fetchone()
        if row:
            chk = self.conn.execute(
                "SELECT id FROM boards WHERE id = ? AND COALESCE(deleted, 0) = 0",
                (row["v"],),
            ).fetchone()
            if chk:
                return str(chk["id"])
        first = self.conn.execute(
            "SELECT id FROM boards WHERE COALESCE(deleted, 0) = 0 ORDER BY updated_at DESC LIMIT 1"
        ).fetchone()
        if first:
            bid = str(first["id"])
            self.set_active_board(bid)
            return bid
        return self.create_board("Diary Page 1", "diary", origin="gateway")

    def board_exists(self, board_id: str) -> bool:
        if not board_id:
            return False
        row = self.conn.execute(
            "SELECT 1 FROM boards WHERE id = ? AND COALESCE(deleted, 0) = 0",
            (board_id,),
        ).fetchone()
        return row is not None

    def get_board_origin(self, board_id: str) -> str:
        row = self.conn.execute("SELECT origin FROM boards WHERE id = ?", (board_id,)).fetchone()
        if not row:
            return "gateway"
        val = str(row["origin"] or "gateway").lower().strip()
        return "mobile" if val == "mobile" else "gateway"

    def get_board_version(self, board_id: str) -> int:
        row = self.conn.execute("SELECT version FROM boards WHERE id = ?", (board_id,)).fetchone()
        return int(row["version"] or 1) if row else 1

    def is_risky_offline_edit(self, role: str, board_id: str, mobile_peers_online: int) -> bool:
        origin = self.get_board_origin(board_id)
        return origin == "mobile" and role == "desktop" and mobile_peers_online <= 0

    def _compute_items_y_bounds(self, items: List[Dict[str, Any]]) -> Tuple[float, float]:
        min_y = float("inf")
        max_y = float("-inf")
        for it in items:
            itype = it.get("type")
            if itype == "stroke":
                for pt in it.get("points") or []:
                    if isinstance(pt, (list, tuple)) and len(pt) >= 2:
                        py = float(pt[1])
                        if py < min_y:
                            min_y = py
                        if py > max_y:
                            max_y = py
            elif itype == "shape":
                y1, y2 = float(it.get("y1", 0.0)), float(it.get("y2", 0.0))
                min_y = min(min_y, y1, y2)
                max_y = max(max_y, y1, y2)
            elif itype == "text":
                ty = float(it.get("y", 0.0))
                lines = str(it.get("text") or "").splitlines() or [""]
                fs = float(it.get("fontSize") or 20.0)
                eh = max(70.0 if it.get("sticky") else fs * 1.4, len(lines) * fs * 1.45 + 16.0)
                min_y = min(min_y, ty)
                max_y = max(max_y, ty + eh)
        return (min_y, max_y)

    def _shift_item_y(self, item: Dict[str, Any], dy: float) -> Dict[str, Any]:
        cp = json.loads(json.dumps(item))
        itype = cp.get("type")
        if itype == "stroke":
            pts = cp.get("points") or []
            cp["points"] = [[round(float(p[0]), 2), round(float(p[1]) + dy, 2)] for p in pts if isinstance(p, (list, tuple)) and len(p) >= 2]
        elif itype == "shape":
            cp["y1"] = round(float(cp.get("y1", 0.0)) + dy, 2)
            cp["y2"] = round(float(cp.get("y2", 0.0)) + dy, 2)
        elif itype == "text":
            cp["y"] = round(float(cp.get("y", 0.0)) + dy, 2)
        return cp

    def append_items_below_last_ink(
        self,
        base_items: List[Dict[str, Any]],
        incoming_items: List[Dict[str, Any]],
        divider_label: str,
        margin_left: float = 36.0,
    ) -> Tuple[List[Dict[str, Any]], int]:
        """Appends risky offline edits neatly below the board's lowest existing ink so nothing is lost."""
        existing_ids = {str(it.get("id") or "") for it in base_items}
        fresh = [it for it in incoming_items if isinstance(it, dict) and str(it.get("id") or "") not in existing_ids]
        if not fresh:
            return (list(base_items), 0)

        out = list(base_items)
        _, base_max_y = self._compute_items_y_bounds(base_items)
        inc_min_y, _ = self._compute_items_y_bounds(fresh)
        if not (base_max_y > float("-inf")):
            # Base board was blank — keep incoming items in place cleanly!
            out.extend(fresh)
            return (out, len(fresh))

        # Snap start cleanly to diary 36u rhythm, 3 lines below last ink, with visible divider note!
        divider_y = round(((base_max_y + 72.0) // 36.0) * 36.0, 2)
        target_y = divider_y + 44.0
        dy = (target_y - inc_min_y) if (inc_min_y < float("inf")) else 0.0
        out.append({
            "id": "div_" + secrets.token_hex(5),
            "type": "text",
            "text": divider_label,
            "x": round(margin_left + 8.0, 2),
            "y": divider_y,
            "color": "#B45309",
            "fontSize": 14,
            "sticky": False,
        })
        for it in fresh:
            out.append(self._shift_item_y(it, dy))
        return (out, len(fresh))

    def _get_offline_pending(self, board_id: str) -> List[Dict[str, Any]]:
        row = self.conn.execute("SELECT offline_pending_json FROM boards WHERE id = ?", (board_id,)).fetchone()
        if not row:
            return []
        try:
            data = json.loads(row["offline_pending_json"] or "[]")
            return data if isinstance(data, list) else []
        except Exception:
            return []

    def _save_offline_pending(self, board_id: str, items: List[Dict[str, Any]]) -> None:
        self.conn.execute(
            "UPDATE boards SET offline_pending_json = ? WHERE id = ?",
            (json.dumps(items, separators=(",", ":")), board_id),
        )
        self.conn.commit()

    def record_offline_pc_item(self, board_id: str, item: Dict[str, Any]) -> None:
        pend = self._get_offline_pending(board_id)
        iid = str(item.get("id") or "")
        pend = [p for p in pend if str(p.get("id") or "") != iid]
        pend.append(item)
        self._save_offline_pending(board_id, pend)

    def remove_offline_pc_items(self, board_id: str, ids: List[str]) -> None:
        id_set = set(str(x) for x in ids)
        pend = [p for p in self._get_offline_pending(board_id) if str(p.get("id") or "") not in id_set]
        self._save_offline_pending(board_id, pend)

    def merge_offline_mobile_edits(self, board_id: str, incoming_items: List[Dict[str, Any]], base_version: int = 0) -> Dict[str, Any]:
        """Merges offline Mobile edits made to a Gateway-origin board by appending below last ink."""
        self._load_board_into_cache(board_id)
        row = self.conn.execute("SELECT margin_left, version FROM boards WHERE id = ?", (board_id,)).fetchone()
        m_left = float(row["margin_left"]) if row and row["margin_left"] is not None else 36.0
        cur_ver = int(row["version"] or 1) if row else 1
        cur_items = self.items_cache.get(board_id, [])

        self._push_undo(board_id)
        # Always append below last ink when risky offline edits arrive (user explicitly requested!)
        merged, added_count = self.append_items_below_last_ink(
            cur_items,
            incoming_items,
            "--- Offline Mobile Edits (Merged on Sync) ---",
            margin_left=m_left,
        )
        if added_count > 0:
            self.items_cache[board_id] = merged
            ver = self._flush_board(board_id)
            return {"ok": True, "added": added_count, "version": ver}
        return {"ok": True, "added": 0, "version": cur_ver}

    def resolve_board_id(self, requested: Optional[str]) -> str:
        bid = str(requested or "").strip()
        if bid and self.board_exists(bid):
            self._load_board_into_cache(bid)
            return bid
        return self.active_board_id

    def set_active_board(self, board_id: str) -> None:
        self.active_board_id = board_id
        self.conn.execute(
            "INSERT INTO meta(k, v) VALUES('active_board_id', ?) "
            "ON CONFLICT(k) DO UPDATE SET v = excluded.v",
            (board_id,),
        )
        self.conn.commit()
        self._load_board_into_cache(board_id)

    def _load_board_into_cache(self, board_id: str) -> None:
        if board_id in self.items_cache:
            return
        row = self.conn.execute("SELECT * FROM boards WHERE id = ?", (board_id,)).fetchone()
        if not row:
            return
        try:
            items = json.loads(row["items_json"] or "[]")
            if not isinstance(items, list):
                items = []
        except Exception:
            items = []
        try:
            frame = json.loads(row["frame_json"] or "{}")
            if not isinstance(frame, dict) or "w" not in frame:
                frame = dict(DEFAULT_FRAME)
        except Exception:
            frame = dict(DEFAULT_FRAME)
        self.items_cache[board_id] = items
        self.frame_cache[board_id] = {
            "x": float(frame.get("x", DEFAULT_FRAME["x"])),
            "y": float(frame.get("y", DEFAULT_FRAME["y"])),
            "w": float(frame.get("w", DEFAULT_FRAME["w"])),
            "h": float(frame.get("h", DEFAULT_FRAME["h"])),
        }
        self.undo_stack.setdefault(board_id, [])
        self.redo_stack.setdefault(board_id, [])

    def _build_preview(self, board_id: str) -> Dict[str, Any]:
        cached = self.preview_cache.get(board_id)
        if cached is not None:
            return cached

        self._load_board_into_cache(board_id)
        items = self.items_cache.get(board_id, [])
        frame = self.frame_cache.get(board_id, dict(DEFAULT_FRAME))
        if not items:
            out = {"empty": True, "strokes": [], "shapes": [], "texts": []}
            self.preview_cache[board_id] = out
            return out

        min_x = float("inf")
        min_y = float("inf")
        max_x = float("-inf")
        max_y = float("-inf")

        for it in items:
            itype = it.get("type")
            if itype == "stroke":
                for pt in it.get("points") or []:
                    if isinstance(pt, (list, tuple)) and len(pt) >= 2:
                        px, py = float(pt[0]), float(pt[1])
                        if px < min_x:
                            min_x = px
                        if py < min_y:
                            min_y = py
                        if px > max_x:
                            max_x = px
                        if py > max_y:
                            max_y = py
            elif itype == "shape":
                for px, py in ((float(it.get("x1", 0)), float(it.get("y1", 0))), (float(it.get("x2", 0)), float(it.get("y2", 0)))):
                    if px < min_x:
                        min_x = px
                    if py < min_y:
                        min_y = py
                    if px > max_x:
                        max_x = px
                    if py > max_y:
                        max_y = py
            elif itype == "text":
                tx, ty = float(it.get("x", 0)), float(it.get("y", 0))
                if tx < min_x:
                    min_x = tx
                if ty < min_y:
                    min_y = ty
                if tx + 160 > max_x:
                    max_x = tx + 160
                if ty + 48 > max_y:
                    max_y = ty + 48

        if not (min_x < float("inf") and max_x > float("-inf")):
            min_x, min_y = frame["x"], frame["y"]
            max_x, max_y = frame["x"] + frame["w"], frame["y"] + frame["h"]

        pad = 24.0
        min_x -= pad
        min_y -= pad
        max_x += pad
        max_y += pad
        span_w = max(240.0, max_x - min_x)
        span_h = max(135.0, max_y - min_y)

        # Preserve aspect ratio inside a 16:9 normalized box [0..1] x [0..1]
        target_ratio = 16.0 / 9.0
        cur_ratio = span_w / span_h
        if cur_ratio > target_ratio:
            new_h = span_w / target_ratio
            min_y -= (new_h - span_h) * 0.5
            span_h = new_h
        else:
            new_w = span_h * target_ratio
            min_x -= (new_w - span_w) * 0.5
            span_w = new_w

        def nx(v: float) -> float:
            return round((v - min_x) / span_w, 3)

        def ny(v: float) -> float:
            return round((v - min_y) / span_h, 3)

        strokes_out: List[Dict[str, Any]] = []
        shapes_out: List[Dict[str, Any]] = []
        texts_out: List[Dict[str, Any]] = []

        # Sample evenly if there are many items so the entire board sketch stays recognizable
        max_strokes = 65
        stroke_items = [it for it in items if it.get("type") == "stroke"]
        step = max(1, len(stroke_items) // max_strokes) if len(stroke_items) > max_strokes else 1
        for it in stroke_items[::step][:max_strokes]:
            pts = it.get("points") or []
            if not pts:
                continue
            max_pts = 16
            if len(pts) <= max_pts:
                sampled = pts
            else:
                idxs = [int(i * (len(pts) - 1) / (max_pts - 1)) for i in range(max_pts)]
                sampled = [pts[i] for i in idxs]
            norm_pts = [
                [nx(float(p[0])), ny(float(p[1]))]
                for p in sampled
                if isinstance(p, (list, tuple)) and len(p) >= 2
            ]
            if norm_pts:
                strokes_out.append(
                    {
                        "c": str(it.get("color") or "#1B2432"),
                        "t": "h" if it.get("tool") == "highlighter" else "p",
                        "p": norm_pts,
                    }
                )

        for it in items:
            itype = it.get("type")
            if itype == "shape" and len(shapes_out) < 20:
                shapes_out.append(
                    {
                        "s": str(it.get("shape") or "rect"),
                        "c": str(it.get("color") or "#1B2432"),
                        "x1": nx(float(it.get("x1", 0))),
                        "y1": ny(float(it.get("y1", 0))),
                        "x2": nx(float(it.get("x2", 0))),
                        "y2": ny(float(it.get("y2", 0))),
                    }
                )
            elif itype == "text" and len(texts_out) < 12:
                texts_out.append(
                    {
                        "x": nx(float(it.get("x", 0))),
                        "y": ny(float(it.get("y", 0))),
                        "c": str(it.get("color") or "#1B2432"),
                        "st": bool(it.get("sticky", False)),
                        "tx": str(it.get("text") or "")[:28],
                    }
                )

        out = {
            "empty": False,
            "strokes": strokes_out,
            "shapes": shapes_out,
            "texts": texts_out,
        }
        self.preview_cache[board_id] = out
        return out

    def list_boards(self, include_preview: bool = True, include_deleted: bool = False) -> List[Dict[str, Any]]:
        where = "" if include_deleted else "WHERE COALESCE(deleted, 0) = 0"
        rows = self.conn.execute(
            f"SELECT id, title, paper_style, origin, owner_device_id, version, "
            f"margin_left, margin_right, deleted, created_at, updated_at "
            f"FROM boards {where} ORDER BY updated_at DESC"
        ).fetchall()
        out = []
        for r in rows:
            bid = str(r["id"])
            is_del = bool(int(r["deleted"] or 0))
            if not is_del:
                self._load_board_into_cache(bid)
            entry: Dict[str, Any] = {
                "id": bid,
                "title": str(r["title"]),
                "paper_style": str(r["paper_style"] or "diary"),
                "origin": "mobile" if str(r["origin"] or "").lower() == "mobile" else "gateway",
                "owner_device_id": str(r["owner_device_id"] or ""),
                "version": int(r["version"] or 1),
                "margin_left": float(r["margin_left"] if r["margin_left"] is not None else 36.0),
                "margin_right": float(r["margin_right"] if r["margin_right"] is not None else 924.0),
                "deleted": is_del,
                "item_count": 0 if is_del else len(self.items_cache.get(bid, [])),
                "created_at": str(r["created_at"]),
                "updated_at": str(r["updated_at"]),
            }
            if include_preview and not is_del:
                entry["preview"] = self._build_preview(bid)
            out.append(entry)
        return out

    def get_board_payload(self, board_id: str, include_deleted: bool = False) -> Optional[Dict[str, Any]]:
        where_extra = "" if include_deleted else "AND COALESCE(deleted, 0) = 0"
        row = self.conn.execute(
            f"SELECT id, title, paper_style, origin, owner_device_id, version, "
            f"margin_left, margin_right, deleted, created_at, updated_at "
            f"FROM boards WHERE id = ? {where_extra}",
            (board_id,),
        ).fetchone()
        if not row:
            return None
        self._load_board_into_cache(board_id)
        return {
            "id": str(row["id"]),
            "title": str(row["title"]),
            "paper_style": str(row["paper_style"] or "diary"),
            "origin": "mobile" if str(row["origin"] or "").lower() == "mobile" else "gateway",
            "owner_device_id": str(row["owner_device_id"] or ""),
            "version": int(row["version"] or 1),
            "margin_left": float(row["margin_left"] if row["margin_left"] is not None else 36.0),
            "margin_right": float(row["margin_right"] if row["margin_right"] is not None else 924.0),
            "deleted": bool(int(row["deleted"] or 0)),
            "items": self.items_cache.get(board_id, []),
            "frame": self.frame_cache.get(board_id, dict(DEFAULT_FRAME)),
            "created_at": str(row["created_at"]),
            "updated_at": str(row["updated_at"]),
        }

    def create_board(
        self,
        title: str,
        paper_style: str = "diary",
        origin: str = "gateway",
        owner_device_id: str = "",
        margin_left: Optional[float] = None,
        margin_right: Optional[float] = None,
        board_id: Optional[str] = None,
        set_active: bool = True,
    ) -> str:
        bid = str(board_id or "").strip() or ("brd_" + secrets.token_hex(6))
        now = self._now()
        clean_title = (title or "New Diary Page").strip()[:60] or "New Diary Page"
        style = paper_style if paper_style in ("diary", "grid", "blank") else "diary"
        norm_origin = "mobile" if str(origin).lower() == "mobile" else "gateway"
        # Origin-sized default red margins (if creator did not pass custom screen-edge values)
        if margin_left is None or margin_right is None or margin_right <= margin_left + 80.0:
            if norm_origin == "mobile":
                m_left, m_right = 24.0, 516.0
                init_frame = {"x": 0.0, "y": 48.0, "w": 540.0, "h": 304.0}
            else:
                m_left, m_right = 36.0, 924.0
                init_frame = dict(DEFAULT_FRAME)
        else:
            m_left = round(float(margin_left), 2)
            m_right = round(float(margin_right), 2)
            span = max(320.0, (m_right - m_left) + 48.0)
            init_frame = {
                "x": round(m_left - 24.0, 2),
                "y": 48.0,
                "w": round(span, 2),
                "h": round(span * 9.0 / 16.0, 2),
            }

        self.conn.execute(
            "INSERT OR REPLACE INTO boards "
            "(id, title, paper_style, items_json, frame_json, origin, owner_device_id, version, margin_left, margin_right, deleted, created_at, updated_at) "
            "VALUES (?, ?, ?, '[]', ?, ?, ?, 1, ?, ?, 0, ?, ?)",
            (
                bid,
                clean_title,
                style,
                json.dumps(init_frame, separators=(",", ":")),
                norm_origin,
                str(owner_device_id or ""),
                m_left,
                m_right,
                now,
                now,
            ),
        )
        self.conn.commit()
        self.items_cache[bid] = []
        self.frame_cache[bid] = dict(init_frame)
        self.preview_cache.pop(bid, None)
        self.undo_stack[bid] = []
        self.redo_stack[bid] = []
        if set_active:
            self.set_active_board(bid)
        return bid

    def upsert_synced_mobile_board(self, board: Dict[str, Any], owner_device_id: str = "") -> Dict[str, Any]:
        """Authoritative backup upsert for a mobile-origin board pushed from Phone."""
        bid = str(board.get("id") or "").strip()
        if not bid:
            return {"ok": False}
        title = (str(board.get("title") or "Mobile Diary")).strip()[:60] or "Mobile Diary"
        style = str(board.get("paper_style") or "diary")
        if style not in ("diary", "grid", "blank"):
            style = "diary"
        version = max(1, int(board.get("version") or 1))
        deleted = 1 if board.get("deleted") else 0
        m_left = round(float(board.get("margin_left", 24.0)), 2)
        m_right = round(float(board.get("margin_right", 516.0)), 2)
        if m_right <= m_left + 80.0:
            m_left, m_right = 24.0, 516.0
        items = board.get("items") if isinstance(board.get("items"), list) else []
        frame_raw = board.get("frame") if isinstance(board.get("frame"), dict) else {}
        frame = {
            "x": round(float(frame_raw.get("x", 0.0)), 2),
            "y": round(float(frame_raw.get("y", 48.0)), 2),
            "w": max(240.0, min(3200.0, round(float(frame_raw.get("w", 540.0)), 2))),
            "h": max(135.0, min(1800.0, round(float(frame_raw.get("h", 304.0)), 2))),
        }
        now = self._now()
        created_at = str(board.get("created_at") or now)
        updated_at = str(board.get("updated_at") or now)
        dev_id = str(board.get("owner_device_id") or owner_device_id or "")

        existing = self.conn.execute("SELECT version, origin, offline_pending_json FROM boards WHERE id = ?", (bid,)).fetchone()
        if existing and str(existing["origin"] or "gateway") == "gateway":
            # Never let a mobile push overwrite a gateway-origin board's ownership
            return {"ok": False, "reason": "origin_mismatch"}

        # If PC edited this mobile-origin board while Phone was offline, append those risky PC edits
        # cleanly BELOW Phone's last ink so zero work is lost and both devices converge!
        pc_offline_merged = 0
        if existing and not deleted:
            try:
                pc_pending = json.loads(existing["offline_pending_json"] or "[]")
                if isinstance(pc_pending, list) and pc_pending:
                    items, pc_offline_merged = self.append_items_below_last_ink(
                        items,
                        pc_pending,
                        "--- Offline PC Edits (Merged on Sync) ---",
                        margin_left=m_left,
                    )
                    version = max(version, int(existing["version"] or 1)) + 1
            except Exception:
                pass

        if existing and int(existing["version"] or 1) > version and not deleted and pc_offline_merged == 0:
            return {"ok": True, "skipped": True, "id": bid}

        self.conn.execute(
            "INSERT INTO boards "
            "(id, title, paper_style, items_json, frame_json, origin, owner_device_id, version, margin_left, margin_right, deleted, offline_pending_json, created_at, updated_at) "
            "VALUES (?, ?, ?, ?, ?, 'mobile', ?, ?, ?, ?, ?, '[]', ?, ?) "
            "ON CONFLICT(id) DO UPDATE SET "
            "title = excluded.title, "
            "paper_style = excluded.paper_style, "
            "items_json = excluded.items_json, "
            "frame_json = excluded.frame_json, "
            "owner_device_id = CASE WHEN excluded.owner_device_id != '' THEN excluded.owner_device_id ELSE boards.owner_device_id END, "
            "version = excluded.version, "
            "margin_left = excluded.margin_left, "
            "margin_right = excluded.margin_right, "
            "deleted = excluded.deleted, "
            "offline_pending_json = '[]', "
            "updated_at = excluded.updated_at",
            (
                bid,
                title,
                style,
                json.dumps(items, separators=(",", ":")),
                json.dumps(frame, separators=(",", ":")),
                dev_id,
                version,
                m_left,
                m_right,
                deleted,
                created_at,
                updated_at,
            ),
        )
        self.conn.commit()
        if deleted:
            self.items_cache.pop(bid, None)
            self.frame_cache.pop(bid, None)
            self.preview_cache.pop(bid, None)
            if self.active_board_id == bid:
                self.active_board_id = self._ensure_default_board()
        else:
            self.items_cache[bid] = items
            self.frame_cache[bid] = frame
            self.preview_cache.pop(bid, None)
        return {"ok": True, "id": bid, "version": version, "deleted": bool(deleted), "pc_offline_merged": pc_offline_merged}

    def rename_board(self, board_id: str, title: str) -> None:
        clean = (title or "").strip()[:60]
        if not clean:
            return
        self.conn.execute(
            "UPDATE boards SET title = ?, version = COALESCE(version, 1) + 1, updated_at = ? WHERE id = ?",
            (clean, self._now(), board_id),
        )
        self.conn.commit()

    def set_paper_style(self, board_id: str, style: str) -> str:
        s = style if style in ("diary", "grid", "blank") else "diary"
        self.conn.execute(
            "UPDATE boards SET paper_style = ?, version = COALESCE(version, 1) + 1, updated_at = ? WHERE id = ?",
            (s, self._now(), board_id),
        )
        self.conn.commit()
        return s

    def delete_board(self, board_id: str) -> str:
        # Soft-delete tombstone so reconnect sync cleanly deletes mirror copies without resurrecting!
        self.conn.execute(
            "UPDATE boards SET deleted = 1, items_json = '[]', version = COALESCE(version, 1) + 1, updated_at = ? WHERE id = ?",
            (self._now(), board_id),
        )
        self.conn.commit()
        self.items_cache.pop(board_id, None)
        self.frame_cache.pop(board_id, None)
        self.preview_cache.pop(board_id, None)
        self.undo_stack.pop(board_id, None)
        self.redo_stack.pop(board_id, None)
        if self.active_board_id == board_id:
            self.active_board_id = self._ensure_default_board()
        return self.active_board_id

    def list_reviews(self, limit: int = 120) -> Dict[str, Any]:
        lim = max(1, min(300, int(limit)))
        rows = self.conn.execute(
            "SELECT id, device_id, device_name, rating, topic, message, app_version, created_at, synced_at "
            "FROM app_reviews ORDER BY created_at DESC LIMIT ?",
            (lim,),
        ).fetchall()
        summary = self.conn.execute(
            "SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating FROM app_reviews"
        ).fetchone()
        return {
            "total": int(summary["total"] or 0) if summary else 0,
            "avg_rating": round(float(summary["avg_rating"] or 0.0), 2) if summary else 0.0,
            "reviews": [dict(r) for r in rows],
        }

    def _push_undo(self, board_id: str) -> None:
        self._load_board_into_cache(board_id)
        snap = json.loads(json.dumps(self.items_cache[board_id]))
        stack = self.undo_stack.setdefault(board_id, [])
        stack.append(snap)
        if len(stack) > 45:
            stack.pop(0)
        self.redo_stack[board_id] = []

    def _flush_board(self, board_id: str) -> int:
        self.preview_cache.pop(board_id, None)
        items = self.items_cache.get(board_id, [])
        frame = self.frame_cache.get(board_id, dict(DEFAULT_FRAME))
        self.conn.execute(
            "UPDATE boards SET items_json = ?, frame_json = ?, version = COALESCE(version, 1) + 1, updated_at = ? WHERE id = ?",
            (
                json.dumps(items, separators=(",", ":")),
                json.dumps(frame, separators=(",", ":")),
                self._now(),
                board_id,
            ),
        )
        self.conn.commit()
        return self.get_board_version(board_id)

    def set_frame(self, board_id: str, frame: Dict[str, Any]) -> Dict[str, float]:
        self._load_board_into_cache(board_id)
        cur = self.frame_cache[board_id]
        nxt = {
            "x": round(float(frame.get("x", cur["x"])), 2),
            "y": round(float(frame.get("y", cur["y"])), 2),
            "w": max(240.0, min(3200.0, round(float(frame.get("w", cur["w"])), 2))),
            "h": max(135.0, min(1800.0, round(float(frame.get("h", cur["h"])), 2))),
        }
        self.frame_cache[board_id] = nxt
        self._flush_board(board_id)
        return nxt

    def add_item(self, board_id: str, item: Dict[str, Any]) -> None:
        self._load_board_into_cache(board_id)
        self._push_undo(board_id)
        iid = str(item.get("id") or ("it_" + secrets.token_hex(5)))
        item["id"] = iid
        items = self.items_cache[board_id]
        for idx, existing in enumerate(items):
            if existing.get("id") == iid:
                items[idx] = item
                self._flush_board(board_id)
                return
        items.append(item)
        self._flush_board(board_id)

    def update_item(self, board_id: str, item: Dict[str, Any]) -> bool:
        self._load_board_into_cache(board_id)
        iid = str(item.get("id") or "")
        if not iid:
            return False
        items = self.items_cache[board_id]
        for idx, existing in enumerate(items):
            if existing.get("id") == iid:
                self._push_undo(board_id)
                items[idx] = item
                self._flush_board(board_id)
                return True
        return False

    def delete_items(self, board_id: str, ids: List[str]) -> List[str]:
        self._load_board_into_cache(board_id)
        id_set = set(str(x) for x in ids if x)
        if not id_set:
            return []
        before = self.items_cache[board_id]
        removed = [str(it.get("id")) for it in before if str(it.get("id")) in id_set]
        if not removed:
            return []
        self._push_undo(board_id)
        self.items_cache[board_id] = [it for it in before if str(it.get("id")) not in id_set]
        self._flush_board(board_id)
        return removed

    def clear_board(self, board_id: str) -> None:
        self._load_board_into_cache(board_id)
        if not self.items_cache[board_id]:
            return
        self._push_undo(board_id)
        self.items_cache[board_id] = []
        self._flush_board(board_id)

    def undo(self, board_id: str) -> Optional[List[Dict[str, Any]]]:
        self._load_board_into_cache(board_id)
        stack = self.undo_stack.get(board_id, [])
        if not stack:
            return None
        cur_snap = json.loads(json.dumps(self.items_cache[board_id]))
        self.redo_stack.setdefault(board_id, []).append(cur_snap)
        self.items_cache[board_id] = stack.pop()
        self._flush_board(board_id)
        return self.items_cache[board_id]

    def redo(self, board_id: str) -> Optional[List[Dict[str, Any]]]:
        self._load_board_into_cache(board_id)
        stack = self.redo_stack.get(board_id, [])
        if not stack:
            return None
        cur_snap = json.loads(json.dumps(self.items_cache[board_id]))
        self.undo_stack.setdefault(board_id, []).append(cur_snap)
        self.items_cache[board_id] = stack.pop()
        self._flush_board(board_id)
        return self.items_cache[board_id]


store = BoardStore(DB_PATH)
CLIENTS: Dict[Any, Dict[str, Any]] = {}  # ws -> {"role", "device", "ip", "connected_at"}


def peer_counts() -> Dict[str, Any]:
    desktop = 0
    mobile = 0
    mobile_devices: List[str] = []
    for meta in CLIENTS.values():
        if meta.get("role") == "mobile":
            mobile += 1
            dev = str(meta.get("device") or "").strip()
            if dev:
                mobile_devices.append(dev)
        else:
            desktop += 1
    return {
        "desktop": desktop,
        "mobile": mobile,
        "mobile_devices": mobile_devices[:6],
        "total": desktop + mobile,
    }


async def broadcast(payload: Dict[str, Any], exclude: Optional[Any] = None) -> None:
    if not CLIENTS:
        return
    raw = json.dumps(payload, separators=(",", ":"))
    targets = [ws for ws in list(CLIENTS.keys()) if ws is not exclude]
    if not targets:
        return
    await asyncio.gather(*(ws.send(raw) for ws in targets), return_exceptions=True)


async def send_one(ws: Any, payload: Dict[str, Any]) -> None:
    try:
        await ws.send(json.dumps(payload, separators=(",", ":")))
    except Exception:
        pass


class MBoardDiscoveryProtocol(asyncio.DatagramProtocol):
    """Embedded UDP :45459 LAN radar responder for instant zero-config mBoard APK discovery."""

    def __init__(self) -> None:
        self.transport: Optional[asyncio.DatagramTransport] = None

    def connection_made(self, transport: asyncio.BaseTransport) -> None:
        self.transport = transport  # type: ignore[assignment]

    def datagram_received(self, data: bytes, addr: Tuple[str, int]) -> None:
        if not self.transport:
            return
        try:
            msg = data.decode("utf-8", errors="ignore").strip()
            if not msg.startswith("MBOARD_DISCOVER"):
                return
            net = detect_network_info()
            reply = json.dumps(
                {
                    "ok": True,
                    "service": "MBOARD_RELAY_V1",
                    "lan_ip": net["lan_ip"],
                    "ws_port": PORT,
                    "http_port": 80,
                    "hostname": net["hostname"],
                    "wifi_ssid": net["ssid"],
                    "active_board_id": store.active_board_id,
                    "boards_count": len(store.list_boards(include_preview=False)),
                    "peers": peer_counts(),
                    "timestamp": int(time.time()),
                },
                separators=(",", ":"),
            ).encode("utf-8")
            self.transport.sendto(reply, addr)
        except Exception:
            pass


async def start_udp_discovery_beacon() -> Optional[asyncio.DatagramTransport]:
    loop = asyncio.get_running_loop()
    sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    try:
        sock.setsockopt(socket.SOL_SOCKET, socket.SO_BROADCAST, 1)
    except OSError:
        pass
    try:
        sock.bind((HOST, UDP_DISCOVERY_PORT))
        transport, _ = await loop.create_datagram_endpoint(MBoardDiscoveryProtocol, sock=sock)
        return transport
    except OSError as exc:
        try:
            sock.close()
        except OSError:
            pass
        print(f"[mboard] UDP discovery beacon :{UDP_DISCOVERY_PORT} skipped: {exc}", flush=True)
        return None


async def process_http_request(path: str, request_headers: Any):
    """Allow instant HTTP health checks, board listings, reviews & vector PDF export on :8790."""
    parsed = urlparse(path or "/")
    clean_path = parsed.path or "/"
    qs = parse_qs(parsed.query)
    cors_headers = [
        ("Content-Type", "application/json; charset=utf-8"),
        ("Access-Control-Allow-Origin", "*"),
        ("Cache-Control", "no-store"),
    ]
    if clean_path == "/health":
        net = detect_network_info()
        body = json.dumps(
            {
                "ok": True,
                "service": "mboard-ws-relay",
                "version": 4,
                "port": PORT,
                "udp_port": UDP_DISCOVERY_PORT,
                "lan_ip": net["lan_ip"],
                "wifi_ssid": net["ssid"],
                "hostname": net["hostname"],
                "active_board_id": store.active_board_id,
                "peers": peer_counts(),
                "boards_count": len(store.list_boards(include_preview=False)),
                "uptime_sec": int(time.time() - START_TS),
            },
            separators=(",", ":"),
        ).encode("utf-8")
        return (http.HTTPStatus.OK, cors_headers, body)

    if clean_path == "/boards":
        net = detect_network_info()
        body = json.dumps(
            {
                "ok": True,
                "lan_ip": net["lan_ip"],
                "wifi_ssid": net["ssid"],
                "active_board_id": store.active_board_id,
                "peers": peer_counts(),
                "boards": store.list_boards(include_preview=True),
            },
            separators=(",", ":"),
        ).encode("utf-8")
        return (http.HTTPStatus.OK, cors_headers, body)

    if clean_path == "/reviews":
        body = json.dumps(
            {"ok": True, **store.list_reviews(150)},
            separators=(",", ":"),
        ).encode("utf-8")
        return (http.HTTPStatus.OK, cors_headers, body)

    if clean_path == "/export_pdf":
        req_id = (qs.get("board_id") or [""])[0].strip() or store.active_board_id
        board = store.get_board_payload(req_id)
        if not board:
            return (http.HTTPStatus.NOT_FOUND, cors_headers, b'{"ok":false,"error":"Board not found"}')
        pdf_bytes, _page_count = generate_mboard_pdf(board)
        fname = safe_pdf_filename(str(board.get("title") or "mBoard_Diary"))
        pdf_headers = [
            ("Content-Type", "application/pdf"),
            ("Content-Disposition", f'attachment; filename="{fname}"'),
            ("Content-Length", str(len(pdf_bytes))),
            ("Access-Control-Allow-Origin", "*"),
            ("Cache-Control", "no-store"),
        ]
        return (http.HTTPStatus.OK, pdf_headers, pdf_bytes)

    return None


async def handle_client(ws: Any, path: str = "/") -> None:
    # Disable Nagle's algorithm for true ~2-5ms LAN ink delivery
    remote_ip = ""
    try:
        sock = ws.transport.get_extra_info("socket")
        if sock is not None:
            sock.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
        peer = ws.remote_address
        if isinstance(peer, (tuple, list)) and peer:
            remote_ip = str(peer[0])
    except Exception:
        pass

    CLIENTS[ws] = {
        "role": "desktop",
        "device": "",
        "device_id": "",
        "board_id": store.active_board_id,
        "ip": remote_ip,
        "connected_at": time.time(),
    }

    async def check_risky_edit(bid: str) -> bool:
        """Non-blocking conflict detector: NEVER locks out the user; warns & tracks offline PC edits."""
        role = CLIENTS.get(ws, {}).get("role", "desktop")
        pc = peer_counts()
        return store.is_risky_offline_edit(role, bid, pc["mobile"])

    try:
        async for raw_msg in ws:
            try:
                msg = json.loads(raw_msg)
                if not isinstance(msg, dict):
                    continue
            except Exception:
                continue

            mtype = msg.get("t")

            # Fast path 1: Ping / Pong latency meter & watchdog
            if mtype == "ping":
                await send_one(ws, {"t": "pong", "ts": msg.get("ts", 0)})
                continue

            # Fast path 2: Live stroke start / delta points / cursor (zero disk I/O!)
            if mtype == "s0":
                sid = str(msg.get("id") or ("st_" + secrets.token_hex(5)))
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                x = round(float(msg.get("x", 0.0)), 2)
                y = round(float(msg.get("y", 0.0)), 2)
                stroke_obj = {
                    "id": sid,
                    "type": "stroke",
                    "tool": str(msg.get("tool") or "pen"),
                    "color": str(msg.get("color") or "#1B2432"),
                    "width": round(float(msg.get("width", 2.8)), 2),
                    "points": [[x, y]],
                    "_board_id": bid,
                    "_owner_ws": ws,
                }
                store.live_strokes[sid] = stroke_obj
                await broadcast(
                    {
                        "t": "s0",
                        "board_id": bid,
                        "id": sid,
                        "tool": stroke_obj["tool"],
                        "color": stroke_obj["color"],
                        "width": stroke_obj["width"],
                        "x": x,
                        "y": y,
                    },
                    exclude=ws,
                )
                continue

            if mtype == "sp":
                sid = str(msg.get("id") or "")
                pts_raw = msg.get("pts")
                if not sid or not isinstance(pts_raw, list) or not pts_raw:
                    continue
                pts = []
                for p in pts_raw:
                    if isinstance(p, (list, tuple)) and len(p) >= 2:
                        pts.append([round(float(p[0]), 2), round(float(p[1]), 2)])
                if not pts:
                    continue
                live = store.live_strokes.get(sid)
                bid = str(live.get("_board_id", store.active_board_id)) if live is not None else store.active_board_id
                if live is not None:
                    live["points"].extend(pts)
                await broadcast({"t": "sp", "board_id": bid, "id": sid, "pts": pts}, exclude=ws)
                continue

            if mtype == "s1":
                sid = str(msg.get("id") or "")
                live = store.live_strokes.pop(sid, None)
                if live is not None:
                    bid = str(live.pop("_board_id", store.active_board_id))
                    live.pop("_owner_ws", None)
                    risky = await check_risky_edit(bid)
                    if len(live["points"]) == 1:
                        p0 = live["points"][0]
                        live["points"].append([round(p0[0] + 0.5, 2), round(p0[1] + 0.5, 2)])
                    store.add_item(bid, live)
                    if risky:
                        store.record_offline_pc_item(bid, live)
                    ver = store.get_board_version(bid)
                    await broadcast({"t": "s1", "board_id": bid, "version": ver, "item": live}, exclude=ws)
                    await send_one(ws, {"t": "s1_ack", "board_id": bid, "id": sid, "version": ver})
                continue

            if mtype == "cur":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                await broadcast(
                    {
                        "t": "cur",
                        "board_id": bid,
                        "x": round(float(msg.get("x", 0.0)), 2),
                        "y": round(float(msg.get("y", 0.0)), 2),
                        "down": bool(msg.get("down", False)),
                        "color": str(msg.get("color") or "#1B2432"),
                        "role": CLIENTS.get(ws, {}).get("role", "mobile"),
                    },
                    exclude=ws,
                )
                continue

            # Hello & full initial state sync
            if mtype == "hello":
                role = "mobile" if msg.get("role") == "mobile" else "desktop"
                device = str(msg.get("device") or "").strip()[:48]
                device_id = str(msg.get("device_id") or "").strip()[:64]
                CLIENTS[ws]["role"] = role
                CLIENTS[ws]["device"] = device
                CLIENTS[ws]["device_id"] = device_id
                req_bid = str(msg.get("board_id") or "").strip()
                bid = store.resolve_board_id(req_bid) if req_bid else store.active_board_id
                CLIENTS[ws]["board_id"] = bid
                board = store.get_board_payload(bid)
                net = detect_network_info()
                await send_one(
                    ws,
                    {
                        "t": "sync_state",
                        "active_board_id": bid,
                        "boards": store.list_boards(include_preview=True),
                        "board": board,
                        "peers": peer_counts(),
                        "net": net,
                    },
                )
                await broadcast({"t": "peers", "peers": peer_counts()}, exclude=ws)
                continue

            # Distributed Origin-Owned Sync Manifest Handshake (Mobile <-> Gateway)
            if mtype == "sync_manifest":
                dev_id = str(msg.get("device_id") or CLIENTS[ws].get("device_id") or "").strip()
                if dev_id:
                    CLIENTS[ws]["device_id"] = dev_id
                mobile_list = msg.get("boards") if isinstance(msg.get("boards"), list) else []
                mob_map: Dict[str, Dict[str, Any]] = {}
                for mb in mobile_list:
                    if isinstance(mb, dict) and mb.get("id"):
                        mob_map[str(mb["id"])] = mb

                gw_all = {b["id"]: b for b in store.list_boards(include_preview=False, include_deleted=True)}
                need_from_mobile: List[str] = []
                push_to_mobile: List[Dict[str, Any]] = []
                tombstones: List[Dict[str, Any]] = []

                # 1. Inspect every board Mobile knows about
                for bid, mb in mob_map.items():
                    m_origin = "mobile" if str(mb.get("origin") or "").lower() == "mobile" else "gateway"
                    m_ver = int(mb.get("version") or 1)
                    m_del = bool(mb.get("deleted", False))
                    gw = gw_all.get(bid)

                    if m_origin == "mobile":
                        if m_del:
                            # Propagate mobile deletion tombstone to Gateway
                            if gw and not gw.get("deleted"):
                                store.upsert_synced_mobile_board(
                                    {"id": bid, "version": max(m_ver, int(gw.get("version") or 1) + 1), "deleted": True},
                                    owner_device_id=dev_id,
                                )
                        elif gw is None or m_ver > int(gw.get("version") or 0):
                            need_from_mobile.append(bid)
                        elif int(gw.get("version") or 0) > m_ver:
                            # Gateway has a newer backup (e.g. edited while connected earlier)
                            full = store.get_board_payload(bid)
                            if full:
                                push_to_mobile.append(full)
                    else:
                        # Gateway-origin board: Gateway is authoritative
                        if gw is None or gw.get("deleted"):
                            tombstones.append({"id": bid, "origin": "gateway", "deleted": True})
                        elif int(gw.get("version") or 1) > m_ver:
                            full = store.get_board_payload(bid)
                            if full:
                                push_to_mobile.append(full)

                # 2. Inspect boards on Gateway that Mobile does NOT have yet
                for bid, gw in gw_all.items():
                    if bid in mob_map:
                        continue
                    if gw.get("deleted"):
                        continue
                    full = store.get_board_payload(bid)
                    if full:
                        push_to_mobile.append(full)

                await send_one(
                    ws,
                    {
                        "t": "sync_plan",
                        "need_from_mobile": need_from_mobile,
                        "push_to_mobile": push_to_mobile,
                        "tombstones": tombstones,
                        "boards": store.list_boards(include_preview=True),
                        "peers": peer_counts(),
                    },
                )
                await broadcast(
                    {
                        "t": "boards_list",
                        "active_board_id": store.active_board_id,
                        "boards": store.list_boards(include_preview=True),
                        "peers": peer_counts(),
                    },
                    exclude=ws,
                )
                continue

            # Mobile pushes full authoritative backup of a mobile-origin board to Gateway
            if mtype == "board_push":
                board_obj = msg.get("board")
                if isinstance(board_obj, dict) and board_obj.get("id"):
                    dev_id = str(msg.get("device_id") or CLIENTS[ws].get("device_id") or "")
                    res = store.upsert_synced_mobile_board(board_obj, owner_device_id=dev_id)
                    if res.get("ok"):
                        bid = str(board_obj["id"])
                        full = store.get_board_payload(bid)
                        await send_one(
                            ws,
                            {
                                "t": "board_push_ack",
                                "id": bid,
                                "version": res.get("version", 1),
                                "pc_offline_merged": int(res.get("pc_offline_merged", 0)),
                            },
                        )
                        await broadcast(
                            {
                                "t": "boards_list",
                                "active_board_id": store.active_board_id,
                                "boards": store.list_boards(include_preview=True),
                                "peers": peer_counts(),
                            },
                            exclude=ws,
                        )
                        if full:
                            # If risky PC offline edits were appended below Phone's last ink, broadcast merged board to BOTH!
                            if int(res.get("pc_offline_merged", 0)) > 0:
                                await broadcast({"t": "board_synced", "board": full, "offline_merged": True})
                            else:
                                await broadcast({"t": "board_synced", "board": full}, exclude=ws)
                continue

            # Offline Append-Below-Last-Ink Merge (Mobile edited a Gateway-origin board while disconnected!)
            if mtype == "offline_append_merge":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                incoming_items = msg.get("items") if isinstance(msg.get("items"), list) else []
                base_ver = int(msg.get("base_version") or 0)
                mres = store.merge_offline_mobile_edits(bid, incoming_items, base_version=base_ver)
                full = store.get_board_payload(bid)
                if full:
                    await broadcast({"t": "board_synced", "board": full, "offline_merged": mres.get("added", 0) > 0})
                continue

            # Deferred Batch Sync (High-performance default mode: flushes queued strokes/deletes/frame in 1 atomic burst!)
            if mtype == "deferred_batch":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                risky = await check_risky_edit(bid)
                added = msg.get("added") if isinstance(msg.get("added"), list) else []
                deleted_ids = msg.get("deleted") if isinstance(msg.get("deleted"), list) else []
                frame_in = msg.get("frame") if isinstance(msg.get("frame"), dict) else None
                changed = False
                if added:
                    store._load_board_into_cache(bid)
                    store._push_undo(bid)
                    existing_map = {str(x.get("id") or ""): i for i, x in enumerate(store.items_cache[bid])}
                    for it in added:
                        if not isinstance(it, dict):
                            continue
                        iid = str(it.get("id") or ("it_" + secrets.token_hex(5)))
                        it["id"] = iid
                        if iid in existing_map:
                            store.items_cache[bid][existing_map[iid]] = it
                        else:
                            existing_map[iid] = len(store.items_cache[bid])
                            store.items_cache[bid].append(it)
                        if risky:
                            store.record_offline_pc_item(bid, it)
                    changed = True
                if deleted_ids:
                    rm_set = set(str(x) for x in deleted_ids if x)
                    if rm_set:
                        store._load_board_into_cache(bid)
                        if not changed:
                            store._push_undo(bid)
                        store.items_cache[bid] = [x for x in store.items_cache[bid] if str(x.get("id") or "") not in rm_set]
                        if risky:
                            store.remove_offline_pc_items(bid, list(rm_set))
                        changed = True
                if frame_in is not None:
                    store.set_frame(bid, frame_in)
                    await broadcast({"t": "frame", "board_id": bid, "frame": store.frame_cache[bid]}, exclude=ws)
                if changed:
                    ver = store._flush_board(bid)
                    await send_one(ws, {"t": "batch_ack", "board_id": bid, "version": ver, "added": len(added), "deleted": len(deleted_ids)})
                    await broadcast(
                        {"t": "replace_items", "board_id": bid, "version": ver, "items": store.items_cache[bid]},
                        exclude=ws,
                    )
                continue

            # Explicit client-provided items replace (reliable Undo/Redo fallback after relay restart!)
            if mtype == "replace_items_local":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                new_items = msg.get("items")
                if isinstance(new_items, list):
                    store._load_board_into_cache(bid)
                    store._push_undo(bid)
                    store.items_cache[bid] = [x for x in new_items if isinstance(x, dict)]
                    ver = store._flush_board(bid)
                    await broadcast({"t": "replace_items", "board_id": bid, "version": ver, "items": store.items_cache[bid]}, exclude=ws)
                    await send_one(ws, {"t": "batch_ack", "board_id": bid, "version": ver})
                continue

            # Explicit fresh boards list
            if mtype == "list_boards":
                await send_one(
                    ws,
                    {
                        "t": "boards_list",
                        "active_board_id": store.active_board_id,
                        "boards": store.list_boards(include_preview=True),
                        "peers": peer_counts(),
                    },
                )
                continue

            # Add completed item (shape, text, sticky, or offline pushed stroke)
            if mtype == "add":
                item = msg.get("item")
                if isinstance(item, dict):
                    bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                    risky = await check_risky_edit(bid)
                    store.add_item(bid, item)
                    if risky:
                        store.record_offline_pc_item(bid, item)
                    ver = store.get_board_version(bid)
                    await broadcast({"t": "add", "board_id": bid, "version": ver, "item": item}, exclude=ws)
                continue

            # Batch push
            if mtype == "add_batch":
                items = msg.get("items")
                if isinstance(items, list) and items:
                    bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                    risky = await check_risky_edit(bid)
                    for it in items:
                        if isinstance(it, dict):
                            store.add_item(bid, it)
                            if risky:
                                store.record_offline_pc_item(bid, it)
                    board = store.get_board_payload(bid)
                    if board:
                        await broadcast({"t": "replace_items", "board_id": bid, "version": board["version"], "items": board["items"]})
                continue

            if mtype == "upd":
                item = msg.get("item")
                if isinstance(item, dict):
                    bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                    risky = await check_risky_edit(bid)
                    if store.update_item(bid, item):
                        if risky:
                            store.record_offline_pc_item(bid, item)
                        ver = store.get_board_version(bid)
                        await broadcast({"t": "upd", "board_id": bid, "version": ver, "item": item}, exclude=ws)
                continue

            if mtype == "del":
                ids = msg.get("ids")
                if isinstance(ids, list) and ids:
                    bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                    risky = await check_risky_edit(bid)
                    removed = store.delete_items(bid, ids)
                    if removed:
                        if risky:
                            store.remove_offline_pc_items(bid, removed)
                        ver = store.get_board_version(bid)
                        await broadcast({"t": "del", "board_id": bid, "version": ver, "ids": removed}, exclude=ws)
                continue

            if mtype == "clear":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                store.clear_board(bid)
                ver = store.get_board_version(bid)
                await broadcast({"t": "replace_items", "board_id": bid, "version": ver, "items": []})
                continue

            if mtype == "undo":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                items = store.undo(bid)
                if items is not None:
                    ver = store.get_board_version(bid)
                    await broadcast({"t": "replace_items", "board_id": bid, "version": ver, "items": items})
                else:
                    await send_one(ws, {"t": "undo_empty", "board_id": bid})
                continue

            if mtype == "redo":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                items = store.redo(bid)
                if items is not None:
                    ver = store.get_board_version(bid)
                    await broadcast({"t": "replace_items", "board_id": bid, "version": ver, "items": items})
                else:
                    await send_one(ws, {"t": "redo_empty", "board_id": bid})
                continue

            if mtype == "frame":
                frame = msg.get("frame")
                if isinstance(frame, dict):
                    bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                    nxt = store.set_frame(bid, frame)
                    await broadcast({"t": "frame", "board_id": bid, "frame": nxt}, exclude=ws)
                continue

            if mtype == "paper_style":
                bid = store.resolve_board_id(msg.get("board_id") or CLIENTS[ws].get("board_id"))
                s = store.set_paper_style(bid, str(msg.get("style") or "diary"))
                ver = store.get_board_version(bid)
                await broadcast({"t": "paper_style", "board_id": bid, "version": ver, "style": s})
                continue

            # Independent per-client board switch (does NOT forcibly yank the other device!)
            if mtype == "board_switch":
                target = str(msg.get("board_id") or "")
                board = store.get_board_payload(target) if target else None
                if board is not None:
                    CLIENTS[ws]["board_id"] = target
                    if CLIENTS[ws].get("role") == "desktop":
                        store.set_active_board(target)
                    await send_one(
                        ws,
                        {
                            "t": "sync_state",
                            "active_board_id": target,
                            "boards": store.list_boards(include_preview=True),
                            "board": board,
                            "peers": peer_counts(),
                        },
                    )
                continue

            if mtype == "board_create":
                role = CLIENTS.get(ws, {}).get("role", "desktop")
                title = str(msg.get("title") or "New Diary Page")
                style = str(msg.get("paper_style") or "diary")
                origin = str(msg.get("origin") or ("mobile" if role == "mobile" else "gateway")).lower()
                dev_id = str(msg.get("owner_device_id") or CLIENTS[ws].get("device_id") or "")
                req_id = str(msg.get("board_id") or "").strip() or None
                ml = float(msg["margin_left"]) if msg.get("margin_left") is not None else None
                mr = float(msg["margin_right"]) if msg.get("margin_right") is not None else None
                bid = store.create_board(
                    title,
                    style,
                    origin=origin,
                    owner_device_id=dev_id,
                    margin_left=ml,
                    margin_right=mr,
                    board_id=req_id,
                    set_active=(role == "desktop"),
                )
                CLIENTS[ws]["board_id"] = bid
                board = store.get_board_payload(bid)
                # Creator receives immediate sync_state to open the board; peers get updated boards_list
                await send_one(
                    ws,
                    {
                        "t": "sync_state",
                        "active_board_id": bid,
                        "boards": store.list_boards(include_preview=True),
                        "board": board,
                        "peers": peer_counts(),
                    },
                )
                await broadcast(
                    {
                        "t": "boards_list",
                        "active_board_id": store.active_board_id,
                        "boards": store.list_boards(include_preview=True),
                        "peers": peer_counts(),
                    },
                    exclude=ws,
                )
                if board:
                    await broadcast({"t": "board_synced", "board": board}, exclude=ws)
                continue

            if mtype == "board_rename":
                bid = str(msg.get("board_id") or CLIENTS[ws].get("board_id") or store.active_board_id)
                store.rename_board(bid, str(msg.get("title") or ""))
                await broadcast(
                    {
                        "t": "boards_list",
                        "active_board_id": store.active_board_id,
                        "boards": store.list_boards(include_preview=True),
                        "peers": peer_counts(),
                    }
                )
                continue

            if mtype == "board_delete":
                bid = str(msg.get("board_id") or "")
                if bid:
                    new_active = store.delete_board(bid)
                    await broadcast(
                        {
                            "t": "board_deleted",
                            "board_id": bid,
                            "active_board_id": new_active,
                            "boards": store.list_boards(include_preview=True),
                            "peers": peer_counts(),
                        }
                    )
                continue
    except websockets.exceptions.ConnectionClosed:
        pass
    finally:
        # Clean up any orphaned mid-stroke live_strokes owned by the disconnecting client!
        aborted_by_board: Dict[str, List[str]] = {}
        for sid, st in list(store.live_strokes.items()):
            if st.get("_owner_ws") is ws:
                bid = str(st.get("_board_id") or store.active_board_id)
                aborted_by_board.setdefault(bid, []).append(sid)
                store.live_strokes.pop(sid, None)
        CLIENTS.pop(ws, None)
        for bid, sids in aborted_by_board.items():
            await broadcast({"t": "s_abort", "board_id": bid, "ids": sids})
        await broadcast({"t": "peers", "peers": peer_counts()})


async def main() -> None:
    stop_event = asyncio.Event()
    loop = asyncio.get_running_loop()
    for sig in (signal.SIGINT, signal.SIGTERM):
        try:
            loop.add_signal_handler(sig, stop_event.set)
        except NotImplementedError:
            pass

    udp_transport = await start_udp_discovery_beacon()
    try:
        async with websockets.serve(
            handle_client,
            HOST,
            PORT,
            reuse_address=True,
            compression=None,  # Zero zlib latency overhead on tiny live stroke frames
            ping_interval=15,
            ping_timeout=15,
            max_size=4 * 1024 * 1024,
            process_request=process_http_request,
        ):
            print(f"[mboard] ws_relay v4 listening on ws://{HOST}:{PORT} + udp :{UDP_DISCOVERY_PORT}", flush=True)
            await stop_event.wait()
    except OSError as exc:
        if exc.errno == errno.EADDRINUSE:
            print(f"[mboard] Port {PORT} already bound; exiting duplicate instance.", flush=True)
            return
        raise
    finally:
        if udp_transport is not None:
            udp_transport.close()


if __name__ == "__main__":
    try:
        asyncio.run(main())
    except KeyboardInterrupt:
        sys.exit(0)
