<?php if (!isset($_SESSION)) session_start(); ?>
<?php require_once __DIR__ . "/../app/auth.php"; ?>
<?php require_once __DIR__ . "/../app/db.php"; ?>
<?php require_once __DIR__ . "/../app/logs.php"; ?>

<?php
$base      = "/flotatrans";
$isAdmin   = isAdmin();
$role      = $_SESSION['user']['role'] ?? 'guest';
$isMecanic = ($role === 'mecanic');

$pending = 0;
$nr_logs = 0;

if ($isAdmin) {
    $pending = $conn->query("SELECT COUNT(*) AS nr FROM curse WHERE status='in_asteptare'")->fetch_assoc()['nr'];
    $nr_logs = $conn->query("SELECT COUNT(*) AS nr FROM logs")->fetch_assoc()['nr'];
}
?>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/regular/style.css">
<style>
/* ═══════════════════════════════════════
   FloTrans — 3 teme × day/night
   Teme: gold | blue | mono
   ═══════════════════════════════════════ */

/* ── Gold (default) ── */
:root, [data-theme="gold"] {
    --accent:        #C9A84C;
    --accent-light:  #DDB95C;
    --accent-dim:    #7A6428;
    --accent-faint:  rgba(201,168,76,0.08);
    --accent-glow:   rgba(201,168,76,0.18);
    --nav-bg:        #0D0D0D;
    --nav-border:    #1F1F1F;
    --nav-text:      #C9A84C;
    --nav-text-dim:  #7A6428;
    --nav-hover:     rgba(201,168,76,0.1);
    --body-bg:       #F5F2EA;
    --card-bg:       #FFFFFF;
    --card-border:   #E2D9C0;
    --text:          #1A1612;
    --text-muted:    #6B6045;
    --drop-glass:    rgba(255,255,255,0.82);
    --drop-glass-dk: rgba(16,13,6,0.88);
    --drop-hover:    rgba(201,168,76,0.09);
    --drop-border:   rgba(255,255,255,0.6);
    --drop-border-dk:rgba(201,168,76,0.12);
    --input-focus:   rgba(201,168,76,0.2);
    --btn-text:      #0A0A0A;
    --toggle-knob:   #C9A84C;
}
[data-theme="gold"].dark {
    --body-bg:       #0A0A0A;
    --card-bg:       #141210;
    --card-border:   #2A2410;
    --text:          #EAE0C0;
    --text-muted:    #9A8860;
    --nav-hover:     rgba(201,168,76,0.12);
}

/* ── Blue ── */
[data-theme="blue"] {
    --accent:        #2563EB;
    --accent-light:  #3B82F6;
    --accent-dim:    #1D4ED8;
    --accent-faint:  rgba(37,99,235,0.08);
    --accent-glow:   rgba(37,99,235,0.2);
    --nav-bg:        #1D4ED8;
    --nav-border:    #1E40AF;
    --nav-text:      #FFFFFF;
    --nav-text-dim:  rgba(255,255,255,0.5);
    --nav-hover:     rgba(255,255,255,0.14);
    --body-bg:       #EEF2FF;
    --card-bg:       #FFFFFF;
    --card-border:   #BFDBFE;
    --text:          #1E293B;
    --text-muted:    #475569;
    --drop-glass:    rgba(255,255,255,0.9);
    --drop-glass-dk: rgba(15,23,42,0.92);
    --drop-hover:    rgba(37,99,235,0.07);
    --drop-border:   rgba(255,255,255,0.7);
    --drop-border-dk:rgba(96,165,250,0.18);
    --input-focus:   rgba(37,99,235,0.18);
    --btn-text:      #FFFFFF;
    --toggle-knob:   #FFFFFF;
}
[data-theme="blue"].dark {
    --accent:        #60A5FA;
    --accent-light:  #93C5FD;
    --accent-dim:    #3B82F6;
    --accent-faint:  rgba(96,165,250,0.1);
    --accent-glow:   rgba(96,165,250,0.2);
    --nav-bg:        #0F172A;
    --nav-border:    #1E293B;
    --nav-text:      #93C5FD;
    --nav-text-dim:  rgba(147,197,253,0.5);
    --nav-hover:     rgba(96,165,250,0.1);
    --body-bg:       #0F172A;
    --card-bg:       #1E293B;
    --card-border:   #334155;
    --text:          #E2E8F0;
    --text-muted:    #94A3B8;
    --btn-text:      #0F172A;
    --toggle-knob:   #60A5FA;
}

/* ── Mono ── */
[data-theme="mono"] {
    --accent:        #1F2937;
    --accent-light:  #374151;
    --accent-dim:    #111827;
    --accent-faint:  rgba(31,41,55,0.07);
    --accent-glow:   rgba(31,41,55,0.12);
    --nav-bg:        #111111;
    --nav-border:    #2A2A2A;
    --nav-text:      #F9FAFB;
    --nav-text-dim:  rgba(249,250,251,0.45);
    --nav-hover:     rgba(255,255,255,0.1);
    --body-bg:       #F9FAFB;
    --card-bg:       #FFFFFF;
    --card-border:   #E5E7EB;
    --text:          #111827;
    --text-muted:    #6B7280;
    --drop-glass:    rgba(255,255,255,0.88);
    --drop-glass-dk: rgba(10,10,10,0.94);
    --drop-hover:    rgba(0,0,0,0.05);
    --drop-border:   rgba(0,0,0,0.08);
    --drop-border-dk:rgba(255,255,255,0.08);
    --input-focus:   rgba(31,41,55,0.15);
    --btn-text:      #FFFFFF;
    --toggle-knob:   #F9FAFB;
}
[data-theme="mono"].dark {
    --accent:        #E5E7EB;
    --accent-light:  #F3F4F6;
    --accent-dim:    #D1D5DB;
    --accent-faint:  rgba(229,231,235,0.08);
    --accent-glow:   rgba(229,231,235,0.1);
    --nav-bg:        #000000;
    --nav-border:    #1A1A1A;
    --nav-text:      #F3F4F6;
    --nav-text-dim:  rgba(243,244,246,0.4);
    --nav-hover:     rgba(255,255,255,0.07);
    --body-bg:       #0A0A0A;
    --card-bg:       #161616;
    --card-border:   #262626;
    --text:          #F3F4F6;
    --text-muted:    #9CA3AF;
    --btn-text:      #111827;
    --toggle-knob:   #F3F4F6;
}

/* ── Sage (verde pădure) ── */
[data-theme="sage"] {
    --accent:        #2D9B4F;
    --accent-light:  #38C461;
    --accent-dim:    #1D6B36;
    --accent-faint:  rgba(45,155,79,0.08);
    --accent-glow:   rgba(45,155,79,0.18);
    --nav-bg:        #1C2B1E;
    --nav-border:    #253027;
    --nav-text:      #A7D4A9;
    --nav-text-dim:  rgba(167,212,169,0.45);
    --nav-hover:     rgba(167,212,169,0.1);
    --body-bg:       #F0F7F1;
    --card-bg:       #FFFFFF;
    --card-border:   #C8E6CA;
    --text:          #1B3A2A;
    --text-muted:    #4D7C5A;
    --drop-glass:    rgba(255,255,255,0.85);
    --drop-glass-dk: rgba(10,20,12,0.9);
    --drop-hover:    rgba(45,155,79,0.07);
    --drop-border:   rgba(255,255,255,0.6);
    --drop-border-dk:rgba(167,212,169,0.12);
    --input-focus:   rgba(45,155,79,0.18);
    --btn-text:      #FFFFFF;
    --toggle-knob:   #A7D4A9;
}
[data-theme="sage"].dark {
    --accent:        #4ADE80;
    --accent-light:  #6EE7A0;
    --accent-dim:    #2D9B4F;
    --accent-faint:  rgba(74,222,128,0.1);
    --accent-glow:   rgba(74,222,128,0.18);
    --nav-bg:        #0B150D;
    --nav-border:    #162319;
    --nav-text:      #A7D4A9;
    --nav-text-dim:  rgba(167,212,169,0.45);
    --nav-hover:     rgba(167,212,169,0.1);
    --body-bg:       #0B150D;
    --card-bg:       #111E13;
    --card-border:   #1E3421;
    --text:          #D1F0D5;
    --text-muted:    #74B880;
    --btn-text:      #0F1F11;
    --toggle-knob:   #A7D4A9;
}

