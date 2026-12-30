# mBoard — Real-Time Local Whiteboard & Wireless Slate Server

Zero-latency collaborative whiteboard and diary canvas server running on **Mphatic Gateway**, syncing live ink strokes between desktop browsers and the native [mboard-flutter](https://github.com/theteqmaster-cyber/mboard-flutter) Android slate over local Wi-Fi.

## Architecture
- **WebSocket Stroke Relay (`ws_relay.py`, `relay_lib.php`)** — Broadcasts low-latency freehand strokes and board state updates across connected LAN clients.
- **Board API & Web Studio (`index.php`, `api.php`, `mobile_api.php`, `download_apk.php`)** — Manages notebooks, pages, QR pairing, and companion APK delivery.
- **PDF Notebook Export (`export_pdf.php`, `pdf_export.py`)** — Converts multi-page handwritten boards into clean portable PDF documents.

---

*Built by **Mphathisi Ndlovu** (`Teqmaster` / `Mphatic`) under **M.P.A.S** · [mphathisi.com](https://mphathisi.com) · [iDevMight29K](https://idevmight29k.vercel.app) · [@theteqmaster-cyber](https://github.com/theteqmaster-cyber)*
