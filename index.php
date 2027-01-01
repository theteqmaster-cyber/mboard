<?php
require_once('/var/www/html/ci_guard.php');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>mBoard — Diary Whiteboard &amp; Mobile Slate</title>
<style>
  :root {
    --paper: #FAF6EE;
    --paper-soft: #FFFDF8;
    --paper-edge: #EFE7D8;
    --paper-deep: #F3ECE0;
    --ink: #1B2432;
    --ink-soft: #5A6475;
    --ink-muted: #8A93A2;
    --glass: rgba(253, 250, 244, 0.92);
    --border: rgba(27, 36, 50, 0.12);
    --border-strong: rgba(27, 36, 50, 0.22);
    --accent: #1D4ED8;
    --accent-soft: rgba(29, 78, 216, 0.11);
    --emerald: #059669;
    --emerald-soft: rgba(5, 150, 105, 0.12);
    --amber: #D97706;
    --amber-soft: rgba(217, 119, 6, 0.12);
    --rose: #DC2626;
    --rose-margin: rgba(218, 98, 106, 0.36);
    --rule-blue: rgba(108, 149, 196, 0.22);
    --shadow: 0 10px 30px rgba(45, 36, 22, 0.10), 0 2px 8px rgba(45, 36, 22, 0.06);
    --shadow-lg: 0 18px 46px rgba(45, 36, 22, 0.12), 0 4px 12px rgba(45, 36, 22, 0.06);
  }

  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body {
    width: 100%; height: 100%; overflow: hidden;
    background: var(--paper);
    color: var(--ink);
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Inter, Roboto, sans-serif;
    -webkit-font-smoothing: antialiased;
  }

  /* ── LOADING PAGE OVERLAY (CONSISTENT WARM DIARY STUDIO) ── */
  #mboardLoader {
    position: fixed;
    inset: 0;
    z-index: 100;
    background-color: var(--paper);
    background-image:
      linear-gradient(to bottom, transparent 35px, var(--rule-blue) 35px, var(--rule-blue) 36px);
    background-size: 100% 36px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 24px;
    transition: opacity 0.36s ease, transform 0.36s ease;
  }
  #mboardLoader::before {
    content: '';
    position: fixed;
    top: 0; bottom: 0; left: 72px;
    width: 5px;
    border-left: 1.5px solid var(--rose-margin);
    border-right: 1.5px solid var(--rose-margin);
    pointer-events: none;
  }
  #mboardLoader.fade-out {
    opacity: 0;
    transform: scale(1.015);
    pointer-events: none;
  }
  .loader-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 34px 40px;
    border-radius: 26px;
    background: rgba(255, 253, 248, 0.92);
    backdrop-filter: blur(12px);
    border: 1px solid var(--border);
    box-shadow: var(--shadow-lg);
    max-width: 390px;
    width: 100%;
    animation: loaderPop 0.45s cubic-bezier(0.22, 1, 0.36, 1);
  }
  @keyframes loaderPop {
    from { opacity: 0; transform: translateY(14px) scale(0.96); }
    to { opacity: 1; transform: translateY(0) scale(1); }
  }
  .loader-orb {
    width: 74px;
    height: 74px;
    border-radius: 22px;
    background: var(--paper);
    border: 1.5px solid rgba(27, 36, 50, 0.14);
    box-shadow: 0 12px 28px rgba(29, 78, 216, 0.14), inset 0 1px 0 #fff;
    display: grid;
    place-items: center;
    margin-bottom: 18px;
    position: relative;
    overflow: hidden;
  }
  .loader-orb::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(135deg, rgba(29, 78, 216, 0.06), rgba(5, 150, 105, 0.06));
  }
  .loader-title {
    font-size: 1.65rem;
    font-weight: 800;
    letter-spacing: -0.03em;
    color: var(--ink);
  }
  .loader-sub {
    font-size: 0.84rem;
    color: var(--ink-soft);
    margin-top: 4px;
  }
  .loader-bar-track {
    width: 180px;
    height: 4px;
    border-radius: 999px;
    background: rgba(27, 36, 50, 0.1);
    overflow: hidden;
    margin: 22px 0 12px;
  }
  .loader-bar-fill {
    height: 100%;
    width: 44%;
    border-radius: 999px;
    background: linear-gradient(90deg, var(--accent), var(--emerald));
    animation: inkGlide 1.15s ease-in-out infinite;
  }
  @keyframes inkGlide {
    0% { transform: translateX(-110%); }
    55% { transform: translateX(135%); }
    100% { transform: translateX(260%); }
  }
  .loader-status {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--ink-soft);
    min-height: 1.2em;
  }

  /* ── SHARED BUTTONS & PILLS (WARM DIARY GLASS) ── */
  .btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 7px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: rgba(255, 255, 255, 0.72);
    color: var(--ink);
    font-size: 0.8rem;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.15s ease;
    white-space: nowrap;
  }
  .btn:hover {
    background: #fff;
    border-color: var(--border-strong);
    transform: translateY(-1px);
  }
  .btn.primary {
    background: var(--ink);
    border-color: var(--ink);
    color: var(--paper);
    box-shadow: 0 6px 18px rgba(27, 36, 50, 0.18);
  }
  .btn.primary:hover {
    background: #283548;
    border-color: #283548;
    color: #fff;
  }
  .btn.accent {
    background: var(--accent-soft);
    border-color: rgba(29, 78, 216, 0.35);
    color: var(--accent);
  }
  .btn.active {
    background: var(--accent-soft);
    border-color: rgba(29, 78, 216, 0.45);
    color: var(--accent);
  }
  .btn.emerald {
    background: var(--emerald-soft);
    border-color: rgba(5, 150, 105, 0.35);
    color: var(--emerald);
  }
  .btn.danger {
    background: rgba(220, 38, 38, 0.08);
    border-color: rgba(220, 38, 38, 0.25);
    color: var(--rose);
  }
  .btn.danger:hover {
    background: rgba(220, 38, 38, 0.14);
    border-color: rgba(220, 38, 38, 0.45);
  }
  .btn.sm { padding: 5px 10px; font-size: 0.75rem; border-radius: 9px; }
  .btn.icon-only { padding: 6px 8px; }

  .phone-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 0.78rem;
    font-weight: 700;
    background: rgba(27, 36, 50, 0.05);
    border: 1px solid var(--border);
    color: var(--ink-soft);
    cursor: pointer;
    transition: all 0.15s ease;
  }
  .phone-status:hover { border-color: var(--border-strong); background: rgba(255, 255, 255, 0.8); }
  .phone-status.linked {
    background: var(--emerald-soft);
    border-color: rgba(5, 150, 105, 0.38);
    color: var(--emerald);
  }
  .status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #94A3B8;
    flex-shrink: 0;
  }
  .status-dot.online {
    background: #10B981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
  }
  .status-dot.warn {
    background: #F59E0B;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.22);
  }
  .phone-status.linked .status-dot {
    background: #10B981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
  }

  /* ── LANDING DASHBOARD (MASTER PI HUB ARCHITECTURE IN CONSISTENT DIARY THEME) ── */
  #landingView {
    position: fixed;
    inset: 0;
    z-index: 15;
    overflow-y: auto;
    background-color: var(--paper);
    background-image:
      radial-gradient(circle at 12% 0%, rgba(29, 78, 216, 0.055) 0%, transparent 45%),
      radial-gradient(circle at 90% 8%, rgba(5, 150, 105, 0.055) 0%, transparent 45%),
      linear-gradient(to bottom, transparent 35px, rgba(108, 149, 196, 0.15) 35px, rgba(108, 149, 196, 0.15) 36px);
    background-size: 100% 100%, 100% 100%, 100% 36px;
    transition: opacity 0.22s ease;
  }
  #landingView.hidden {
    display: none;
  }

  .dash-topbar {
    position: sticky;
    top: 0;
    z-index: 25;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 12px 26px;
    background: rgba(250, 246, 238, 0.88);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid var(--border);
  }
  .dash-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 800;
    font-size: 1rem;
    letter-spacing: -0.02em;
    color: var(--ink);
  }
  .dash-brand-mark {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    background: linear-gradient(135deg, #1B2432, #2B3B54);
    color: var(--paper);
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    box-shadow: 0 4px 12px rgba(27, 36, 50, 0.2);
  }
  .dash-tag {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    background: rgba(29, 78, 216, 0.09);
    border: 1px solid rgba(29, 78, 216, 0.2);
    color: var(--accent);
  }
  .dash-top-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
  }

  .dash-wrap {
    max-width: 1120px;
    margin: 0 auto;
    padding: 44px 22px 64px;
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  .origin-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.68rem;
    font-weight: 800;
    padding: 2px 8px;
    border-radius: 999px;
    border: 1px solid rgba(27, 36, 50, 0.14);
    background: rgba(255, 253, 248, 0.92);
    color: var(--ink-soft);
  }
  .origin-chip.mobile {
    background: rgba(180, 122, 42, 0.14);
    border-color: rgba(180, 122, 42, 0.42);
    color: #92400e;
  }
  .origin-chip.gateway {
    background: rgba(29, 78, 216, 0.10);
    border-color: rgba(29, 78, 216, 0.28);
    color: #1d4ed8;
  }

  .readonly-banner {
    position: fixed;
    top: 66px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 45;
    display: none;
    align-items: center;
    gap: 9px;
    padding: 7px 16px;
    border-radius: 999px;
    background: rgba(254, 243, 199, 0.97);
    border: 1.5px solid rgba(217, 119, 6, 0.65);
    color: #92400e;
    font-size: 0.77rem;
    font-weight: 800;
    box-shadow: 0 10px 26px rgba(146, 64, 14, 0.16);
    pointer-events: auto;
  }
  .readonly-banner.show { display: inline-flex; }

  .btn.live-on {
    background: rgba(5, 150, 105, 0.16);
    border-color: rgba(5, 150, 105, 0.55);
    color: #047857;
  }
  .btn.sync-dirty {
    background: rgba(217, 119, 6, 0.14);
    border-color: rgba(217, 119, 6, 0.55);
    color: #92400e;
  }
  .asswrite-btn.on {
    background: rgba(5, 150, 105, 0.15) !important;
    border-color: rgba(5, 150, 105, 0.5) !important;
    color: #047857 !important;
  }
  .asswrite-chip {
    position: fixed;
    left: 50%;
    bottom: 76px;
    transform: translateX(-50%) translateY(10px);
    z-index: 60;
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 6px 12px 6px 14px;
    border-radius: 999px;
    background: rgba(27, 36, 50, 0.92);
    color: #FAF6EE;
    font-size: 0.76rem;
    font-weight: 700;
    box-shadow: 0 10px 24px rgba(27, 36, 50, 0.25);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.2s ease, transform 0.2s ease;
  }
  .asswrite-chip.show {
    opacity: 1;
    pointer-events: auto;
    transform: translateX(-50%) translateY(0);
  }
  .asswrite-chip button {
    border: none;
    background: rgba(255, 255, 255, 0.16);
    color: #FEF3C7;
    font-size: 0.72rem;
    font-weight: 800;
    padding: 3px 9px;
    border-radius: 999px;
    cursor: pointer;
  }
  .asswrite-chip button:hover { background: rgba(255, 255, 255, 0.28); }

  /* ── ASSREAD DRAFTS MAILBOX MODAL ── */
  .drafts-modal-card {
    width: 100%;
    max-width: 980px;
    height: 84vh;
    background: #FFFDF8;
    border: 1.5px solid var(--border);
    border-radius: 22px;
    padding: 18px 20px;
    box-shadow: 0 24px 60px rgba(27, 36, 50, 0.28);
    display: flex;
    flex-direction: column;
    gap: 12px;
  }
  .drafts-split {
    display: grid;
    grid-template-columns: 270px minmax(0, 1fr);
    gap: 14px;
    flex: 1;
    min-height: 0;
  }
  .drafts-sidebar {
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding-right: 4px;
    border-right: 1px solid var(--border);
  }
  .draft-list-item {
    padding: 10px 12px;
    border-radius: 13px;
    border: 1px solid var(--border);
    background: var(--paper);
    cursor: pointer;
    display: flex;
    flex-direction: column;
    gap: 4px;
    transition: border-color 0.14s, background 0.14s;
  }
  .draft-list-item:hover { border-color: var(--border-strong); background: #fff; }
  .draft-list-item.active { border-color: var(--accent); background: rgba(29, 78, 216, 0.06); }
  .draft-editor-pane {
    display: flex;
    flex-direction: column;
    gap: 10px;
    min-height: 0;
  }
  .draft-md-area {
    flex: 1;
    width: 100%;
    min-height: 220px;
    resize: none;
    padding: 12px 14px;
    border-radius: 14px;
    border: 1.5px solid var(--border);
    background: var(--paper);
    color: var(--ink);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.83rem;
    line-height: 1.55;
    outline: none;
  }
  .draft-md-area:focus { border-color: var(--accent); background: #fff; }
  @media (max-width: 780px) {
    .drafts-split { grid-template-columns: 1fr; }
    .drafts-sidebar { max-height: 170px; border-right: none; border-bottom: 1px solid var(--border); padding-bottom: 8px; }
  }

  .zoom-lock-btn.locked {
    background: #1B2432 !important;
    color: #FEF3C7 !important;
    border-color: #B47A2A !important;
  }

  .reviews-modal-bg {
    position: fixed;
    inset: 0;
    z-index: 200;
    background: rgba(27, 36, 50, 0.52);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 18px;
  }
  .reviews-modal-bg.open { display: flex; }
  .reviews-modal-card {
    width: 100%;
    max-width: 600px;
    max-height: 82vh;
    background: #FFFDF8;
    border: 1.5px solid var(--border);
    border-radius: 22px;
    padding: 20px 22px;
    box-shadow: 0 24px 60px rgba(27, 36, 50, 0.28);
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  /* Centered Master Pi-style Hero */
  .hero-orb {
    width: 60px;
    height: 60px;
    border-radius: 19px;
    background: var(--paper-soft);
    border: 1.5px solid rgba(27, 36, 50, 0.13);
    display: grid;
    place-items: center;
    box-shadow: 0 12px 30px rgba(29, 78, 216, 0.13), 0 2px 6px rgba(45, 36, 22, 0.06);
    margin-bottom: 14px;
  }
  .hero-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 5px 14px;
    border-radius: 999px;
    background: rgba(255, 253, 248, 0.92);
    border: 1px solid var(--border);
    box-shadow: 0 4px 14px rgba(45, 36, 22, 0.05);
    color: var(--ink-soft);
    font-size: 0.76rem;
    font-weight: 700;
    margin-bottom: 14px;
  }
  .hero-title {
    text-align: center;
    font-size: clamp(1.7rem, 3vw, 2.35rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.18;
    color: var(--ink);
    margin-bottom: 8px;
  }
  .hero-subtitle {
    text-align: center;
    font-size: 0.92rem;
    color: var(--ink-soft);
    margin-bottom: 26px;
  }

  /* Command + QR Connect Dual Hero Row */
  .dash-action-row {
    width: 100%;
    display: grid;
    grid-template-columns: minmax(0, 1.28fr) minmax(300px, 1fr);
    gap: 18px;
    margin-bottom: 30px;
  }
  .studio-card {
    background: rgba(255, 253, 248, 0.94);
    border: 1px solid var(--border);
    border-radius: 20px;
    padding: 20px 22px;
    box-shadow: var(--shadow);
  }

  /* Quick New Board Composer (Master Pi Command Card equivalent) */
  .composer-card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 14px;
  }
  .composer-kicker {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
  }
  .kicker-lbl {
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--accent);
  }
  .composer-form {
    background: var(--paper);
    border: 1.5px solid var(--border);
    border-radius: 15px;
    padding: 12px 14px;
    transition: border-color 0.16s, box-shadow 0.16s;
  }
  .composer-form:focus-within {
    border-color: rgba(29, 78, 216, 0.5);
    box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.1);
  }
  .composer-input {
    width: 100%;
    border: none;
    outline: none;
    background: transparent;
    color: var(--ink);
    font-family: Georgia, "Times New Roman", serif;
    font-size: 1.05rem;
    padding: 2px 2px 10px;
  }
  .composer-input::placeholder { color: var(--ink-muted); }
  .composer-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    padding-top: 10px;
    border-top: 1px solid rgba(27, 36, 50, 0.08);
  }
  .style-pills {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
  }
  .style-pill {
    padding: 5px 10px;
    border-radius: 9px;
    font-size: 0.74rem;
    font-weight: 700;
    background: rgba(255, 255, 255, 0.75);
    border: 1px solid var(--border);
    color: var(--ink-soft);
    cursor: pointer;
    font-family: inherit;
    transition: all 0.14s;
  }
  .style-pill:hover { border-color: var(--border-strong); color: var(--ink); }
  .style-pill.active {
    background: var(--ink);
    border-color: var(--ink);
    color: var(--paper);
  }

  .quick-resume-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    padding: 10px 13px;
    border-radius: 13px;
    background: linear-gradient(135deg, rgba(29, 78, 216, 0.06), rgba(5, 150, 105, 0.06));
    border: 1px solid rgba(27, 36, 50, 0.09);
  }
  .quick-resume-meta {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
  }
  .quick-resume-meta small {
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ink-soft);
    text-transform: uppercase;
    letter-spacing: 0.05em;
  }
  .quick-resume-meta strong {
    font-size: 0.9rem;
    color: var(--ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  /* QR Connect Card */
  .qr-card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 12px;
    background: linear-gradient(155deg, rgba(255, 253, 248, 0.96), rgba(246, 240, 228, 0.92));
  }
  .qr-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
  }
  .qr-mode-tabs {
    display: inline-flex;
    background: rgba(27, 36, 50, 0.06);
    padding: 3px;
    border-radius: 10px;
    gap: 3px;
  }
  .qr-mode-tab {
    border: none;
    background: transparent;
    color: var(--ink-soft);
    font-size: 0.72rem;
    font-weight: 700;
    padding: 4px 9px;
    border-radius: 8px;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.14s;
  }
  .qr-mode-tab.active {
    background: #fff;
    color: var(--ink);
    box-shadow: 0 2px 6px rgba(27, 36, 50, 0.1);
  }
  .qr-body {
    display: flex;
    align-items: center;
    gap: 16px;
  }
  .qr-frame {
    width: 144px;
    height: 144px;
    padding: 8px;
    background: #fff;
    border-radius: 16px;
    border: 1.5px solid var(--border);
    box-shadow: 0 8px 22px rgba(45, 36, 22, 0.09);
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }
  .qr-frame svg {
    width: 100%;
    height: 100%;
    display: block;
  }
  .qr-meta {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 7px;
  }
  .qr-meta h3 {
    font-size: 0.96rem;
    font-weight: 800;
    color: var(--ink);
    line-height: 1.25;
  }
  .qr-meta p {
    font-size: 0.77rem;
    color: var(--ink-soft);
    line-height: 1.45;
  }
  .lan-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 9px;
    background: var(--paper);
    border: 1px solid var(--border);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--ink);
    word-break: break-all;
  }
  .qr-actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    margin-top: 2px;
  }

  /* Boards Gallery Grid */
  .boards-section {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 16px;
  }
  .boards-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }
  .boards-header-left {
    display: flex;
    align-items: center;
    gap: 10px;
  }
  .boards-header h2 {
    font-size: 1.15rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--ink);
  }
  .count-pill {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 3px 9px;
    border-radius: 999px;
    background: rgba(27, 36, 50, 0.07);
    color: var(--ink-soft);
  }
  .boards-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
  }
  .search-input {
    padding: 7px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: rgba(255, 253, 248, 0.92);
    color: var(--ink);
    font-size: 0.8rem;
    font-family: inherit;
    outline: none;
    width: 190px;
  }
  .search-input:focus { border-color: rgba(29, 78, 216, 0.45); background: #fff; }

  .boards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
    gap: 18px;
    width: 100%;
  }
  .board-card {
    background: rgba(255, 253, 248, 0.95);
    border: 1px solid var(--border);
    border-radius: 18px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    cursor: pointer;
    box-shadow: 0 6px 20px rgba(45, 36, 22, 0.06);
    transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
  }
  .board-card:hover {
    transform: translateY(-4px);
    border-color: rgba(29, 78, 216, 0.4);
    box-shadow: 0 16px 34px rgba(45, 36, 22, 0.11);
  }
  .board-card.is-active {
    border-color: rgba(5, 150, 105, 0.45);
    box-shadow: 0 10px 28px rgba(5, 150, 105, 0.12);
  }
  .board-thumb-wrap {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 9;
    background: var(--paper);
    border-bottom: 1px solid var(--border);
    overflow: hidden;
  }
  .board-thumb-canvas {
    width: 100%;
    height: 100%;
    display: block;
  }
  .thumb-badge-tl {
    position: absolute;
    top: 9px;
    left: 9px;
    font-size: 0.67rem;
    font-weight: 800;
    padding: 3px 8px;
    border-radius: 999px;
    background: rgba(255, 253, 248, 0.9);
    border: 1px solid var(--border);
    color: var(--ink-soft);
    backdrop-filter: blur(6px);
  }
  .thumb-badge-tr {
    position: absolute;
    top: 9px;
    right: 9px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.66rem;
    font-weight: 800;
    padding: 3px 8px;
    border-radius: 999px;
    background: rgba(5, 150, 105, 0.92);
    color: #fff;
    box-shadow: 0 4px 10px rgba(5, 150, 105, 0.25);
  }
  .board-card-body {
    padding: 14px 16px 12px;
    display: flex;
    flex-direction: column;
    gap: 4px;
    flex: 1;
  }
  .board-card-title {
    font-size: 1rem;
    font-weight: 800;
    color: var(--ink);
    letter-spacing: -0.015em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .board-card-meta {
    font-size: 0.76rem;
    color: var(--ink-soft);
  }
  .board-card-foot {
    padding: 10px 16px 13px;
    border-top: 1px solid rgba(27, 36, 50, 0.06);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
  }
  .board-open-lbl {
    font-size: 0.79rem;
    font-weight: 700;
    color: var(--accent);
    display: inline-flex;
    align-items: center;
    gap: 4px;
  }
  .board-card:hover .board-open-lbl { text-decoration: underline; }
  .board-card-tools {
    display: flex;
    gap: 5px;
  }
  .mini-icon-btn {
    width: 28px;
    height: 28px;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: rgba(255, 255, 255, 0.75);
    color: var(--ink-soft);
    display: grid;
    place-items: center;
    cursor: pointer;
    font-size: 0.78rem;
    transition: all 0.13s;
  }
  .mini-icon-btn:hover { background: #fff; color: var(--ink); border-color: var(--border-strong); }
  .mini-icon-btn.del:hover { color: var(--rose); border-color: rgba(220, 38, 38, 0.38); background: rgba(220, 38, 38, 0.07); }

  .new-board-tile {
    border: 2px dashed rgba(27, 36, 50, 0.18);
    border-radius: 18px;
    background: rgba(255, 253, 248, 0.55);
    min-height: 228px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    cursor: pointer;
    color: var(--ink-soft);
    transition: all 0.18s ease;
    padding: 20px;
    text-align: center;
  }
  .new-board-tile:hover {
    background: rgba(255, 253, 248, 0.94);
    border-color: var(--accent);
    color: var(--accent);
    transform: translateY(-3px);
  }
  .new-board-plus {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    background: var(--accent-soft);
    color: var(--accent);
    display: grid;
    place-items: center;
    font-size: 1.45rem;
    font-weight: 700;
  }

  /* ── BOARD WORKSPACE VIEW (100% PRESERVED CANVAS & WRITING UX) ── */
  #boardView {
    position: fixed;
    inset: 0;
    z-index: 10;
    user-select: none;
    -webkit-user-select: none;
  }
  #boardView.hidden {
    display: none;
  }

  #boardCanvas {
    position: fixed;
    inset: 0;
    width: 100vw;
    height: 100vh;
    display: block;
    touch-action: none;
    cursor: crosshair;
  }

  /* ── TOP BAR (UNCLUTTERED WARM DIARY GLASS) ── */
  .topbar {
    position: fixed;
    top: 14px;
    left: 16px;
    right: 16px;
    z-index: 20;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    pointer-events: none;
  }
  .top-pill {
    pointer-events: auto;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 7px 12px;
    background: var(--glass);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow);
  }
  .brand {
    display: flex;
    align-items: center;
    gap: 8px;
    padding-right: 8px;
    border-right: 1px solid var(--border);
    font-weight: 800;
    font-size: 0.94rem;
    letter-spacing: -0.02em;
    color: var(--ink);
    cursor: pointer;
  }
  .brand-mark {
    width: 26px;
    height: 26px;
    border-radius: 8px;
    background: linear-gradient(135deg, #1B2432, #2B3B54);
    color: #FAF6EE;
    display: grid;
    place-items: center;
    font-size: 0.9rem;
  }

  select.board-select {
    appearance: none;
    background: rgba(27, 36, 50, 0.05);
    border: 1px solid var(--border);
    color: var(--ink);
    font-weight: 600;
    font-size: 0.84rem;
    padding: 6px 26px 6px 10px;
    border-radius: 10px;
    cursor: pointer;
    max-width: 185px;
    outline: none;
    background-image: linear-gradient(45deg, transparent 50%, var(--ink-soft) 50%),
                      linear-gradient(135deg, var(--ink-soft) 50%, transparent 50%);
    background-position: calc(100% - 14px) 52%, calc(100% - 9px) 52%;
    background-size: 5px 5px, 5px 5px;
    background-repeat: no-repeat;
  }

  /* ── BOTTOM FLOATING TOOL DOCK ── */
  .dock {
    position: fixed;
    bottom: 18px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 20;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
    background: var(--glass);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid var(--border);
    border-radius: 20px;
    box-shadow: var(--shadow);
    max-width: calc(100vw - 24px);
    overflow-x: auto;
  }
  .dock-sep {
    width: 1px;
    height: 24px;
    background: var(--border);
    margin: 0 3px;
    flex-shrink: 0;
  }
  .tool-btn {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--ink-soft);
    display: grid;
    place-items: center;
    cursor: pointer;
    font-size: 1rem;
    transition: all 0.14s ease;
    flex-shrink: 0;
    position: relative;
  }
  .tool-btn:hover {
    background: rgba(27, 36, 50, 0.06);
    color: var(--ink);
  }
  .tool-btn.active {
    background: var(--ink);
    color: #FAF6EE;
    box-shadow: 0 4px 12px rgba(27, 36, 50, 0.22);
  }

  .color-dot {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.85);
    box-shadow: 0 0 0 1px rgba(27, 36, 50, 0.18);
    cursor: pointer;
    transition: transform 0.14s ease;
    flex-shrink: 0;
  }
  .color-dot:hover { transform: scale(1.14); }
  .color-dot.active {
    transform: scale(1.18);
    box-shadow: 0 0 0 2.5px var(--ink);
  }

  .size-btn {
    width: 28px;
    height: 28px;
    border-radius: 9px;
    border: 1px solid transparent;
    background: transparent;
    display: grid;
    place-items: center;
    cursor: pointer;
    flex-shrink: 0;
  }
  .size-btn.active {
    background: rgba(27, 36, 50, 0.1);
    border-color: var(--border-strong);
  }
  .size-btn span {
    border-radius: 50%;
    background: var(--ink);
    display: block;
  }

  /* ── BOTTOM-RIGHT ZOOM & FRAME PILL ── */
  .zoom-pill {
    position: fixed;
    bottom: 20px;
    right: 18px;
    z-index: 19;
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 6px 10px;
    background: var(--glass);
    backdrop-filter: blur(10px);
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: var(--shadow);
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--ink-soft);
  }

  /* ── FLOATING INLINE TEXT EDITOR ── */
  #inlineTextInput {
    position: fixed;
    z-index: 30;
    display: none;
    min-width: 140px;
    max-width: 480px;
    padding: 6px 10px;
    border-radius: 10px;
    border: 1.5px solid var(--accent);
    background: rgba(250, 246, 238, 0.96);
    color: var(--ink);
    font-family: Georgia, "Times New Roman", serif;
    font-size: 20px;
    line-height: 1.45;
    outline: none;
    box-shadow: var(--shadow);
    resize: none;
  }

  /* ── PHONE INFO & QR POPOVER INSIDE BOARD ── */
  .popover {
    position: fixed;
    top: 68px;
    right: 18px;
    z-index: 40;
    width: 332px;
    padding: 18px;
    background: #FFFDF8;
    border: 1px solid var(--border-strong);
    border-radius: 18px;
    box-shadow: 0 18px 42px rgba(27, 36, 50, 0.18);
    display: none;
  }
  .popover.open { display: block; }
  .popover h4 { font-size: 0.95rem; margin-bottom: 4px; color: var(--ink); }
  .popover p { font-size: 0.78rem; color: var(--ink-soft); line-height: 1.45; margin-bottom: 12px; }
  .popover-qr-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
  }
  .popover-qr-box {
    width: 118px;
    height: 118px;
    padding: 6px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 13px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }
  .popover-qr-box svg { width: 100%; height: 100%; display: block; }
  .lan-box {
    padding: 7px 9px;
    border-radius: 9px;
    background: #F4EFE4;
    border: 1px solid var(--border);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--ink);
    margin-bottom: 8px;
    word-break: break-all;
  }

  /* ── TOAST ── */
  .toast {
    position: fixed;
    left: 50%;
    bottom: 24px;
    transform: translateX(-50%) translateY(14px);
    z-index: 120;
    background: var(--ink);
    color: var(--paper);
    padding: 9px 16px;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 700;
    box-shadow: 0 12px 28px rgba(27, 36, 50, 0.25);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.2s ease, transform 0.2s ease;
  }
  .toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }

  /* ── CLEAN POPOVER & DROPDOWN MENUS (DECLUTTERED DIARY GLASS) ── */
  .menu-pop {
    position: fixed;
    z-index: 65;
    min-width: 210px;
    padding: 6px;
    background: #FFFDF8;
    border: 1px solid var(--border-strong);
    border-radius: 15px;
    box-shadow: 0 16px 38px rgba(27, 36, 50, 0.18);
    display: none;
    flex-direction: column;
    gap: 2px;
  }
  .menu-pop.open { display: flex; }
  .menu-lbl {
    font-size: 0.65rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--ink-muted);
    padding: 6px 10px 3px;
  }
  .menu-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    padding: 8px 10px;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: var(--ink);
    font-size: 0.8rem;
    font-weight: 650;
    font-family: inherit;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.12s;
  }
  .menu-item:hover { background: rgba(27, 36, 50, 0.06); }
  .menu-item.danger { color: var(--rose); }
  .menu-item.danger:hover { background: rgba(220, 38, 38, 0.09); }
  .menu-item.active { background: var(--accent-soft); color: var(--accent); }
  .menu-sep { height: 1px; background: var(--border); margin: 4px 6px; }
  .menu-tag {
    font-size: 0.68rem;
    font-weight: 800;
    padding: 2px 7px;
    border-radius: 999px;
    background: rgba(27, 36, 50, 0.07);
    color: var(--ink-soft);
  }
  .menu-tag.on { background: var(--emerald-soft); color: var(--emerald); }

  .dock-popover {
    position: fixed;
    bottom: 74px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 65;
    padding: 10px 12px;
    background: #FFFDF8;
    border: 1px solid var(--border-strong);
    border-radius: 16px;
    box-shadow: 0 16px 38px rgba(27, 36, 50, 0.18);
    display: none;
    flex-direction: column;
    gap: 8px;
  }
  .dock-popover.open { display: flex; }
  .shape-grid {
    display: flex;
    align-items: center;
    gap: 5px;
  }
  .ink-pop-row {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .tool-btn.has-caret {
    width: auto;
    padding: 0 9px;
    gap: 4px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.92rem;
    font-weight: 700;
  }
  .caret-tiny {
    font-size: 0.62rem;
    opacity: 0.65;
  }
  .ink-more-btn {
    height: 30px;
    padding: 0 8px;
    border-radius: 999px;
    border: 1px solid var(--border);
    background: rgba(255, 255, 255, 0.8);
    color: var(--ink-soft);
    display: inline-flex;
    align-items: center;
    gap: 5px;
    cursor: pointer;
    font-size: 0.72rem;
    font-weight: 800;
    flex-shrink: 0;
    transition: all 0.14s;
  }
  .ink-more-btn:hover { background: #fff; border-color: var(--border-strong); color: var(--ink); }
  .ink-more-swatch {
    width: 11px;
    height: 11px;
    border-radius: 50%;
    border: 1.5px solid rgba(27, 36, 50, 0.25);
  }
  .sync-pending-chip {
    display: none;
    padding: 1px 6px;
    border-radius: 999px;
    background: #D97706;
    color: #fff;
    font-size: 0.67rem;
    font-weight: 800;
  }
  .sync-pending-chip.show { display: inline-flex; }

  @media (max-width: 720px) {
    .zoom-pill { bottom: 72px; right: 12px; }
    .hide-sm { display: none !important; }
    .dash-action-row { grid-template-columns: 1fr; }
    #mboardLoader::before { left: 26px; }
  }
  @media (max-width: 900px) {
    .hide-sm { display: none !important; }
    .dash-action-row { grid-template-columns: 1fr; }
    #mboardLoader::before { left: 26px; }
  }
  @media (max-width: 560px) {
    .dash-topbar { padding: 10px 14px; }
    .dash-wrap { padding: 20px 14px 48px; }
    .qr-body { flex-direction: column; text-align: center; }
    .qr-actions { justify-content: center; }
  }
</style>
</head>
<body>

<!-- ════════════════════════════════════════════════════════════════════════
     1. mBOARD LOADING PAGE (CONSISTENT WARM DIARY STUDIO)
     ════════════════════════════════════════════════════════════════════════ -->
<div id="mboardLoader">
  <div class="loader-card">
    <div class="loader-orb">
      <svg viewBox="0 0 64 64" width="46" height="46" fill="none">
        <rect x="6" y="8" width="44" height="48" rx="10" fill="#FAF6EE" stroke="#D8CEBC" stroke-width="2"/>
        <line x1="16" y1="9" x2="16" y2="55" stroke="#DA626A" stroke-width="2" stroke-opacity="0.72"/>
        <line x1="7" y1="22" x2="49" y2="22" stroke="#6C95C4" stroke-width="1.4" stroke-opacity="0.5"/>
        <line x1="7" y1="34" x2="49" y2="34" stroke="#6C95C4" stroke-width="1.4" stroke-opacity="0.5"/>
        <line x1="7" y1="46" x2="49" y2="46" stroke="#6C95C4" stroke-width="1.4" stroke-opacity="0.5"/>
        <path d="M21 38 C26 23, 33 23, 38 36 C40 41, 44 41, 47 36" stroke="#1D4ED8" stroke-width="3.6" stroke-linecap="round"/>
        <circle cx="47" cy="36" r="3.4" fill="#059669"/>
        <path d="M48 33 L58 17 L62 20 L52 36 Z" fill="#1B2432"/>
        <path d="M51 28 L55 31" stroke="#059669" stroke-width="2.8" stroke-linecap="round"/>
      </svg>
    </div>
    <div class="loader-title">mBoard</div>
    <div class="loader-sub">Ruled Diary Studio &amp; Wireless Phone Slate</div>
    <div class="loader-bar-track"><div class="loader-bar-fill"></div></div>
    <div class="loader-status" id="loaderStatus">Waking mBoard Relay...</div>
  </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     2. LANDING DASHBOARD (MASTER PI HUB LAYOUT • CONSISTENT WARM DIARY THEME)
     ════════════════════════════════════════════════════════════════════════ -->
<div id="landingView">
  <header class="dash-topbar">
    <div class="dash-brand">
      <div class="dash-brand-mark">✎</div>
      <span>mBoard</span>
      <span class="dash-tag">Diary Studio</span>
    </div>
    <div class="dash-top-actions">
      <button type="button" class="phone-status" id="dashPhonePill" title="Phone wireless slate live status">
        <span class="status-dot" id="dashPhoneDot"></span>
        <span id="dashPhoneLbl">Connecting Relay...</span>
      </button>
      <button type="button" class="btn sm accent" id="dashDraftsBtn" title="Review assRead board transcripts before publishing to iLearn">📬 Drafts</button>
      <button type="button" class="btn sm" id="dashMoreBtn" title="More mBoard tools &amp; navigation">⋯ More</button>
    </div>
  </header>

  <!-- ── LANDING DASH MORE DROPDOWN ── -->
  <div class="menu-pop" id="dashMorePop" style="top:58px;right:20px;">
    <button type="button" class="menu-item" id="dashRefreshBtn"><span>↻ Refresh LAN IP &amp; QR</span></button>
    <button type="button" class="menu-item" id="dashReviewsBtn"><span>⭐ Mobile Reviews</span></button>
    <a href="/mboard/download_apk.php" class="menu-item"><span>📱 Download Pad APK</span><span class="menu-tag on">APK</span></a>
    <div class="menu-sep"></div>
    <a href="/" class="menu-item"><span>← Return to Gateway</span></a>
  </div>

  <main class="dash-wrap">
    <!-- Centered Master Pi-style Hero -->
    <div class="hero-orb">
      <svg viewBox="0 0 64 64" width="38" height="38" fill="none">
        <rect x="6" y="8" width="44" height="48" rx="10" fill="#FAF6EE" stroke="#D8CEBC" stroke-width="2"/>
        <line x1="16" y1="9" x2="16" y2="55" stroke="#DA626A" stroke-width="2" stroke-opacity="0.72"/>
        <line x1="7" y1="22" x2="49" y2="22" stroke="#6C95C4" stroke-width="1.4" stroke-opacity="0.5"/>
        <line x1="7" y1="34" x2="49" y2="34" stroke="#6C95C4" stroke-width="1.4" stroke-opacity="0.5"/>
        <line x1="7" y1="46" x2="49" y2="46" stroke="#6C95C4" stroke-width="1.4" stroke-opacity="0.5"/>
        <path d="M21 38 C26 23, 33 23, 38 36 C40 41, 44 41, 47 36" stroke="#1D4ED8" stroke-width="3.6" stroke-linecap="round"/>
        <circle cx="47" cy="36" r="3.4" fill="#059669"/>
        <path d="M48 33 L58 17 L62 20 L52 36 Z" fill="#1B2432"/>
      </svg>
    </div>

    <div class="hero-badge">
      <span class="status-dot online" id="heroNetDot"></span>
      <span id="heroNetBadge">mBoard Relay • Detecting Local Wi-Fi...</span>
    </div>

    <h1 class="hero-title" id="heroGreeting">Good Day, Master Mphathisi.</h1>
    <p class="hero-subtitle">Pick a diary board to work on, or scan the QR below from mBoard APK to pair your phone slate.</p>

    <!-- Dual Action Row: Quick New Board + Offline QR Phone Pair -->
    <section class="dash-action-row">
      <!-- Left: Quick New Board Composer -->
      <div class="studio-card composer-card">
        <div>
          <div class="composer-kicker" style="margin-bottom:10px;">
            <span class="kicker-lbl">✦ Start a Fresh Page</span>
            <span style="font-size:0.74rem;color:var(--ink-soft);" id="dashBoardStat">Loading boards...</span>
          </div>
          <form class="composer-form" id="dashCreateForm">
            <input type="text" id="dashNewTitle" class="composer-input" maxlength="60"
              placeholder="Name your new board (e.g. Calculus Ch. 4, Physics Sketch)..." autocomplete="off" />
            <div class="composer-foot">
              <div class="style-pills" id="dashStylePills">
                <button type="button" class="style-pill active" data-style="diary">📖 Diary Lines</button>
                <button type="button" class="style-pill" data-style="grid">▦ Graph Grid</button>
                <button type="button" class="style-pill" data-style="blank">⬜ Blank Cream</button>
              </div>
              <button type="submit" class="btn primary">Create &amp; Open →</button>
            </div>
          </form>
        </div>

        <div class="quick-resume-strip" id="quickResumeStrip" style="display:none;">
          <div class="quick-resume-meta">
            <small>Last Active Board</small>
            <strong id="quickResumeTitle">Diary Page 1</strong>
          </div>
          <button type="button" class="btn emerald" id="quickResumeBtn">Resume Board →</button>
        </div>
      </div>

      <!-- Right: Live Offline QR Connect Card -->
      <div class="studio-card qr-card" id="dashQrCard">
        <div class="qr-card-head">
          <span class="kicker-lbl" style="color:var(--emerald);">📱 Instant Phone Pair</span>
          <div class="qr-mode-tabs">
            <button type="button" class="qr-mode-tab active" data-qrmode="pair">Pair Slate</button>
            <button type="button" class="qr-mode-tab" data-qrmode="apk">Install APK</button>
          </div>
        </div>

        <div class="qr-body">
          <div class="qr-frame" id="dashQrBox" title="Scan with mBoard APK">
            <span style="font-size:0.74rem;color:var(--ink-muted);text-align:center;">Generating QR...</span>
          </div>
          <div class="qr-meta">
            <h3 id="qrModeHeading">Scan with mBoard APK</h3>
            <p id="qrModeDesc">Open <strong>mBoard</strong> on your phone and tap <strong>Scan QR</strong> — connects over Wi-Fi in milliseconds with zero typing.</p>
            <div class="lan-chip" id="dashLanChip">Detecting Wi-Fi IP...</div>
            <div class="qr-actions">
              <button type="button" class="btn sm" id="dashCopyHostBtn">📋 Copy Host</button>
              <button type="button" class="btn sm accent" id="dashPulseArpBtn">🔄 Pulse ARP</button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Boards Gallery Grid -->
    <section class="boards-section">
      <div class="boards-header">
        <div class="boards-header-left">
          <h2>Your Diary Boards</h2>
          <span class="count-pill" id="boardsCountPill">0</span>
        </div>
        <div class="boards-controls">
          <input type="search" id="boardSearchInput" class="search-input" placeholder="Search boards..." />
          <div class="style-pills" id="boardFilterPills">
            <button type="button" class="style-pill active" data-filter="all">All</button>
            <button type="button" class="style-pill" data-filter="diary">Diary</button>
            <button type="button" class="style-pill" data-filter="grid">Grid</button>
            <button type="button" class="style-pill" data-filter="blank">Blank</button>
          </div>
        </div>
      </div>

      <div class="boards-grid" id="boardsGrid"></div>
    </section>
  </main>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     3. FULL-SCREEN BOARD WORKSPACE (PRESERVED DIARY WRITING ENGINE)
     ════════════════════════════════════════════════════════════════════════ -->
<div id="boardView" class="hidden">
  <canvas id="boardCanvas"></canvas>

  <!-- ── TOP BAR ── -->
  <div class="topbar">
    <div class="top-pill">
      <button type="button" class="btn sm" id="backToDashBtn" title="Back to mBoard Landing Dash">← Boards</button>
      <div class="brand" id="brandHomeClick" title="Return to Landing Dash">
        <div class="brand-mark">✎</div>
        <span>mBoard</span>
      </div>
      <select id="boardSelect" class="board-select" title="Switch diary page"></select>
      <button type="button" class="btn icon-only" id="newBoardBtn" title="New diary page">＋</button>
      <button type="button" class="btn icon-only" id="pageMenuBtn" title="Page options (Rename, Paper Ruling, Clear, Delete)">⋯</button>
    </div>

    <div class="top-pill">
      <div class="phone-status" id="phoneStatusBtn" title="Sync status, Live Sync toggle, Phone QR &amp; Frame">
        <span class="status-dot"></span>
        <span id="phoneStatusLabel">Connecting...</span>
        <span class="sync-pending-chip" id="syncPendingChip">0</span>
      </div>
      <button type="button" class="btn sm accent" id="boardDraftsBtn" title="Open assRead Drafts Mailbox → iLearn Bridge">📬 Drafts</button>
      <button type="button" class="btn sm" id="studioMenuBtn" title="Export PDF/PNG, assWrite, Reviews &amp; Gateway">☰ Menu</button>
    </div>
  </div>

  <!-- ── LEFT PAGE ACTIONS DROPDOWN ── -->
  <div class="menu-pop" id="pageMenuPop" style="top:64px;left:18px;">
    <div class="menu-lbl">Current Page</div>
    <button type="button" class="menu-item" id="renameBoardBtn"><span>✎ Rename Page</span></button>
    <button type="button" class="menu-item" id="paperStyleBtn"><span>📖 Paper Ruling</span><span class="menu-tag" id="paperStyleTag">Diary</span></button>
    <div class="menu-sep"></div>
    <button type="button" class="menu-item danger" id="clearBtn"><span>✦ Clear All Ink</span></button>
    <button type="button" class="menu-item danger" id="deleteBoardBtn"><span>🗑 Delete Page</span></button>
  </div>

  <!-- ── RIGHT STUDIO MENU DROPDOWN ── -->
  <div class="menu-pop" id="studioMenuPop" style="top:64px;right:18px;">
    <div class="menu-lbl">Export</div>
    <button type="button" class="menu-item" id="exportPdfBtn"><span>📄 Export Multi-Page PDF</span><span class="menu-tag">A4</span></button>
    <button type="button" class="menu-item" id="exportPngBtn"><span>🖼 Save Viewport PNG</span></button>
    <div class="menu-sep"></div>
    <div class="menu-lbl">Assist &amp; Studio</div>
    <button type="button" class="menu-item" id="menuAssWriteBtn"><span>✦ assWrite Auto-Scroll</span><span class="menu-tag on" id="menuAssWriteTag">ON</span></button>
    <button type="button" class="menu-item" id="boardReviewsBtn"><span>⭐ Mobile Reviews</span></button>
    <div class="menu-sep"></div>
    <a href="/" class="menu-item"><span>← Return to Gateway</span></a>
  </div>

  <!-- ── NON-BLOCKING CONFLICT WARNING BANNER (MOBILE BOARD OFFLINE) ── -->
  <div class="readonly-banner" id="readonlyBanner">
    <span>⚠ Phone Offline — Risky edit on Mobile board (saves cleanly &amp; appends below last ink on sync)</span>
  </div>

  <!-- ── ASSWRITE AUTO-SCROLL UNDO CHIP ── -->
  <div class="asswrite-chip" id="assWriteChip">
    <span id="assWriteChipText">✦ assWrite +4 lines</span>
    <button type="button" id="assWriteUndoBtn">Undo</button>
  </div>

  <!-- ── PHONE PAIR, SYNC & FRAME POPOVER ── -->
  <div class="popover" id="phonePopover">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;padding-bottom:10px;border-bottom:1px solid var(--border);">
      <button type="button" class="btn sm" id="syncNowBtn" style="flex:1;" title="Flush buffered edits now">✓ Synced</button>
      <button type="button" class="btn sm" id="liveSyncBtn" style="flex:1;" title="Toggle instant real-time stroke streaming">⚡ Live: OFF</button>
    </div>
    <h4>📱 Scan QR to Link Phone Slate</h4>
    <p>Scan with <strong>mBoard APK</strong> on the same Wi-Fi — auto-wakes the relay and streams ink in milliseconds.</p>
    <div class="popover-qr-row">
      <div class="popover-qr-box" id="popoverQrBox">
        <span style="font-size:0.7rem;color:var(--ink-muted);">Loading QR...</span>
      </div>
      <div style="flex:1;min-width:0;">
        <div class="lan-box" id="lanWsDisplay">Detecting IP...</div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn sm" id="popCopyBtn">📋 Copy</button>
          <button type="button" class="btn sm accent" id="popRefreshQrBtn">↻ Refresh</button>
        </div>
      </div>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;padding-top:10px;border-top:1px solid var(--border);">
      <button type="button" class="btn sm" id="centerFrameBtn" title="Bring Phone Frame to center">⊞ Frame Here</button>
      <button type="button" class="btn sm active" id="toggleFrameVisBtn">Hide Frame</button>
      <button type="button" class="btn sm" id="resetFrameBtn">Reset</button>
      <a href="/mboard/download_apk.php" class="btn sm emerald">⬇ APK</a>
    </div>
  </div>

  <!-- ── BOTTOM FLOATING WRITING DOCK (WRITING-FIRST, ZERO OVERCROWDING) ── -->
  <div class="dock" id="toolDock">
    <button type="button" class="tool-btn" data-tool="select" title="Select / Pan / Move Phone Frame (V)">↖</button>
    <button type="button" class="tool-btn active" data-tool="pen" title="Fountain Pen (P)">✒</button>
    <button type="button" class="tool-btn" data-tool="highlighter" title="Highlighter (H)">🖍</button>
    <button type="button" class="tool-btn" data-tool="eraser" title="Eraser (E)">⌫</button>
    <div class="dock-sep"></div>
    <button type="button" class="tool-btn has-caret" id="insertToolBtn" title="Insert Text (T) or Sticky Note (S)"><span id="insertToolIcon">T</span><span class="caret-tiny">▾</span></button>
    <button type="button" class="tool-btn has-caret" id="shapesToolBtn" title="Shapes (Arrow, Line, Rect, Ellipse, Diamond)"><span id="shapesToolIcon">▭</span><span class="caret-tiny">▾</span></button>
    <div class="dock-sep"></div>
    <div class="color-dot active" data-color="#1B2432" style="background:#1B2432" title="Midnight Ink"></div>
    <div class="color-dot" data-color="#1D4ED8" style="background:#1D4ED8" title="Royal Blue Ink"></div>
    <div class="color-dot" data-color="#DC2626" style="background:#DC2626" title="Margin Red"></div>
    <button type="button" class="ink-more-btn" id="inkMoreBtn" title="More ink colors &amp; nib sizes">
      <span class="ink-more-swatch" id="inkMoreSwatch" style="background:#1B2432"></span>
      <span id="nibSizeTag">M</span>
      <span class="caret-tiny">▾</span>
    </button>
    <div class="dock-sep"></div>
    <button type="button" class="tool-btn" id="undoBtn" title="Undo (Ctrl+Z)">↩</button>
    <button type="button" class="tool-btn" id="redoBtn" title="Redo (Ctrl+Y)">↪</button>
  </div>

  <!-- ── DOCK POPOVER: INSERT TEXT / STICKY ── -->
  <div class="dock-popover" id="insertPop">
    <div class="shape-grid">
      <button type="button" class="btn sm" data-tool="text">T Type Text</button>
      <button type="button" class="btn sm" data-tool="sticky">🗒 Sticky Note</button>
    </div>
  </div>

  <!-- ── DOCK POPOVER: SHAPES GRID ── -->
  <div class="dock-popover" id="shapesPop">
    <div class="shape-grid">
      <button type="button" class="tool-btn" data-tool="arrow" title="Arrow (A)">↗</button>
      <button type="button" class="tool-btn" data-tool="line" title="Line (L)">╱</button>
      <button type="button" class="tool-btn" data-tool="rect" title="Rectangle (R)">▭</button>
      <button type="button" class="tool-btn" data-tool="ellipse" title="Circle / Ellipse (O)">◯</button>
      <button type="button" class="tool-btn" data-tool="diamond" title="Decision Diamond (D)">◇</button>
    </div>
  </div>

  <!-- ── DOCK POPOVER: FULL INK PALETTE + NIB SIZES ── -->
  <div class="dock-popover" id="inkPop">
    <div class="menu-lbl" style="padding:0 2px;">All Diary Inks</div>
    <div class="ink-pop-row">
      <div class="color-dot active" data-color="#1B2432" style="background:#1B2432" title="Midnight Ink"></div>
      <div class="color-dot" data-color="#1D4ED8" style="background:#1D4ED8" title="Royal Blue Ink"></div>
      <div class="color-dot" data-color="#DC2626" style="background:#DC2626" title="Margin Red"></div>
      <div class="color-dot" data-color="#059669" style="background:#059669" title="Forest Green"></div>
      <div class="color-dot" data-color="#7C3AED" style="background:#7C3AED" title="Plum Violet"></div>
      <div class="color-dot" data-color="#D97706" style="background:#D97706" title="Ochre Gold"></div>
    </div>
    <div class="menu-sep" style="margin:2px 0;"></div>
    <div class="menu-lbl" style="padding:0 2px;">Nib Weight</div>
    <div class="ink-pop-row">
      <button type="button" class="size-btn" data-size="2.0" data-lbl="F" title="Fine Math Nib"><span style="width:5px;height:5px;"></span></button>
      <button type="button" class="size-btn active" data-size="3.2" data-lbl="M" title="Diary Pen"><span style="width:8px;height:8px;"></span></button>
      <button type="button" class="size-btn" data-size="5.6" data-lbl="B" title="Bold Marker"><span style="width:12px;height:12px;"></span></button>
    </div>
  </div>

  <!-- ── BOTTOM-RIGHT COMPACT VIEW PILL (3 CHIPS ONLY) ── -->
  <div class="zoom-pill">
    <button type="button" class="btn sm" id="viewPopBtn" title="Zoom controls, Red Margins &amp; assWrite"><span id="zoomLabel">100%</span> <span class="caret-tiny">▾</span></button>
    <button type="button" class="btn icon-only zoom-lock-btn" id="zoomLockBtn" title="Lock Current Zoom (Pan-Only Smooth Writing)">🔓</button>
    <button type="button" class="btn icon-only asswrite-btn on" id="assWriteQuickBtn" title="Toggle assWrite Offline Auto-Scroll">✦</button>
  </div>

  <!-- ── BOTTOM-RIGHT VIEW & ASSIST POPOVER ── -->
  <div class="menu-pop" id="viewPop" style="bottom:68px;right:18px;min-width:215px;">
    <div class="menu-lbl">Zoom &amp; Canvas</div>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:5px;padding:4px 6px;">
      <button type="button" class="btn sm" id="zoomOutBtn" title="Zoom Out">−</button>
      <button type="button" class="btn sm" id="zoomResetBtn" title="Reset 1:1">1:1</button>
      <button type="button" class="btn sm" id="zoomInBtn" title="Zoom In">＋</button>
    </div>
    <button type="button" class="menu-item" id="fitMarginsBtn"><span>◫ Snap to Red Margins</span></button>
    <div class="menu-sep"></div>
    <button type="button" class="menu-item" id="assWriteToggleBtn"><span>✦ assWrite Auto-Scroll</span><span class="menu-tag on" id="viewAssWriteTag">ON</span></button>
  </div>

  <textarea id="inlineTextInput" rows="2" placeholder="Write on the line..."></textarea>
</div>

<!-- ── ASSREAD DRAFTS MAILBOX MODAL (REVIEW -> EDIT -> APPROVE TO ILEARN OR REQUEST DO-OVER) ── -->
<div class="reviews-modal-bg" id="draftsModalBg">
  <div class="drafts-modal-card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
      <div>
        <div style="font-size:1.06rem;font-weight:800;color:var(--ink);">📬 assRead Drafts Mailbox → iLearn Bridge</div>
        <div id="draftsSummarySub" style="font-size:0.78rem;color:var(--ink-soft);">Passive AI board readings stay here until you review &amp; approve them for iLearn.</div>
      </div>
      <div style="display:flex;gap:7px;flex-wrap:wrap;">
        <button type="button" class="btn sm primary" id="draftsRunAssReadBtn">▶ Read Next Board</button>
        <button type="button" class="btn sm" id="draftsRefreshBtn">↻ Refresh</button>
        <button type="button" class="btn sm" id="draftsCloseBtn">✕</button>
      </div>
    </div>
    <div class="drafts-split">
      <div class="drafts-sidebar" id="draftsListSidebar"></div>
      <div class="draft-editor-pane" id="draftEditorPane">
        <div style="margin:auto;text-align:center;color:var(--ink-soft);font-size:0.86rem;padding:24px;">
          Select a draft on the left or click <strong>▶ Read Next Board</strong> to have <strong>assRead</strong> transcribe a board.
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ── MOBILE APP REVIEWS VIEWER MODAL ── -->
<div class="reviews-modal-bg" id="reviewsModalBg">
  <div class="reviews-modal-card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
      <div>
        <div style="font-size:1.05rem;font-weight:800;color:var(--ink);">⭐ mBoard Mobile Reviews</div>
        <div id="reviewsSummarySub" style="font-size:0.78rem;color:var(--ink-soft);">Synced from mBoard Pad Android</div>
      </div>
      <div style="display:flex;gap:6px;">
        <button type="button" class="btn sm" id="reviewsRefreshBtn">↻ Refresh</button>
        <button type="button" class="btn sm" id="reviewsCloseBtn">✕</button>
      </div>
    </div>
    <div id="reviewsListBody" style="overflow-y:auto;flex:1;display:flex;flex-direction:column;gap:10px;padding-right:4px;"></div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
(() => {
  const canvas = document.getElementById('boardCanvas');
  const ctx = canvas.getContext('2d');

  // ── STATE ──
  const state = {
    view: 'dash', // 'dash' | 'board'
    loaderHidden: false,
    qrMode: 'pair', // 'pair' | 'apk'
    newBoardStyle: 'diary',
    filterStyle: 'all',
    searchQuery: '',
    pendingOpenAfterCreate: false,

    ws: null,
    wsUrl: '',
    lanIp: '',
    lanWs: '',
    wifiSsid: '',
    pairUri: '',
    pairQrSvg: '',
    apkUrl: '',
    apkQrSvg: '',
    apkSizeMb: 0,
    connected: false,
    mobileCount: 0,
    latencyMs: null,
    reconnectDelayMs: 900,

    activeBoardId: null,
    boards: [],
    paperStyle: 'diary', // 'diary' | 'grid' | 'blank'
    boardOrigin: 'gateway', // 'gateway' | 'mobile'
    marginLeft: 36,
    marginRight: 924,
    items: [],
    liveStrokes: new Map(),

    // Phone landscape target frame in world coords (16:9 aligned with diary lines)
    frame: { x: 96, y: 72, w: 960, h: 540 },
    showFrame: true,

    // Remote phone cursor ghost
    remoteCursor: null,

    // Camera (world -> screen: sx = (wx - cam.x) * cam.z)
    cam: { x: 0, y: 0, z: 1.0 },
    zoomLocked: false,

    // Performance-First Deferred Sync (default OFF -> calm batching; Live Sync button turns ON!)
    liveSync: false,
    deferredAdded: new Map(), // id -> full item
    deferredDeleted: new Set(),
    deferredFrameDirty: false,
    deferredTimer: null,
    localUndoStack: [],
    localRedoStack: [],
    riskyToastShownForBoard: null,

    // Agent #1 assWrite (100% Offline Writing Auto-Scroll Companion)
    assWrite: {
      config: { enabled: true, trigger_zone_pct: 76, dwell_ms: 750, scroll_lines: 4, cooldown_ms: 1800 },
      dwellTimer: null,
      animRaf: null,
      chipTimer: null,
      lastScrollTs: 0,
      lastScrollDelta: 0,
      lastScrollAt: 0,
      telemetry: { scrolls: 0, lines_advanced: 0, undos: 0, manual_overrides: 0 },
    },

    // Agent #2 assRead Drafts Mailbox state
    drafts: [],
    draftCounts: { draft: 0, redo_requested: 0, approved: 0 },
    selectedDraftId: null,

    // Tools
    tool: 'pen',
    color: '#1B2432',
    width: 3.2,
    spaceHeld: false,

    // Local interaction
    draggingMode: null,
    activeLocalStroke: null,
    pendingPoints: [],
    lastFlushTs: 0,
    draftShape: null,
    selectedItemId: null,
    dragStartWorld: null,
    dragStartCam: null,
    dragStartClient: null,
    dragStartFrame: null,
    dragItemOrig: null,
    erasedIdsThisSweep: new Set(),

    needsRedraw: true,
  };

  const uid = (prefix) => prefix + '_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-4);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));

  let toastTimer = null;
  function showToast(msg) {
    const el = document.getElementById('toast');
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 2400);
  }

  function copyText(txt, label = 'Copied') {
    if (!txt) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(txt).catch(() => {});
    } else {
      const ta = document.createElement('textarea');
      ta.value = txt; document.body.appendChild(ta); ta.select();
      document.execCommand('copy'); document.body.removeChild(ta);
    }
    showToast(`✓ ${label}: ${txt}`);
  }

  // ── LOADING PAGE CONTROL ──
  function setLoaderStatus(msg) {
    const el = document.getElementById('loaderStatus');
    if (el) el.textContent = msg;
  }

  function dismissLoader() {
    if (state.loaderHidden) return;
    state.loaderHidden = true;
    const loader = document.getElementById('mboardLoader');
    if (!loader) return;
    loader.classList.add('fade-out');
    setTimeout(() => { loader.style.display = 'none'; }, 380);
  }

  // ── VIEW SWITCHING (LANDING DASH <-> BOARD WORKSPACE) ──
  function enterBoardView(boardId, pushHash = true) {
    if (boardId && boardId !== state.activeBoardId) {
      flushDeferredSync('switch');
      state.localUndoStack = [];
      state.localRedoStack = [];
      state.riskyToastShownForBoard = null;
      wsSend({ t: 'board_switch', board_id: boardId });
    }
    state.view = 'board';
    document.getElementById('landingView').classList.add('hidden');
    document.getElementById('boardView').classList.remove('hidden');
    document.getElementById('phonePopover').classList.remove('open');
    if (pushHash && (boardId || state.activeBoardId)) {
      history.replaceState(null, '', '#board=' + encodeURIComponent(boardId || state.activeBoardId));
    }
    resizeCanvas();
    updateReadOnlyBanner();
    updateSyncUi();
    state.needsRedraw = true;
  }

  function enterLandingView(clearHash = true) {
    if (activeTextAnchor) commitInlineText();
    flushDeferredSync('leave');
    flushAssWriteTelemetry();
    cancelAssWriteDwell();
    document.getElementById('phonePopover').classList.remove('open');
    state.view = 'dash';
    updateReadOnlyBanner();
    document.getElementById('boardView').classList.add('hidden');
    document.getElementById('landingView').classList.remove('hidden');
    if (clearHash && location.hash) {
      history.replaceState(null, '', location.pathname + location.search);
    }
    if (state.connected) {
      wsSend({ t: 'list_boards' });
    }
    renderLandingBoards();
    refreshDraftsBadge();
  }

  function updateGreeting() {
    const h = new Date().getHours();
    const g = h < 12 ? 'Good Morning' : (h < 18 ? 'Good Afternoon' : 'Good Evening');
    document.getElementById('heroGreeting').textContent = `${g}, Master Mphathisi.`;
  }
  updateGreeting();

  // ── QR & NETWORK TELEMETRY UI ──
  function renderQrPanels() {
    const box = document.getElementById('dashQrBox');
    const heading = document.getElementById('qrModeHeading');
    const desc = document.getElementById('qrModeDesc');
    const chip = document.getElementById('dashLanChip');
    const popQr = document.getElementById('popoverQrBox');
    const popLan = document.getElementById('lanWsDisplay');

    if (state.qrMode === 'apk') {
      heading.textContent = 'Scan to Install mBoard APK';
      desc.innerHTML = `Point your phone camera here to download <strong>mBoard Pad</strong>${state.apkSizeMb ? ` (${state.apkSizeMb} MB)` : ''} directly over local Wi-Fi.`;
      chip.textContent = state.apkUrl || '/mboard/download_apk.php';
      box.innerHTML = state.apkQrSvg || `<span style="font-size:0.74rem;color:var(--ink-muted);text-align:center;">Connect Wi-Fi to generate APK QR</span>`;
    } else {
      heading.textContent = state.mobileCount > 0 ? 'Phone Slate Linked!' : 'Scan with mBoard APK';
      desc.innerHTML = state.mobileCount > 0
        ? `Your phone is live${state.latencyMs ? ` at <strong>${state.latencyMs} ms</strong>` : ''}. Scan again anytime if Wi-Fi changes.`
        : 'Open <strong>mBoard</strong> on Android and tap <strong>Scan QR</strong> — auto-wakes the relay and connects instantly.';
      chip.textContent = state.lanIp ? `${state.lanIp}:8790` : (state.lanWs || 'Offline');
      box.innerHTML = state.pairQrSvg || `<span style="font-size:0.74rem;color:var(--ink-muted);text-align:center;">Join Wi-Fi to generate Pair QR</span>`;
    }

    popQr.innerHTML = state.pairQrSvg || `<span style="font-size:0.7rem;color:var(--ink-muted);text-align:center;">Offline</span>`;
    popLan.textContent = state.lanIp ? `${state.lanIp}:8790` : (state.lanWs || 'Offline');

    const netDot = document.getElementById('heroNetDot');
    const netBadge = document.getElementById('heroNetBadge');
    const wifiPart = state.wifiSsid ? ` • Wi-Fi: ${state.wifiSsid}` : '';
    if (state.connected) {
      netDot.className = 'status-dot online';
      const phonePart = state.mobileCount > 0
        ? ` • Phone Live${state.latencyMs ? ` (${state.latencyMs}ms)` : ''}`
        : ' • UDP Radar :45459 Active';
      netBadge.textContent = `Relay ${state.lanIp || location.hostname}:8790${wifiPart}${phonePart}`;
    } else {
      netDot.className = 'status-dot warn';
      netBadge.textContent = `Reconnecting Relay${wifiPart}...`;
    }
  }

  // ── MINIATURE BOARD THUMBNAIL RENDERER ──
  function drawMiniPreview(canvasEl, board) {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const rect = canvasEl.getBoundingClientRect();
    const w = Math.max(240, Math.round(rect.width || 300));
    const h = Math.max(135, Math.round(rect.height || 168));
    canvasEl.width = w * dpr;
    canvasEl.height = h * dpr;
    const c = canvasEl.getContext('2d');
    c.setTransform(dpr, 0, 0, dpr, 0, 0);

    // Cream paper base
    c.fillStyle = '#FAF6EE';
    c.fillRect(0, 0, w, h);

    const style = board.paper_style || 'diary';
    if (style === 'diary') {
      c.strokeStyle = 'rgba(108, 149, 196, 0.30)';
      c.lineWidth = 0.8;
      c.beginPath();
      for (let y = 16; y < h; y += 16) {
        c.moveTo(0, y); c.lineTo(w, y);
      }
      c.stroke();
      c.strokeStyle = 'rgba(218, 98, 106, 0.38)';
      c.lineWidth = 1;
      c.beginPath();
      c.moveTo(24, 0); c.lineTo(24, h);
      c.moveTo(26.5, 0); c.lineTo(26.5, h);
      c.stroke();
    } else if (style === 'grid') {
      c.strokeStyle = 'rgba(116, 146, 180, 0.22)';
      c.lineWidth = 0.7;
      c.beginPath();
      for (let x = 16; x < w; x += 16) { c.moveTo(x, 0); c.lineTo(x, h); }
      for (let y = 16; y < h; y += 16) { c.moveTo(0, y); c.lineTo(w, y); }
      c.stroke();
    }

    const prev = board.preview;
    if (!prev || prev.empty) {
      c.fillStyle = 'rgba(138, 147, 162, 0.45)';
      c.font = 'italic 12px Georgia, serif';
      c.textAlign = 'center';
      c.fillText('Fresh blank page — click to write', w / 2, h / 2 + 4);
      return;
    }

    const padX = 12, padY = 10;
    const uw = w - padX * 2, uh = h - padY * 2;
    const mx = (nx) => padX + nx * uw;
    const my = (ny) => padY + ny * uh;

    // Strokes
    if (Array.isArray(prev.strokes)) {
      for (const st of prev.strokes) {
        const pts = st.p;
        if (!pts || !pts.length) continue;
        c.save();
        c.lineCap = 'round';
        c.lineJoin = 'round';
        c.strokeStyle = st.c || '#1B2432';
        if (st.t === 'h') {
          c.globalAlpha = 0.28;
          c.lineWidth = 5.5;
        } else {
          c.globalAlpha = 0.92;
          c.lineWidth = 1.65;
        }
        c.beginPath();
        c.moveTo(mx(pts[0][0]), my(pts[0][1]));
        for (let i = 1; i < pts.length; i++) {
          c.lineTo(mx(pts[i][0]), my(pts[i][1]));
        }
        c.stroke();
        c.restore();
      }
    }

    // Shapes
    if (Array.isArray(prev.shapes)) {
      for (const sh of prev.shapes) {
        c.save();
        c.strokeStyle = sh.c || '#1B2432';
        c.lineWidth = 1.5;
        const x1 = mx(sh.x1), y1 = my(sh.y1), x2 = mx(sh.x2), y2 = my(sh.y2);
        const rx = Math.min(x1, x2), ry = Math.min(y1, y2);
        const rw = Math.abs(x2 - x1), rh = Math.abs(y2 - y1);
        c.beginPath();
        if (sh.s === 'ellipse') {
          c.ellipse(rx + rw / 2, ry + rh / 2, Math.max(1, rw / 2), Math.max(1, rh / 2), 0, 0, Math.PI * 2);
        } else if (sh.s === 'line' || sh.s === 'arrow') {
          c.moveTo(x1, y1); c.lineTo(x2, y2);
        } else if (sh.s === 'diamond') {
          c.moveTo(rx + rw / 2, ry); c.lineTo(rx + rw, ry + rh / 2);
          c.lineTo(rx + rw / 2, ry + rh); c.lineTo(rx, ry + rh / 2); c.closePath();
        } else {
          c.rect(rx, ry, rw, rh);
        }
        c.stroke();
        c.restore();
      }
    }

    // Text snippets
    if (Array.isArray(prev.texts)) {
      for (const tx of prev.texts) {
        const x = mx(tx.x), y = my(tx.y);
        c.save();
        if (tx.st) {
          c.fillStyle = '#FEF3C7';
          c.strokeStyle = 'rgba(217, 119, 6, 0.5)';
          c.fillRect(x, y, 42, 22);
          c.strokeRect(x, y, 42, 22);
        } else {
          c.fillStyle = tx.c || '#1B2432';
          c.font = '500 9px Georgia, serif';
          c.fillText(String(tx.tx || '').slice(0, 18), x, y + 8);
        }
        c.restore();
      }
    }
  }

  function formatUpdated(iso) {
    if (!iso) return 'Just now';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return iso.replace('T', ' ').slice(0, 16);
    const diffSec = Math.floor((Date.now() - d.getTime()) / 1000);
    if (diffSec < 60) return 'Updated just now';
    if (diffSec < 3600) return `Updated ${Math.floor(diffSec / 60)}m ago`;
    if (diffSec < 86400) return `Updated ${Math.floor(diffSec / 3600)}h ago`;
    return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) + ' • ' + d.toTimeString().slice(0, 5);
  }

  // Non-blocking conflict awareness: NEVER lock out editing!
  function isRiskyConflictBoard() {
    return state.boardOrigin === 'mobile' && state.mobileCount <= 0;
  }

  function updateReadOnlyBanner() {
    const el = document.getElementById('readonlyBanner');
    if (el) el.classList.toggle('show', state.view === 'board' && isRiskyConflictBoard());
  }

  function warnIfRiskyOnce() {
    if (isRiskyConflictBoard() && state.riskyToastShownForBoard !== state.activeBoardId) {
      state.riskyToastShownForBoard = state.activeBoardId;
      showToast('⚠ Phone Offline — edits save & will append below last ink on sync.');
    }
    return true;
  }

  function pushLocalUndo() {
    state.localUndoStack.push(JSON.parse(JSON.stringify(state.items)));
    if (state.localUndoStack.length > 35) state.localUndoStack.shift();
    state.localRedoStack = [];
  }

  function deferredPendingCount() {
    return state.deferredAdded.size + state.deferredDeleted.size + (state.deferredFrameDirty ? 1 : 0);
  }

  function updateSyncUi() {
    const syncBtn = document.getElementById('syncNowBtn');
    const liveBtn = document.getElementById('liveSyncBtn');
    const chip = document.getElementById('syncPendingChip');
    const cnt = deferredPendingCount();
    if (syncBtn) {
      syncBtn.classList.toggle('sync-dirty', cnt > 0);
      syncBtn.textContent = cnt > 0 ? `↻ Sync (${cnt})` : '✓ Synced';
    }
    if (liveBtn) {
      liveBtn.classList.toggle('live-on', state.liveSync);
      liveBtn.textContent = state.liveSync ? '⚡ Live: ON' : '⚡ Live: OFF';
    }
    if (chip) {
      chip.classList.toggle('show', cnt > 0);
      chip.textContent = `↻ ${cnt}`;
    }
  }

  function scheduleDeferredSync() {
    updateSyncUi();
    if (state.deferredTimer) clearTimeout(state.deferredTimer);
    state.deferredTimer = setTimeout(() => flushDeferredSync('idle'), 5000);
  }

  function queueDeferredAdd(item) {
    if (!item || !item.id) return;
    state.deferredDeleted.delete(item.id);
    state.deferredAdded.set(item.id, item);
    scheduleDeferredSync();
  }

  function queueDeferredDelete(ids) {
    for (const id of ids) {
      state.deferredAdded.delete(id);
      state.deferredDeleted.add(id);
    }
    scheduleDeferredSync();
  }

  function flushDeferredSync(reason = 'manual') {
    if (state.deferredTimer) {
      clearTimeout(state.deferredTimer);
      state.deferredTimer = null;
    }
    const cnt = deferredPendingCount();
    if (cnt === 0 || !state.connected || !state.activeBoardId) {
      updateSyncUi();
      return;
    }
    wsSend({
      t: 'deferred_batch',
      board_id: state.activeBoardId,
      added: Array.from(state.deferredAdded.values()),
      deleted: Array.from(state.deferredDeleted),
      ...(state.deferredFrameDirty ? { frame: state.frame } : {}),
    });
    state.deferredAdded.clear();
    state.deferredDeleted.clear();
    state.deferredFrameDirty = false;
    updateSyncUi();
    if (reason === 'manual') showToast('✓ Synced edits to Gateway');
  }

  // ── AGENT #1: assWrite (100% OFFLINE AUTO-SCROLL COMPANION) ──
  function loadAssWriteConfig() {
    try {
      const saved = JSON.parse(localStorage.getItem('mboard_asswrite_cfg_v1') || 'null');
      if (saved && typeof saved === 'object') {
        state.assWrite.config = { ...state.assWrite.config, ...saved };
      }
    } catch (_) {}
    updateAssWriteBtn();
    fetch('/mboard/read_api.php?action=agent_config', { cache: 'no-store' })
      .then(r => r.json())
      .then(d => {
        if (d && d.ok && d.asswrite) {
          // Keep user's quick local toggle if explicitly saved? Merge live server tuning cleanly:
          state.assWrite.config = { ...state.assWrite.config, ...d.asswrite };
          try { localStorage.setItem('mboard_asswrite_cfg_v1', JSON.stringify(state.assWrite.config)); } catch (_) {}
          updateAssWriteBtn();
        }
      })
      .catch(() => {});
  }

  function updateAssWriteBtn() {
    const on = !!state.assWrite.config.enabled;
    const qBtn = document.getElementById('assWriteQuickBtn');
    if (qBtn) qBtn.classList.toggle('on', on);
    for (const tid of ['menuAssWriteTag', 'viewAssWriteTag']) {
      const el = document.getElementById(tid);
      if (el) {
        el.textContent = on ? 'ON' : 'OFF';
        el.classList.toggle('on', on);
      }
    }
  }

  function closeAllPopovers(exceptId = null) {
    const ids = ['phonePopover', 'pageMenuPop', 'studioMenuPop', 'dashMorePop', 'insertPop', 'shapesPop', 'inkPop', 'viewPop'];
    for (const id of ids) {
      if (id === exceptId) continue;
      const el = document.getElementById(id);
      if (el) el.classList.remove('open');
    }
  }

  function togglePopover(id, e) {
    if (e) e.stopPropagation();
    const el = document.getElementById(id);
    if (!el) return false;
    const opening = !el.classList.contains('open');
    closeAllPopovers(id);
    el.classList.toggle('open', opening);
    return opening;
  }

  document.addEventListener('click', (e) => {
    const insidePop = e.target.closest('.menu-pop, .dock-popover, .popover');
    if (!insidePop) closeAllPopovers();
  });

  function cancelAssWriteDwell() {
    if (state.assWrite.dwellTimer) {
      clearTimeout(state.assWrite.dwellTimer);
      state.assWrite.dwellTimer = null;
    }
    if (state.assWrite.animRaf) {
      cancelAnimationFrame(state.assWrite.animRaf);
      state.assWrite.animRaf = null;
    }
  }

  function smoothGlideCamY(deltaWorldY, onDone) {
    cancelAssWriteDwell();
    const startY = state.cam.y;
    const targetY = startY + deltaWorldY;
    const dur = 260;
    const t0 = performance.now();
    const step = (now) => {
      const p = Math.min(1, (now - t0) / dur);
      const ease = 1 - Math.pow(1 - p, 3);
      state.cam.y = startY + (targetY - startY) * ease;
      state.needsRedraw = true;
      if (p < 1) {
        state.assWrite.animRaf = requestAnimationFrame(step);
      } else {
        state.assWrite.animRaf = null;
        if (onDone) onDone();
      }
    };
    state.assWrite.animRaf = requestAnimationFrame(step);
  }

  function showAssWriteChip(linesCount) {
    const chip = document.getElementById('assWriteChip');
    const txt = document.getElementById('assWriteChipText');
    if (!chip || !txt) return;
    txt.textContent = `✦ assWrite +${linesCount} lines`;
    chip.classList.add('show');
    if (state.assWrite.chipTimer) clearTimeout(state.assWrite.chipTimer);
    state.assWrite.chipTimer = setTimeout(() => chip.classList.remove('show'), 2600);
  }

  function evaluateAssWriteAfterStroke(stroke) {
    const cfg = state.assWrite.config;
    if (!cfg.enabled || !stroke || !stroke.points || stroke.points.length < 2) return;
    if (stroke.tool !== 'pen' && stroke.tool !== 'highlighter') return;

    let minSx = Infinity, maxSx = -Infinity, minSy = Infinity, maxSy = -Infinity;
    for (const [wx, wy] of stroke.points) {
      const sc = worldToScreen(wx, wy);
      if (sc.x < minSx) minSx = sc.x;
      if (sc.x > maxSx) maxSx = sc.x;
      if (sc.y < minSy) minSy = sc.y;
      if (sc.y > maxSy) maxSy = sc.y;
    }
    const spanPx = Math.hypot(maxSx - minSx, maxSy - minSy);
    if (spanPx < 6) return; // Ignore tiny accidental taps/dots!

    const zoneThreshold = window.innerHeight * ((cfg.trigger_zone_pct || 76) / 100);
    if (maxSy < zoneThreshold) return;

    const now = performance.now();
    if (now - state.assWrite.lastScrollTs < (cfg.cooldown_ms || 1800)) return;

    cancelAssWriteDwell();
    state.assWrite.dwellTimer = setTimeout(() => {
      state.assWrite.dwellTimer = null;
      if (state.draggingMode || state.view !== 'board' || !state.assWrite.config.enabled) return;
      const lines = Math.max(2, Math.min(8, Number(cfg.scroll_lines || 4)));
      const deltaWorld = lines * 36;
      state.assWrite.lastScrollTs = performance.now();
      state.assWrite.lastScrollAt = performance.now();
      state.assWrite.lastScrollDelta = deltaWorld;
      state.assWrite.telemetry.scrolls += 1;
      state.assWrite.telemetry.lines_advanced += lines;
      smoothGlideCamY(deltaWorld);
      showAssWriteChip(lines);
    }, Math.max(300, Number(cfg.dwell_ms || 750)));
  }

  function flushAssWriteTelemetry() {
    const tel = state.assWrite.telemetry;
    if (tel.scrolls === 0 && tel.undos === 0 && tel.manual_overrides === 0) return;
    const payload = {
      agent_id: 'asswrite',
      event: 'batch',
      board_id: state.activeBoardId || '',
      device: 'pc',
      scrolls: tel.scrolls,
      lines_advanced: tel.lines_advanced,
      undos: tel.undos,
      manual_overrides: tel.manual_overrides,
    };
    state.assWrite.telemetry = { scrolls: 0, lines_advanced: 0, undos: 0, manual_overrides: 0 };
    fetch('/mboard/read_api.php?action=telemetry', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    }).catch(() => {});
  }
  setInterval(flushAssWriteTelemetry, 35000);
  window.addEventListener('beforeunload', () => {
    flushDeferredSync('unload');
    flushAssWriteTelemetry();
  });

  function computePcCreationMargins() {
    // At PC writing zoom, place red margins near screen edges with clean minimal inset
    const w = Math.max(760, Math.min(1380, window.innerWidth || 1120));
    const inset = 36;
    return { margin_left: inset, margin_right: Math.round(w - inset) };
  }

  function renderLandingBoards() {
    const grid = document.getElementById('boardsGrid');
    const countPill = document.getElementById('boardsCountPill');
    const statLbl = document.getElementById('dashBoardStat');
    const resumeStrip = document.getElementById('quickResumeStrip');
    const resumeTitle = document.getElementById('quickResumeTitle');

    const total = state.boards.length;
    countPill.textContent = String(total);
    statLbl.textContent = `${total} ${total === 1 ? 'Diary Board' : 'Diary Boards'} Saved`;

    const activeBoard = state.boards.find(b => b.id === state.activeBoardId) || state.boards[0];
    if (activeBoard) {
      resumeStrip.style.display = 'flex';
      resumeTitle.textContent = `${activeBoard.title} (${activeBoard.item_count || 0} items)`;
    } else {
      resumeStrip.style.display = 'none';
    }

    const q = state.searchQuery.trim().toLowerCase();
    const filtered = state.boards.filter(b => {
      if (state.filterStyle !== 'all' && (b.paper_style || 'diary') !== state.filterStyle) return false;
      if (q && !String(b.title || '').toLowerCase().includes(q)) return false;
      return true;
    });

    const styleLabels = { diary: '📖 Diary', grid: '▦ Grid', blank: '⬜ Blank' };

    grid.innerHTML = filtered.map(b => {
      const isAct = b.id === state.activeBoardId;
      const stLbl = styleLabels[b.paper_style || 'diary'] || '📖 Diary';
      const cnt = Number(b.item_count || 0);
      const isMob = (b.origin || 'gateway') === 'mobile';
      const warnTag = isMob && state.mobileCount <= 0 ? ' • ⚠ Offline Risk' : '';
      return `
        <div class="board-card ${isAct ? 'is-active' : ''}" data-open-board="${esc(b.id)}">
          <div class="board-thumb-wrap">
            <canvas class="board-thumb-canvas" data-thumb-id="${esc(b.id)}"></canvas>
            <span class="thumb-badge-tl">${stLbl}</span>
            ${isAct ? `<span class="thumb-badge-tr">● ACTIVE</span>` : ''}
          </div>
          <div class="board-card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:3px;">
              <div class="board-card-title" style="margin:0;">${esc(b.title)}</div>
              <span class="origin-chip ${isMob ? 'mobile' : 'gateway'}">${isMob ? '📱 Mobile' : '💻 Gateway'}${warnTag}</span>
            </div>
            <div class="board-card-meta">${cnt} ${cnt === 1 ? 'item' : 'items'} • ${esc(formatUpdated(b.updated_at))}</div>
          </div>
          <div class="board-card-foot">
            <span class="board-open-lbl">Open Board →</span>
            <div class="board-card-tools">
              <button type="button" class="mini-icon-btn" data-pdf-board="${esc(b.id)}" title="Export Multi-Page PDF">📄</button>
              <button type="button" class="mini-icon-btn" data-rename-board="${esc(b.id)}" title="Rename board">✎</button>
              <button type="button" class="mini-icon-btn del" data-delete-board="${esc(b.id)}" title="Delete board">🗑</button>
            </div>
          </div>
        </div>
      `;
    }).join('') + `
      <div class="new-board-tile" id="gridNewBoardTile">
        <div class="new-board-plus">＋</div>
        <div style="font-weight:800;font-size:0.95rem;color:var(--ink);">New Diary Board</div>
        <div style="font-size:0.76rem;color:var(--ink-soft);">Start a fresh page synced live with your phone</div>
      </div>
    `;

    // Paint live miniature previews onto each board card
    for (const b of filtered) {
      const cvs = grid.querySelector(`canvas[data-thumb-id="${CSS.escape(b.id)}"]`);
      if (cvs) drawMiniPreview(cvs, b);
    }

    // Bind card interactions
    grid.querySelectorAll('[data-open-board]').forEach(el => {
      el.addEventListener('click', () => enterBoardView(el.dataset.openBoard));
    });
    grid.querySelectorAll('[data-pdf-board]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const bid = btn.dataset.pdfBoard;
        showToast('Generating multi-page vector PDF...');
        window.location.href = `/mboard/export_pdf.php?board_id=${encodeURIComponent(bid)}`;
      });
    });
    grid.querySelectorAll('[data-rename-board]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const bid = btn.dataset.renameBoard;
        const cur = state.boards.find(x => x.id === bid);
        const title = prompt('Rename board:', cur?.title || 'Diary Page');
        if (title && title.trim()) {
          wsSend({ t: 'board_rename', board_id: bid, title: title.trim() });
          showToast('Board renamed');
        }
      });
    });
    grid.querySelectorAll('[data-delete-board]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (state.boards.length <= 1) { showToast('Keep at least one diary board'); return; }
        const bid = btn.dataset.deleteBoard;
        const cur = state.boards.find(x => x.id === bid);
        if (confirm(`Delete "${cur?.title || 'this board'}" permanently?`)) {
          wsSend({ t: 'board_delete', board_id: bid });
          showToast('Board deleted');
        }
      });
    });
    const newTile = document.getElementById('gridNewBoardTile');
    if (newTile) {
      newTile.onclick = () => {
        const inp = document.getElementById('dashNewTitle');
        inp.focus();
        inp.scrollIntoView({ behavior: 'smooth', block: 'center' });
      };
    }
  }

  // ── COORDINATE TRANSFORMS ──
  function screenToWorld(sx, sy) {
    return {
      x: sx / state.cam.z + state.cam.x,
      y: sy / state.cam.z + state.cam.y,
    };
  }
  function worldToScreen(wx, wy) {
    return {
      x: (wx - state.cam.x) * state.cam.z,
      y: (wy - state.cam.y) * state.cam.z,
    };
  }

  function resizeCanvas() {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.floor(window.innerWidth * dpr);
    canvas.height = Math.floor(window.innerHeight * dpr);
    canvas.style.width = window.innerWidth + 'px';
    canvas.style.height = window.innerHeight + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    state.needsRedraw = true;
  }
  window.addEventListener('resize', resizeCanvas);
  resizeCanvas();

  // ── WEBSOCKET BRIDGE ──
  function wsSend(obj) {
    if (state.ws && state.ws.readyState === WebSocket.OPEN) {
      state.ws.send(JSON.stringify(obj));
    }
  }

  function updateStatusBadge() {
    const btn = document.getElementById('phoneStatusBtn');
    const lbl = document.getElementById('phoneStatusLabel');
    const dBtn = document.getElementById('dashPhonePill');
    const dDot = document.getElementById('dashPhoneDot');
    const dLbl = document.getElementById('dashPhoneLbl');

    if (!state.connected) {
      btn.classList.remove('linked');
      lbl.textContent = 'Reconnecting...';
      dBtn.classList.remove('linked');
      dDot.className = 'status-dot warn';
      dLbl.textContent = 'Reconnecting...';
      renderQrPanels();
      return;
    }
    if (state.mobileCount > 0) {
      btn.classList.add('linked');
      dBtn.classList.add('linked');
      dDot.className = 'status-dot online';
      const msTxt = state.latencyMs !== null ? ` • ${state.latencyMs} ms` : '';
      lbl.textContent = `Phone Linked${msTxt}`;
      dLbl.textContent = `Phone Linked${msTxt}`;
    } else {
      btn.classList.remove('linked');
      dBtn.classList.remove('linked');
      dDot.className = 'status-dot';
      lbl.textContent = 'Pair Phone (QR)';
      dLbl.textContent = 'Phone Standby';
    }
    renderQrPanels();
  }

  function renderBoardSelector() {
    const sel = document.getElementById('boardSelect');
    sel.innerHTML = '';
    for (const b of state.boards) {
      const opt = document.createElement('option');
      opt.value = b.id;
      opt.textContent = b.title;
      if (b.id === state.activeBoardId) opt.selected = true;
      sel.appendChild(opt);
    }
  }

  function updatePaperBtnLabel() {
    const tag = document.getElementById('paperStyleTag');
    const labels = {
      diary: 'Diary',
      grid: 'Grid',
      blank: 'Blank',
    };
    if (tag) tag.textContent = labels[state.paperStyle] || 'Diary';
  }

  async function fetchApiInfo(forceArp = false) {
    try {
      const url = '/mboard/api.php' + (forceArp ? '?force_arp=1' : '');
      const res = await fetch(url, { cache: 'no-store' });
      const data = await res.json();
      state.wsUrl = data.browser_ws || (`ws://${location.hostname}:8790`);
      state.lanIp = data.lan_ip || location.hostname;
      state.lanWs = data.lan_ws || state.wsUrl;
      state.wifiSsid = data.wifi_ssid || '';
      state.pairUri = data.pair_uri || '';
      state.pairQrSvg = data.pair_qr_svg || '';
      state.apkUrl = data.apk_url || '/mboard/download_apk.php';
      state.apkQrSvg = data.apk_qr_svg || '';
      state.apkSizeMb = data.apk_size_mb || 0;
      if (Array.isArray(data.boards) && data.boards.length && !state.boards.length) {
        state.boards = data.boards;
        state.activeBoardId = data.active_board_id || data.boards[0].id;
        renderBoardSelector();
        renderLandingBoards();
      }
      renderQrPanels();
      return data;
    } catch (_) {
      state.wsUrl = state.wsUrl || `ws://${location.hostname}:8790`;
      renderQrPanels();
      return null;
    }
  }

  function connectWs() {
    if (!state.wsUrl) return;
    try {
      const ws = new WebSocket(state.wsUrl);
      state.ws = ws;

      ws.onopen = () => {
        state.connected = true;
        state.reconnectDelayMs = 900;
        setLoaderStatus('Syncing Diary Boards...');
        wsSend({ t: 'hello', role: 'desktop' });
        wsSend({ t: 'ping', ts: performance.now() });
        updateStatusBadge();
      };

      ws.onmessage = (ev) => {
        let msg;
        try { msg = JSON.parse(ev.data); } catch (_) { return; }
        const t = msg.t;

        if (t === 'pong') {
          state.latencyMs = Math.max(1, Math.round(performance.now() - (msg.ts || 0)));
          updateStatusBadge();
          return;
        }
        if (t === 's0') {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          state.liveStrokes.set(msg.id, {
            id: msg.id,
            type: 'stroke',
            tool: msg.tool || 'pen',
            color: msg.color || '#1B2432',
            width: msg.width || 2.8,
            points: [[msg.x, msg.y]],
          });
          state.remoteCursor = { x: msg.x, y: msg.y, down: true, color: msg.color || '#1B2432', ts: performance.now() };
          state.needsRedraw = true;
          return;
        }
        if (t === 'sp') {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          const st = state.liveStrokes.get(msg.id);
          if (st && Array.isArray(msg.pts) && msg.pts.length) {
            for (const p of msg.pts) st.points.push(p);
            const last = msg.pts[msg.pts.length - 1];
            state.remoteCursor = { x: last[0], y: last[1], down: true, color: st.color, ts: performance.now() };
            state.needsRedraw = true;
          }
          return;
        }
        if (t === 's1') {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          if (msg.item) {
            state.liveStrokes.delete(msg.item.id);
            const idx = state.items.findIndex(it => it.id === msg.item.id);
            if (idx >= 0) state.items[idx] = msg.item;
            else state.items.push(msg.item);
            if (state.remoteCursor) state.remoteCursor.down = false;
            state.needsRedraw = true;
          }
          return;
        }
        if (t === 's_abort' && msg.id) {
          state.liveStrokes.delete(msg.id);
          state.needsRedraw = true;
          return;
        }
        if (t === 'batch_ack' || t === 's1_ack') {
          if (msg.risky) warnIfRiskyOnce();
          return;
        }
        if (t === 'undo_empty') {
          if (state.localUndoStack.length > 0) {
            state.localRedoStack.push(JSON.parse(JSON.stringify(state.items)));
            state.items = state.localUndoStack.pop();
            wsSend({ t: 'replace_items_local', board_id: state.activeBoardId, items: state.items });
            state.needsRedraw = true;
          }
          return;
        }
        if (t === 'redo_empty') {
          if (state.localRedoStack.length > 0) {
            state.localUndoStack.push(JSON.parse(JSON.stringify(state.items)));
            state.items = state.localRedoStack.pop();
            wsSend({ t: 'replace_items_local', board_id: state.activeBoardId, items: state.items });
            state.needsRedraw = true;
          }
          return;
        }
        if (t === 'cur') {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          state.remoteCursor = { x: msg.x, y: msg.y, down: !!msg.down, color: msg.color || '#1D4ED8', ts: performance.now() };
          state.needsRedraw = true;
          return;
        }
        if (t === 'conflict_warning') {
          warnIfRiskyOnce();
          updateReadOnlyBanner();
          return;
        }
        if (t === 'board_synced' && msg.board) {
          if (msg.board.id === state.activeBoardId) {
            state.items = msg.board.items || [];
            state.paperStyle = msg.board.paper_style || 'diary';
            state.boardOrigin = msg.board.origin || 'gateway';
            if (msg.board.margin_left != null) state.marginLeft = Number(msg.board.margin_left);
            if (msg.board.margin_right != null) state.marginRight = Number(msg.board.margin_right);
            if (msg.board.frame) state.frame = msg.board.frame;
            state.needsRedraw = true;
            updateReadOnlyBanner();
            if (msg.conflict_appended) {
              showToast('⚠ Offline edits merged safely below last ink!');
            }
          }
          return;
        }
        if (t === 'board_deleted') {
          state.boards = msg.boards || [];
          if (msg.board_id === state.activeBoardId && msg.active_board_id) {
            state.activeBoardId = msg.active_board_id;
            wsSend({ t: 'board_switch', board_id: state.activeBoardId });
          }
          renderBoardSelector();
          renderLandingBoards();
          return;
        }
        if (t === 'sync_state') {
          state.activeBoardId = msg.active_board_id;
          state.boards = msg.boards || [];
          if (msg.board) {
            state.items = msg.board.items || [];
            state.paperStyle = msg.board.paper_style || 'diary';
            state.boardOrigin = msg.board.origin || 'gateway';
            state.marginLeft = msg.board.margin_left != null ? Number(msg.board.margin_left) : 36;
            state.marginRight = msg.board.margin_right != null ? Number(msg.board.margin_right) : 924;
            if (msg.board.frame) state.frame = msg.board.frame;
          }
          if (msg.net && msg.net.lan_ip) {
            state.lanIp = msg.net.lan_ip;
            if (msg.net.ssid !== undefined) state.wifiSsid = msg.net.ssid;
          }
          state.liveStrokes.clear();
          state.mobileCount = msg.peers?.mobile || 0;
          renderBoardSelector();
          updatePaperBtnLabel();
          updateStatusBadge();
          updateReadOnlyBanner();
          renderLandingBoards();
          state.needsRedraw = true;

          if (state.pendingOpenAfterCreate && state.activeBoardId) {
            state.pendingOpenAfterCreate = false;
            enterBoardView(state.activeBoardId);
          }

          setLoaderStatus(`${state.boards.length} Diary Boards Ready`);
          setTimeout(dismissLoader, 240);
          return;
        }
        if (t === 'boards_list') {
          if (msg.active_board_id && !state.activeBoardId) state.activeBoardId = msg.active_board_id;
          state.boards = msg.boards || [];
          if (msg.peers) state.mobileCount = msg.peers.mobile || 0;
          renderBoardSelector();
          renderLandingBoards();
          updateReadOnlyBanner();
          return;
        }
        if (t === 'peers') {
          state.mobileCount = msg.peers?.mobile || 0;
          updateStatusBadge();
          updateReadOnlyBanner();
          renderLandingBoards();
          return;
        }
        if (t === 'add' && msg.item) {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          const idx = state.items.findIndex(it => it.id === msg.item.id);
          if (idx >= 0) state.items[idx] = msg.item;
          else state.items.push(msg.item);
          state.needsRedraw = true;
          return;
        }
        if (t === 'upd' && msg.item) {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          const idx = state.items.findIndex(it => it.id === msg.item.id);
          if (idx >= 0) state.items[idx] = msg.item;
          state.needsRedraw = true;
          return;
        }
        if (t === 'del' && Array.isArray(msg.ids)) {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          const rm = new Set(msg.ids);
          state.items = state.items.filter(it => !rm.has(it.id));
          if (rm.has(state.selectedItemId)) state.selectedItemId = null;
          state.needsRedraw = true;
          return;
        }
        if (t === 'replace_items' && Array.isArray(msg.items)) {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          state.items = msg.items;
          state.liveStrokes.clear();
          state.needsRedraw = true;
          return;
        }
        if (t === 'frame' && msg.frame) {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          state.frame = msg.frame;
          state.needsRedraw = true;
          return;
        }
        if (t === 'paper_style' && msg.style) {
          if (msg.board_id && msg.board_id !== state.activeBoardId) return;
          state.paperStyle = msg.style;
          updatePaperBtnLabel();
          state.needsRedraw = true;
          return;
        }
      };

      ws.onclose = () => {
        state.connected = false;
        state.mobileCount = 0;
        updateStatusBadge();
        const wait = state.reconnectDelayMs;
        state.reconnectDelayMs = Math.min(3500, Math.round(state.reconnectDelayMs * 1.4));
        setTimeout(async () => {
          await fetchApiInfo(false);
          connectWs();
        }, wait);
      };
      ws.onerror = () => { try { ws.close(); } catch (_) {} };
    } catch (_) {
      setTimeout(connectWs, 1500);
    }
  }

  setInterval(() => {
    if (state.connected) wsSend({ t: 'ping', ts: performance.now() });
  }, 5000);

  async function bootstrap() {
    setLoaderStatus('Waking mBoard Relay & Detecting Wi-Fi...');
    await fetchApiInfo(false);
    setLoaderStatus('Connecting Live Ink Relay...');
    connectWs();

    // Respect direct board hash (e.g. page refresh while working inside a board)
    const m = location.hash.match(/^#board=([^&]+)/);
    if (m && m[1]) {
      const targetId = decodeURIComponent(m[1]);
      enterBoardView(targetId, false);
    }

    loadAssWriteConfig();
    refreshDraftsBadge();
    updateSyncUi();

    // Safety fallback so loader never stalls even if WS takes longer
    setTimeout(dismissLoader, 1600);
  }

  // ── PAPER BACKGROUND RENDERING (WARM RULED DIARY LINES — UNCHANGED) ──
  function drawPaperBackground(targetCtx, width, height, cam, style) {
    targetCtx.fillStyle = '#FAF6EE';
    targetCtx.fillRect(0, 0, width, height);

    const z = cam.z;
    const worldLeft = cam.x;
    const worldTop = cam.y;
    const worldRight = cam.x + width / z;
    const worldBottom = cam.y + height / z;

    if (style === 'diary') {
      const lineSpacing = 36;
      const firstY = Math.floor(worldTop / lineSpacing) * lineSpacing;

      targetCtx.lineWidth = Math.max(0.7, 1 * Math.min(z, 1.3));
      targetCtx.strokeStyle = 'rgba(108, 149, 196, 0.34)';
      targetCtx.beginPath();
      for (let wy = firstY; wy <= worldBottom; wy += lineSpacing) {
        const sy = (wy - cam.y) * z;
        targetCtx.moveTo(0, sy);
        targetCtx.lineTo(width, sy);
      }
      targetCtx.stroke();
    } else if (style === 'grid') {
      const step = 32;
      const firstX = Math.floor(worldLeft / step) * step;
      const firstY = Math.floor(worldTop / step) * step;
      targetCtx.lineWidth = 0.9;
      targetCtx.strokeStyle = 'rgba(116, 146, 180, 0.24)';
      targetCtx.beginPath();
      for (let wx = firstX; wx <= worldRight; wx += step) {
        const sx = (wx - cam.x) * z;
        targetCtx.moveTo(sx, 0);
        targetCtx.lineTo(sx, height);
      }
      for (let wy = firstY; wy <= worldBottom; wy += step) {
        const sy = (wy - cam.y) * z;
        targetCtx.moveTo(0, sy);
        targetCtx.lineTo(width, sy);
      }
      targetCtx.stroke();
    }

    // Infinite Vertical Red Margin Rails (-∞ to +∞) sized to board origin (PC vs Mobile)
    const leftRail = (state.marginLeft - cam.x) * z;
    const rightRail = (state.marginRight - cam.x) * z;
    targetCtx.save();
    targetCtx.strokeStyle = 'rgba(218, 72, 82, 0.48)';
    targetCtx.lineWidth = Math.max(1.1, 1.35 * Math.min(z, 1.4));
    targetCtx.beginPath();
    if (leftRail >= -4 && leftRail <= width + 4) {
      targetCtx.moveTo(leftRail, 0);
      targetCtx.lineTo(leftRail, height);
    }
    if (rightRail >= -4 && rightRail <= width + 4) {
      targetCtx.moveTo(rightRail, 0);
      targetCtx.lineTo(rightRail, height);
    }
    targetCtx.stroke();
    targetCtx.restore();
  }

  // ── SMOOTH QUADRATIC INK & ITEM RENDERING (UNCHANGED) ──
  function drawStroke(targetCtx, st) {
    const pts = st.points;
    if (!pts || pts.length === 0) return;
    targetCtx.save();
    targetCtx.lineCap = 'round';
    targetCtx.lineJoin = 'round';
    if (st.tool === 'highlighter') {
      targetCtx.globalAlpha = 0.28;
      targetCtx.lineWidth = Math.max(14, (st.width || 3.2) * 5.2);
    } else {
      targetCtx.globalAlpha = 1.0;
      targetCtx.lineWidth = st.width || 2.8;
    }
    targetCtx.strokeStyle = st.color || '#1B2432';
    targetCtx.beginPath();
    targetCtx.moveTo(pts[0][0], pts[0][1]);
    if (pts.length === 1) {
      targetCtx.lineTo(pts[0][0] + 0.4, pts[0][1] + 0.4);
    } else if (pts.length === 2) {
      targetCtx.lineTo(pts[1][0], pts[1][1]);
    } else {
      for (let i = 1; i < pts.length - 1; i++) {
        const mx = (pts[i][0] + pts[i + 1][0]) * 0.5;
        const my = (pts[i][1] + pts[i + 1][1]) * 0.5;
        targetCtx.quadraticCurveTo(pts[i][0], pts[i][1], mx, my);
      }
      const last = pts[pts.length - 1];
      targetCtx.lineTo(last[0], last[1]);
    }
    targetCtx.stroke();
    targetCtx.restore();
  }

  function drawShape(targetCtx, sh) {
    targetCtx.save();
    targetCtx.strokeStyle = sh.color || '#1B2432';
    targetCtx.lineWidth = sh.width || 2.8;
    targetCtx.lineCap = 'round';
    targetCtx.lineJoin = 'round';

    const { x1, y1, x2, y2 } = sh;
    const minX = Math.min(x1, x2), minY = Math.min(y1, y2);
    const w = Math.abs(x2 - x1), h = Math.abs(y2 - y1);

    targetCtx.beginPath();
    if (sh.shape === 'rect') {
      targetCtx.roundRect(minX, minY, w, h, 6);
      targetCtx.stroke();
    } else if (sh.shape === 'ellipse') {
      targetCtx.ellipse(minX + w / 2, minY + h / 2, Math.max(1, w / 2), Math.max(1, h / 2), 0, 0, Math.PI * 2);
      targetCtx.stroke();
    } else if (sh.shape === 'diamond') {
      const cx = minX + w / 2, cy = minY + h / 2;
      targetCtx.moveTo(cx, minY);
      targetCtx.lineTo(minX + w, cy);
      targetCtx.lineTo(cx, minY + h);
      targetCtx.lineTo(minX, cy);
      targetCtx.closePath();
      targetCtx.stroke();
    } else if (sh.shape === 'line' || sh.shape === 'arrow') {
      targetCtx.moveTo(x1, y1);
      targetCtx.lineTo(x2, y2);
      targetCtx.stroke();
      if (sh.shape === 'arrow') {
        const ang = Math.atan2(y2 - y1, x2 - x1);
        const head = Math.max(11, (sh.width || 2.8) * 4.2);
        targetCtx.beginPath();
        targetCtx.moveTo(x2, y2);
        targetCtx.lineTo(x2 - head * Math.cos(ang - 0.45), y2 - head * Math.sin(ang - 0.45));
        targetCtx.moveTo(x2, y2);
        targetCtx.lineTo(x2 - head * Math.cos(ang + 0.45), y2 - head * Math.sin(ang + 0.45));
        targetCtx.stroke();
      }
    }
    targetCtx.restore();
  }

  function drawTextItem(targetCtx, it) {
    targetCtx.save();
    const fs = it.fontSize || 20;
    const lines = String(it.text || '').split('\n');
    const lh = fs * 1.45;
    targetCtx.font = `500 ${fs}px Georgia, "Times New Roman", serif`;

    if (it.sticky) {
      let maxW = 140;
      for (const l of lines) maxW = Math.max(maxW, targetCtx.measureText(l).width + 28);
      const boxH = Math.max(70, lines.length * lh + 26);
      targetCtx.fillStyle = '#FEF3C7';
      targetCtx.strokeStyle = 'rgba(217, 119, 6, 0.42)';
      targetCtx.lineWidth = 1.4;
      targetCtx.shadowColor = 'rgba(45, 36, 22, 0.12)';
      targetCtx.shadowBlur = 12;
      targetCtx.shadowOffsetY = 4;
      targetCtx.beginPath();
      targetCtx.roundRect(it.x, it.y, maxW, boxH, 10);
      targetCtx.fill();
      targetCtx.shadowColor = 'transparent';
      targetCtx.stroke();
      targetCtx.fillStyle = '#1B2432';
      lines.forEach((l, i) => targetCtx.fillText(l, it.x + 14, it.y + 14 + fs + i * lh));
    } else {
      targetCtx.fillStyle = it.color || '#1B2432';
      lines.forEach((l, i) => targetCtx.fillText(l, it.x, it.y + fs + i * lh));
    }
    targetCtx.restore();
  }

  function drawItem(targetCtx, it) {
    if (it.type === 'stroke') drawStroke(targetCtx, it);
    else if (it.type === 'shape') drawShape(targetCtx, it);
    else if (it.type === 'text') drawTextItem(targetCtx, it);
  }

  function getItemBounds(it) {
    if (it.type === 'stroke' && it.points?.length) {
      let x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
      for (const [px, py] of it.points) {
        if (px < x1) x1 = px; if (py < y1) y1 = py;
        if (px > x2) x2 = px; if (py > y2) y2 = py;
      }
      const pad = Math.max(6, (it.width || 3) * 1.5);
      return { x: x1 - pad, y: y1 - pad, w: (x2 - x1) + pad * 2, h: (y2 - y1) + pad * 2 };
    }
    if (it.type === 'shape') {
      const x = Math.min(it.x1, it.x2) - 6, y = Math.min(it.y1, it.y2) - 6;
      return { x, y, w: Math.abs(it.x2 - it.x1) + 12, h: Math.abs(it.y2 - it.y1) + 12 };
    }
    if (it.type === 'text') {
      const lines = String(it.text || '').split('\n');
      const fs = it.fontSize || 20;
      const w = Math.max(120, ...lines.map(l => l.length * fs * 0.56)) + (it.sticky ? 28 : 8);
      const h = Math.max(it.sticky ? 70 : fs + 8, lines.length * fs * 1.45 + (it.sticky ? 26 : 8));
      return { x: it.x, y: it.y, w, h };
    }
    return { x: 0, y: 0, w: 0, h: 0 };
  }

  function drawPhoneFrameOverlay() {
    if (!state.showFrame) return;
    const f = state.frame;
    const tl = worldToScreen(f.x, f.y);
    const sw = f.w * state.cam.z;
    const sh = f.h * state.cam.z;
    const linked = state.mobileCount > 0;

    ctx.save();
    ctx.strokeStyle = linked ? 'rgba(5, 150, 105, 0.58)' : 'rgba(29, 78, 216, 0.34)';
    ctx.lineWidth = linked ? 1.8 : 1.3;
    ctx.setLineDash([8, 6]);
    ctx.beginPath();
    ctx.roundRect(tl.x, tl.y, sw, sh, 10);
    ctx.stroke();
    ctx.setLineDash([]);

    const pillText = linked ? '📱 Phone Slate (Live) — Drag' : '📱 Phone Slate Frame — Drag';
    ctx.font = '700 11.5px -apple-system, BlinkMacSystemFont, sans-serif';
    const tw = ctx.measureText(pillText).width + 18;
    const ph = 24;
    ctx.fillStyle = linked ? 'rgba(5, 150, 105, 0.92)' : 'rgba(29, 78, 216, 0.84)';
    ctx.beginPath();
    ctx.roundRect(tl.x, tl.y - ph - 4, tw, ph, 8);
    ctx.fill();
    ctx.fillStyle = '#FAF6EE';
    ctx.fillText(pillText, tl.x + 9, tl.y - 12);

    ctx.fillStyle = linked ? '#059669' : '#1D4ED8';
    ctx.beginPath();
    ctx.roundRect(tl.x + sw - 7, tl.y + sh - 7, 14, 14, 4);
    ctx.fill();
    ctx.restore();
  }

  function renderFrame() {
    if (state.view === 'board' && state.needsRedraw) {
      state.needsRedraw = false;
      const w = window.innerWidth, h = window.innerHeight;
      drawPaperBackground(ctx, w, h, state.cam, state.paperStyle);

      ctx.save();
      ctx.scale(state.cam.z, state.cam.z);
      ctx.translate(-state.cam.x, -state.cam.y);

      for (const it of state.items) drawItem(ctx, it);
      for (const st of state.liveStrokes.values()) drawStroke(ctx, st);
      if (state.activeLocalStroke) drawStroke(ctx, state.activeLocalStroke);
      if (state.draftShape) drawShape(ctx, state.draftShape);

      if (state.selectedItemId) {
        const sel = state.items.find(it => it.id === state.selectedItemId);
        if (sel) {
          const b = getItemBounds(sel);
          ctx.save();
          ctx.strokeStyle = '#1D4ED8';
          ctx.lineWidth = 1.5 / state.cam.z;
          ctx.setLineDash([5 / state.cam.z, 4 / state.cam.z]);
          ctx.strokeRect(b.x, b.y, b.w, b.h);
          ctx.restore();
        }
      }

      if (state.remoteCursor && performance.now() - state.remoteCursor.ts < 3500) {
        const rc = state.remoteCursor;
        ctx.save();
        ctx.beginPath();
        ctx.arc(rc.x, rc.y, (rc.down ? 6 : 4.5) / state.cam.z, 0, Math.PI * 2);
        ctx.fillStyle = rc.down ? rc.color : 'rgba(5, 150, 105, 0.65)';
        ctx.fill();
        ctx.lineWidth = 2 / state.cam.z;
        ctx.strokeStyle = '#FAF6EE';
        ctx.stroke();
        ctx.restore();
      }
      ctx.restore();

      drawPhoneFrameOverlay();
    }
    requestAnimationFrame(renderFrame);
  }
  requestAnimationFrame(renderFrame);

  // ── HIT TESTING (UNCHANGED) ──
  function hitTestFrameHandle(sx, sy) {
    if (!state.showFrame) return null;
    const tl = worldToScreen(state.frame.x, state.frame.y);
    const sw = state.frame.w * state.cam.z;
    const sh = state.frame.h * state.cam.z;
    if (Math.abs(sx - (tl.x + sw)) <= 14 && Math.abs(sy - (tl.y + sh)) <= 14) return 'frame-resize';
    if (sx >= tl.x && sx <= tl.x + 210 && sy >= tl.y - 30 && sy <= tl.y + 4) return 'frame-move';
    return null;
  }

  function distToSegment(px, py, x1, y1, x2, y2) {
    const dx = x2 - x1, dy = y2 - y1;
    const lenSq = dx * dx + dy * dy;
    if (lenSq === 0) return Math.hypot(px - x1, py - y1);
    const t = Math.max(0, Math.min(1, ((px - x1) * dx + (py - y1) * dy) / lenSq));
    return Math.hypot(px - (x1 + t * dx), py - (y1 + t * dy));
  }

  function hitTestItem(wx, wy, tol = 12) {
    const t = tol / state.cam.z;
    for (let i = state.items.length - 1; i >= 0; i--) {
      const it = state.items[i];
      if (it.type === 'stroke' && it.points?.length) {
        const b = getItemBounds(it);
        if (wx < b.x - t || wx > b.x + b.w + t || wy < b.y - t || wy > b.y + b.h + t) continue;
        for (let j = 0; j < it.points.length - 1; j++) {
          if (distToSegment(wx, wy, it.points[j][0], it.points[j][1], it.points[j + 1][0], it.points[j + 1][1]) <= t + (it.width || 3)) {
            return it;
          }
        }
      } else {
        const b = getItemBounds(it);
        if (wx >= b.x - t && wx <= b.x + b.w + t && wy >= b.y - t && wy <= b.y + b.h + t) return it;
      }
    }
    return null;
  }

  // ── INLINE TEXT ENTRY (UNCHANGED) ──
  const textEl = document.getElementById('inlineTextInput');
  let activeTextAnchor = null;

  function openInlineText(wx, wy, isSticky) {
    const sc = worldToScreen(wx, wy);
    activeTextAnchor = { x: wx, y: wy, sticky: isSticky };
    textEl.value = '';
    textEl.style.left = Math.min(window.innerWidth - 200, Math.max(16, sc.x)) + 'px';
    textEl.style.top = Math.min(window.innerHeight - 100, Math.max(66, sc.y)) + 'px';
    textEl.style.background = isSticky ? '#FEF3C7' : 'rgba(250, 246, 238, 0.96)';
    textEl.style.color = isSticky ? '#1B2432' : state.color;
    textEl.style.display = 'block';
    setTimeout(() => textEl.focus(), 10);
  }

  function commitInlineText() {
    if (!activeTextAnchor) return;
    const val = textEl.value.trim();
    textEl.style.display = 'none';
    const anchor = activeTextAnchor;
    activeTextAnchor = null;
    if (!val) return;
    const item = {
      id: uid('txt'),
      type: 'text',
      text: val,
      x: Math.round(anchor.x * 10) / 10,
      y: Math.round(anchor.y * 10) / 10,
      color: state.color,
      fontSize: 20,
      sticky: !!anchor.sticky,
    };
    pushLocalUndo();
    warnIfRiskyOnce();
    state.items.push(item);
    if (state.liveSync) {
      wsSend({ t: 'add', board_id: state.activeBoardId, item });
    } else {
      queueDeferredAdd(item);
    }
    state.needsRedraw = true;
  }

  textEl.addEventListener('blur', commitInlineText);
  textEl.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { activeTextAnchor = null; textEl.style.display = 'none'; }
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey || !e.shiftKey)) {
      e.preventDefault();
      commitInlineText();
    }
  });

  // ── POINTER EVENTS (NON-BLOCKING + DEFERRED SYNC + ASSWRITE YIELD) ──
  canvas.addEventListener('pointerdown', (e) => {
    cancelAssWriteDwell();
    if (activeTextAnchor) commitInlineText();
    closeAllPopovers();
    canvas.setPointerCapture(e.pointerId);

    const sx = e.clientX, sy = e.clientY;
    const wpt = screenToWorld(sx, sy);

    const fHandle = hitTestFrameHandle(sx, sy);
    if (fHandle) {
      state.draggingMode = fHandle;
      state.dragStartWorld = wpt;
      state.dragStartFrame = { ...state.frame };
      return;
    }

    if (e.button === 1 || state.spaceHeld) {
      state.draggingMode = 'pan';
      state.dragStartClient = { x: sx, y: sy };
      state.dragStartCam = { ...state.cam };
      return;
    }

    if (state.tool === 'text' || state.tool === 'sticky') {
      warnIfRiskyOnce();
      openInlineText(wpt.x, wpt.y, state.tool === 'sticky');
      return;
    }

    if (state.tool === 'select') {
      const hit = hitTestItem(wpt.x, wpt.y, 12);
      if (hit) {
        pushLocalUndo();
        warnIfRiskyOnce();
        state.selectedItemId = hit.id;
        state.draggingMode = 'item-move';
        state.dragStartWorld = wpt;
        state.dragItemOrig = JSON.parse(JSON.stringify(hit));
      } else {
        state.selectedItemId = null;
        state.draggingMode = 'pan';
        state.dragStartClient = { x: sx, y: sy };
        state.dragStartCam = { ...state.cam };
      }
      state.needsRedraw = true;
      return;
    }

    if (state.tool === 'eraser') {
      pushLocalUndo();
      warnIfRiskyOnce();
      state.draggingMode = 'erase';
      state.erasedIdsThisSweep.clear();
      const hit = hitTestItem(wpt.x, wpt.y, 16);
      if (hit) {
        state.erasedIdsThisSweep.add(hit.id);
        state.items = state.items.filter(it => it.id !== hit.id);
        state.needsRedraw = true;
      }
      return;
    }

    if (state.tool === 'pen' || state.tool === 'highlighter') {
      warnIfRiskyOnce();
      const id = uid('st');
      const st = {
        id,
        type: 'stroke',
        tool: state.tool,
        color: state.color,
        width: state.width,
        points: [[wpt.x, wpt.y]],
      };
      state.activeLocalStroke = st;
      state.pendingPoints = [];
      state.lastFlushTs = performance.now();
      state.draggingMode = 'draw';
      if (state.liveSync) {
        wsSend({ t: 's0', board_id: state.activeBoardId, id, tool: st.tool, color: st.color, width: st.width, x: wpt.x, y: wpt.y });
      }
      state.needsRedraw = true;
      return;
    }

    warnIfRiskyOnce();
    state.draggingMode = 'shape';
    state.draftShape = {
      id: uid('sh'),
      type: 'shape',
      shape: state.tool,
      color: state.color,
      width: state.width,
      x1: wpt.x, y1: wpt.y, x2: wpt.x, y2: wpt.y,
    };
    state.needsRedraw = true;
  });

  canvas.addEventListener('pointermove', (e) => {
    const sx = e.clientX, sy = e.clientY;
    const wpt = screenToWorld(sx, sy);

    if (!state.draggingMode) {
      const fh = hitTestFrameHandle(sx, sy);
      if (fh === 'frame-move') canvas.style.cursor = 'grab';
      else if (fh === 'frame-resize') canvas.style.cursor = 'nwse-resize';
      else if (state.spaceHeld || state.tool === 'select') canvas.style.cursor = 'default';
      else if (state.tool === 'text' || state.tool === 'sticky') canvas.style.cursor = 'text';
      else canvas.style.cursor = 'crosshair';
      return;
    }

    if (state.draggingMode === 'pan') {
      state.cam.x = state.dragStartCam.x - (sx - state.dragStartClient.x) / state.cam.z;
      state.cam.y = state.dragStartCam.y - (sy - state.dragStartClient.y) / state.cam.z;
      state.needsRedraw = true;
      return;
    }

    if (state.draggingMode === 'frame-move') {
      state.frame.x = state.dragStartFrame.x + (wpt.x - state.dragStartWorld.x);
      state.frame.y = state.dragStartFrame.y + (wpt.y - state.dragStartWorld.y);
      state.needsRedraw = true;
      return;
    }

    if (state.draggingMode === 'frame-resize') {
      const nw = Math.max(320, state.dragStartFrame.w + (wpt.x - state.dragStartWorld.x));
      state.frame.w = nw;
      state.frame.h = Math.round(nw * 9 / 16);
      state.needsRedraw = true;
      return;
    }

    if (state.draggingMode === 'item-move' && state.selectedItemId && state.dragItemOrig) {
      const dx = wpt.x - state.dragStartWorld.x;
      const dy = wpt.y - state.dragStartWorld.y;
      const idx = state.items.findIndex(it => it.id === state.selectedItemId);
      if (idx >= 0) {
        const orig = state.dragItemOrig;
        const copy = JSON.parse(JSON.stringify(orig));
        if (copy.type === 'stroke') {
          copy.points = copy.points.map(([px, py]) => [px + dx, py + dy]);
        } else if (copy.type === 'shape') {
          copy.x1 += dx; copy.y1 += dy; copy.x2 += dx; copy.y2 += dy;
        } else if (copy.type === 'text') {
          copy.x += dx; copy.y += dy;
        }
        state.items[idx] = copy;
        state.needsRedraw = true;
      }
      return;
    }

    if (state.draggingMode === 'erase') {
      const hit = hitTestItem(wpt.x, wpt.y, 16);
      if (hit && !state.erasedIdsThisSweep.has(hit.id)) {
        state.erasedIdsThisSweep.add(hit.id);
        state.items = state.items.filter(it => it.id !== hit.id);
        state.needsRedraw = true;
      }
      return;
    }

    if (state.draggingMode === 'draw' && state.activeLocalStroke) {
      const pts = state.activeLocalStroke.points;
      const prev = pts[pts.length - 1];
      if (Math.hypot(wpt.x - prev[0], wpt.y - prev[1]) >= 1.2 / state.cam.z) {
        pts.push([wpt.x, wpt.y]);
        state.needsRedraw = true;
        if (state.liveSync) {
          state.pendingPoints.push([wpt.x, wpt.y]);
          const now = performance.now();
          if (now - state.lastFlushTs >= 16 && state.pendingPoints.length > 0) {
            wsSend({ t: 'sp', id: state.activeLocalStroke.id, pts: state.pendingPoints });
            state.pendingPoints = [];
            state.lastFlushTs = now;
          }
        }
      }
      return;
    }

    if (state.draggingMode === 'shape' && state.draftShape) {
      state.draftShape.x2 = wpt.x;
      state.draftShape.y2 = wpt.y;
      state.needsRedraw = true;
    }
  });

  function finishPointer() {
    if (!state.draggingMode) return;
    const mode = state.draggingMode;
    state.draggingMode = null;

    if (mode === 'draw' && state.activeLocalStroke) {
      const finished = state.activeLocalStroke;
      state.activeLocalStroke = null;
      pushLocalUndo();
      state.items.push(finished);
      if (state.liveSync) {
        if (state.pendingPoints.length > 0) {
          wsSend({ t: 'sp', id: finished.id, pts: state.pendingPoints });
          state.pendingPoints = [];
        }
        wsSend({ t: 's1', id: finished.id });
      } else {
        state.pendingPoints = [];
        queueDeferredAdd(finished);
      }
      state.needsRedraw = true;
      evaluateAssWriteAfterStroke(finished);
    } else if (mode === 'shape' && state.draftShape) {
      const sh = state.draftShape;
      state.draftShape = null;
      if (Math.hypot(sh.x2 - sh.x1, sh.y2 - sh.y1) > 4) {
        pushLocalUndo();
        state.items.push(sh);
        if (state.liveSync) {
          wsSend({ t: 'add', board_id: state.activeBoardId, item: sh });
        } else {
          queueDeferredAdd(sh);
        }
      }
      state.needsRedraw = true;
    } else if (mode === 'erase' && state.erasedIdsThisSweep.size > 0) {
      const rmIds = Array.from(state.erasedIdsThisSweep);
      if (state.liveSync) {
        wsSend({ t: 'del', board_id: state.activeBoardId, ids: rmIds });
      } else {
        queueDeferredDelete(rmIds);
      }
      state.erasedIdsThisSweep.clear();
    } else if (mode === 'frame-move' || mode === 'frame-resize') {
      if (state.liveSync) {
        wsSend({ t: 'frame', board_id: state.activeBoardId, frame: state.frame });
      } else {
        state.deferredFrameDirty = true;
        scheduleDeferredSync();
      }
    } else if (mode === 'item-move' && state.selectedItemId) {
      const it = state.items.find(x => x.id === state.selectedItemId);
      if (it) {
        if (state.liveSync) {
          wsSend({ t: 'upd', board_id: state.activeBoardId, item: it });
        } else {
          queueDeferredAdd(it);
        }
      }
    }
  }
  canvas.addEventListener('pointerup', finishPointer);
  canvas.addEventListener('pointercancel', finishPointer);

  canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    cancelAssWriteDwell();
    // Detect quick manual scroll-up right after assWrite scrolled down (telemetry override ratio!)
    if (e.deltaY < 0 && state.assWrite.lastScrollAt > 0 && (performance.now() - state.assWrite.lastScrollAt) < 3000) {
      state.assWrite.telemetry.manual_overrides += 1;
      state.assWrite.lastScrollAt = 0;
    }
    if (state.zoomLocked) {
      // Smooth pan-only scrolling when Zoom Lock is ON!
      state.cam.x += e.deltaX / state.cam.z;
      state.cam.y += e.deltaY / state.cam.z;
      state.needsRedraw = true;
      return;
    }
    const factor = e.deltaY < 0 ? 1.09 : 0.92;
    const before = screenToWorld(e.clientX, e.clientY);
    state.cam.z = Math.max(0.25, Math.min(3.5, state.cam.z * factor));
    state.cam.x = before.x - e.clientX / state.cam.z;
    state.cam.y = before.y - e.clientY / state.cam.z;
    document.getElementById('zoomLabel').textContent = Math.round(state.cam.z * 100) + '%';
    state.needsRedraw = true;
  }, { passive: false });

  // ── LANDING DASH CONTROLS ──
  document.querySelectorAll('#dashStylePills .style-pill').forEach(btn => {
    btn.onclick = () => {
      state.newBoardStyle = btn.dataset.style;
      document.querySelectorAll('#dashStylePills .style-pill').forEach(b => b.classList.toggle('active', b === btn));
    };
  });

  document.getElementById('dashCreateForm').onsubmit = (e) => {
    e.preventDefault();
    const inp = document.getElementById('dashNewTitle');
    const title = inp.value.trim() || `Diary Page ${state.boards.length + 1}`;
    inp.value = '';
    state.pendingOpenAfterCreate = true;
    const margins = computePcCreationMargins();
    wsSend({
      t: 'board_create',
      title,
      paper_style: state.newBoardStyle,
      origin: 'gateway',
      margin_left: margins.margin_left,
      margin_right: margins.margin_right,
    });
  };

  document.getElementById('quickResumeBtn').onclick = () => {
    const active = state.boards.find(b => b.id === state.activeBoardId) || state.boards[0];
    if (active) enterBoardView(active.id);
  };

  document.querySelectorAll('.qr-mode-tab').forEach(tab => {
    tab.onclick = () => {
      state.qrMode = tab.dataset.qrmode;
      document.querySelectorAll('.qr-mode-tab').forEach(t => t.classList.toggle('active', t === tab));
      renderQrPanels();
    };
  });

  document.getElementById('dashCopyHostBtn').onclick = () => {
    if (state.qrMode === 'apk') copyText(state.apkUrl, 'APK link copied');
    else copyText(`${state.lanIp}:8790`, 'Host copied');
  };
  document.getElementById('dashPulseArpBtn').onclick = async () => {
    showToast('Refreshing LAN IP & pulsing ARP...');
    await fetchApiInfo(true);
    showToast(`LAN Ready: ${state.lanIp}:8790`);
  };
  document.getElementById('dashRefreshBtn').onclick = async () => {
    showToast('Refreshing mBoard LAN & QR...');
    await fetchApiInfo(true);
    if (state.connected) wsSend({ t: 'list_boards' });
    showToast('Refreshed');
  };
  document.getElementById('dashPhonePill').onclick = () => {
    document.getElementById('dashQrCard').scrollIntoView({ behavior: 'smooth', block: 'center' });
  };

  document.getElementById('boardSearchInput').oninput = (e) => {
    state.searchQuery = e.target.value || '';
    renderLandingBoards();
  };
  document.querySelectorAll('#boardFilterPills .style-pill').forEach(btn => {
    btn.onclick = () => {
      state.filterStyle = btn.dataset.filter;
      document.querySelectorAll('#boardFilterPills .style-pill').forEach(b => b.classList.toggle('active', b === btn));
      renderLandingBoards();
    };
  });

  // ── BOARD WORKSPACE CONTROLS & POPOVER TRIGGERS ──
  document.getElementById('backToDashBtn').onclick = () => { closeAllPopovers(); enterLandingView(true); };
  document.getElementById('brandHomeClick').onclick = () => { closeAllPopovers(); enterLandingView(true); };
  document.getElementById('dashMoreBtn').onclick = (e) => togglePopover('dashMorePop', e);
  document.getElementById('pageMenuBtn').onclick = (e) => togglePopover('pageMenuPop', e);
  document.getElementById('studioMenuBtn').onclick = (e) => togglePopover('studioMenuPop', e);
  document.getElementById('insertToolBtn').onclick = (e) => togglePopover('insertPop', e);
  document.getElementById('shapesToolBtn').onclick = (e) => togglePopover('shapesPop', e);
  document.getElementById('inkMoreBtn').onclick = (e) => togglePopover('inkPop', e);
  document.getElementById('viewPopBtn').onclick = (e) => togglePopover('viewPop', e);

  const SHAPE_ICONS = { arrow: '↗', line: '╱', rect: '▭', ellipse: '◯', diamond: '◇' };
  const INSERT_ICONS = { text: 'T', sticky: '🗒' };

  function setTool(t) {
    state.tool = t;
    document.querySelectorAll('[data-tool]').forEach(b => {
      b.classList.toggle('active', b.dataset.tool === t);
    });
    const isShape = Object.prototype.hasOwnProperty.call(SHAPE_ICONS, t);
    const isInsert = Object.prototype.hasOwnProperty.call(INSERT_ICONS, t);
    const shapeBtn = document.getElementById('shapesToolBtn');
    const insertBtn = document.getElementById('insertToolBtn');
    if (shapeBtn) {
      shapeBtn.classList.toggle('active', isShape);
      if (isShape) document.getElementById('shapesToolIcon').textContent = SHAPE_ICONS[t];
    }
    if (insertBtn) {
      insertBtn.classList.toggle('active', isInsert);
      if (isInsert) document.getElementById('insertToolIcon').textContent = INSERT_ICONS[t];
    }
    closeAllPopovers();
  }
  document.querySelectorAll('[data-tool]').forEach(b => {
    b.addEventListener('click', () => setTool(b.dataset.tool));
  });
  document.querySelectorAll('.color-dot').forEach(d => {
    d.addEventListener('click', () => {
      const col = d.dataset.color;
      state.color = col;
      document.querySelectorAll('.color-dot').forEach(x => x.classList.toggle('active', x.dataset.color === col));
      const sw = document.getElementById('inkMoreSwatch');
      if (sw) sw.style.background = col;
      if (state.tool === 'eraser') setTool('pen');
      closeAllPopovers();
    });
  });
  document.querySelectorAll('.size-btn').forEach(b => {
    b.addEventListener('click', () => {
      state.width = parseFloat(b.dataset.size) || 3.2;
      document.querySelectorAll('.size-btn').forEach(x => x.classList.toggle('active', x === b));
      const tag = document.getElementById('nibSizeTag');
      if (tag) tag.textContent = b.dataset.lbl || 'M';
      closeAllPopovers();
    });
  });

  function triggerUndo() {
    flushDeferredSync('undo');
    if (state.connected) {
      wsSend({ t: 'undo', board_id: state.activeBoardId });
    } else if (state.localUndoStack.length > 0) {
      state.localRedoStack.push(JSON.parse(JSON.stringify(state.items)));
      state.items = state.localUndoStack.pop();
      state.needsRedraw = true;
    }
  }
  function triggerRedo() {
    flushDeferredSync('redo');
    if (state.connected) {
      wsSend({ t: 'redo', board_id: state.activeBoardId });
    } else if (state.localRedoStack.length > 0) {
      state.localUndoStack.push(JSON.parse(JSON.stringify(state.items)));
      state.items = state.localRedoStack.pop();
      state.needsRedraw = true;
    }
  }

  document.getElementById('undoBtn').onclick = triggerUndo;
  document.getElementById('redoBtn').onclick = triggerRedo;
  document.getElementById('clearBtn').onclick = () => {
    warnIfRiskyOnce();
    if (state.items.length === 0 || confirm('Clear all drawings on this diary page?')) {
      pushLocalUndo();
      state.deferredAdded.clear();
      state.deferredDeleted.clear();
      state.items = [];
      wsSend({ t: 'clear', board_id: state.activeBoardId });
      updateSyncUi();
      state.needsRedraw = true;
    }
  };

  document.getElementById('syncNowBtn').onclick = () => flushDeferredSync('manual');
  document.getElementById('liveSyncBtn').onclick = () => {
    state.liveSync = !state.liveSync;
    if (state.liveSync) flushDeferredSync('live_on');
    updateSyncUi();
    showToast(state.liveSync
      ? '⚡ Live Sync ON — real-time ink projection active'
      : '✓ Deferred Sync ON — fast local writing with calm batch sync');
  };

  function toggleAssWrite() {
    state.assWrite.config.enabled = !state.assWrite.config.enabled;
    if (!state.assWrite.config.enabled) cancelAssWriteDwell();
    try { localStorage.setItem('mboard_asswrite_cfg_v1', JSON.stringify(state.assWrite.config)); } catch (_) {}
    updateAssWriteBtn();
    showToast(state.assWrite.config.enabled
      ? '✦ assWrite ON — auto-scrolls smoothly when writing near bottom'
      : '✦ assWrite paused');
  }
  document.getElementById('assWriteToggleBtn').onclick = toggleAssWrite;
  document.getElementById('assWriteQuickBtn').onclick = toggleAssWrite;
  document.getElementById('menuAssWriteBtn').onclick = toggleAssWrite;
  document.getElementById('assWriteUndoBtn').onclick = () => {
    document.getElementById('assWriteChip').classList.remove('show');
    if (state.assWrite.lastScrollDelta > 0) {
      const back = -state.assWrite.lastScrollDelta;
      state.assWrite.lastScrollDelta = 0;
      state.assWrite.lastScrollAt = 0;
      state.assWrite.telemetry.undos += 1;
      smoothGlideCamY(back);
    }
  };

  document.getElementById('boardSelect').onchange = (e) => {
    flushDeferredSync('switch');
    const id = e.target.value;
    state.localUndoStack = [];
    state.localRedoStack = [];
    state.riskyToastShownForBoard = null;
    wsSend({ t: 'board_switch', board_id: id });
    history.replaceState(null, '', '#board=' + encodeURIComponent(id));
  };
  document.getElementById('newBoardBtn').onclick = () => {
    const title = prompt('New diary page name:', `Diary Page ${state.boards.length + 1}`);
    if (title !== null) {
      flushDeferredSync('new_board');
      const margins = computePcCreationMargins();
      wsSend({
        t: 'board_create',
        title: title.trim() || `Diary Page ${state.boards.length + 1}`,
        paper_style: state.paperStyle,
        origin: 'gateway',
        margin_left: margins.margin_left,
        margin_right: margins.margin_right,
      });
    }
  };
  document.getElementById('renameBoardBtn').onclick = () => {
    closeAllPopovers();
    warnIfRiskyOnce();
    const cur = state.boards.find(b => b.id === state.activeBoardId);
    const title = prompt('Rename page:', cur?.title || 'Diary Page');
    if (title && title.trim()) wsSend({ t: 'board_rename', board_id: state.activeBoardId, title: title.trim() });
  };
  document.getElementById('deleteBoardBtn').onclick = () => {
    closeAllPopovers();
    if (state.boards.length <= 1) { alert('Keep at least one diary page.'); return; }
    if (confirm('Delete this diary page permanently?')) wsSend({ t: 'board_delete', board_id: state.activeBoardId });
  };

  document.getElementById('paperStyleBtn').onclick = () => {
    warnIfRiskyOnce();
    const order = ['diary', 'grid', 'blank'];
    const next = order[(order.indexOf(state.paperStyle) + 1) % order.length];
    wsSend({ t: 'paper_style', board_id: state.activeBoardId, style: next });
  };

  document.getElementById('exportPdfBtn').onclick = () => {
    closeAllPopovers();
    if (!state.activeBoardId) return;
    flushDeferredSync('export');
    showToast('Building Zwanane-style A4 Vector PDF...');
    setTimeout(() => {
      window.location.href = `/mboard/export_pdf.php?board_id=${encodeURIComponent(state.activeBoardId)}`;
    }, 120);
  };

  // ── ASSREAD DRAFTS MAILBOX MODAL CONTROLLER ──
  async function refreshDraftsBadge() {
    try {
      const r = await fetch('/mboard/read_api.php?action=drafts', { cache: 'no-store' });
      const d = await r.json();
      if (!d || !d.ok) return;
      state.drafts = d.drafts || [];
      state.draftCounts = d.counts || { draft: 0, redo_requested: 0, approved: 0 };
      const waiting = (state.draftCounts.draft || 0) + (state.draftCounts.redo_requested || 0);
      const lbl = waiting > 0 ? `📬 Drafts (${waiting})` : '📬 Drafts';
      const b1 = document.getElementById('dashDraftsBtn');
      const b2 = document.getElementById('boardDraftsBtn');
      if (b1) b1.textContent = lbl;
      if (b2) b2.textContent = lbl;
    } catch (_) {}
  }

  function renderDraftsModal() {
    const sb = document.getElementById('draftsListSidebar');
    const sub = document.getElementById('draftsSummarySub');
    if (!sb) return;
    const c = state.draftCounts || {};
    sub.textContent = `${c.draft || 0} draft(s) waiting review • ${c.redo_requested || 0} redo queued • ${c.approved || 0} live in iLearn Bridge`;

    if (!state.drafts.length) {
      sb.innerHTML = `<div style="padding:16px;text-align:center;color:var(--ink-soft);font-size:0.8rem;">No board drafts yet.<br/><br/>Click <strong>▶ Read Next Board</strong> above to run assRead now, or let MCR Core's passive drip transcribe your boards automatically.</div>`;
      return;
    }
    if (!state.selectedDraftId || !state.drafts.some(x => x.board_id === state.selectedDraftId)) {
      state.selectedDraftId = state.drafts[0].board_id;
    }
    sb.innerHTML = state.drafts.map(dr => {
      const st = dr.status === 'approved' ? '✅ In iLearn' : (dr.status === 'redo_requested' ? '🔄 Redo Queued' : '📬 Draft');
      const act = dr.board_id === state.selectedDraftId ? 'active' : '';
      return `
        <div class="draft-list-item ${act}" data-draft-id="${esc(dr.board_id)}">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <strong style="font-size:0.84rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(dr.board_title)}</strong>
            <span style="font-size:0.68rem;font-weight:800;white-space:nowrap;">${st}</span>
          </div>
          <div style="font-size:0.7rem;color:var(--ink-soft);">
            ${esc(dr.course_tag || 'mBoard Notes')} • ${dr.diagram_count || 0} diag${dr.stale ? ' • ⚠ Edited' : ''}
          </div>
        </div>
      `;
    }).join('');
    sb.querySelectorAll('[data-draft-id]').forEach(el => {
      el.onclick = () => {
        state.selectedDraftId = el.dataset.draftId;
        renderDraftsModal();
      };
    });

    const cur = state.drafts.find(x => x.board_id === state.selectedDraftId);
    const pane = document.getElementById('draftEditorPane');
    if (!cur || !pane) return;
    pane.innerHTML = `
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
        <div>
          <strong style="font-size:0.96rem;color:var(--ink);">${esc(cur.board_title)}</strong>
          <div style="font-size:0.72rem;color:var(--ink-soft);">
            v${cur.board_version} • ${cur.tile_count || 1} tile(s) • ${cur.diagram_count || 0} diagram(s) • Model: ${esc(cur.model_used || 'offline')}
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:6px;">
          <label style="font-size:0.74rem;font-weight:700;color:var(--ink-soft);">Course Tag:</label>
          <input id="draftCourseTagInput" class="search-input" style="width:140px;padding:5px 9px;" placeholder="e.g. SCS 2203" value="${esc(cur.course_tag || '')}" />
          <button type="button" class="btn sm" id="draftJumpBoardBtn">Open Board ↗</button>
        </div>
      </div>
      ${cur.redo_comment ? `<div style="padding:7px 11px;border-radius:10px;background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.28);font-size:0.76rem;color:#991b1b;">🔄 Redo requested: ${esc(cur.redo_comment)}</div>` : ''}
      <textarea id="draftMarkdownEditor" class="draft-md-area" spellcheck="false">${esc(cur.draft_markdown || cur.approved_markdown || '')}</textarea>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
        <div style="display:flex;gap:7px;flex-wrap:wrap;">
          <button type="button" class="btn sm" id="draftSaveBtn">💾 Save Draft</button>
          <button type="button" class="btn sm emerald" id="draftApproveBtn">✅ Approve &amp; Publish to iLearn</button>
        </div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;flex:1;justify-content:flex-end;">
          <input id="draftRedoCommentInput" class="search-input" style="flex:1;min-width:170px;max-width:300px;padding:5px 9px;" placeholder="Comment for Do-Over (what did assRead miss?)..." />
          <button type="button" class="btn sm danger" id="draftRedoBtn">🔄 Request Do-Over</button>
        </div>
      </div>
    `;

    document.getElementById('draftJumpBoardBtn').onclick = () => {
      document.getElementById('draftsModalBg').classList.remove('open');
      enterBoardView(cur.board_id);
    };
    document.getElementById('draftSaveBtn').onclick = async (e) => {
      const btn = e.currentTarget;
      btn.disabled = true;
      try {
        const md = document.getElementById('draftMarkdownEditor').value;
        const tag = document.getElementById('draftCourseTagInput').value.trim();
        const r = await fetch('/mboard/read_api.php?action=save_draft', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ board_id: cur.board_id, markdown: md, course_tag: tag }),
        });
        const res = await r.json();
        showToast(res.ok ? '💾 Draft saved' : (res.error || 'Save failed'));
        await openDraftsModal(false);
      } catch (err) {
        showToast('⚠ Save error: ' + (err.message || err));
      } finally {
        btn.disabled = false;
      }
    };
    document.getElementById('draftApproveBtn').onclick = async (e) => {
      const btn = e.currentTarget;
      btn.disabled = true;
      btn.textContent = '⏳ Publishing...';
      try {
        const md = document.getElementById('draftMarkdownEditor').value;
        const tag = document.getElementById('draftCourseTagInput').value.trim();
        const r = await fetch('/mboard/read_api.php?action=approve', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ board_id: cur.board_id, markdown: md, course_tag: tag }),
        });
        const res = await r.json();
        showToast(res.ok ? '✅ Published to iLearn Bridge!' : (res.error || 'Approve failed'));
        await openDraftsModal(false);
      } catch (err) {
        showToast('⚠ Approve error: ' + (err.message || err));
        btn.disabled = false;
        btn.textContent = '✅ Approve & Publish to iLearn';
      }
    };
    document.getElementById('draftRedoBtn').onclick = async (e) => {
      const btn = e.currentTarget;
      const comment = document.getElementById('draftRedoCommentInput').value.trim();
      const runNow = confirm('Queue Do-Over AND run assRead immediately? (Cancel = queue for next passive drip)');
      btn.disabled = true;
      showToast(runNow ? '🔄 Re-reading board with your comment...' : '🔄 Queued for next assRead drip');
      try {
        const r = await fetch('/mboard/read_api.php?action=request_redo', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ board_id: cur.board_id, comment, run_now: runNow }),
        });
        const res = await r.json();
        showToast(res.ok ? (runNow ? '✓ Fresh draft ready!' : '✓ Do-Over queued') : (res.error || 'Redo failed'));
        await openDraftsModal(false);
      } catch (err) {
        showToast('⚠ Redo error: ' + (err.message || err));
        btn.disabled = false;
      }
    };
  }

  async function openDraftsModal(show = true) {
    if (show) document.getElementById('draftsModalBg').classList.add('open');
    await refreshDraftsBadge();
    renderDraftsModal();
  }
  document.getElementById('dashDraftsBtn').onclick = () => openDraftsModal(true);
  document.getElementById('boardDraftsBtn').onclick = () => openDraftsModal(true);
  document.getElementById('draftsRefreshBtn').onclick = () => openDraftsModal(false);
  document.getElementById('draftsCloseBtn').onclick = () => document.getElementById('draftsModalBg').classList.remove('open');
  document.getElementById('draftsModalBg').onclick = (e) => { if (e.target.id === 'draftsModalBg') e.target.classList.remove('open'); };
  document.getElementById('draftsRunAssReadBtn').onclick = async () => {
    showToast('⏳ assRead slicing & reading next changed board...');
    const res = await fetch('/mboard/read_api.php?action=trigger_assread', { method: 'POST' }).then(r => r.json()).catch(() => null);
    showToast(res && res.ok ? (res.summary || '✓ assRead finished') : ((res && res.error) || 'MCR Core offline'));
    await openDraftsModal(false);
  };

  // Mobile Reviews Modal Viewer on PC
  async function loadMBoardReviews() {
    const body = document.getElementById('reviewsListBody');
    const sub = document.getElementById('reviewsSummarySub');
    body.innerHTML = '<div style="padding:18px;text-align:center;color:var(--ink-soft);font-size:0.84rem;">Loading reviews...</div>';
    try {
      const res = await fetch('/mboard/api.php?action=reviews', { cache: 'no-store' });
      const data = await res.json();
      const list = data.reviews || [];
      sub.textContent = data.total
        ? `${data.avg_rating} ★ average across ${data.total} synced review(s)`
        : 'No mobile reviews synced yet';
      if (!list.length) {
        body.innerHTML = '<div style="padding:26px;text-align:center;color:var(--ink-soft);font-size:0.85rem;background:var(--paper);border-radius:14px;border:1px solid var(--border);">No reviews submitted from mBoard Pad yet. Tap ⭐ Feedback in the Android APK to send feedback!</div>';
        return;
      }
      body.innerHTML = list.map(r => {
        const stars = '★'.repeat(Math.max(1, Math.min(5, Number(r.rating || 5)))) + '☆'.repeat(Math.max(0, 5 - Number(r.rating || 5)));
        return `
          <div style="background:var(--paper);border:1px solid var(--border);border-radius:14px;padding:12px 14px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:5px;">
              <div style="display:flex;align-items:center;gap:8px;">
                <span style="color:#d97706;font-size:0.88rem;letter-spacing:1px;">${stars}</span>
                <span class="origin-chip mobile">${esc(r.topic || 'General')}</span>
              </div>
              <span style="font-size:0.72rem;color:var(--ink-soft);">${esc(r.device_name || 'mBoard Pad')}${r.app_version ? ' • v' + esc(r.app_version) : ''}</span>
            </div>
            <div style="font-size:0.86rem;color:var(--ink);line-height:1.45;white-space:pre-wrap;">${esc(r.message)}</div>
            <div style="font-size:0.7rem;color:var(--ink-muted);margin-top:5px;">${esc(r.created_at || '')}</div>
          </div>
        `;
      }).join('');
    } catch (_) {
      body.innerHTML = '<div style="padding:18px;text-align:center;color:#dc2626;font-size:0.84rem;">Could not load reviews.</div>';
    }
  }
  function openReviewsModal() {
    closeAllPopovers();
    document.getElementById('reviewsModalBg').classList.add('open');
    loadMBoardReviews();
  }
  document.getElementById('dashReviewsBtn').onclick = openReviewsModal;
  document.getElementById('boardReviewsBtn').onclick = openReviewsModal;
  document.getElementById('reviewsRefreshBtn').onclick = loadMBoardReviews;
  document.getElementById('reviewsCloseBtn').onclick = () => {
    document.getElementById('reviewsModalBg').classList.remove('open');
  };
  document.getElementById('reviewsModalBg').onclick = (e) => {
    if (e.target.id === 'reviewsModalBg') e.target.classList.remove('open');
  };

  document.getElementById('centerFrameBtn').onclick = () => {
    const cx = state.cam.x + (window.innerWidth / state.cam.z) / 2;
    const cy = state.cam.y + (window.innerHeight / state.cam.z) / 2;
    state.frame.x = Math.round(cx - state.frame.w / 2);
    state.frame.y = Math.round(cy - state.frame.h / 2);
    state.showFrame = true;
    wsSend({ t: 'frame', board_id: state.activeBoardId, frame: state.frame });
    state.needsRedraw = true;
    closeAllPopovers();
  };

  document.getElementById('phoneStatusBtn').onclick = (e) => {
    const opening = togglePopover('phonePopover', e);
    if (opening) fetchApiInfo(true);
  };
  document.getElementById('popCopyBtn').onclick = () => copyText(`${state.lanIp}:8790`, 'Host copied');
  document.getElementById('popRefreshQrBtn').onclick = async () => {
    await fetchApiInfo(true);
    showToast(`QR refreshed (${state.lanIp}:8790)`);
  };
  document.getElementById('toggleFrameVisBtn').onclick = () => {
    state.showFrame = !state.showFrame;
    document.getElementById('toggleFrameVisBtn').textContent = state.showFrame ? 'Hide Phone Frame' : 'Show Phone Frame';
    state.needsRedraw = true;
  };
  document.getElementById('resetFrameBtn').onclick = () => {
    state.frame = { x: 96, y: 72, w: 960, h: 540 };
    wsSend({ t: 'frame', board_id: state.activeBoardId, frame: state.frame });
    state.needsRedraw = true;
  };

  function adjustZoom(mult) {
    if (state.zoomLocked) {
      showToast('🔒 Zoom is locked — unlock to adjust zoom level');
      return;
    }
    const cx = window.innerWidth / 2, cy = window.innerHeight / 2;
    const before = screenToWorld(cx, cy);
    state.cam.z = Math.max(0.25, Math.min(3.5, state.cam.z * mult));
    state.cam.x = before.x - cx / state.cam.z;
    state.cam.y = before.y - cy / state.cam.z;
    document.getElementById('zoomLabel').textContent = Math.round(state.cam.z * 100) + '%';
    state.needsRedraw = true;
  }
  document.getElementById('zoomInBtn').onclick = () => adjustZoom(1.18);
  document.getElementById('zoomOutBtn').onclick = () => adjustZoom(0.84);
  document.getElementById('zoomLockBtn').onclick = () => {
    state.zoomLocked = !state.zoomLocked;
    const btn = document.getElementById('zoomLockBtn');
    btn.classList.toggle('locked', state.zoomLocked);
    btn.textContent = state.zoomLocked ? '🔒' : '🔓';
    showToast(state.zoomLocked
      ? `🔒 Zoom locked at ${Math.round(state.cam.z * 100)}% (pan-only smooth writing)`
      : '🔓 Zoom unlocked');
  };
  document.getElementById('fitMarginsBtn').onclick = () => {
    closeAllPopovers();
    if (state.zoomLocked) {
      // Respect Zoom Lock: center horizontally between Red Margins without altering zoom!
      const midX = (state.marginLeft + state.marginRight) * 0.5;
      state.cam.x = midX - (window.innerWidth / (2 * state.cam.z));
      state.needsRedraw = true;
      showToast('Centered horizontally on Red Margins (Zoom Locked)');
      return;
    }
    const span = Math.max(240, (state.marginRight - state.marginLeft) + 48);
    const z = Math.max(0.25, Math.min(3.5, window.innerWidth / span));
    state.cam.z = z;
    state.cam.x = state.marginLeft - 24;
    document.getElementById('zoomLabel').textContent = Math.round(state.cam.z * 100) + '%';
    state.needsRedraw = true;
    showToast(`Snapped to Red Margins (${Math.round(z * 100)}%)`);
  };
  document.getElementById('zoomResetBtn').onclick = () => {
    if (state.zoomLocked) {
      showToast('🔒 Unlock Zoom first to reset scale');
      return;
    }
    state.cam = { x: 0, y: 0, z: 1.0 };
    document.getElementById('zoomLabel').textContent = '100%';
    state.needsRedraw = true;
  };

  document.getElementById('exportPngBtn').onclick = () => {
    closeAllPopovers();
    const exp = document.createElement('canvas');
    exp.width = window.innerWidth * 2;
    exp.height = window.innerHeight * 2;
    const ectx = exp.getContext('2d');
    ectx.scale(2, 2);
    drawPaperBackground(ectx, window.innerWidth, window.innerHeight, state.cam, state.paperStyle);
    ectx.save();
    ectx.scale(state.cam.z, state.cam.z);
    ectx.translate(-state.cam.x, -state.cam.y);
    for (const it of state.items) drawItem(ectx, it);
    ectx.restore();
    const a = document.createElement('a');
    a.download = `mboard_${Date.now()}.png`;
    a.href = exp.toDataURL('image/png');
    a.click();
  };

  // Keyboard shortcuts (active only when inside Board View & not typing in inputs/modals)
  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAllPopovers();
    if (state.view !== 'board') return;
    const tag = (document.activeElement?.tagName || '').toUpperCase();
    if (document.activeElement === textEl || tag === 'INPUT' || tag === 'TEXTAREA') return;
    if (e.code === 'Space') { state.spaceHeld = true; return; }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
      e.preventDefault();
      if (e.shiftKey) triggerRedo(); else triggerUndo();
      return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') {
      e.preventDefault();
      triggerRedo();
      return;
    }
    if ((e.key === 'Delete' || e.key === 'Backspace') && state.selectedItemId) {
      e.preventDefault();
      pushLocalUndo();
      const delId = state.selectedItemId;
      state.items = state.items.filter(it => it.id !== delId);
      state.selectedItemId = null;
      if (state.liveSync) {
        wsSend({ t: 'del', board_id: state.activeBoardId, ids: [delId] });
      } else {
        queueDeferredDelete([delId]);
      }
      state.needsRedraw = true;
      return;
    }
    const map = { v: 'select', p: 'pen', h: 'highlighter', t: 'text', s: 'sticky', a: 'arrow', l: 'line', r: 'rect', o: 'ellipse', d: 'diamond', e: 'eraser' };
    if (!e.ctrlKey && !e.metaKey && map[e.key.toLowerCase()]) {
      setTool(map[e.key.toLowerCase()]);
    }
  });
  window.addEventListener('keyup', (e) => {
    if (e.code === 'Space') state.spaceHeld = false;
  });

  bootstrap();
})();
</script>
</body>
</html>