/* ── Sunset (portocaliu cald) ── */
[data-theme="sunset"] {
    --accent:        #EA6C00;
    --accent-light:  #F88B2A;
    --accent-dim:    #B85200;
    --accent-faint:  rgba(234,108,0,0.08);
    --accent-glow:   rgba(234,108,0,0.2);
    --nav-bg:        #1A0D04;
    --nav-border:    #2E1A08;
    --nav-text:      #FDBA74;
    --nav-text-dim:  rgba(253,186,116,0.45);
    --nav-hover:     rgba(253,186,116,0.1);
    --body-bg:       #FFF8F2;
    --card-bg:       #FFFFFF;
    --card-border:   #FED7AA;
    --text:          #1C0A02;
    --text-muted:    #7C4716;
    --drop-glass:    rgba(255,255,255,0.85);
    --drop-glass-dk: rgba(20,10,2,0.92);
    --drop-hover:    rgba(234,108,0,0.06);
    --drop-border:   rgba(255,255,255,0.6);
    --drop-border-dk:rgba(253,186,116,0.14);
    --input-focus:   rgba(234,108,0,0.16);
    --btn-text:      #FFFFFF;
    --toggle-knob:   #FDBA74;
}
[data-theme="sunset"].dark {
    --accent:        #FB923C;
    --accent-light:  #FDBA74;
    --accent-dim:    #EA6C00;
    --accent-faint:  rgba(251,146,60,0.1);
    --accent-glow:   rgba(251,146,60,0.2);
    --nav-bg:        #130800;
    --nav-border:    #2A1200;
    --nav-text:      #FDBA74;
    --nav-text-dim:  rgba(253,186,116,0.45);
    --nav-hover:     rgba(253,186,116,0.1);
    --body-bg:       #130800;
    --card-bg:       #1C0F04;
    --card-border:   #2E1A08;
    --text:          #FEE0C0;
    --text-muted:    #F59E4A;
    --btn-text:      #1C0F04;
    --toggle-knob:   #FDBA74;
}

/* ── Violet (purple modern) ── */
[data-theme="violet"] {
    --accent:        #7C3AED;
    --accent-light:  #8B5CF6;
    --accent-dim:    #5B21B6;
    --accent-faint:  rgba(124,58,237,0.08);
    --accent-glow:   rgba(124,58,237,0.2);
    --nav-bg:        #1E1433;
    --nav-border:    #2D1F4A;
    --nav-text:      #C4B5FD;
    --nav-text-dim:  rgba(196,181,253,0.45);
    --nav-hover:     rgba(196,181,253,0.1);
    --body-bg:       #F5F3FF;
    --card-bg:       #FFFFFF;
    --card-border:   #DDD6FE;
    --text:          #1E1433;
    --text-muted:    #5B3E9E;
    --drop-glass:    rgba(255,255,255,0.88);
    --drop-glass-dk: rgba(12,8,28,0.92);
    --drop-hover:    rgba(124,58,237,0.06);
    --drop-border:   rgba(255,255,255,0.6);
    --drop-border-dk:rgba(196,181,253,0.14);
    --input-focus:   rgba(124,58,237,0.16);
    --btn-text:      #FFFFFF;
    --toggle-knob:   #C4B5FD;
}
[data-theme="violet"].dark {
    --accent:        #A78BFA;
    --accent-light:  #C4B5FD;
    --accent-dim:    #7C3AED;
    --accent-faint:  rgba(167,139,250,0.1);
    --accent-glow:   rgba(167,139,250,0.2);
    --nav-bg:        #0C0818;
    --nav-border:    #18102E;
    --nav-text:      #C4B5FD;
    --nav-text-dim:  rgba(196,181,253,0.45);
    --nav-hover:     rgba(196,181,253,0.1);
    --body-bg:       #0C0818;
    --card-bg:       #140F24;
    --card-border:   #1F163A;
    --text:          #EDE9FE;
    --text-muted:    #A78BFA;
    --btn-text:      #140F24;
    --toggle-knob:   #C4B5FD;
}

/* ── Rose (berry/roz) ── */
[data-theme="rose"] {
    --accent:        #E11D48;
    --accent-light:  #F43F5E;
    --accent-dim:    #9F1239;
    --accent-faint:  rgba(225,29,72,0.07);
    --accent-glow:   rgba(225,29,72,0.18);
    --nav-bg:        #2A0F1E;
    --nav-border:    #3D152C;
    --nav-text:      #FCA5A5;
    --nav-text-dim:  rgba(252,165,165,0.45);
    --nav-hover:     rgba(252,165,165,0.1);
    --body-bg:       #FFF1F2;
    --card-bg:       #FFFFFF;
    --card-border:   #FECDD3;
    --text:          #2D0A16;
    --text-muted:    #9F4460;
    --drop-glass:    rgba(255,255,255,0.87);
    --drop-glass-dk: rgba(20,5,12,0.92);
    --drop-hover:    rgba(225,29,72,0.06);
    --drop-border:   rgba(255,255,255,0.6);
    --drop-border-dk:rgba(252,165,165,0.12);
    --input-focus:   rgba(225,29,72,0.14);
    --btn-text:      #FFFFFF;
    --toggle-knob:   #FCA5A5;
}
[data-theme="rose"].dark {
    --accent:        #FB7185;
    --accent-light:  #FCA5A5;
    --accent-dim:    #E11D48;
    --accent-faint:  rgba(251,113,133,0.1);
    --accent-glow:   rgba(251,113,133,0.18);
    --nav-bg:        #160610;
    --nav-border:    #26101C;
    --nav-text:      #FCA5A5;
    --nav-text-dim:  rgba(252,165,165,0.45);
    --nav-hover:     rgba(252,165,165,0.1);
    --body-bg:       #130610;
    --card-bg:       #1D0B18;
    --card-border:   #2E1224;
    --text:          #FFE4E6;
    --text-muted:    #FB7185;
    --btn-text:      #1D0B18;
    --toggle-knob:   #FCA5A5;
}

/* ═══════════════════════════════════════
   Stiluri de bază
   ═══════════════════════════════════════ */

*, *::before, *::after { box-sizing: border-box; }

/* ═══════════════════════════════════════
   Stil de afișare: classic | modern
   ═══════════════════════════════════════ */
:root {
    --ft-font:    -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    --ft-size:    14px;
    --ft-lh:      1.5;
    --ft-dy:      10px;   /* density: padding-y */
    --ft-dx:      14px;   /* density: padding-x */
    --ft-radius:  8px;
    --ft-ico-size:1em;
}
[data-style="modern"] {
    --ft-font:    'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    --ft-lh:      1.6;
    --ft-radius:  10px;
    --ft-ico-size:1.05em;
}
[data-density="compact"]  { --ft-dy: 6px;  --ft-dx: 10px; }
[data-density="spacious"] { --ft-dy: 14px; --ft-dx: 18px; }

/* Icon swap: .ico-emoji shown in classic, hidden in modern; .ico-ph opposite */
.ico-ph   { display: none; }
.ico-emoji { font-style: normal; }
[data-style="modern"] .ico-emoji { display: none; }
[data-style="modern"] .ico-ph    {
    display: inline-block;
    vertical-align: -0.13em;
    font-size: var(--ft-ico-size);
    line-height: 1;
}

/* Density: table cells & headers */
[data-density="compact"]  table th,
[data-density="compact"]  table td { padding: var(--ft-dy) var(--ft-dx) !important; }
[data-density="spacious"] table th,
[data-density="spacious"] table td { padding: var(--ft-dy) var(--ft-dx) !important; }

/* Density: buttons */
[data-density="compact"]  button,
[data-density="compact"]  input[type="submit"],
[data-density="compact"]  input[type="button"] {
    padding-top:    calc(var(--ft-dy) * 0.55) !important;
    padding-bottom: calc(var(--ft-dy) * 0.55) !important;
    font-size: 0.82rem !important;
}
[data-density="spacious"] button,
[data-density="spacious"] input[type="submit"],
[data-density="spacious"] input[type="button"] {
    padding-top:    calc(var(--ft-dy) * 0.85) !important;
    padding-bottom: calc(var(--ft-dy) * 0.85) !important;
}

/* Density: form inputs & selects */
[data-density="compact"]  input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="color"]),
[data-density="compact"]  select,
[data-density="compact"]  textarea {
    padding-top:    calc(var(--ft-dy) * 0.4) !important;
    padding-bottom: calc(var(--ft-dy) * 0.4) !important;
    font-size: 0.82rem !important;
}
[data-density="spacious"] input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="color"]),
[data-density="spacious"] select,
[data-density="spacious"] textarea {
    padding-top:    calc(var(--ft-dy) * 0.7) !important;
    padding-bottom: calc(var(--ft-dy) * 0.7) !important;
}

/* Density: cards (html element specificity beats [data-style] alone) */
html[data-density="compact"]  .dash-card { padding: 12px 14px !important; }
html[data-density="spacious"] .dash-card { padding: 26px 22px !important; }

body {
    background-color: var(--body-bg) !important;
    color: var(--text) !important;
    transition: background-color 0.3s, color 0.3s;
    font-family: var(--ft-font);
    font-size: var(--ft-size);
    line-height: var(--ft-lh);
}

/* ── Nav ── */
#main-nav {
    background-color: var(--nav-bg);
    border-bottom: 1px solid var(--nav-border);
    position: sticky;
    top: 0;
    z-index: 1000;
    transition: background-color 0.3s;
}

.nav-logo {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--nav-text) !important;
    text-decoration: none;
    letter-spacing: 0.04em;
    white-space: nowrap;
}
.nav-logo .logo-sub { color: var(--nav-text-dim); font-weight: 400; }

.nav-btn {
    cursor: pointer;
    padding: 6px 12px;
    border-radius: 9px;
    font-size: 0.85rem;
    font-weight: 500;
    color: var(--nav-text) !important;
    white-space: nowrap;
    transition: background 0.18s;
    user-select: none;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.nav-btn:hover { background: var(--nav-hover); }

/* ── Dropdowns Apple-style ── */
.dropdown-wrap { position: relative; }

@keyframes ftDropIn {
    from { opacity: 0; transform: scale(0.95) translateY(-6px); }
    to   { opacity: 1; transform: scale(1)    translateY(0);    }
}
@keyframes ftDropOut {
    from { opacity: 1; transform: scale(1)    translateY(0);    }
    to   { opacity: 0; transform: scale(0.95) translateY(-6px); }
}

.dropdown-menu {
    display: none;
    position: absolute;
    top: calc(100% + 10px);
    left: 0;
    background: var(--drop-glass);
    backdrop-filter: blur(24px) saturate(180%);
    -webkit-backdrop-filter: blur(24px) saturate(180%);
    border: 1px solid var(--drop-border);
    border-radius: 14px;
    padding: 5px;
    min-width: 235px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.04), 0 12px 32px rgba(0,0,0,0.14), 0 0 0 0.5px rgba(0,0,0,0.06);
    z-index: 9999;
    transform-origin: top center;
}
.dropdown-menu.show {
    display: block;
    animation: ftDropIn 0.22s cubic-bezier(0.2,0,0,1) forwards;
}
.dropdown-menu.show.hiding {
    animation: ftDropOut 0.18s cubic-bezier(0.4,0,1,1) forwards;
    pointer-events: none;
}
html.dark .dropdown-menu {
    background: var(--drop-glass-dk);
    border-color: var(--drop-border-dk);
    box-shadow: 0 4px 6px rgba(0,0,0,0.2), 0 16px 40px rgba(0,0,0,0.5), 0 0 0 0.5px rgba(255,255,255,0.04);
}
.dropdown-menu a {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 8px 11px;
    border-radius: 9px;
    color: var(--text) !important;
    text-decoration: none;
    font-size: 0.87rem;
    font-weight: 450;
    transition: background 0.12s, color 0.12s;
}
.dropdown-menu a:hover {
    background: var(--drop-hover);
    color: var(--accent) !important;
}

/* ── Theme picker ── */
.theme-picker-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 11px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 0.87rem;
    color: var(--text);
    transition: background 0.12s;
    user-select: none;
}
.theme-picker-item:hover { background: var(--drop-hover); }

.theme-swatch {
    width: 20px;
    height: 20px;
    border-radius: 50%;
    flex-shrink: 0;
    border: 1.5px solid rgba(0,0,0,0.1);
}
.swatch-gold   { background: linear-gradient(135deg, #0D0D0D 50%, #C9A84C 50%); }
.swatch-blue   { background: linear-gradient(135deg, #1D4ED8 50%, #EEF2FF 50%); }
.swatch-mono   { background: linear-gradient(135deg, #111111 50%, #F9FAFB 50%); }
.swatch-sage   { background: linear-gradient(135deg, #1C2B1E 50%, #F0F7F1 50%); }
.swatch-sunset { background: linear-gradient(135deg, #1A0D04 50%, #FFF8F2 50%); }
.swatch-violet { background: linear-gradient(135deg, #1E1433 50%, #F5F3FF 50%); }
.swatch-rose   { background: linear-gradient(135deg, #2A0F1E 50%, #FFF1F2 50%); }

.theme-check {
    margin-left: auto;
    color: var(--accent);
    font-weight: 700;
    font-size: 0.9rem;
    opacity: 0;
    transition: opacity 0.15s;
}
.theme-check.active { opacity: 1; }

.theme-picker-sep {
    height: 1px;
    background: rgba(0,0,0,0.07);
    margin: 3px 4px;
}
html.dark .theme-picker-sep { background: rgba(255,255,255,0.07); }

/* ── Toggle zi/noapte ── */
.theme-toggle-wrap { display: flex; align-items: center; gap: 5px; flex-shrink: 0; }
.toggle-icon { font-size: 0.85rem; opacity: 0.7; color: var(--nav-text); line-height: 1; }
.theme-toggle {
    width: 40px;
    height: 22px;
    border-radius: 11px;
    background: rgba(0,0,0,0.3);
    border: 1.5px solid var(--nav-text-dim);
    cursor: pointer;
    position: relative;
    transition: background 0.25s;
    flex-shrink: 0;
}
html:not(.dark) .theme-toggle { background: var(--accent-dim); }
.theme-knob {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: var(--toggle-knob);
    position: absolute;
    top: 2px;
    left: 2px;
    transition: left 0.22s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 1px 4px rgba(0,0,0,0.4);
}
html:not(.dark) .theme-knob { left: 20px; }

/* ── Logout ── */
.nav-logout {
    color: #E07070 !important;
    font-size: 0.85rem;
    font-weight: 500;
    text-decoration: none;
    padding: 7px 11px;
    border-radius: 7px;
    white-space: nowrap;
    transition: background 0.18s, color 0.18s;
}
.nav-logout:hover { background: rgba(224,112,112,0.1); color: #FF9999 !important; }

/* ── Badge notificări ── */
.notif-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    font-size: 0.68rem;
    font-weight: 700;
    border-radius: 9px;
    background: var(--accent);
    color: var(--btn-text);
}

/* ── Hamburger ── */
.hamburger-btn {
    flex-direction: column;
    gap: 5px;
    padding: 8px 6px;
    cursor: pointer;
    border-radius: 7px;
    background: none;
    border: none;
    display: none;
    transition: background 0.18s;
}
.hamburger-btn:hover { background: var(--nav-hover); }
.hamburger-bar {
    width: 22px;
    height: 2px;
    background: var(--nav-text);
    display: block;
    border-radius: 2px;
    transition: all 0.24s ease;
}
.hamburger-btn.open .hamburger-bar:nth-child(1) { transform: rotate(45deg) translate(5px, 5px); }
.hamburger-btn.open .hamburger-bar:nth-child(2) { opacity: 0; width: 0; }
.hamburger-btn.open .hamburger-bar:nth-child(3) { transform: rotate(-45deg) translate(5px, -5px); }

/* ── Meniu mobil ── */
#mobile-menu {
    display: none;
    background: var(--nav-bg);
    border-top: 1px solid var(--nav-border);
    max-height: 80vh;
    overflow-y: auto;
    padding-bottom: 8px;
}
#mobile-menu.open { display: block; }

.m-label {
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: var(--nav-text-dim);
    padding: 12px 20px 4px;
}
.m-link {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 11px 20px;
    color: var(--nav-text) !important;
    font-size: 0.9rem;
    text-decoration: none;
    transition: background 0.14s;
}
.m-link:hover { background: var(--nav-hover); }
.m-divider { height: 1px; background: var(--nav-border); margin: 4px 16px; }
.m-logout {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 13px 20px;
    color: #E07070 !important;
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 600;
}
.m-theme-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 20px;
    color: var(--nav-text) !important;
    font-size: 0.9rem;
    cursor: pointer;
    transition: background 0.14s;
}
.m-theme-item:hover { background: var(--nav-hover); }
.m-theme-check {
    margin-left: auto;
    color: var(--nav-text);
    font-weight: 700;
    opacity: 0;
    transition: opacity 0.15s;
}
.m-theme-check.active { opacity: 1; }

/* ── Responsive ── */
.nav-side-mobile { display: none; align-items: center; gap: 10px; }

@media (max-width: 767px) {
    .nav-desktop { display: none !important; }
    .nav-side-mobile { display: flex !important; }
    .hamburger-btn { display: flex; }
    .monitorizare-desktop { display: none !important; }
}
@media (min-width: 768px) {
    .nav-desktop { display: flex !important; }
    .nav-side-mobile { display: none !important; }
    #mobile-menu { display: none !important; }
}

/* ═══════════════════════════════════════
   Override-uri globale (toate paginile)
   ═══════════════════════════════════════ */

.bg-white  { background-color: var(--card-bg) !important; color: var(--text) !important; }
.bg-gray-100, .bg-gray-200 { background-color: var(--body-bg) !important; }
.bg-gray-50 { background-color: var(--drop-hover) !important; }
.shadow, .shadow-md, .shadow-lg { box-shadow: 0 2px 16px rgba(0,0,0,0.1) !important; }
.text-gray-800, .text-gray-700 { color: var(--text) !important; }
.text-gray-600, .text-gray-500, .text-gray-400 { color: var(--text-muted) !important; }
h1, h2, h3, h4 { color: var(--text) !important; }
label { color: var(--text) !important; }

input[type="text"], input[type="number"], input[type="email"],
input[type="password"], input[type="date"], input[type="datetime-local"],
input[type="search"], select, textarea {
    background-color: var(--card-bg) !important;
    color: var(--text) !important;
    border-color: var(--card-border) !important;
    transition: border-color 0.2s, box-shadow 0.2s;
}
input::placeholder, textarea::placeholder { color: var(--text-muted) !important; }
input:focus, select:focus, textarea:focus {
    border-color: var(--accent) !important;
    outline: none;
    box-shadow: 0 0 0 3px var(--input-focus) !important;
}

button[class*="bg-indigo-6"], button[class*="bg-indigo-7"],
button[class*="bg-blue-6"],   button[class*="bg-blue-7"],
a[class*="bg-indigo-6"],      a[class*="bg-indigo-7"],
a[class*="bg-blue-6"],        a[class*="bg-blue-7"] {
    background: linear-gradient(135deg, var(--accent-dim), var(--accent)) !important;
    color: var(--btn-text) !important;
    font-weight: 600;
    border: none !important;
    transition: filter 0.2s !important;
}
button[class*="bg-indigo-6"]:hover, button[class*="bg-indigo-7"]:hover,
button[class*="bg-blue-6"]:hover,   button[class*="bg-blue-7"]:hover,
a[class*="bg-indigo-6"]:hover,      a[class*="bg-indigo-7"]:hover,
a[class*="bg-blue-6"]:hover,        a[class*="bg-blue-7"]:hover {
    filter: brightness(1.1) !important;
}

.bg-yellow-400 { background: var(--accent) !important; color: var(--btn-text) !important; }
.bg-blue-50    { background: var(--drop-hover) !important; border-left: 3px solid var(--accent) !important; }

/* thead: [data-theme] prefix gives specificity (0,1,1)/(0,1,2) — beats .bg-white (0,1,0) */
[data-theme] thead,
[data-theme] thead tr,
[data-theme] thead th { background-color: var(--nav-bg) !important; }
[data-theme] thead th { color: var(--nav-text) !important; padding: 10px 14px; font-size: 0.83rem; font-weight: 600; border-color: var(--nav-border) !important; }
tbody tr { border-bottom: 1px solid var(--card-border) !important; }
tbody tr:hover { background: var(--drop-hover) !important; }
tbody td { padding: 10px 14px; font-size: 0.88rem; color: var(--text) !important; }

.dash-card {
    background: var(--card-bg) !important;
    border: 1px solid var(--card-border) !important;
    color: var(--text) !important;
    border-radius: 12px !important;
    padding: 20px 18px !important;
    transition: box-shadow 0.18s ease, border-color 0.18s !important;
    text-decoration: none !important;
    display: block !important;
    cursor: pointer;
}
.dash-card:hover {
    box-shadow: 0 4px 20px var(--accent-glow) !important;
    border-color: var(--accent) !important;
}
/* Classic: icon mare centrat */
.dash-icon {
    font-size: 30px;
    margin-bottom: 10px;
    line-height: 1;
}
.dash-icon .ico-ph { display: none; }
.dash-title { font-size: 0.95rem; font-weight: 600; color: var(--text) !important; }
.dash-sub   { font-size: 0.78rem; color: var(--text-muted) !important; margin-top: 3px; line-height: 1.4; }

/* Modern: card orizontal cu icon în cutie */
[data-style="modern"] .dash-card {
    display: flex !important;
    align-items: center !important;
    gap: 14px !important;
    padding: 16px 18px !important;
}
[data-style="modern"] .dash-icon {
    font-size: 0 !important;
    margin-bottom: 0 !important;
    width: 40px; height: 40px; flex-shrink: 0;
    border-radius: 10px;
    background: color-mix(in srgb, var(--accent) 13%, transparent);
    display: flex !important;
    align-items: center; justify-content: center;
}
[data-style="modern"] .dash-icon .ico-ph {
    display: flex !important;
    font-size: 20px !important;
    color: var(--accent);
}
[data-style="modern"] .dash-info { flex: 1; min-width: 0; }
[data-style="modern"] .dash-title { font-size: 0.88rem; }
[data-style="modern"] .dash-sub   { font-size: 0.75rem; }

/* ── Style picker + manual panel ── */
.style-picker-item {
    display: flex; align-items: center; gap: 10px;
    padding: 8px 11px; border-radius: 9px; cursor: pointer;
    font-size: 0.87rem; color: var(--text); transition: background 0.12s; user-select: none;
}
.style-picker-item:hover { background: var(--drop-hover); }
.style-check { margin-left: auto; color: var(--accent); font-weight: 700; opacity: 0; transition: opacity 0.15s; }
.style-check.active { opacity: 1; }

.manual-panel { padding: 10px 11px; }
.manual-panel label { font-size: 0.78rem; font-weight: 600; color: var(--text-muted); display: block; margin-bottom: 5px; }
.manual-panel input[type=range] {
    width: 100%; height: 4px; border-radius: 4px; cursor: pointer;
    accent-color: var(--accent); background: none !important;
    border: none !important; box-shadow: none !important;
}
.density-btns { display: flex; gap: 4px; }
.density-btn {
    flex: 1; padding: 4px 0; border-radius: 6px; border: 1.5px solid var(--card-border);
    background: none; color: var(--text); font-size: 0.78rem; cursor: pointer;
    transition: all 0.15s;
}
.density-btn.active { background: var(--accent); color: var(--btn-text); border-color: var(--accent); }

footer {
    background-color: var(--nav-bg) !important;
    color: var(--nav-text-dim) !important;
    border-top: 1px solid var(--nav-border) !important;
}

/* ═══════════════════════════════════════
   Fix layout global: nav pe mai multe
   rânduri + tabele cu scroll propriu
   ═══════════════════════════════════════ */

/* Meniul nu mai iese din bara neagră pe ecrane medii — se împachetează */
#main-nav .nav-row { flex-wrap: wrap; min-height: 58px; height: auto !important; padding: 4px 0; }
.nav-desktop { flex-wrap: wrap; row-gap: 2px; }

/* Pagina nu mai face scroll orizontal — tabelele primesc scroll propriu.
   `clip` (nu `hidden`) ca să nu strice position:sticky al meniului. */
html, body { max-width: 100%; overflow-x: clip; }
.ft-table-scroll { overflow-x: auto; max-width: 100%; -webkit-overflow-scrolling: touch; }
img, canvas, svg, video { max-width: 100%; }

/* Footer la baza ferestrei pe paginile scurte (spacer-ul din footer.php
   preia spațiul liber prin margin-top:auto) */
body { min-height: 100vh; display: flex; flex-direction: column; }

/* Tabelele care depășesc lățimea ecranului se compactează automat
   (clasa e adăugată din JS doar unde e nevoie) ca să încapă fără zoom */
.ft-table-compact { font-size: 0.78rem !important; }
.ft-table-compact th, .ft-table-compact td {
    padding: 5px 7px !important;
    white-space: normal !important;
    word-break: break-word;
}

@media (max-width: 767px) {
    .container { padding-left: 1rem; padding-right: 1rem; }
    .container.mt-10 { margin-top: 1.25rem !important; }
}
</style>

<script>
/* Aplică tema + modul + stil înainte de render (no flash) */
(function () {
    /* Viewport pentru mobil — multe pagini nu îl au în <head> */
    if (!document.querySelector('meta[name="viewport"]')) {
        var mv = document.createElement('meta');
        mv.name = 'viewport';
        mv.content = 'width=device-width, initial-scale=1';
        document.head.appendChild(mv);
    }
    var t = localStorage.getItem('ft-theme-name') || 'gold';
    document.documentElement.setAttribute('data-theme', t);
    var m = localStorage.getItem('ft-theme');
    if (m === 'dark' || (!m && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.classList.add('dark');
    }
    /* Stil */
    var s = localStorage.getItem('ft-style') || 'classic';
    document.documentElement.setAttribute('data-style', s);
    /* Densitate */
    var d = localStorage.getItem('ft-density') || 'normal';
    document.documentElement.setAttribute('data-density', d);
    /* Font size */
    var fs = localStorage.getItem('ft-font-size');
    if (fs) document.documentElement.style.setProperty('--ft-size', fs + 'px');
})();
</script>

<nav id="main-nav">
<div class="container mx-auto px-4">

  <div class="nav-row" style="display:flex;align-items:center;justify-content:space-between;height:58px;gap:10px;">

    <!-- Logo -->
    <div style="flex-shrink:0;">
      <?php if ($isMecanic): ?>
        <span class="nav-logo"><span class="ico-emoji">⚙</span><i class="ph ph-gear ico-ph"></i> Flotă <span class="logo-sub">Transport</span></span>
      <?php else: ?>
        <a href="<?= $base ?>/dashboard" class="nav-logo"><span class="ico-emoji">⚙</span><i class="ph ph-gear ico-ph"></i> Flotă <span class="logo-sub">Transport</span></a>
      <?php endif; ?>
    </div>

    <!-- Monitorizare — desktop only -->
    <div class="monitorizare-desktop" style="flex-shrink:0;">
      <a href="/temps/" class="nav-btn">🌡 Monitorizare</a>
    </div>

    <!-- Desktop nav -->
    <div class="nav-desktop" style="align-items:center;gap:4px;flex:1;justify-content:flex-end;">

      <?php if ($isMecanic): ?>
        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuMecanic',event)">Întreținere ▾</span>
          <div id="menuMecanic" class="dropdown-menu">
            <a href="<?= $base ?>/Intretinere/list"><span class="ico-emoji">🧰</span><i class="ph ph-toolbox ico-ph"></i> Întreținere Auto</a>
            <a href="<?= $base ?>/IntretinereRemorci/list"><span class="ico-emoji">🔩</span><i class="ph ph-nut ico-ph"></i> Întreținere Remorci</a>
            <a href="<?= $base ?>/Mentenanta/list_fise"><span class="ico-emoji">🛠</span><i class="ph ph-wrench ico-ph"></i> Mentenanță</a>
          </div>
        </div>

      <?php else: ?>
        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuFlota',event)">Flotă ▾</span>
          <div id="menuFlota" class="dropdown-menu">
            <a href="<?= $base ?>/Masini/list"><span class="ico-emoji">🚛</span><i class="ph ph-truck ico-ph"></i> Mașini</a>
            <a href="<?= $base ?>/Remorci/list"><span class="ico-emoji">🛞</span><i class="ph ph-steering-wheel ico-ph"></i> Remorci</a>
            <a href="<?= $base ?>/Documente/list"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i> Documente</a>
            <a href="<?= $base ?>/Bursa/list"><span class="ico-emoji">📦</span><i class="ph ph-package ico-ph"></i> Bursă</a>
            <a href="<?= $base ?>/Mentenanta/list_fise"><span class="ico-emoji">🛠</span><i class="ph ph-wrench ico-ph"></i> Mentenanță</a>
            <a href="<?= $base ?>/Curse/list"><span class="ico-emoji">📦</span><i class="ph ph-list-bullets ico-ph"></i> Curse</a>
            <a href="<?= $base ?>/Remindere/index"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i> Remindere</a>
            <a href="<?= $base ?>/Alimentari/list"><span class="ico-emoji">⛽</span><i class="ph ph-gas-pump ico-ph"></i> Alimentări</a>
            <a href="<?= $base ?>/Adblue/index"><span class="ico-emoji">💧</span><i class="ph ph-drop ico-ph"></i> Stoc Adblue</a>
            <a href="<?= $base ?>/Gestiune/index"><span class="ico-emoji">📦</span><i class="ph ph-warehouse ico-ph"></i> Gestiune</a>
          </div>
        </div>

        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuTahograf',event)">Tahograf ▾</span>
          <div id="menuTahograf" class="dropdown-menu">
            <a href="<?= $base ?>/Tahograf/carduri"><span class="ico-emoji">💳</span><i class="ph ph-credit-card ico-ph"></i> Carduri</a>
            <a href="<?= $base ?>/Tahograf/tahografe"><span class="ico-emoji">⏱</span><i class="ph ph-timer ico-ph"></i> Tahografe</a>
            <a href="<?= $base ?>/Tahograf/reminders"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i> Remindere</a>
          </div>
        </div>

        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuAdministrativ',event)">Administrativ ▾</span>
          <div id="menuAdministrativ" class="dropdown-menu">
            <a href="<?= $base ?>/CheltuieliAdmin/list"><span class="ico-emoji">📌</span><i class="ph ph-push-pin ico-ph"></i> Cheltuieli Administrative</a>
            <a href="<?= $base ?>/Intretinere/list"><span class="ico-emoji">🧰</span><i class="ph ph-toolbox ico-ph"></i> Întreținere Auto</a>
            <a href="<?= $base ?>/IntretinereRemorci/list"><span class="ico-emoji">🔩</span><i class="ph ph-nut ico-ph"></i> Întreținere Remorci</a>
            <a href="<?= $base ?>/Intretinere/reminders"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i> Remindere Întreținere</a>
            <a href="<?= $base ?>/Birocratie/index"><span class="ico-emoji">🗄</span><i class="ph ph-archive ico-ph"></i> Arhivă</a>
            <a href="<?= $base ?>/Formulare/index">📄 Formulare</a>
            <?php if ($isAdmin): ?>
            <a href="<?= $base ?>/NumereInregistrare/index"><span class="ico-emoji">🔢</span><i class="ph ph-hash ico-ph"></i> Numere de înregistrare</a>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($isAdmin): ?>
        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuFinanciar',event)">Financiar ▾</span>
          <div id="menuFinanciar" class="dropdown-menu">
            <a href="<?= $base ?>/Dashboard"><span class="ico-emoji">📊</span><i class="ph ph-chart-bar ico-ph"></i> Dashboard Financiar</a>
            <a href="<?= $base ?>/Salarii/list"><span class="ico-emoji">💼</span><i class="ph ph-briefcase ico-ph"></i> Salarii</a>
            <a href="<?= $base ?>/Devize/index"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i> Devize</a>
            <a href="<?= $base ?>/Facturi/index"><span class="ico-emoji">🧾</span><i class="ph ph-receipt ico-ph"></i> Facturi</a>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <?php
        $crm_pending = 0;
        try {
            $r = $conn->query("SELECT COUNT(*) AS nr FROM comenzi WHERE sursa='email' AND status_crm='in_asteptare'");
            if ($r) $crm_pending = (int)$r->fetch_assoc()['nr'];
        } catch (\Exception $e) { $crm_pending = 0; }
        ?>
        <a href="<?= $base ?>/CRM/" class="nav-btn" style="flex-shrink:0;position:relative;">
            📬 CRM
            <?php if ($crm_pending > 0): ?>
            <span class="notif-badge" style="margin-left:4px;"><?= $crm_pending ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuGPS',event)"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> GPS ▾</span>
          <div id="menuGPS" class="dropdown-menu">
            <a href="<?= $base ?>/Wialon"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> Wialon</a>
            <a href="<?= $base ?>/Masini/webeye_sync"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> WebEye</a>
            <a href="<?= $base ?>/TrackGPS"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> TrackGPS</a>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <div class="dropdown-wrap">
          <span class="nav-btn" onclick="toggleMenu('menuUsers',event)">Utilizatori ▾</span>
          <div id="menuUsers" class="dropdown-menu">
            <a href="<?= $base ?>/modules/Logs/list">
              📝 Loguri
              <?php if ($nr_logs > 0): ?><span class="notif-badge"><?= $nr_logs ?></span><?php endif; ?>
            </a>
            <a href="<?= $base ?>/modules/Admin/"><span class="ico-emoji">⚙</span><i class="ph ph-gear ico-ph"></i> Administrare</a>
            <a href="<?= $base ?>/modules/Angajati/list"><span class="ico-emoji">🧍</span><i class="ph ph-person ico-ph"></i> Angajați</a>
          </div>
        </div>
        <?php endif; ?>

      <?php endif; /* mecanic */ ?>

      <!-- Task-uri — vizibil pentru toți utilizatorii autentificați -->
      <a href="<?= $base ?>/Tasks/index" class="nav-btn" style="flex-shrink:0;"><span class="ico-emoji">✅</span><i class="ph ph-check-square ico-ph"></i> Task-uri</a>

      <!-- Selectează tema -->
      <div class="dropdown-wrap" style="flex-shrink:0;">
        <span class="nav-btn" onclick="toggleMenu('menuTheme',event)">
          <span id="navSwatch" style="width:10px;height:10px;border-radius:50%;border:1.5px solid rgba(255,255,255,0.25);flex-shrink:0;"></span>
          Temă ▾
        </span>
        <div id="menuTheme" class="dropdown-menu" style="min-width:185px;right:0;left:auto;">
          <div class="theme-picker-item" onclick="setTheme('gold')">
            <span class="theme-swatch swatch-gold"></span>
            Auriu
            <span class="theme-check" id="check-gold">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="theme-picker-item" onclick="setTheme('blue')">
            <span class="theme-swatch swatch-blue"></span>
            Albastru
            <span class="theme-check" id="check-blue">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="theme-picker-item" onclick="setTheme('mono')">
            <span class="theme-swatch swatch-mono"></span>
            Monocrom
            <span class="theme-check" id="check-mono">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="theme-picker-item" onclick="setTheme('sage')">
            <span class="theme-swatch swatch-sage"></span>
            Sage
            <span class="theme-check" id="check-sage">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="theme-picker-item" onclick="setTheme('sunset')">
            <span class="theme-swatch swatch-sunset"></span>
            Sunset
            <span class="theme-check" id="check-sunset">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="theme-picker-item" onclick="setTheme('violet')">
            <span class="theme-swatch swatch-violet"></span>
            Violet
            <span class="theme-check" id="check-violet">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="theme-picker-item" onclick="setTheme('rose')">
            <span class="theme-swatch swatch-rose"></span>
            Rose
            <span class="theme-check" id="check-rose">✓</span>
          </div>
        </div>
      </div>

      <!-- Stil + Manual -->
      <div class="dropdown-wrap" style="flex-shrink:0;">
        <span class="nav-btn" onclick="toggleMenu('menuStyle',event)" title="Stil de afișare">
          <i class="ph ph-paint-brush" style="font-size:1rem;vertical-align:-0.1em"></i>
          Stil ▾
        </span>
        <div id="menuStyle" class="dropdown-menu" style="min-width:280px;right:0;left:auto;">
          <!-- Stil -->
          <div style="padding:8px 11px 4px;font-size:0.72rem;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:var(--text-muted);">Stil iconuri &amp; font</div>
          <div class="style-picker-item" onclick="setStyle('classic')">
            <span style="font-size:1.2rem;">😊</span>
            <span>
              <div style="font-weight:600;">Classic</div>
              <div style="font-size:0.75rem;color:var(--text-muted);">Emoji · Font sistem</div>
            </span>
            <span class="style-check" id="scheck-classic">✓</span>
          </div>
          <div class="theme-picker-sep"></div>
          <div class="style-picker-item" onclick="setStyle('modern')">
            <i class="ph ph-paint-brush" style="font-size:1.3rem;color:var(--accent)"></i>
            <span>
              <div style="font-weight:600;">Modern</div>
              <div style="font-size:0.75rem;color:var(--text-muted);">Phosphor Icons · Inter</div>
            </span>
            <span class="style-check" id="scheck-modern">✓</span>
          </div>
          <div class="theme-picker-sep"></div>

          <!-- Manual -->
          <div style="padding:8px 11px 4px;font-size:0.72rem;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:var(--text-muted);">Personalizare manuală</div>
          <div class="manual-panel">
            <label>Dimensiune font: <span id="ftSizeVal" style="color:var(--accent);font-weight:700;">14px</span></label>
            <input type="range" id="ftSizeSlider" min="12" max="20" step="0.5" value="14" oninput="applyFontSize(this.value)" style="margin-bottom:10px;">

            <label style="margin-bottom:4px;">Densitate:</label>
            <div class="density-btns">
              <button class="density-btn" id="db-compact"  onclick="setDensity('compact')">Compact</button>
              <button class="density-btn active" id="db-normal" onclick="setDensity('normal')">Normal</button>
              <button class="density-btn" id="db-spacious" onclick="setDensity('spacious')">Spațios</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Toggle + Logout -->
      <div style="display:flex;align-items:center;gap:8px;margin-left:4px;flex-shrink:0;">
        <div class="theme-toggle-wrap">
          <span class="toggle-icon"><span class="ico-emoji">☀</span><i class="ph ph-sun ico-ph"></i></span>
          <div class="theme-toggle" onclick="toggleTheme()"><div class="theme-knob"></div></div>
          <span class="toggle-icon"><span class="ico-emoji">🌙</span><i class="ph ph-moon ico-ph"></i></span>
        </div>
        <a href="<?= $base ?>/public/logout" class="nav-logout">Logout</a>
      </div>

    </div><!-- /nav-desktop -->

    <!-- Mobile: toggle + hamburger -->
    <div class="nav-side-mobile">
      <div class="theme-toggle-wrap">
        <span class="toggle-icon"><span class="ico-emoji">☀</span><i class="ph ph-sun ico-ph"></i></span>
        <div class="theme-toggle" onclick="toggleTheme()"><div class="theme-knob"></div></div>
        <span class="toggle-icon"><span class="ico-emoji">🌙</span><i class="ph ph-moon ico-ph"></i></span>
      </div>
      <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleMobileMenu()" aria-label="Meniu">
        <span class="hamburger-bar"></span>
        <span class="hamburger-bar"></span>
        <span class="hamburger-bar"></span>
      </button>
    </div>

  </div><!-- /bara principală -->

  <!-- ─── Meniu mobil ─── -->
  <div id="mobile-menu">

    <?php if ($isMecanic): ?>
      <div class="m-label">Întreținere</div>
      <a href="<?= $base ?>/Intretinere/list" class="m-link"><span class="ico-emoji">🧰</span><i class="ph ph-toolbox ico-ph"></i> Întreținere Auto</a>
      <a href="<?= $base ?>/IntretinereRemorci/list" class="m-link"><span class="ico-emoji">🔩</span><i class="ph ph-nut ico-ph"></i> Întreținere Remorci</a>
      <a href="<?= $base ?>/Mentenanta/list_fise" class="m-link"><span class="ico-emoji">🛠</span><i class="ph ph-wrench ico-ph"></i> Mentenanță</a>

    <?php else: ?>
      <a href="/temps/" class="m-link"><span class="ico-emoji">🌡</span><i class="ph ph-thermometer ico-ph"></i> Monitorizare server</a>
      <div class="m-divider"></div>

      <div class="m-label">Flotă</div>
      <a href="<?= $base ?>/Masini/list" class="m-link"><span class="ico-emoji">🚛</span><i class="ph ph-truck ico-ph"></i> Mașini</a>
      <a href="<?= $base ?>/Remorci/list" class="m-link"><span class="ico-emoji">🛞</span><i class="ph ph-steering-wheel ico-ph"></i> Remorci</a>
      <a href="<?= $base ?>/Documente/list" class="m-link"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i> Documente</a>
      <a href="<?= $base ?>/Bursa/list" class="m-link"><span class="ico-emoji">📦</span><i class="ph ph-package ico-ph"></i> Bursă</a>
      <a href="<?= $base ?>/Mentenanta/list_fise" class="m-link"><span class="ico-emoji">🛠</span><i class="ph ph-wrench ico-ph"></i> Mentenanță</a>
      <a href="<?= $base ?>/Curse/list" class="m-link"><span class="ico-emoji">📦</span><i class="ph ph-list-bullets ico-ph"></i> Curse</a>
      <a href="<?= $base ?>/Remindere/index" class="m-link"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i> Remindere</a>
      <a href="<?= $base ?>/Alimentari/list" class="m-link"><span class="ico-emoji">⛽</span><i class="ph ph-gas-pump ico-ph"></i> Alimentări</a>
      <a href="<?= $base ?>/Adblue/index" class="m-link"><span class="ico-emoji">💧</span><i class="ph ph-drop ico-ph"></i> Stoc Adblue</a>
      <a href="<?= $base ?>/Gestiune/index" class="m-link"><span class="ico-emoji">📦</span><i class="ph ph-warehouse ico-ph"></i> Gestiune</a>
      <div class="m-divider"></div>

      <div class="m-label">Tahograf</div>
      <a href="<?= $base ?>/Tahograf/carduri" class="m-link"><span class="ico-emoji">💳</span><i class="ph ph-credit-card ico-ph"></i> Carduri</a>
      <a href="<?= $base ?>/Tahograf/tahografe" class="m-link"><span class="ico-emoji">⏱</span><i class="ph ph-timer ico-ph"></i> Tahografe</a>
      <a href="<?= $base ?>/Tahograf/reminders" class="m-link"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i> Remindere</a>
      <div class="m-divider"></div>

      <div class="m-label">Administrativ</div>
      <a href="<?= $base ?>/CheltuieliAdmin/list" class="m-link"><span class="ico-emoji">📌</span><i class="ph ph-push-pin ico-ph"></i> Cheltuieli Administrative</a>
      <a href="<?= $base ?>/Intretinere/list" class="m-link"><span class="ico-emoji">🧰</span><i class="ph ph-toolbox ico-ph"></i> Întreținere Auto</a>
      <a href="<?= $base ?>/IntretinereRemorci/list" class="m-link"><span class="ico-emoji">🔩</span><i class="ph ph-nut ico-ph"></i> Întreținere Remorci</a>
      <a href="<?= $base ?>/Intretinere/reminders" class="m-link"><span class="ico-emoji">🔔</span><i class="ph ph-bell ico-ph"></i> Remindere Întreținere</a>
      <a href="<?= $base ?>/Birocratie/index" class="m-link"><span class="ico-emoji">🗄</span><i class="ph ph-archive ico-ph"></i> Arhivă</a>
      <a href="<?= $base ?>/Formulare/index" class="m-link"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i> Formulare</a>
      <?php if ($isAdmin): ?>
      <a href="<?= $base ?>/NumereInregistrare/index" class="m-link"><span class="ico-emoji">🔢</span><i class="ph ph-hash ico-ph"></i> Numere de înregistrare</a>
      <?php endif; ?>
      <div class="m-divider"></div>

      <?php if ($isAdmin): ?>
      <div class="m-label">Financiar</div>
      <a href="<?= $base ?>/Dashboard" class="m-link"><span class="ico-emoji">📊</span><i class="ph ph-chart-bar ico-ph"></i> Dashboard Financiar</a>
      <a href="<?= $base ?>/Salarii/list" class="m-link"><span class="ico-emoji">💼</span><i class="ph ph-briefcase ico-ph"></i> Salarii</a>
      <a href="<?= $base ?>/Devize/index" class="m-link"><span class="ico-emoji">📄</span><i class="ph ph-file-text ico-ph"></i> Devize</a>
      <a href="<?= $base ?>/Facturi/index" class="m-link"><span class="ico-emoji">🧾</span><i class="ph ph-receipt ico-ph"></i> Facturi</a>
      <div class="m-divider"></div>
      <div class="m-label">GPS</div>
      <a href="<?= $base ?>/Wialon" class="m-link"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> Wialon</a>
      <a href="<?= $base ?>/Masini/webeye_sync" class="m-link"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> WebEye</a>
      <a href="<?= $base ?>/TrackGPS" class="m-link"><span class="ico-emoji">🛰</span><i class="ph ph-broadcast ico-ph"></i> TrackGPS</a>
      <div class="m-divider"></div>
      <a href="<?= $base ?>/CRM/" class="m-link">
        <span class="ico-emoji">📬</span><i class="ph ph-envelope ico-ph"></i> CRM Comenzi Email
        <?php if (!empty($crm_pending) && $crm_pending > 0): ?>
        <span class="notif-badge ml-auto"><?= $crm_pending ?></span>
        <?php endif; ?>
      </a>
      <div class="m-divider"></div>
      <div class="m-label">Utilizatori</div>
      <a href="<?= $base ?>/modules/Logs/list" class="m-link">
        <span class="ico-emoji">📝</span><i class="ph ph-note-pencil ico-ph"></i> Loguri <?php if ($nr_logs > 0): ?><span class="notif-badge"><?= $nr_logs ?></span><?php endif; ?>
      </a>
      <a href="<?= $base ?>/modules/Admin/" class="m-link"><span class="ico-emoji">⚙</span><i class="ph ph-gear ico-ph"></i> Administrare</a>
      <a href="<?= $base ?>/modules/Angajati/list" class="m-link"><span class="ico-emoji">🧍</span><i class="ph ph-person ico-ph"></i> Angajați</a>
      <div class="m-divider"></div>
      <?php endif; ?>

    <?php endif; ?>

    <a href="<?= $base ?>/Tasks/index" class="m-link"><span class="ico-emoji">✅</span><i class="ph ph-check-square ico-ph"></i> Task-uri</a>
    <div class="m-divider"></div>

    <!-- Selector temă în mobil -->
    <div class="m-label">Temă</div>
    <div class="m-theme-item" onclick="setTheme('gold')">
      <span class="theme-swatch swatch-gold"></span> Auriu
      <span class="m-theme-check" id="m-check-gold">✓</span>
    </div>
    <div class="m-theme-item" onclick="setTheme('blue')">
      <span class="theme-swatch swatch-blue"></span> Albastru
      <span class="m-theme-check" id="m-check-blue">✓</span>
    </div>
    <div class="m-theme-item" onclick="setTheme('mono')">
      <span class="theme-swatch swatch-mono"></span> Monocrom
      <span class="m-theme-check" id="m-check-mono">✓</span>
    </div>
    <div class="m-theme-item" onclick="setTheme('sage')">
      <span class="theme-swatch swatch-sage"></span> Sage
      <span class="m-theme-check" id="m-check-sage">✓</span>
    </div>
    <div class="m-theme-item" onclick="setTheme('sunset')">
      <span class="theme-swatch swatch-sunset"></span> Sunset
      <span class="m-theme-check" id="m-check-sunset">✓</span>
    </div>
    <div class="m-theme-item" onclick="setTheme('violet')">
      <span class="theme-swatch swatch-violet"></span> Violet
      <span class="m-theme-check" id="m-check-violet">✓</span>
    </div>
    <div class="m-theme-item" onclick="setTheme('rose')">
      <span class="theme-swatch swatch-rose"></span> Rose
      <span class="m-theme-check" id="m-check-rose">✓</span>
    </div>
    <div class="m-divider"></div>

    <!-- Selector stil în mobil -->
    <div class="m-label">Stil</div>
    <div class="m-theme-item" onclick="setStyle('classic')">
      <span style="font-size:1.1rem;">😊</span> Classic
      <span class="m-theme-check" id="m-scheck-classic">✓</span>
    </div>
    <div class="m-theme-item" onclick="setStyle('modern')">
      <i class="ph ph-paint-brush" style="font-size:1.1rem;color:var(--accent)"></i> Modern
      <span class="m-theme-check" id="m-scheck-modern">✓</span>
    </div>
    <div class="m-divider"></div>

    <a href="<?= $base ?>/public/logout" class="m-logout"><span class="ico-emoji">⤵</span><i class="ph ph-sign-out ico-ph"></i> Logout</a>
  </div>

</div>
</nav>

<script>
/* ── Dropdown open/close cu animație ── */
function closeMenu(el) {
    if (!el.classList.contains('show') || el.classList.contains('hiding')) return;
    el.classList.add('hiding');
    el.addEventListener('animationend', function () {
        el.classList.remove('show', 'hiding');
    }, { once: true });
}
function toggleMenu(id, event) {
    event.stopPropagation();
    document.querySelectorAll('.dropdown-menu').forEach(function (m) {
        if (m.id !== id) closeMenu(m);
    });
    var menu = document.getElementById(id);
    if (menu.classList.contains('show')) {
        closeMenu(menu);
    } else {
        menu.classList.remove('hiding');
        menu.classList.add('show');
    }
}
document.addEventListener('click', function () {
    document.querySelectorAll('.dropdown-menu').forEach(closeMenu);
});
document.querySelectorAll('.dropdown-menu').forEach(function (m) {
    m.addEventListener('click', function (e) { e.stopPropagation(); });
});

/* ── Meniu mobil ── */
function toggleMobileMenu() {
    document.getElementById('mobile-menu').classList.toggle('open');
    document.getElementById('hamburgerBtn').classList.toggle('open');
}

/* ── Day/night ── */
function toggleTheme() {
    var dark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('ft-theme', dark ? 'dark' : 'light');
}

/* ── Selectare temă ── */
var _swatchMap = { gold: '#C9A84C', blue: '#2563EB', mono: '#9CA3AF', sage: '#2D9B4F', sunset: '#EA6C00', violet: '#7C3AED', rose: '#E11D48' };

function setTheme(name) {
    document.documentElement.setAttribute('data-theme', name);
    localStorage.setItem('ft-theme-name', name);
    _updateThemeUI(name);
    var picker = document.getElementById('menuTheme');
    if (picker) closeMenu(picker);
}

function _updateThemeUI(name) {
    ['gold', 'blue', 'mono', 'sage', 'sunset', 'violet', 'rose'].forEach(function (t) {
        var on = (t === name);
        var dc = document.getElementById('check-' + t);
        var mc = document.getElementById('m-check-' + t);
        if (dc) dc.classList.toggle('active', on);
        if (mc) mc.classList.toggle('active', on);
    });
    var swatch = document.getElementById('navSwatch');
    if (swatch) swatch.style.background = _swatchMap[name] || '#C9A84C';
}

/* Init UI după render */
(function () {
    _updateThemeUI(localStorage.getItem('ft-theme-name') || 'gold');
    _updateStyleUI(localStorage.getItem('ft-style') || 'classic');
    var fs = localStorage.getItem('ft-font-size');
    if (fs) {
        var sl = document.getElementById('ftSizeSlider');
        var lbl = document.getElementById('ftSizeVal');
        if (sl) sl.value = fs;
        if (lbl) lbl.textContent = fs + 'px';
    }
    var d = localStorage.getItem('ft-density') || 'normal';
    ['compact','normal','spacious'].forEach(function(n) {
        var btn = document.getElementById('db-' + n);
        if (btn) btn.classList.toggle('active', n === d);
    });
})();

function setStyle(name) {
    document.documentElement.setAttribute('data-style', name);
    localStorage.setItem('ft-style', name);
    _updateStyleUI(name);
    var m = document.getElementById('menuStyle');
    if (m) m.classList.remove('open');
}

function _updateStyleUI(name) {
    ['classic','modern'].forEach(function(n) {
        var el = document.getElementById('scheck-' + n);
        if (el) el.classList.toggle('active', n === name);
        var mel = document.getElementById('m-scheck-' + n);
        if (mel) mel.classList.toggle('active', n === name);
    });
}

function applyFontSize(val) {
    document.documentElement.style.setProperty('--ft-size', val + 'px');
    localStorage.setItem('ft-font-size', val);
    var lbl = document.getElementById('ftSizeVal');
    if (lbl) lbl.textContent = val + 'px';
}

function setDensity(name) {
    document.documentElement.setAttribute('data-density', name);
    localStorage.setItem('ft-density', name);
    ['compact','normal','spacious'].forEach(function(n) {
        var btn = document.getElementById('db-' + n);
        if (btn) btn.classList.toggle('active', n === name);
    });
}

/* ── Tabele late → scroll propriu (toate paginile) ──
   Orice tabel care nu are deja un container cu scroll orizontal
   primește unul, ca pagina să nu se lățească peste viewport. */
function ftFitTables() {
    /* 1) Împachetare: orice tabel fără container cu scroll primește unul */
    document.querySelectorAll('table').forEach(function (t) {
        var p = t.parentElement;
        if (!p) return;
        if (t.closest('.ft-table-scroll')) return;
        if (p.classList.contains('overflow-x-auto') || p.className.indexOf('overflow-x') !== -1) return;
        var w = document.createElement('div');
        w.className = 'ft-table-scroll';
        p.insertBefore(w, t);
        w.appendChild(t);
    });

    /* 2) Compactare: tabelele mai late decât containerul lor primesc
       font/padding reduse ca să încapă fără zoom out; dacă tot nu încap,
       rămâne scrollul orizontal al containerului. */
    document.querySelectorAll('table').forEach(function (t) {
        var host = t.parentElement;
        if (!host) return;
        if (t.scrollWidth > host.clientWidth + 2) {
            t.classList.add('ft-table-compact');
        } else if (t.classList.contains('ft-table-compact')) {
            /* la resize spre ecran mai mare revenim la dimensiunea normală
               doar dacă tabelul încape și fără compactare */
            t.classList.remove('ft-table-compact');
            if (t.scrollWidth > host.clientWidth + 2) t.classList.add('ft-table-compact');
        }
    });
}
document.addEventListener('DOMContentLoaded', ftFitTables);
window.addEventListener('load', ftFitTables);
var ftFitTimer = null;
window.addEventListener('resize', function () {
    clearTimeout(ftFitTimer);
    ftFitTimer = setTimeout(ftFitTables, 150);
});
</script>
