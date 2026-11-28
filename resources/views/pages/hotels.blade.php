@extends('layouts.frontend')

@section('meta_title', 'Luxury Hotels — Handpicked Stays Across India & World | TYT Luxe')
@section('meta_description', 'Browse TYT Luxe\'s curated collection of luxury hotels — beach resorts, city hotels, honeymoon getaways and family-friendly stays across India and international destinations. Best price guaranteed.')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,600&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<style>
/* ===== VARIABLES ===== */
:root {
  --gold: #c9a84c;
  --gold-light: #e8c96b;
  --gold-dim: rgba(201,168,76,0.15);
  --dark: #0d0d0d;
  --dark-2: #141414;
  --dark-3: #1a1a1a;
  --white: #ffffff;
  --white-60: rgba(255,255,255,0.6);
  --white-30: rgba(255,255,255,0.3);
  --white-10: rgba(255,255,255,0.08);
  --green: #4ade80;
  --radius: 12px;
  --transition: 0.35s cubic-bezier(0.25, 0.46, 0.45, 0.94);
}

/* ===== TRUST BAR ===== */
.htl-trust {
  background: var(--dark-2);
  border-top: 1px solid var(--gold-dim); border-bottom: 1px solid var(--gold-dim);
  padding: 20px 40px;
}
.htl-trust-inner {
  max-width: 1200px; margin: 0 auto;
  display: flex; justify-content: center; gap: 48px; flex-wrap: wrap;
}
.htl-trust-item {
  display: flex; align-items: center; gap: 10px;
  font-family: 'Jost', sans-serif; font-size: 12.5px; font-weight: 500;
  letter-spacing: 0.06em; color: var(--white-60); text-transform: uppercase;
}
.htl-trust-item .ti { color: var(--gold); }

/* ===== SECTION ===== */
.htl-section { padding: 96px 40px; background: var(--dark); }
.htl-section-inner { max-width: 1200px; margin: 0 auto; }
.htl-section-header { text-align: center; margin-bottom: 56px; }

.htl-eyebrow {
  font-family: 'Jost', sans-serif; font-size: 10.5px; font-weight: 600;
  letter-spacing: 0.22em; text-transform: uppercase; color: var(--gold); margin-bottom: 14px;
}
.htl-title {
  font-family: 'Cormorant Garamond', serif;
  font-size: clamp(2.4rem, 4.5vw, 3.6rem); font-weight: 500;
  line-height: 1.1; color: #fff; margin-bottom: 16px;
}
.htl-title em { font-style: italic; color: var(--gold-light); }
.htl-desc {
  font-family: 'Jost', sans-serif; font-size: 14.5px; color: var(--white-60);
  max-width: 520px; margin: 0 auto; font-weight: 300;
}

.htl-divider {
  display: flex; align-items: center; justify-content: center;
  gap: 16px; margin: 0 auto 48px; max-width: 300px;
}
.htl-divider::before, .htl-divider::after {
  content: ''; flex: 1; height: 1px; background: var(--gold-dim);
}
.htl-divider span { color: var(--gold); font-size: 16px; }

/* ===== SEARCH BAR (OTA-style: MakeMyTrip / Agoda layout) ===== */
.htl-searchbar {
  max-width: 1180px; margin: 0 auto 18px;
  background: var(--dark-2); border: 1px solid rgba(201,168,76,0.28);
  border-radius: 20px; padding: 18px; box-shadow: 0 24px 60px rgba(0,0,0,0.45);
}
.htl-searchbar-row { display: flex; align-items: stretch; gap: 12px; flex-wrap: wrap; }
.htl-sb-field {
  position: relative; flex: 1 1 190px; min-width: 160px;
  display: flex; flex-direction: column; justify-content: center; gap: 5px;
  padding: 14px 20px; border-radius: 14px; cursor: pointer;
  background: rgba(255,255,255,0.035); border: 1.5px solid rgba(255,255,255,0.09);
  transition: all var(--transition);
}
.htl-sb-field:hover, .htl-sb-field.open {
  background: rgba(201,168,76,0.07); border-color: rgba(201,168,76,0.45);
}
.htl-sb-field.htl-sb-dest { flex: 1.7 1 260px; }
.htl-sb-label {
  font-family: 'Jost', sans-serif; font-size: 11px; font-weight: 700;
  letter-spacing: 0.1em; text-transform: uppercase; color: var(--gold);
  display: flex; align-items: center; gap: 7px;
}
.htl-sb-label svg { width: 14px; height: 14px; flex-shrink: 0; }
.htl-sb-required { color: #f3a3a3; font-weight: 700; }
.htl-sb-field.htl-sb-error {
  border-color: #f3a3a3 !important; background: rgba(243,163,163,0.06) !important;
  animation: htlShake 0.35s ease;
}
@keyframes htlShake {
  0%, 100% { transform: translateX(0); }
  25% { transform: translateX(-4px); }
  75% { transform: translateX(4px); }
}
.htl-sb-field input[type="text"],
.htl-sb-field input[type="date"] {
  border: none; outline: none; background: transparent; color: #fff;
  font-family: 'Jost', sans-serif; font-size: 16px; font-weight: 500; padding: 0; width: 100%;
  cursor: pointer; color-scheme: dark;
}
.htl-sb-field input::placeholder { color: var(--white-30); font-weight: 400; }
.htl-sb-field input[readonly] { cursor: pointer; }
#htlGuestSummary { font-family: 'Jost', sans-serif; font-size: 16px; font-weight: 500; color: #fff; }
.htl-sb-nights-badge {
  position: absolute; top: 12px; right: 16px;
  background: rgba(201,168,76,0.15); border: 1px solid rgba(201,168,76,0.35);
  color: var(--gold); font-family: 'Jost', sans-serif; font-size: 11px; font-weight: 700;
  padding: 3px 10px; border-radius: 100px;
}
.htl-sb-divider { display: none; }
.htl-sb-submit {
  align-self: center; height: 50px;
  flex: 0 0 auto; min-width: 140px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  padding: 0 24px; border-radius: 100px; border: none; cursor: pointer;
  background: linear-gradient(90deg, #c9a84c, #e8c96b); color: var(--dark);
  font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 700;
  letter-spacing: 0.06em; text-transform: uppercase; transition: all var(--transition);
  box-shadow: 0 8px 24px rgba(201,168,76,0.25); white-space: nowrap;
}
.htl-sb-submit svg { width: 16px; height: 16px; flex-shrink: 0; }
.htl-sb-submit:hover { background: linear-gradient(90deg, #d8b753, #eecd74); transform: translateY(-2px); box-shadow: 0 12px 30px rgba(201,168,76,0.4); }

/* Destination Dropdown Popover */
.htl-dest-input-wrap {
  display: flex;
  align-items: center;
  position: relative;
  width: 100%;
}
.htl-dest-input-wrap input {
  flex: 1;
  width: 100%;
  padding-right: 22px !important;
}
.htl-dest-chevron {
  position: absolute;
  right: 0;
  color: var(--white-30);
  pointer-events: none;
  transition: transform 0.25s ease, color 0.25s ease;
}
.htl-sb-field.open .htl-dest-chevron {
  transform: rotate(180deg);
  color: var(--gold);
}
.htl-dest-popover {
  position: absolute;
  top: calc(100% + 8px);
  left: 0;
  width: 100%;
  min-width: 250px;
  z-index: 90;
  background: #1c1c1c;
  border: 1px solid rgba(201, 168, 76, 0.35);
  border-radius: 14px;
  padding: 8px 6px;
  box-shadow: 0 20px 48px rgba(0, 0, 0, 0.75), 0 0 20px rgba(201, 168, 76, 0.08);
  display: none;
  max-height: 290px;
  overflow-y: auto;
}
.htl-dest-popover.open {
  display: block;
}
.htl-dest-popover::-webkit-scrollbar {
  width: 5px;
}
.htl-dest-popover::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.03);
  border-radius: 10px;
}
.htl-dest-popover::-webkit-scrollbar-thumb {
  background: rgba(201, 168, 76, 0.3);
  border-radius: 10px;
}
.htl-dest-popover::-webkit-scrollbar-thumb:hover {
  background: var(--gold);
}
.htl-dest-list {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.htl-dest-option {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 14px;
  border-radius: 8px;
  color: #fff;
  font-family: 'Jost', sans-serif;
  font-size: 14.5px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.16s ease;
}
.htl-dest-option svg {
  width: 14px;
  height: 14px;
  color: var(--gold);
  flex-shrink: 0;
  opacity: 0.65;
  transition: all 0.16s ease;
}
.htl-dest-option:hover,
.htl-dest-option.highlighted {
  background: rgba(201, 168, 76, 0.12);
  color: var(--gold-light);
}
.htl-dest-option:hover svg,
.htl-dest-option.highlighted svg {
  opacity: 1;
  transform: scale(1.15);
}
.htl-dest-group-label {
  font-family: 'Jost', sans-serif;
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--gold);
  padding: 10px 14px 4px;
}
.htl-dest-group-label:first-child { padding-top: 4px; }
.htl-dest-option-property {
  align-items: flex-start;
}
.htl-dest-option-property svg {
  margin-top: 2px;
}
.htl-dest-option-property-text {
  display: flex;
  flex-direction: column;
  gap: 1px;
  min-width: 0;
}
.htl-dest-option-property-text .htl-dest-option-city {
  font-size: 12px;
  font-weight: 400;
  color: rgba(255, 255, 255, 0.45);
}
.htl-dest-option-property span:first-child {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.htl-dest-loading {
  padding: 10px 14px;
  font-family: 'Jost', sans-serif;
  font-size: 12.5px;
  color: rgba(255, 255, 255, 0.4);
}
.htl-dest-no-results {
  padding: 18px 14px;
  color: var(--white-30);
  font-family: 'Jost', sans-serif;
  font-size: 13px;
  text-align: center;
}
/* Disable native browser datalist arrow */
input::-webkit-calendar-picker-indicator {
  display: none !important;
  opacity: 0 !important;
}

/* Guests popover */
.htl-guest-popover {
  position: absolute; top: calc(100% + 8px); left: 0; width: 320px; z-index: 60;
  background: #1c1c1c; border: 1px solid rgba(201,168,76,0.3); border-radius: 14px;
  padding: 16px; box-shadow: 0 20px 44px rgba(0,0,0,0.6);
  display: none; max-height: 420px; overflow-y: auto;
}
.htl-guest-popover.open { display: block; }
.htl-guest-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
.htl-guest-row:last-child { margin-bottom: 0; }
.htl-guest-row-label { font-family: 'Jost', sans-serif; font-size: 13px; color: #fff; display: flex; flex-direction: column; }
.htl-guest-row-label small { font-size: 10.5px; color: var(--white-30); font-weight: 400; margin-top: 2px; }
.htl-guest-ctrl { display: flex; align-items: center; gap: 12px; }
.htl-guest-ctrl button {
  background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12);
  color: #fff; width: 26px; height: 26px; border-radius: 6px; cursor: pointer; font-size: 14px;
}
.htl-guest-ctrl button:hover:not(:disabled) { border-color: var(--gold); color: var(--gold); }
.htl-guest-ctrl button:disabled { opacity: 0.3; cursor: not-allowed; }
.htl-guest-ctrl span { color: #fff; font-family: 'Jost', sans-serif; font-size: 13px; width: 16px; text-align: center; }

/* Room blocks (multi-room) */
.htl-room-block { border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 14px; margin-bottom: 12px; background: rgba(255,255,255,0.02); }
.htl-room-block-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px dashed rgba(255,255,255,0.1); }
.htl-room-block-title { font-family: 'Jost', sans-serif; font-size: 12px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--gold); }
.htl-room-block-remove { background: transparent; border: none; color: var(--white-30); font-size: 13px; cursor: pointer; padding: 2px 6px; }
.htl-room-block-remove:hover { color: #f3a3a3; }
.htl-child-ages { margin-top: 10px; padding-top: 10px; border-top: 1px dashed rgba(255,255,255,0.08); display: flex; flex-direction: column; gap: 8px; }
.htl-child-age-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.htl-child-age-select {
  background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); border-radius: 6px;
  color: #fff; font-family: 'Jost', sans-serif; font-size: 12px; padding: 5px 8px; cursor: pointer;
}
.htl-child-age-select option { background: var(--dark-3); color: #fff; }
.htl-guest-actions { display: flex; align-items: center; justify-content: space-between; padding-top: 6px; margin-top: 4px; border-top: 1px solid rgba(255,255,255,0.08); }
.htl-guest-add-btn {
  background: transparent; border: none; color: var(--gold); font-family: 'Jost', sans-serif;
  font-size: 12px; font-weight: 700; letter-spacing: 0.05em; cursor: pointer; padding: 0;
}
.htl-guest-add-btn:hover { color: var(--gold-light); }
.htl-guest-apply-btn {
  background: var(--gold); color: var(--dark); border: none; border-radius: 100px;
  font-family: 'Jost', sans-serif; font-size: 11.5px; font-weight: 800; letter-spacing: 0.08em;
  text-transform: uppercase; padding: 9px 20px; cursor: pointer;
}
.htl-guest-apply-btn:hover { background: var(--gold-light); }

/* Flatpickr theme (dark/gold, matches site convention) */
.flatpickr-calendar { background: #1c1c1c !important; border: 1px solid rgba(201,168,76,0.3) !important; box-shadow: 0 20px 44px rgba(0,0,0,0.7) !important; border-radius: 12px !important; }
.flatpickr-months .flatpickr-month, .flatpickr-current-month { color: var(--gold) !important; fill: var(--gold) !important; }
.flatpickr-current-month .flatpickr-monthDropdown-months, .flatpickr-current-month input.cur-year { font-family: 'Jost', sans-serif !important; color: var(--gold) !important; background: transparent !important; }
.flatpickr-current-month .flatpickr-monthDropdown-months option { background: #1c1c1c; color: #fff; }
span.flatpickr-weekday { color: var(--white-60) !important; font-family: 'Jost', sans-serif !important; font-weight: 500 !important; background: transparent !important; }
.flatpickr-day { color: #fff !important; font-family: 'Jost', sans-serif !important; border-radius: 6px !important; }
.flatpickr-day.inRange, .flatpickr-day.inRange:hover { background: rgba(201,168,76,0.15) !important; border-color: rgba(201,168,76,0.15) !important; box-shadow: -5px 0 0 rgba(201,168,76,0.15), 5px 0 0 rgba(201,168,76,0.15) !important; }
.flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange { background: var(--gold) !important; color: var(--dark) !important; border-color: var(--gold) !important; font-weight: 600 !important; }
.flatpickr-day:hover { background: rgba(255,255,255,0.1) !important; }
.flatpickr-day.flatpickr-disabled, .flatpickr-day.flatpickr-disabled:hover, .flatpickr-day.prevMonthDay, .flatpickr-day.nextMonthDay { color: rgba(255,255,255,0.2) !important; }
.flatpickr-months .flatpickr-prev-month, .flatpickr-months .flatpickr-next-month { fill: var(--gold) !important; color: var(--gold) !important; }
.flatpickr-months .flatpickr-prev-month:hover svg, .flatpickr-months .flatpickr-next-month:hover svg { fill: var(--gold-light) !important; }
.flatpickr-innerContainer, .flatpickr-rContainer { background: transparent !important; }

/* More Options row */
.htl-more-options {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  padding: 14px 10px 4px;
  margin-top: 4px;
  border-top: 1px solid rgba(255, 255, 255, 0.06);
  font-family: 'Jost', sans-serif;
  /* Explicitly below the destination dropdown (z-index 70) — without this,
     the Rating pill was rendering on top of the destination popover when
     it opened, instead of being covered by it like every other element
     below the search bar. */
  position: relative;
  z-index: 1;
}
.htl-more-options .htl-mo-label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-family: 'Jost', sans-serif;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--gold);
}
.htl-more-options .htl-mo-label svg {
  width: 13px;
  height: 13px;
  color: var(--gold);
  opacity: 0.85;
}
.htl-mo-dropdown-wrap {
  position: relative;
  display: inline-block;
}
.htl-mo-pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid rgba(201, 168, 76, 0.3);
  padding: 7px 16px;
  border-radius: 100px;
  cursor: pointer;
  transition: all 0.22s ease;
  color: #fff;
  font-family: 'Jost', sans-serif;
  outline: none;
}
.htl-mo-pill:hover,
.htl-mo-dropdown-wrap.open .htl-mo-pill {
  background: rgba(201, 168, 76, 0.09);
  border-color: var(--gold);
  box-shadow: 0 4px 16px rgba(201, 168, 76, 0.18);
}
.htl-mo-pill-tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-family: 'Jost', sans-serif;
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.7);
  white-space: nowrap;
}
.htl-mo-pill-tag svg {
  width: 12px;
  height: 12px;
  color: var(--gold);
  flex-shrink: 0;
}
.htl-mo-current-val {
  font-family: 'Jost', sans-serif;
  font-size: 13.5px;
  font-weight: 600;
  color: #fff;
  letter-spacing: 0.02em;
}
.htl-mo-chevron {
  width: 10px;
  height: 10px;
  color: var(--gold);
  pointer-events: none;
  transition: transform 0.22s ease;
  margin-left: 2px;
}
.htl-mo-dropdown-wrap.open .htl-mo-chevron {
  transform: rotate(180deg);
}
.htl-mo-dropdown {
  position: absolute;
  top: calc(100% + 8px);
  left: 0;
  min-width: 160px;
  background: #1c1c1c;
  border: 1px solid rgba(201, 168, 76, 0.35);
  border-radius: 14px;
  padding: 6px;
  box-shadow: 0 16px 36px rgba(0, 0, 0, 0.75), 0 0 20px rgba(201, 168, 76, 0.08);
  z-index: 80;
  display: none;
  flex-direction: column;
  gap: 2px;
}
.htl-mo-dropdown-wrap.open .htl-mo-dropdown {
  display: flex;
}
.htl-mo-opt {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 8px 12px;
  border-radius: 8px;
  color: #fff;
  font-family: 'Jost', sans-serif;
  font-size: 13px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.16s ease;
}
.htl-mo-opt:hover {
  background: rgba(201, 168, 76, 0.12);
  color: var(--gold-light);
}
.htl-mo-opt.selected {
  background: rgba(201, 168, 76, 0.16);
  color: var(--gold-light);
  font-weight: 600;
}
.htl-mo-check {
  width: 14px;
  height: 14px;
  color: var(--gold);
  opacity: 0;
  transition: opacity 0.15s ease;
}
.htl-mo-opt.selected .htl-mo-check {
  opacity: 1;
}
.htl-mo-checkbox { display: flex; align-items: center; gap: 6px; cursor: not-allowed; opacity: 0.5; }
.htl-mo-checkbox input { accent-color: var(--gold); }

/* ===== HOTEL GRID & RESULTS LAYOUT ===== */
.htl-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 32px; margin-top: 48px; }
@media (max-width: 1100px) { .htl-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 640px)  { .htl-grid { grid-template-columns: 1fr; } }

.htl-results-layout {
  display: grid; grid-template-columns: 280px 1fr; gap: 40px; margin-top: 40px;
}
@media (max-width: 992px) {
  .htl-results-layout { grid-template-columns: minmax(0, 1fr); gap: 32px; }
}

/* Results render as a vertical list of horizontal rows (OTA-style), not a card grid */
.htl-results-layout .htl-grid {
  grid-template-columns: 1fr; margin-top: 0; gap: 20px;
}
/* Fixed row height (not min-height) is deliberate: without a hard-defined
   ancestor height, img{height:100%} can't resolve, so the browser falls back
   to the photo's own intrinsic aspect ratio at 280px wide — tall/portrait
   source photos then dictate the whole row's height. A fixed height breaks
   that dependency outright; overflow:hidden on the text columns clips any
   hotel with unusually long content instead of growing the row. */
.htl-results-layout .htl-card {
  flex-direction: row; align-items: stretch; height: 232px;
}
.htl-list-thumb {
  width: 280px; height: 100%; flex-shrink: 0; position: relative; overflow: hidden;
  border-radius: 22px 0 0 22px;
}
.htl-list-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.htl-thumb-gallery-btn {
  position: absolute; top: 50%; transform: translateY(-50%); z-index: 2;
  width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
  background: rgba(0,0,0,0.55); border: 1px solid rgba(255,255,255,0.2); color: #fff; cursor: pointer;
  transition: background 0.2s ease, opacity 0.2s ease; opacity: 0; pointer-events: none;
}
.htl-thumb-gallery:hover .htl-thumb-gallery-btn { opacity: 1; pointer-events: auto; }
.htl-thumb-gallery-btn:hover { background: rgba(201,168,76,0.8); }
.htl-thumb-gallery-prev { left: 10px; }
.htl-thumb-gallery-next { right: 10px; }
.htl-list-mid {
  flex: 1; min-width: 0; height: 100%; padding: 18px 20px; display: flex; flex-direction: column;
  border-right: 1px solid rgba(255,255,255,0.07); overflow: hidden;
}
.htl-list-title {
  display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
  overflow: hidden; word-break: break-word;
}
.htl-list-title-row { display: block; }
.htl-list-amenities {
  display: flex; flex-wrap: nowrap; gap: 6px; margin-top: auto;
  overflow: hidden; white-space: nowrap;
}
.htl-list-amenities > span { flex-shrink: 0; }
.htl-sortbar {
  display: flex; align-items: center; flex-wrap: wrap; gap: 12px 18px;
  margin-bottom: 20px; font-family: 'Jost', sans-serif; font-size: 14px; color: var(--white-60);
}
.htl-sortbar strong { color: #fff; font-weight: 600; }
.htl-sort-wrap { position: relative; }
.htl-sort-trigger {
  display: inline-flex; align-items: center; gap: 8px; cursor: pointer;
  padding: 9px 14px; border: 1px solid var(--gold-dim); border-radius: 10px;
  background: var(--dark-2); color: #fff; font-family: 'Jost', sans-serif; font-size: 14px;
  transition: border-color var(--transition);
}
.htl-sort-trigger:hover, .htl-sort-trigger[aria-expanded="true"] { border-color: var(--gold); }
.htl-sort-trigger:focus-visible { outline: 2px solid var(--gold); outline-offset: 2px; }
.htl-sort-icon { color: var(--gold); flex-shrink: 0; }
.htl-sort-label { color: var(--white-60); }
.htl-sort-current { color: #fff; font-weight: 600; }
.htl-sort-menu {
  position: absolute; top: calc(100% + 8px); left: 0; z-index: 30;
  min-width: 100%; width: max-content; margin: 0; padding: 6px 0; list-style: none;
  background: var(--dark-2); border: 1px solid var(--gold-dim); border-radius: 12px;
  box-shadow: 0 18px 40px rgba(0,0,0,0.45);
}
.htl-sort-menu[hidden] { display: none; }
.htl-sort-menu li + li { border-top: 1px solid var(--white-10); }
.htl-sort-option {
  display: block; width: 100%; padding: 14px 20px; text-align: left; cursor: pointer;
  background: none; border: none; color: #fff; font-family: 'Jost', sans-serif; font-size: 14px;
  transition: background var(--transition), color var(--transition);
}
.htl-sort-option:hover, .htl-sort-option:focus-visible { background: var(--gold-dim); color: var(--gold); outline: none; }
.htl-sort-option.is-active { color: var(--gold); font-weight: 600; }
@media (max-width: 600px) {
  .htl-sortbar { gap: 10px; }
  .htl-sort-wrap, .htl-sort-trigger { width: 100%; }
  .htl-sort-menu { width: 100%; }
}
.htl-filter-count { margin-left: auto; color: var(--white-60); font-size: 12px; }
.htl-grid-loading { opacity: 0.45; pointer-events: none; transition: opacity 0.2s ease; }
.htl-load-more {
  display: flex; align-items: center; justify-content: center; gap: 10px;
  padding: 28px 0 8px; font-family: 'Jost', sans-serif; font-size: 13px; color: var(--white-60);
}
.htl-load-more[hidden] { display: none; }
.htl-load-more-spinner {
  width: 18px; height: 18px; border-radius: 50%;
  border: 2px solid var(--gold-dim); border-top-color: var(--gold);
  animation: htlSpin 0.8s linear infinite;
}
@keyframes htlSpin { to { transform: rotate(360deg); } }
.htl-load-more.is-failed .htl-load-more-spinner { display: none; }
.htl-list-side {
  width: 210px; height: 100%; flex-shrink: 0; padding: 18px 20px; overflow: hidden;
  display: flex; flex-direction: column; align-items: flex-end; justify-content: space-between; text-align: right;
}
.htl-list-price-row { display: flex; flex-direction: column; align-items: flex-end; }
@media (max-width: 900px) {
  .htl-results-layout .htl-card { flex-direction: column; height: auto; }
  .htl-list-thumb { width: 100%; height: 200px; border-radius: 22px 22px 0 0; }
  .htl-list-mid { height: auto; padding: 14px 16px; border-right: none; border-bottom: 1px solid rgba(255,255,255,0.07); }
  /* Grid instead of a flex stack: the star badge used to sit alone on its
     own row with nothing beside it (all the visual weight on the left,
     empty space on the right) — the badge and "View Deal" button now
     share the right column, stacked, next to the price on the left, so
     both sides of the card carry content instead of one side being bare. */
  .htl-list-side {
    width: 100%; height: auto; padding: 12px 16px;
    display: grid; grid-template-columns: 1fr auto; grid-template-rows: auto auto;
    column-gap: 14px; row-gap: 8px; align-items: center;
  }
  .htl-list-price-row { display: contents; }
  .htl-list-price-text { grid-column: 1; grid-row: 1 / 3; text-align: left; align-self: center; }
  .htl-list-side .htl-card-rating-badge { grid-column: 2; grid-row: 1; justify-self: end; }
  .htl-list-side .htl-req-btn { grid-column: 2; grid-row: 2; justify-self: end; margin-top: 0 !important; }

  /* Tighter vertical rhythm — the desktop card's spacing (20px title,
     14px dividers, roomy chip padding) reads as excessive white space
     stacked on a narrow phone screen. Inline styles on these elements
     need !important to win over them. */
  .htl-list-title {
    font-size: 17px !important; line-height: 1.2 !important;
    display: block !important; -webkit-line-clamp: unset !important; overflow: visible !important;
  }

  /* Full title on its own row (never clipped), location on the row below
     but pinned to the extreme right of the card. */
  .htl-list-title-row { display: flex; flex-direction: column; gap: 2px; }
  .htl-list-location { margin-top: 0 !important; font-size: 12.5px !important; align-self: flex-end; }

  .htl-list-mid > div[style*="height:1px"] { margin: 10px 0 !important; }

  /* Meal basis / cancellation tags as two columns instead of one long
     bulleted list, so the row reads as a compact grid on a phone screen. */
  .htl-list-tags {
    display: grid !important; grid-template-columns: 1fr 1fr; column-gap: 10px; row-gap: 4px;
    margin-bottom: 6px !important; font-size: 12px !important; list-style: none !important; margin-left: 0 !important; padding-left: 0 !important;
  }
  .htl-list-tags li { display: flex; align-items: center; gap: 5px; }
  .htl-list-tags li::before { content: ''; width: 4px; height: 4px; border-radius: 50%; background: currentColor; flex-shrink: 0; opacity: 0.7; }
  .htl-amenity-chip { padding: 3px 9px !important; font-size: 10.5px !important; }
  .htl-list-amenities { gap: 5px !important; }
  .htl-list-side .htl-req-btn { margin-top: 8px !important; padding: 9px 16px !important; }
}

/* Highlighted Hotel Card Rating Badge */
.htl-card-rating-badge {
  display: inline-flex;
  align-items: center;
  background: linear-gradient(135deg, rgba(201, 168, 76, 0.16) 0%, rgba(201, 168, 76, 0.08) 100%);
  border: 1px solid rgba(201, 168, 76, 0.38);
  border-radius: 6px;
  padding: 4px 10px;
  font-family: 'Jost', sans-serif;
  font-size: 11.5px;
  font-weight: 600;
  color: #dfc276;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  box-shadow: 0 2px 8px rgba(201, 168, 76, 0.12);
  transition: all 0.2s ease;
  white-space: nowrap;
}
.htl-card:hover .htl-card-rating-badge {
  background: rgba(201, 168, 76, 0.24);
  border-color: var(--gold);
  color: #fff;
  box-shadow: 0 3px 12px rgba(201, 168, 76, 0.24);
}

/* Results summary — always visible above the (possibly collapsed) filters */

/* Sidebar */
.htl-sidebar {
  background: var(--dark-2); border: 1px solid var(--white-10); border-radius: 16px;
  padding: 24px; height: max-content; position: sticky; top: 24px;
}
.htl-sidebar-title {
  width: 100%; background: none; border: none; padding: 0 0 14px; margin-bottom: 24px;
  border-bottom: 1px solid var(--white-10); cursor: default;
  font-family: 'Jost', sans-serif; font-size: 16px; font-weight: 600; color: #fff;
  display: flex; align-items: center; justify-content: space-between; text-align: left;
}
.htl-filter-count-badge {
  display: inline-flex; align-items: center; justify-content: center; min-width: 18px; height: 18px;
  padding: 0 5px; border-radius: 100px; background: var(--gold); color: var(--dark);
  font-size: 10.5px; font-weight: 800;
}

/* Mobile filter pills (MakeMyTrip pattern): a horizontally-scrollable row
   of quick-filter chips replaces the desktop title bar; tapping one shows
   just that filter group inline below the row. Hidden on desktop, where
   the plain sticky sidebar (every group always visible) is unchanged. */
.htl-filter-pill-row { display: none; }
@media (max-width: 992px) {
  .htl-sidebar {
    position: static; top: auto; min-width: 0; max-width: 100%;
    background: none; border: none; padding: 0;
  }
  .htl-sidebar-title-desktop { display: none; }
  .htl-filter-pill-row {
    display: flex; gap: 8px; overflow-x: auto; overflow-y: hidden; min-width: 0; max-width: 100%;
    padding-bottom: 4px; margin-bottom: 4px; -webkit-overflow-scrolling: touch; touch-action: pan-x;
    scrollbar-width: none;
  }
  .htl-filter-pill-row::-webkit-scrollbar { display: none; }
  .htl-filter-pill {
    display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0;
    padding: 9px 14px; border-radius: 100px; border: 1px solid var(--white-10);
    background: var(--dark-3); color: var(--white-60); cursor: pointer;
    font-family: 'Jost', sans-serif; font-size: 12.5px; font-weight: 600; white-space: nowrap;
    transition: all 0.2s ease;
  }
  .htl-filter-pill svg { flex-shrink: 0; transition: transform 0.2s ease; }
  .htl-filter-pill.active { border-color: var(--gold); background: rgba(201,168,76,0.12); color: var(--gold-light, var(--gold)); }
  .htl-filter-pill.active svg:first-of-type { transform: rotate(180deg); }
  .htl-filter-pill.has-selection:not(.active) { border-color: rgba(201,168,76,0.4); color: #fff; }

  .htl-sidebar-body { padding-top: 4px; }
  /* Every group is hidden by default on mobile — a pill's own click
     handler reveals just its matching group(s). */
  .htl-sidebar .htl-filter-group { display: none; margin-bottom: 0; }
  .htl-sidebar .htl-filter-group.htl-filter-group-active {
    display: block; padding: 16px 0 4px; border-top: 1px solid rgba(255,255,255,0.07); margin-top: 12px;
  }
}
.htl-filter-group { margin-bottom: 28px; }
.htl-filter-group:last-child { margin-bottom: 0; }
.htl-filter-title {
  font-family: 'Jost', sans-serif; font-size: 12px; font-weight: 700; color: var(--gold);
  text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 14px;
}

/* MakeMyTrip-style collapsible filter sections — each category (Star
   Rating, Price, ...) expands/collapses independently via its own chevron,
   instead of the whole panel being one long flat list. */
.htl-filter-group.htl-accordion {
  margin-bottom: 0; padding-top: 18px; border-top: 1px solid rgba(255,255,255,0.07);
}
.htl-filter-group.htl-accordion + .htl-filter-group.htl-accordion { margin-top: 18px; }
.htl-accordion-btn {
  width: 100%; background: none; border: none; padding: 0; margin-bottom: 14px;
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
  cursor: pointer; text-align: left;
}
.htl-accordion-btn:hover { color: var(--gold-light); }
.htl-accordion-chevron { flex-shrink: 0; color: var(--white-30); transition: transform 0.2s ease; }
.htl-accordion-btn[aria-expanded="false"] { margin-bottom: 0; }
.htl-accordion-btn[aria-expanded="false"] .htl-accordion-chevron { transform: rotate(-90deg); }
.htl-accordion-btn[aria-expanded="false"] + .htl-accordion-body { display: none; }
.htl-filter-list { display: flex; flex-direction: column; gap: 12px; }
.htl-filter-label {
  display: flex; align-items: center; gap: 10px;
  font-family: 'Jost', sans-serif; font-size: 14px; color: var(--white-60); cursor: pointer; transition: color 0.2s ease;
}
.htl-filter-label:hover { color: #fff; }
.htl-filter-label input[type="radio"], .htl-filter-label input[type="checkbox"] {
  accent-color: var(--gold); width: 16px; height: 16px; cursor: pointer;
}

/* ===== HOTEL CARD — Ultra Premium ===== */
.htl-card {
  background: var(--dark-2); /* Blends much better with the main background */
  border-radius: 22px;
  overflow: hidden;
  border: 1px solid var(--white-10);
  transition: transform 0.4s cubic-bezier(0.25,0.46,0.45,0.94),
              box-shadow 0.4s ease,
              border-color 0.3s ease;
  display: flex; flex-direction: column;
  color: inherit; text-decoration: none;
  cursor: pointer; position: relative;
}
/* Animated gold shimmer border on hover */
.htl-card::before {
  content: '';
  position: absolute; inset: 0;
  border-radius: 22px;
  padding: 1px;
  background: linear-gradient(135deg, transparent 20%, rgba(201,168,76,0.3) 50%, transparent 80%);
  -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
  -webkit-mask-composite: xor; mask-composite: exclude;
  opacity: 0; transition: opacity 0.4s ease;
  pointer-events: none; z-index: 10;
}
.htl-card:hover::before { opacity: 1; }
.htl-card:hover {
  transform: translateY(-8px) scale(1.01);
  border-color: rgba(201,168,76,0.25);
  box-shadow:
    0 32px 72px rgba(0,0,0,0.6),
    0 0 0 1px rgba(201,168,76,0.1),
    0 0 60px rgba(201,168,76,0.03);
}
.htl-card.htl-hidden { display: none; }

/* Card image */
.htl-card-img-wrap {
  position: relative; height: 280px; overflow: hidden; flex-shrink: 0;
}
.htl-card-img-wrap img {
  width: 100%; height: 100%; object-fit: cover;
  transition: transform 0.8s cubic-bezier(0.25,0.46,0.45,0.94); display: block;
  filter: brightness(0.92);
}
.htl-card:hover .htl-card-img-wrap img {
  transform: scale(1.1);
  filter: brightness(1.0);
}
/* Deep rich gradient overlay */
.htl-card-img-overlay {
  position: absolute; inset: 0;
  background: linear-gradient(
    to top,
    rgba(0,0,0,0.92) 0%,
    rgba(0,0,0,0.45) 40%,
    rgba(0,0,0,0.05) 75%,
    transparent 100%
  );
  pointer-events: none;
}
/* Hotel name & location on image */
.htl-card-img-info {
  position: absolute; bottom: 0; left: 0; right: 0;
  padding: 20px 20px 18px; z-index: 3;
}
.htl-card-img-name {
  font-family: 'Cormorant Garamond', serif;
  font-size: 1.5rem; font-weight: 600; line-height: 1.2;
  color: #fff; margin-bottom: 6px;
  text-shadow: 0 2px 12px rgba(0,0,0,0.8);
  transition: color 0.3s ease;
}
.htl-card:hover .htl-card-img-name { color: #f5e4a8; }
.htl-card-img-loc {
  display: flex; align-items: center; gap: 5px;
  font-family: 'Jost', sans-serif; font-size: 12.5px;
  color: rgba(255,255,255,0.7); font-weight: 400; letter-spacing: 0.03em;
}
.htl-card-img-loc svg { flex-shrink: 0; color: var(--gold); }

/* Category badge */
.htl-card-badge {
  position: absolute; top: 16px; left: 16px; z-index: 6;
  background: rgba(0,0,0,0.6); backdrop-filter: blur(12px);
  border: 1px solid rgba(201,168,76,0.55);
  color: var(--gold); font-family: 'Jost', sans-serif;
  font-size: 10px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase;
  padding: 5px 12px; border-radius: 100px;
  box-shadow: 0 4px 12px rgba(0,0,0,0.4);
}

/* Featured ribbon */
.htl-card-featured {
  position: absolute; top: 16px; left: 16px; z-index: 6;
  background: linear-gradient(90deg, #c9a84c, #e8c96b);
  color: #0d0d0d; font-family: 'Jost', sans-serif;
  font-size: 9px; font-weight: 800; letter-spacing: 0.15em; text-transform: uppercase;
  padding: 5px 12px; border-radius: 100px;
  box-shadow: 0 4px 16px rgba(201,168,76,0.5);
  display: flex; align-items: center; gap: 4px;
}

/* Photo counter */
.htl-img-counter {
  position: absolute; bottom: 16px; right: 16px; z-index: 5;
  background: rgba(0,0,0,0.6); backdrop-filter: blur(8px);
  color: rgba(255,255,255,0.9); font-family: 'Jost', sans-serif;
  font-size: 11px; font-weight: 500;
  padding: 4px 12px; border-radius: 100px;
  letter-spacing: 0.05em; border: 1px solid rgba(255,255,255,0.12);
}

/* Wishlist heart */
.htl-heart {
  position: absolute; top: 16px; right: 16px; z-index: 7;
  width: 38px; height: 38px; border-radius: 50%;
  background: rgba(0,0,0,0.55); backdrop-filter: blur(10px);
  display: inline-flex; align-items: center; justify-content: center;
  cursor: pointer; border: 1px solid rgba(255,255,255,0.2);
  transition: all 0.28s ease; color: #fff;
  padding: 0 !important; margin: 0; line-height: 0;
  box-sizing: border-box;
}
.htl-heart svg {
  display: block;
  transform: translateY(1px);
  transition: stroke 0.2s ease, fill 0.2s ease;
}
.htl-heart:hover {
  background: rgba(0,0,0,0.75); border-color: var(--gold);
  color: var(--gold); transform: scale(1.12);
  box-shadow: 0 0 16px rgba(201,168,76,0.35);
}
.htl-heart:hover svg {
  stroke: var(--gold);
}
.htl-heart.active {
  background: rgba(0,0,0,0.7) !important;
  border-color: var(--gold) !important;
  color: var(--gold) !important;
  box-shadow: 0 0 16px rgba(201,168,76,0.4);
}
.htl-heart.active svg {
  fill: var(--gold) !important;
  stroke: var(--gold) !important;
}

/* Card body — glassmorphism */
.htl-card-body {
  padding: 18px 20px 20px;
  display: flex; flex-direction: column; flex: 1;
  background: linear-gradient(180deg, rgba(255,255,255,0.025) 0%, transparent 100%);
}

/* Stars row */
.htl-card-stars-row {
  display: flex; align-items: center; justify-content: space-between;
  margin-bottom: 14px;
}
.htl-card-stars { display: flex; gap: 3px; }
.htl-card-stars span { color: var(--gold); font-size: 13px; line-height: 1; filter: drop-shadow(0 0 3px rgba(201,168,76,0.6)); }
.htl-card-star-label {
  font-family: 'Jost', sans-serif; font-size: 10.5px; font-weight: 600;
  color: var(--white-60); letter-spacing: 0.06em; text-transform: uppercase;
  background: rgba(201,168,76,0.08); border: 1px solid rgba(201,168,76,0.2);
  padding: 3px 10px; border-radius: 100px;
}

/* Amenity chips */
.htl-amenity-chips {
  display: flex; flex-wrap: wrap; gap: 7px;
  margin-bottom: 18px; flex: 1;
  align-items: flex-start;
  align-content: flex-start;
}
.htl-amenity-chip {
  background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.09);
  color: rgba(255,255,255,0.6); font-family: 'Jost', sans-serif;
  font-size: 11px; font-weight: 400; padding: 5px 12px;
  border-radius: 100px; white-space: nowrap;
  transition: all 0.2s ease;
}
.htl-card:hover .htl-amenity-chip { border-color: rgba(201,168,76,0.2); color: rgba(255,255,255,0.75); }

/* Divider */
.htl-card-divider {
  height: 1px;
  background: linear-gradient(90deg, transparent, rgba(201,168,76,0.2) 50%, transparent);
  margin-bottom: 16px;
}

/* Card footer */
.htl-card-footer {
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
}
.htl-star-badge {
  display: flex; align-items: center; gap: 6px;
  font-family: 'Jost', sans-serif; font-size: 12px;
  color: var(--white-60); font-weight: 400;
}
.htl-star-badge svg { color: var(--gold); filter: drop-shadow(0 0 4px rgba(201,168,76,0.5)); }
.htl-req-btn {
  display: inline-flex; align-items: center; gap: 7px;
  background: linear-gradient(90deg, #c9a84c, #e8c96b);
  color: #0d0d0d;
  font-family: 'Jost', sans-serif; font-size: 11px; font-weight: 800;
  letter-spacing: 0.1em; text-transform: uppercase;
  padding: 10px 20px; border-radius: 100px;
  transition: all 0.28s ease;
  white-space: nowrap; border: none;
  box-shadow: 0 4px 12px rgba(201,168,76,0.15);
}
.htl-card:hover .htl-req-btn {
  background: linear-gradient(90deg, #e8c96b, #f5e4a8);
  box-shadow: 0 6px 18px rgba(201,168,76,0.3);
  transform: translateY(-1px);
}


/* ===== FEATURED BANNER ===== */
.htl-banner { background: var(--dark-2); border-top: 1px solid var(--gold-dim); border-bottom: 1px solid var(--gold-dim); }
.htl-banner-inner {
  max-width: 1200px; margin: 0 auto; padding: 72px 40px;
  display: grid; grid-template-columns: 1fr 1fr; gap: 64px; align-items: center;
}
.htl-banner-text p.htl-eyebrow { margin-bottom: 16px; }
.htl-banner-text h2 {
  font-family: 'Cormorant Garamond', serif; font-size: clamp(2rem, 3.5vw, 3rem);
  font-weight: 500; line-height: 1.15; color: #fff; margin-bottom: 20px;
}
.htl-banner-text h2 em { font-style: italic; color: var(--gold-light); }
.htl-banner-text p.htl-body {
  font-family: 'Jost', sans-serif; font-size: 14.5px; color: var(--white-60);
  font-weight: 300; line-height: 1.7; margin-bottom: 32px;
}
.htl-banner-btns { display: flex; gap: 14px; flex-wrap: wrap; }
.htl-btn-primary {
  display: inline-flex; align-items: center; gap: 8px; background: var(--gold); color: var(--dark);
  font-family: 'Jost', sans-serif; font-size: 12.5px; font-weight: 700;
  letter-spacing: 0.1em; text-transform: uppercase; padding: 14px 28px; border-radius: 100px;
  text-decoration: none; transition: all var(--transition);
}
.htl-btn-primary:hover { background: var(--gold-light); transform: translateY(-2px); box-shadow: 0 8px 24px rgba(201,168,76,0.3); }
.htl-btn-outline {
  display: inline-flex; align-items: center; gap: 8px; background: transparent; color: #fff;
  font-family: 'Jost', sans-serif; font-size: 12.5px; font-weight: 600;
  letter-spacing: 0.1em; text-transform: uppercase; padding: 14px 28px; border-radius: 100px;
  text-decoration: none; border: 1px solid var(--white-30); transition: all var(--transition);
}
.htl-btn-outline:hover { border-color: var(--gold); color: var(--gold); }

.htl-banner-img { border-radius: var(--radius); overflow: hidden; aspect-ratio: 4/3; position: relative; }
.htl-banner-img img { width: 100%; height: 100%; object-fit: cover; }
.htl-banner-img::after {
  content: ''; position: absolute; inset: 0;
  border: 1px solid rgba(201,168,76,0.2); border-radius: var(--radius); pointer-events: none;
}

/* ===== ENQUIRY FORM ===== */
.htl-enquiry {
  padding: 96px 40px;
  background: var(--dark-2);
  border-top: 1px solid var(--gold-dim);
}
.htl-enquiry-inner { max-width: 860px; margin: 0 auto; }
.htl-enquiry-header { text-align: center; margin-bottom: 52px; }

.htl-enquiry-form { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
.htl-form-group { display: flex; flex-direction: column; gap: 8px; }
.htl-form-group.full { grid-column: 1 / -1; }
.htl-form-group label {
  font-family: 'Jost', sans-serif; font-size: 10.5px; font-weight: 600;
  letter-spacing: 0.18em; text-transform: uppercase; color: var(--gold);
}
.htl-form-group input,
.htl-form-group select,
.htl-form-group textarea {
  background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.1);
  border-radius: 10px; padding: 14px 18px; color: #fff;
  font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;
  outline: none; transition: border-color var(--transition), background var(--transition);
  width: 100%; box-sizing: border-box; -webkit-appearance: none; appearance: none;
}
.htl-form-group select {
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23c9a84c' d='M6 8L1 3h10z'/%3E%3C/svg%3E");
  background-repeat: no-repeat; background-position: right 16px center;
  background-color: rgba(255,255,255,0.04); padding-right: 40px; cursor: pointer;
}
.htl-form-group select option { background: var(--dark-3); color: #fff; }
.htl-form-group textarea { resize: vertical; min-height: 120px; }
.htl-form-group input::placeholder, .htl-form-group textarea::placeholder { color: rgba(255,255,255,0.25); }
.htl-form-group input:focus, .htl-form-group select:focus, .htl-form-group textarea:focus {
  border-color: var(--gold); background: rgba(201,168,76,0.05);
}

.htl-form-submit-row {
  grid-column: 1 / -1; display: flex; align-items: center; justify-content: space-between;
  gap: 20px; flex-wrap: wrap; margin-top: 8px;
}
.htl-form-note { font-family: 'Jost', sans-serif; font-size: 12px; color: rgba(255,255,255,0.3); font-weight: 300; }
.htl-form-btn {
  display: inline-flex; align-items: center; gap: 10px; background: var(--gold); color: var(--dark);
  font-family: 'Jost', sans-serif; font-size: 13px; font-weight: 700;
  letter-spacing: 0.1em; text-transform: uppercase;
  padding: 16px 36px; border-radius: 100px; border: none; cursor: pointer;
  transition: all var(--transition); white-space: nowrap;
}
.htl-form-btn:hover { background: var(--gold-light); transform: translateY(-2px); box-shadow: 0 8px 24px rgba(201,168,76,0.3); }
.htl-form-btn svg { width: 15px; height: 15px; flex-shrink: 0; }

.htl-form-success {
  display: none; text-align: center; padding: 48px 32px;
  background: rgba(201,168,76,0.06); border: 1px solid var(--gold-dim); border-radius: var(--radius);
}
.htl-form-success.show { display: block; }
.htl-form-success .htl-success-icon { font-size: 40px; margin-bottom: 16px; }
.htl-form-success h3 { font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 10px; }
.htl-form-success p { font-family: 'Jost', sans-serif; font-size: 14px; color: var(--white-60); font-weight: 300; }

/* ===== CTA STRIP ===== */
.htl-cta { padding: 80px 40px; text-align: center; background: var(--dark); }
.htl-cta-inner { max-width: 700px; margin: 0 auto; }
.htl-cta h2 {
  font-family: 'Cormorant Garamond', serif; font-size: clamp(2rem, 4vw, 3rem);
  font-weight: 500; color: #fff; margin-bottom: 16px; line-height: 1.2;
}
.htl-cta h2 em { font-style: italic; color: var(--gold-light); }
.htl-cta p { font-family: 'Jost', sans-serif; font-size: 14.5px; color: var(--white-60); font-weight: 300; margin-bottom: 36px; }
.htl-cta-btns { display: flex; gap: 14px; justify-content: center; flex-wrap: wrap; }
.htl-wa-btn {
  display: inline-flex; align-items: center; gap: 9px; background: #25D366; color: #fff;
  font-family: 'Jost', sans-serif; font-size: 12.5px; font-weight: 700;
  letter-spacing: 0.08em; text-transform: uppercase; padding: 14px 28px;
  border-radius: 100px; text-decoration: none; transition: all var(--transition);
}
.htl-wa-btn:hover { background: #20c45b; transform: translateY(-2px); box-shadow: 0 8px 24px rgba(37,211,102,0.3); }

/* ===== RESPONSIVE ===== */
@media (max-width: 1024px) {
  .htl-grid { grid-template-columns: repeat(2, 1fr); }
  .htl-banner-inner { grid-template-columns: 1fr; gap: 40px; }
}
@media (max-width: 768px) {
  .htl-section { padding: 64px 20px; }
  .htl-grid { grid-template-columns: 1fr; }
  .htl-trust { padding: 16px 20px; }
  .htl-searchbar { padding: 12px; border-radius: 16px; }
  .htl-searchbar-row { gap: 10px; }
  .htl-sb-field { flex: 1 1 100%; padding: 12px 16px; }
  .htl-sb-submit { flex: 1 1 100%; padding: 14px; min-height: 50px; }
  /* One line, side-scrollable — the wrapped 2/3-column grid looked
     cramped and uneven on a phone screen. */
  .htl-trust-inner {
    flex-wrap: nowrap; justify-content: flex-start; gap: 24px;
    overflow-x: auto; -webkit-overflow-scrolling: touch; touch-action: pan-x;
    scrollbar-width: none; padding-bottom: 2px;
  }
  .htl-trust-inner::-webkit-scrollbar { display: none; }
  .htl-trust-item { flex-shrink: 0; white-space: nowrap; }
  .htl-banner-inner { padding: 48px 20px; }
  .htl-cta { padding: 56px 20px; }
  .htl-enquiry { padding: 64px 20px; }
  .htl-enquiry-form { grid-template-columns: 1fr; }
  .htl-form-group.full { grid-column: 1; }
  .htl-form-submit-row { flex-direction: column; align-items: stretch; }
  .htl-form-btn { justify-content: center; }
}
</style>
<style>
@keyframes htlCardIn {
  from { opacity: 0; transform: translateY(22px); }
  to   { opacity: 1; transform: translateY(0); }
}
</style>

@endpush

@section('content')

<!-- ===================================================
     HERO SLIDER
=================================================== -->
<x-hero-carousel
  :slides="[
    '/assets/images/stock/photo-1542314831-068cd1dbfeeb-1600.webp',
    '/assets/images/stock/photo-1571003123894-1f0594d2b5d9-1600.webp',
    '/assets/images/stock/photo-1564501049412-61c2a3083791-1600.webp',
    '/assets/images/stock/photo-1549294413-26f195200c16-1600.webp',
    '/assets/images/stock/photo-1520250497591-112f2f40a3f4-1600.webp'
  ]"
  eyebrow="Curated Collection"
  title="Handpicked Hotels &amp;<br><em>Luxury Stays</em>"
  subtitle="From Himalayan retreats to beachside escapes — every property personally vetted for comfort, luxury &amp; value."
  :pills="['Shimla', 'Manali', 'Goa', 'Kasauli', 'Dalhousie', 'Mussoorie']"
/>

<!-- ===================================================
     TRUST BAR
=================================================== -->
<div class="htl-trust">
  <div class="htl-trust-inner">
    <div class="htl-trust-item"><span class="ti">★</span> Zero Hidden Fees</div>
    <div class="htl-trust-item"><span class="ti">★</span> Best Rate Guarantee</div>
    <div class="htl-trust-item"><span class="ti">★</span> 24/7 Support</div>
    <div class="htl-trust-item"><span class="ti">★</span> Flexible Changes</div>
    <div class="htl-trust-item"><span class="ti">★</span> Expert Curation</div>
  </div>
</div>

<!-- ===================================================
     HOTEL GRID
=================================================== -->
<section class="htl-section" id="hotels">
  <div class="htl-section-inner">
    <div class="htl-section-header">
      <p class="htl-eyebrow">Our Collection</p>
      <h2 class="htl-title">Find Your Perfect <em>Stay</em></h2>
      <p class="htl-desc">Every hotel in our collection is handpicked for its exceptional service, location and experience.</p>
    </div>
    <div class="htl-divider"><span>✦</span></div>

    <!-- Search -->
    <form class="htl-searchbar" role="search" method="GET" action="{{ route('hotels') }}" id="htlSearchForm">
      <div class="htl-searchbar-row">

        <div class="htl-sb-field htl-sb-dest" id="htlDestField">
          <label class="htl-sb-label" for="htlDestinationSearch">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
            Destination
          </label>
          <div class="htl-dest-input-wrap">
            <input type="text" id="htlDestinationSearch" name="destination" placeholder="Where are you going?" autocomplete="off" value="{{ $destinationQuery ?? '' }}" required>
            <svg class="htl-dest-chevron" width="10" height="10" viewBox="0 0 12 12"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
          </div>
          <div class="htl-dest-popover" id="htlDestPopover" onclick="event.stopPropagation()">
            <div class="htl-dest-group-label" id="htlDestGroupLabel">Destinations</div>
            <div class="htl-dest-list" id="htlDestList">
              @foreach($destinations ?? [] as $d)
                <div class="htl-dest-option" data-value="{{ $d['name'] }}" data-search="{{ strtolower($d['name'].' '.($d['state'] ?? '').' '.($d['country'] ?? '')) }}">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                  <span class="htl-dest-option-property-text">
                    <span>{{ $d['name'] }}</span>
                    @if(!empty($d['state']))
                      <span class="htl-dest-option-city">{{ $d['state'] }}</span>
                    @endif
                  </span>
                </div>
              @endforeach
            </div>
            <div class="htl-dest-group-label" id="htlDestPropGroupLabel" hidden>Properties</div>
            <div class="htl-dest-list" id="htlDestPropertyList"></div>
            <div class="htl-dest-no-results" id="htlDestNoResults" style="display:none;">
              No destinations found
            </div>
          </div>
        </div>

        <div class="htl-sb-field" id="htlCheckInField">
          <label class="htl-sb-label" for="htlCheckIn">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Check-in
          </label>
          <input type="text" id="htlCheckIn" readonly placeholder="Select date" autocomplete="off" required>
        </div>

        <div class="htl-sb-field" id="htlCheckOutField" style="position:relative;">
          <span class="htl-sb-nights-badge" id="htlNightsBadge" hidden></span>
          <label class="htl-sb-label" for="htlCheckOut">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Check-out
          </label>
          <input type="text" id="htlCheckOut" readonly placeholder="Select date" autocomplete="off" required>
        </div>

        <input type="hidden" id="htlCheckInIso" name="check_in" value="{{ $checkIn ?? '' }}">
        <input type="hidden" id="htlCheckOutIso" name="check_out" value="{{ $checkOut ?? '' }}">
        <input type="text" id="htlDateRangePicker" aria-hidden="true" style="position:absolute; width:0; height:0; opacity:0; pointer-events:none;" tabindex="-1">

        <div class="htl-sb-field" id="htlGuestField">
          <label class="htl-sb-label">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            Rooms &amp; Guests
            <svg width="10" height="10" viewBox="0 0 12 12" style="margin-left:2px;"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
          </label>
          <span id="htlGuestSummary">{{ $roomCount ?? 1 }} Room, {{ $adults ?? 2 }} Adult{{ ($adults ?? 2) > 1 ? 's' : '' }}</span>

          <input type="hidden" id="htlAdults" name="adults" value="{{ $adults ?? 2 }}">
          <input type="hidden" id="htlChildren" name="children" value="{{ $children ?? 0 }}">
          <input type="hidden" id="htlRooms" name="rooms" value="{{ $roomCount ?? 1 }}">
          <input type="hidden" id="htlChildAges" name="child_ages" value="{{ implode(',', $childAges ?? []) }}">
          <input type="hidden" id="htlRoomConfig" name="room_config" value="{{ $roomConfig ?? '' }}">

          <div class="htl-guest-popover" id="htlGuestPopover" onclick="event.stopPropagation()">
            <div id="htlRoomBlocks"></div>
            <div class="htl-guest-actions">
              <button type="button" class="htl-guest-add-btn" id="htlAddRoomBtn">+ Add Room</button>
              <button type="button" class="htl-guest-apply-btn" id="htlGuestApplyBtn">Apply</button>
            </div>
          </div>
        </div>

        <button type="submit" class="htl-sb-submit">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
          Search
        </button>
      </div>

      <div class="htl-more-options">
        <span class="htl-mo-label">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>
          More Options:
        </span>

        @if(empty($hasSearched))
        <div class="htl-mo-dropdown-wrap" id="htlRatingDropdownWrap">
          <button type="button" class="htl-mo-pill" id="htlRatingTrigger" aria-haspopup="listbox" aria-expanded="false" title="Filter by Minimum Star Rating">
            <span class="htl-mo-pill-tag">
              <svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
              Rating:
            </span>
            <span class="htl-mo-current-val" id="htlRatingCurrentVal">
              @if(($minRating ?? 0) == 0)
                Any
              @else
                {{ $minRating }} Stars
              @endif
            </span>
            <svg class="htl-mo-chevron" viewBox="0 0 12 12"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
          </button>

          <input type="hidden" name="min_rating" id="htlMinRatingInput" value="{{ $minRating ?? 0 }}">

          <div class="htl-mo-dropdown" id="htlRatingDropdown" role="listbox">
            <div class="htl-mo-opt {{ ($minRating ?? 0) == 0 ? 'selected' : '' }}" data-value="0" role="option">
              <span>Any Rating</span>
              <svg class="htl-mo-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
            </div>
            @for($r = 3; $r <= 5; $r++)
              <div class="htl-mo-opt {{ ($minRating ?? 0) == $r ? 'selected' : '' }}" data-value="{{ $r }}" role="option">
                <span>{{ $r }} Stars</span>
                <svg class="htl-mo-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              </div>
            @endfor
          </div>
        </div>
        @else
        <!-- Hidden input to preserve min_rating when doing a new search from the results page -->
        <input type="hidden" name="min_rating" id="hiddenMinRating" value="{{ $minRating ?? 0 }}">
        @endif

        @include('partials.hotel-country-pill', ['pillId' => 'htlNationality', 'name' => 'nationality', 'label' => 'Nationality', 'value' => $nationality ?? '106'])
        @include('partials.hotel-country-pill', ['pillId' => 'htlResidence', 'name' => 'residence', 'label' => 'Country of Residence', 'value' => $residence ?? '106'])
      </div>
    </form>

    @if(!empty($searchError))
    <div style="max-width:720px; margin:0 auto 28px; padding:14px 20px; border-radius:12px; background:rgba(201,168,76,0.08); border:1px solid var(--gold-dim); color:var(--white-60); font-family:'Jost',sans-serif; font-size:13px; text-align:center;">
      {{ $searchError }}
    </div>
    @endif

    <!-- Hotel Grid or Results Layout -->
    @if(!empty($hasSearched))
    {{-- Always visible, above any (possibly collapsed-on-mobile) filters —
         the guest should immediately know how many hotels matched and
         where, without having to scroll past a filter panel first. --}}
    @php
      $hotelTotal = $hotelsPage ? $hotelsPage->total() : $hotels->count();
      $resultsPlace = $searchDestination->name ?? $destinationQuery;
      $sortOptions = ['popular' => 'Most Popular'];
      if (!empty($livePriced)) {
        $sortOptions['price_asc'] = 'Price ( Lowest first )';
        $sortOptions['price_desc'] = 'Price ( Highest first )';
      }
      $sortOptions['stars'] = 'Star rating ( High to Low )';
      $currentSort = array_key_exists($sort ?? 'popular', $sortOptions) ? $sort : 'popular';
    @endphp
    <div class="htl-results-layout">
      <!-- Sidebar Filters -->
      <aside class="htl-sidebar" id="htlSidebar">
        <div class="htl-sidebar-title htl-sidebar-title-desktop">Filters</div>

        {{-- Mobile-only: a horizontal row of quick-filter pills (MakeMyTrip
             pattern) — each opens just its own filter group inline below the
             row, instead of the old single "Filters" button that expanded
             the entire panel at once. Reuses the exact same underlying
             groups/inputs desktop already renders, so there's no duplicated
             filter state to keep in sync — CSS just hides/shows them. --}}
        <div class="htl-filter-pill-row" id="htlFilterPillRow">
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupStars">
            Star Rating
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          @if(!empty($livePriced))
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupPrice">
            Price
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupMeal">
            Meal Plan
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          @endif
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupMore">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>
            More Filters
            <span class="htl-filter-count-badge" id="htlFilterCountBadge" hidden>0</span>
          </button>
        </div>

        <div class="htl-sidebar-body" id="htlSidebarBody">

        <div class="htl-filter-group" id="htlFilterGroupSearch">
          <div class="htl-filter-title">Search by Name</div>
          <input type="text" id="htlSidebarNameSearch" value="{{ $filters['name'] ?? '' }}" placeholder="E.g. Taj Dubai..." style="width:100%; padding: 12px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius: 8px; color:#fff; font-family:'Jost', sans-serif; outline:none;" autocomplete="off">
        </div>

        <div class="htl-filter-group htl-accordion" id="htlFilterGroupStars">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Star Rating
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list" id="htlRatingFilterGroup">
            <label class="htl-filter-label">
              <input type="checkbox" name="sidebar_rating_any" id="sidebarRatingAny" value="0" {{ empty($minRatings ?? []) ? 'checked' : '' }}>
              Any Rating
            </label>
            @foreach([5, 4, 3, 2, 1] as $r)
              @php $rCount = (int) (($starCounts ?? collect())->get($r) ?? 0); @endphp
              @if($r >= 3 || $rCount > 0 || in_array($r, $minRatings ?? []))
              <label class="htl-filter-label">
                <input type="checkbox" name="sidebar_rating" value="{{ $r }}" {{ in_array($r, $minRatings ?? []) ? 'checked' : '' }}>
                {{ $r }} {{ Str::plural('Star', $r) }}
                <span class="htl-filter-count">({{ number_format($rCount) }})</span>
              </label>
              @endif
            @endforeach
          </div>
          </div>
        </div>

        @if(!empty($livePriced))
        <div class="htl-filter-group htl-accordion" id="htlFilterGroupCancel">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Cancellation Policy
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list">
            <label class="htl-filter-label">
              <input type="checkbox" id="sidebar_free_cancellation" value="true" {{ !empty($filters['free_cancel']) ? 'checked' : '' }}>
              Free Cancellation Available
            </label>
          </div>
          </div>
        </div>

        <div class="htl-filter-group htl-accordion" id="htlFilterGroupPrice">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Price Range
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list">
             @php $maxPrice = ($filters['max_price'] ?? 0) > 0 ? min((int) $filters['max_price'], 250000) : 250000; @endphp
             <!-- Visual Slider -->
             <div style="margin-bottom: 12px; padding:0 2px;">
               <input type="range" id="filterPriceSlider" aria-label="Maximum price per night" min="0" max="250000" step="5000" value="{{ $maxPrice }}" style="width:100%; accent-color:var(--gold); cursor:pointer;">
               <div style="display:flex; justify-content:space-between; font-family:'Jost',sans-serif; font-size:12px; color:var(--white-60); margin-top:6px;">
                 <span>₹0</span>
                 <span id="filterPriceLabel">{{ $maxPrice >= 250000 ? '₹250,000+' : 'Up to ₹'.number_format($maxPrice) }}</span>
               </div>
             </div>
             <!-- Radio buckets (shortcuts) -->
             @foreach([250000 => 'Any Price', 10000 => 'Up to ₹10,000', 25000 => 'Up to ₹25,000', 50000 => 'Up to ₹50,000', 100000 => 'Up to ₹100,000'] as $pv => $pl)
             <label class="htl-filter-label">
              <input type="radio" name="sidebar_price" value="{{ $pv }}" {{ $maxPrice === $pv ? 'checked' : '' }}>
              {{ $pl }}
            </label>
             @endforeach
          </div>
          </div>
        </div>

        <div class="htl-filter-group htl-accordion" id="htlFilterGroupMeal">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Meal Basis
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list" id="htlMealFilterGroup">
            @foreach(['room' => 'Room Only', 'breakfast' => 'Breakfast Included', 'half' => 'Half Board', 'full' => 'Full Board'] as $mv => $ml)
            <label class="htl-filter-label">
              <input type="checkbox" name="sidebar_meal" value="{{ $mv }}" {{ in_array($mv, $filters['meals'] ?? []) ? 'checked' : '' }}>
              {{ $ml }}
            </label>
            @endforeach
          </div>
          </div>
        </div>
        @endif

        </div>
      </aside>

      <!-- Main Results -->
      <main class="htl-results-main">
        <div class="htl-sortbar">
          @if($hotelTotal > 1)
          <div class="htl-sort-wrap" id="htlSortWrap">
            <button type="button" class="htl-sort-trigger" id="htlSortTrigger" aria-haspopup="listbox" aria-expanded="false" aria-controls="htlSortMenu">
              <svg class="htl-sort-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16M3 8l4-4 4 4M17 20V4M13 16l4 4 4-4"/></svg>
              <span class="htl-sort-label">Sort By:</span>
              <strong class="htl-sort-current">{{ $sortOptions[$currentSort] }}</strong>
            </button>
            <ul class="htl-sort-menu" id="htlSortMenu" role="listbox" aria-label="Sort hotels" hidden>
              @foreach($sortOptions as $value => $label)
                <li role="option" aria-selected="{{ $currentSort === $value ? 'true' : 'false' }}">
                  <button type="button" class="htl-sort-option {{ $currentSort === $value ? 'is-active' : '' }}" data-sort="{{ $value }}">{{ $label }}</button>
                </li>
              @endforeach
            </ul>
          </div>
          @endif
          <span class="htl-sortbar-count">
            Showing <strong>{{ number_format($hotelTotal) }}</strong> {{ Str::plural('hotel', $hotelTotal) }}@if($resultsPlace) for <strong>{{ $resultsPlace }}</strong>@endif
          </span>
        </div>

        <div class="htl-grid" id="htlGrid">

      @forelse($hotels as $hotel)
      @php
        $destination  = $hotel->destination?->name ?? 'Unknown';
        $slug         = Str::slug($destination);
        $images       = $hotel->images ?? collect();
        $imageCount   = $images->count();
        $firstImagePath = $imageCount > 0 ? $images->first()->path : null;
        $firstImage   = $firstImagePath
                          ? (Str::startsWith($firstImagePath, ['http://', 'https://']) ? $firstImagePath : Storage::disk('public')->url($firstImagePath))
                          : null;
        // Capped well below $imageCount (which can run into the dozens for a
        // synced TripJack hotel) — this is a listing-card preview slider, not
        // the full gallery on the detail page, and every card on the page
        // pays for however many URLs are embedded here.
        $galleryImages = $images->take(8)->map(
            fn ($img) => Str::startsWith($img->path, ['http://', 'https://']) ? $img->path : Storage::disk('public')->url($img->path)
        )->values();
        $stars        = min((int) $hotel->star_rating, 5);
        $liveOption   = ($liveOptions ?? collect())->get((string) $hotel->tripjack_hotel_id);
        $amenities    = $hotel->amenities ?? collect();
        $amenityNames = $amenities->pluck('name')->take(5)->implode('  ');
        $starLabel    = match(true) {
            $stars === 5 => '5-Star Hotel',
            $stars === 4 => '4-Star Hotel',
            $stars === 3 => '3-Star Hotel',
            $stars === 2 => '2-Star Hotel',
            $stars === 1 => '1-Star Hotel',
            default      => 'Hotel',
        };
      @endphp

@php
        $categoryLabel = match($hotel->category ?? '') {
            'beach_resort'    => '🏖️ Beach Resort',
            'city_luxury'     => '🏙️ City Luxury',
            'honeymoon'       => '💑 Honeymoon',
            'family_friendly' => '👨‍👩‍👧 Family',
            default           => null,
        };
      @endphp
      <a href="{{ route('hotel.details', array_filter([
            'slug' => $hotel->slug,
            'check_in' => $checkIn ?? null,
            'check_out' => $checkOut ?? null,
            'adults' => $adults ?? null,
            'children' => $children ?? null,
            'rooms' => $roomCount ?? null,
            'child_ages' => !empty($childAges) ? implode(',', $childAges) : null,
            'room_config' => $roomConfig ?? null,
            'nationality' => $nationality ?? null,
            'residence' => $residence ?? null,
         ])) }}"
         target="_blank" rel="noopener"
         class="htl-card"
         data-category="{{ $slug }}"
         data-name="{{ Str::slug($hotel->title) }}"
         data-location="{{ $slug }}"
         data-amenities="{{ Str::slug($amenityNames) }}"
         data-rating="{{ $stars }}"
         data-price="{{ $liveOption['customerPrice'] ?? 0 }}"
         data-cancellation="{{ ($liveOption['isRefundable'] ?? false) ? 'true' : 'false' }}"
         data-meal="{{ Str::slug($liveOption['mealBasis'] ?? 'none') }}"
         style="text-decoration: none;">

        <!-- Thumbnail -->
        <div class="htl-list-thumb htl-thumb-gallery" data-images="{{ $galleryImages->toJson() }}">
          @if($firstImage)
            <img class="htl-thumb-gallery-img" src="{{ $firstImage }}" alt="{{ $hotel->title }}, {{ $destination }}" loading="lazy" style="width:100%; height:100%; object-fit:cover;" />
            @if($galleryImages->count() > 1)
              <button type="button" class="htl-thumb-gallery-btn htl-thumb-gallery-prev" aria-label="Previous photo" onclick="event.preventDefault(); event.stopPropagation();">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6"/></svg>
              </button>
              <button type="button" class="htl-thumb-gallery-btn htl-thumb-gallery-next" aria-label="Next photo" onclick="event.preventDefault(); event.stopPropagation();">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg>
              </button>
            @endif
          @else
            <div style="width:100%; height:100%; background:linear-gradient(135deg,#1c1c1c,#252525); display:flex; align-items:center; justify-content:center; flex-direction:column; gap:12px;">
              <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="rgba(201,168,76,0.25)" stroke-width="1.2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
              <span style="font-family:'Jost',sans-serif; font-size:11px; color:rgba(255,255,255,0.2); letter-spacing:0.1em; text-transform:uppercase;">No Photo Yet</span>
            </div>
          @endif

          {{-- Heart --}}
          <button class="htl-heart js-wishlist-btn"
            type="button"
            aria-label="Save to wishlist"
            data-hotel-id="{{ $hotel->id }}"
            data-hotel-slug="{{ $hotel->slug }}"
            data-hotel-title="{{ $hotel->title }}"
            data-hotel-image="{{ $firstImage ?? '' }}"
            data-hotel-destination="{{ $destination ?? '' }}"
            data-hotel-stars="{{ $stars }}"
            data-hotel-price="{{ !empty($liveOption['customerPrice']) ? '₹'.number_format($liveOption['customerPrice']) : (!empty($hotel->price_from) ? '₹'.number_format($hotel->price_from) : 'Price on Request') }}"
            data-hotel-url="{{ route('hotel.details', $hotel->slug) }}"
            onclick="event.preventDefault(); event.stopPropagation(); tytWishlist.toggleFromButton(this);"
            style="top:12px; right:12px; width:34px; height:34px; background:rgba(0,0,0,0.55); backdrop-filter:blur(6px); padding:0; margin:0; display:inline-flex; align-items:center; justify-content:center;">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:block; transform:translateY(1px);"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
          </button>

          {{-- Image counter bottom center — counts the slider's own (capped)
               photo set, not the hotel's full gallery, so it never shows a
               number higher than what's actually browsable here. --}}
          @if($galleryImages->count() > 0)
          <div class="htl-thumb-gallery-count" style="position:absolute; bottom:12px; left:50%; transform:translateX(-50%); background:rgba(0,0,0,0.65); color:#fff; font-family:'Jost',sans-serif; font-size:11px; font-weight:600; padding:4px 10px; border-radius:12px; z-index:2; backdrop-filter:blur(4px);">
            1 / {{ $galleryImages->count() }}
          </div>
          @endif
        </div>

        <!-- Middle: name, location, rating, meal/cancellation, amenities -->
        <div class="htl-list-mid">
          <div class="htl-list-title-row">
            <div class="htl-list-title" style="font-family:'Cormorant Garamond', serif; font-size:20px; font-weight:600; color:#fff; line-height:1.25;">{{ $hotel->title }}</div>

            <div class="htl-list-location" style="color:var(--white-60); font-family:'Jost',sans-serif; font-size:13.5px; display:flex; align-items:center; gap:5px; margin-top:4px;">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
              {{ $destination }}
            </div>
          </div>

          <div style="height:1px; background:rgba(255,255,255,0.08); margin:14px 0;"></div>

          {{-- Meal & cancellation --}}
          <ul class="htl-list-tags" style="list-style:disc; margin-left:16px; padding-left:4px; font-family:'Jost',sans-serif; font-size:12.5px; color:var(--white-60); margin-bottom:10px;">
            @if($liveOption && !empty($liveOption['mealBasis']))
              <li>{{ $liveOption['mealBasis'] }}</li>
            @else
              <li>Room Only</li>
            @endif
            @if($liveOption && isset($liveOption['isRefundable']))
              @if($liveOption['isRefundable'])
                <li style="color:var(--green); font-weight:500;">
                  <span class="htl-cancel-policy-trigger"
                        data-cancellation='@json($liveOption["cancellation"] ?? null)'
                        data-refundable="true"
                        data-room-name="{{ $liveOption['roomName'] ?? 'Room' }}"
                        data-hotel-title="{{ $hotel->title }}"
                        data-checkin="{{ $checkIn ?? '' }}"
                        data-checkout="{{ $checkOut ?? '' }}"
                        data-price="{{ $liveOption['customerPrice'] ?? 0 }}"
                        style="cursor: pointer; display: inline-flex; align-items: center; gap: 4px; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: rgba(74,222,128,0.4);"
                        title="Click to view Cancellation Policy">
                    Free Cancellation Available
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                  </span>
                </li>
              @else
                <li style="color:#f3a3a3;">
                  <span class="htl-cancel-policy-trigger"
                        data-cancellation='@json($liveOption["cancellation"] ?? null)'
                        data-refundable="false"
                        data-room-name="{{ $liveOption['roomName'] ?? 'Room' }}"
                        data-hotel-title="{{ $hotel->title }}"
                        data-checkin="{{ $checkIn ?? '' }}"
                        data-checkout="{{ $checkOut ?? '' }}"
                        data-price="{{ $liveOption['customerPrice'] ?? 0 }}"
                        style="cursor: pointer; display: inline-flex; align-items: center; gap: 4px; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: rgba(243,163,163,0.4);"
                        title="Click to view Cancellation Policy">
                    Non-Refundable
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                  </span>
                </li>
              @endif
            @endif
          </ul>

          {{-- Amenity chips --}}
          @if($amenities->isNotEmpty())
          <div class="htl-list-amenities" data-extra-count="{{ max(0, $amenities->count() - 12) }}">
            @foreach($amenities->take(12) as $am)
              <span class="htl-amenity-chip" style="background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.09); color:rgba(255,255,255,0.65); font-family:'Jost',sans-serif; font-size:11px; padding:4px 11px; border-radius:100px; white-space:nowrap;">{{ $am->name }}</span>
            @endforeach
            <span class="htl-amenity-more" style="display:none; color:var(--gold); font-family:'Jost',sans-serif; font-size:11px; padding:4px 4px; white-space:nowrap; flex-shrink:0;"></span>
          </div>
          @endif
        </div>

        <!-- Right: star rating label + price -->
        <div class="htl-list-side">
          @if($stars > 0)
          <div class="htl-card-rating-badge" title="{{ $starLabel }}">
            {{ $starLabel }}
          </div>
          @endif

          <div class="htl-list-price-row" style="font-family:'Jost',sans-serif;">
            @if($liveOption && $liveOption['customerPrice'])
              @php
                 // Carbon v3's diffInDays() is signed (unlike v2's always-absolute
                 // default) — calling it in the wrong order silently returned a
                 // negative number here, which max(1, ...) then floored to 1,
                 // making per-night always equal the total regardless of stay length.
                 $nights = max(1, abs(Carbon\Carbon::parse($checkIn ?? now())->diffInDays(Carbon\Carbon::parse($checkOut ?? now()->addDay()))));
                 $pricePerNight = round($liveOption['customerPrice'] / $nights);
              @endphp
              <div class="htl-list-price-text">
                <div style="font-size:12px; color:var(--white-60); margin-bottom:2px;">
                  ₹ {{ number_format($pricePerNight) }} <span style="font-size:10px;">/night</span>
                </div>
                <div style="font-size:22px; font-weight:700; color:#fff; line-height:1.1;">
                  ₹ {{ number_format($liveOption['customerPrice']) }}
                </div>
                <div style="font-size:11px; color:var(--white-60); margin-top:2px;">Total (incl. taxes)</div>
              </div>
              <div class="htl-req-btn" style="margin-top:12px; display:inline-flex;">View Deal</div>
            @else
              <div class="htl-list-price-text">
                <div style="font-size:16px; font-weight:600; color:var(--gold); line-height:1.1;">Price on Request</div>
                <div style="font-size:11px; color:var(--white-60); margin-top:4px;">Contact us for details</div>
              </div>
              <div class="htl-req-btn" style="margin-top:12px; display:inline-flex;">Enquire Now</div>
            @endif
          </div>
        </div>
      </a>

      @if($hotels->isNotEmpty())
      <div id="htlNoFilterResults" style="display:none; grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
        <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:rgba(201,168,76,0.1); color:var(--gold); margin-bottom:20px;">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        </div>
        <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">No hotels match these filters</p>
        <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">Try adjusting or clearing your filters to see more stays.</p>
      </div>
      @endif

      @empty
        @if(empty($hasSearched))
        <div style="grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
          <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:rgba(201,168,76,0.1); color:var(--gold); margin-bottom:20px;">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
          </div>
          <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">Discover Luxury Stays</p>
          <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">Enter your destination and dates above to find the perfect hotel for your next trip.</p>
        </div>
        @else
        <div style="grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
          <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">No hotels found</p>
          <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">We couldn't find any hotels matching your search criteria. Try adjusting your filters or destination.</p>
        </div>
        @endif
      @endforelse

        </div>

        @if($hotelsPage && $hotelsPage->hasMorePages())
        <div class="htl-load-more" id="htlLoadMore" data-next-url="{{ $hotelsPage->nextPageUrl() }}">
          <span class="htl-load-more-spinner" aria-hidden="true"></span>
          <span class="htl-load-more-text" role="status">Loading more hotels…</span>
        </div>
        @endif
      </main>
    </div>
    @else
    <!-- Empty state wrapper when not searched -->
    <div class="htl-grid" id="htlGrid">
      @if(empty($hasSearched))
      <div style="grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
        <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:rgba(201,168,76,0.1); color:var(--gold); margin-bottom:20px;">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        </div>
        <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">Discover Luxury Stays</p>
        <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">Enter your destination and dates above to find the perfect hotel for your next trip.</p>
      </div>
      @endif
    </div>
    @endif

  </div>
</section>


<!-- ===================================================
     FEATURED BANNER
=================================================== -->
<div class="htl-banner">
  <div class="htl-banner-inner">
    <div class="htl-banner-text">
      <p class="htl-eyebrow">Why Book With Us</p>
      <h2>More Than a Booking —<br><em>A Curated Experience</em></h2>
      <p class="htl-body">We don't just list hotels. We personally vet every property, negotiate the best rates and stay with you from enquiry to check-out. No hidden charges, no last-minute surprises.</p>
      <div class="htl-banner-btns">
        <a href="{{ $company['whatsapp'] }}" class="htl-btn-primary" target="_blank">WhatsApp Us Now</a>
      </div>
    </div>
    <div class="htl-banner-img">
      <img src="/assets/images/stock/photo-1564501049412-61c2a3083791-800.webp" alt="Luxury Hotel Lobby" loading="lazy" />
    </div>
  </div>
</div>

<!-- ===================================================
     CTA STRIP
=================================================== -->
<section class="htl-cta">
  <div class="htl-cta-inner">
    <p class="htl-eyebrow">Ready to Travel</p>
    <h2>Your Dream Stay Is<br><em>One Message Away</em></h2>
    <p>Tell us your destination, dates and budget. Our travel experts will curate the perfect hotel options — usually within 2 hours.</p>
    <div class="htl-cta-btns">
      <a href="{{ $company['whatsapp'] }}" class="htl-wa-btn" target="_blank">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
        Chat on WhatsApp
      </a>
      <a href="tel:{{ $company['phone_tel'] }}" class="htl-btn-outline">Call Us Directly</a>
    </div>
  </div>
</section>

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
(function () {

  /* ===== SEARCH BAR: ROOMS & GUESTS (multi-room blocks) ===== */
  const guestField = document.getElementById('htlGuestField');
  const guestPopover = document.getElementById('htlGuestPopover');
  const guestSummary = document.getElementById('htlGuestSummary');
  const roomBlocksEl = document.getElementById('htlRoomBlocks');
  const addRoomBtn = document.getElementById('htlAddRoomBtn');
  const applyBtn = document.getElementById('htlGuestApplyBtn');

  const initialRoomCount = parseInt(document.getElementById('htlRooms')?.value || '1', 10);
  const initialAdults = parseInt(document.getElementById('htlAdults')?.value || '2', 10);
  const initialChildren = parseInt(document.getElementById('htlChildren')?.value || '0', 10);
  const initialAgesPool = (document.getElementById('htlChildAges')?.value || '')
    .split(',').map(v => v.trim()).filter(v => v !== '').map(v => parseInt(v, 10));

  // Distribute the flat adults/children/rooms (and any server-provided ages,
  // e.g. from a prior search) across N room blocks for initial display.
  let rooms = [];
  // The guest's own per-room layout ("1-5.8|2") when there is one.
  const initialConfig = (document.getElementById('htlRoomConfig')?.value || '').trim();
  if (initialConfig) {
    rooms = initialConfig.split('|').map(p => {
      const [a, ages] = p.split('-');
      const childAges = ages ? ages.split('.').map(v => parseInt(v, 10)) : [];
      return { adults: parseInt(a, 10), children: childAges.length, childAges };
    });
  } else {
    let remA = initialAdults, remC = initialChildren;
    let ageCursor = 0;
    for (let i = 0; i < initialRoomCount; i++) {
      const left = initialRoomCount - i;
      const a = Math.max(1, Math.ceil(remA / left));
      const c = Math.floor(remC / left);
      const ages = [];
      for (let k = 0; k < c; k++) {
        ages.push(ageCursor < initialAgesPool.length ? initialAgesPool[ageCursor++] : null);
      }
      rooms.push({ adults: a, children: c, childAges: ages });
      remA -= a; remC -= c;
    }
  }

  function ageOptions(selected) {
    let opts = '<option value="" disabled ' + (selected === null ? 'selected' : '') + '>Age</option>';
    for (let age = 0; age <= 17; age++) {
      opts += `<option value="${age}" ${selected === age ? 'selected' : ''}>${age} ${age === 1 ? 'yr' : 'yrs'}</option>`;
    }
    return opts;
  }

  function renderRoomBlocks() {
    roomBlocksEl.innerHTML = '';
    rooms.forEach((room, i) => {
      const block = document.createElement('div');
      block.className = 'htl-room-block';
      const childAgeRows = room.children > 0 ? `
        <div class="htl-child-ages">
          ${room.childAges.map((age, ci) => `
            <div class="htl-child-age-row">
              <span class="htl-guest-row-label" style="font-size:12px;">Child ${ci + 1} Age</span>
              <select data-room="${i}" data-child="${ci}" class="htl-child-age-select" required>${ageOptions(age)}</select>
            </div>
          `).join('')}
        </div>` : '';
      block.innerHTML = `
        <div class="htl-room-block-header">
          <span class="htl-room-block-title">Room ${i + 1}</span>
          ${rooms.length > 1 ? `<button type="button" class="htl-room-block-remove" data-remove="${i}">Remove</button>` : ''}
        </div>
        <div class="htl-guest-row">
          <span class="htl-guest-row-label">Adults</span>
          <div class="htl-guest-ctrl">
            <button type="button" data-room="${i}" data-key="adults" data-dir="-1" ${room.adults <= 1 ? 'disabled' : ''}>&minus;</button>
            <span>${room.adults}</span>
            <button type="button" data-room="${i}" data-key="adults" data-dir="1" ${room.adults >= 6 ? 'disabled' : ''}>+</button>
          </div>
        </div>
        <div class="htl-guest-row">
          <span class="htl-guest-row-label">Children<small>0-17 years old</small></span>
          <div class="htl-guest-ctrl">
            <button type="button" data-room="${i}" data-key="children" data-dir="-1" ${room.children <= 0 ? 'disabled' : ''}>&minus;</button>
            <span>${room.children}</span>
            <button type="button" data-room="${i}" data-key="children" data-dir="1" ${room.children >= 4 ? 'disabled' : ''}>+</button>
          </div>
        </div>
        ${childAgeRows}
      `;
      roomBlocksEl.appendChild(block);
    });

    roomBlocksEl.querySelectorAll('[data-key]').forEach(btn => {
      btn.addEventListener('click', () => {
        const i = parseInt(btn.dataset.room, 10);
        const key = btn.dataset.key;
        const dir = parseInt(btn.dataset.dir, 10);
        const max = key === 'adults' ? 6 : 4;
        const min = key === 'adults' ? 1 : 0;
        rooms[i][key] = Math.min(max, Math.max(min, rooms[i][key] + dir));
        if (key === 'children') {
          const c = rooms[i].children;
          const ages = rooms[i].childAges;
          rooms[i].childAges = c > ages.length ? ages.concat(new Array(c - ages.length).fill(null)) : ages.slice(0, c);
        }
        renderRoomBlocks();
      });
    });
    roomBlocksEl.querySelectorAll('[data-remove]').forEach(btn => {
      btn.addEventListener('click', () => {
        rooms.splice(parseInt(btn.dataset.remove, 10), 1);
        renderRoomBlocks();
      });
    });
    roomBlocksEl.querySelectorAll('.htl-child-age-select').forEach(sel => {
      sel.addEventListener('change', () => {
        const i = parseInt(sel.dataset.room, 10);
        const ci = parseInt(sel.dataset.child, 10);
        rooms[i].childAges[ci] = sel.value === '' ? null : parseInt(sel.value, 10);
      });
    });
  }
  renderRoomBlocks();

  if (addRoomBtn) {
    addRoomBtn.addEventListener('click', () => {
      if (rooms.length >= 9) return;
      rooms.push({ adults: 1, children: 0, childAges: [] });
      renderRoomBlocks();
    });
  }

  // Syncs the hidden form fields + summary text from current room state.
  // Only called on page load (to match server-rendered defaults) and when
  // Apply is clicked — never on individual stepper/room clicks, so nothing
  // is actually submitted/reflected in the summary until the user confirms.
  function syncGuestFields() {
    const totalAdults = rooms.reduce((s, r) => s + r.adults, 0);
    const totalChildren = rooms.reduce((s, r) => s + r.children, 0);
    const allAges = rooms.flatMap(r => r.childAges).filter(a => a !== null);
    document.getElementById('htlRooms').value = rooms.length;
    document.getElementById('htlAdults').value = totalAdults;
    document.getElementById('htlChildren').value = totalChildren;
    document.getElementById('htlChildAges').value = allAges.join(',');
    document.getElementById('htlRoomConfig').value = rooms.map(r => r.adults + (r.childAges.length ? '-' + r.childAges.join('.') : '')).join('|');
    let summary = rooms.length + (rooms.length === 1 ? ' Room, ' : ' Rooms, ') + totalAdults + (totalAdults === 1 ? ' Adult' : ' Adults');
    if (totalChildren > 0) summary += ', ' + totalChildren + (totalChildren === 1 ? ' Child' : ' Children');
    if (guestSummary) guestSummary.textContent = summary;
  }
  syncGuestFields();

  // Called only by the Apply button — this is where missing ages actually block.
  function applyGuestState() {
    const missingAge = rooms.some(r => r.childAges.some(a => a === null));
    if (missingAge) {
      alert('Please select an age for every child before applying.');
      return false;
    }
    syncGuestFields();
    return true;
  }

  if (applyBtn) {
    applyBtn.addEventListener('click', () => {
      if (!applyGuestState()) return;
      guestPopover.classList.remove('open');
      guestField.classList.remove('open');

      // Finishes a property selection made before dates/guests were picked
      // (see selectProperty()'s guided flow) — now that both are confirmed,
      // navigate to that hotel.
      if (window.htlPendingPropertyNav && window.htlNavigateToProperty) {
        const hotel = window.htlPendingPropertyNav;
        window.htlPendingPropertyNav = null;
        window.htlNavigateToProperty(hotel);
      }
    });
  }
  if (guestField) {
    guestField.addEventListener('click', (e) => {
      guestPopover.classList.toggle('open');
      guestField.classList.toggle('open');
    });
  }
  document.addEventListener('click', (e) => {
    if (guestPopover && !guestField.contains(e.target)) { 
      guestPopover.classList.remove('open'); 
      guestField.classList.remove('open'); 
    }
  });

  /* ===== CUSTOM DESTINATION DROPDOWN (destinations + live property search) ===== */
  (function () {
    const destField = document.getElementById('htlDestField');
    const destInput = document.getElementById('htlDestinationSearch');
    const destPopover = document.getElementById('htlDestPopover');
    const noResults = document.getElementById('htlDestNoResults');
    const destGroupLabel = document.getElementById('htlDestGroupLabel');
    const propGroupLabel = document.getElementById('htlDestPropGroupLabel');
    const propertyList = document.getElementById('htlDestPropertyList');
    if (!destField || !destInput || !destPopover) return;

    const destOptions = Array.from(destPopover.querySelectorAll('.htl-dest-option'));
    let activeIdx = -1;
    let propertyFetchController = null;
    let propertyFetchTimer = null;

    // Like MakeMyTrip: typing alone should never be enough to search — the
    // guest must actually pick a destination (or property) from the list.
    // True only right after a real selection; any further typing re-arms
    // it so a stale pick can't silently ride along with edited text. A
    // value already in the box on page load (e.g. from a URL param) counts
    // as confirmed, so re-searching with the same destination still works.
    window.htlDestinationConfirmed = destInput.value.trim().length > 0;

    // Everything currently selectable via keyboard — destinations plus
    // whatever properties are loaded in from the last fetch.
    function allVisibleOptions() {
      return [
        ...destOptions.filter(opt => opt.style.display !== 'none'),
        ...Array.from(propertyList.querySelectorAll('.htl-dest-option')),
      ];
    }

    function openDropdown() {
      destPopover.classList.add('open');
      destField.classList.add('open');
      filterOptions();
    }

    function closeDropdown() {
      destPopover.classList.remove('open');
      destField.classList.remove('open');
      activeIdx = -1;
      allVisibleOptions().forEach(opt => opt.classList.remove('highlighted'));
    }

    function filterOptions() {
      const q = destInput.value.trim().toLowerCase();
      let matchCount = 0;
      destOptions.forEach(opt => {
        // data-search includes state/country too (e.g. "jaipur rajasthan
        // india"), so typing "Rajasthan" matches Jaipur/Udaipur even though
        // neither name contains that word.
        const val = (opt.dataset.search || opt.dataset.value || '').toLowerCase();
        if (!q || val.includes(q)) {
          opt.style.display = 'flex';
          matchCount++;
        } else {
          opt.style.display = 'none';
          opt.classList.remove('highlighted');
        }
      });
      if (destGroupLabel) destGroupLabel.hidden = matchCount === 0;
      updateNoResults();
      fetchPropertySuggestions(q);
    }

    function updateNoResults() {
      const destVisible = destOptions.some(opt => opt.style.display !== 'none');
      const propVisible = propertyList.children.length > 0;
      if (noResults) noResults.style.display = (!destVisible && !propVisible) ? 'block' : 'none';
    }

    function renderPropertyResults(hotels) {
      propertyList.innerHTML = '';
      if (!hotels.length) {
        propGroupLabel.hidden = true;
        updateNoResults();
        return;
      }
      propGroupLabel.hidden = false;
      hotels.forEach(hotel => {
        const row = document.createElement('div');
        row.className = 'htl-dest-option htl-dest-option-property';
        row.dataset.value = hotel.title;
        row.dataset.url = hotel.url;
        row.dataset.slug = hotel.slug;
        row.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1m4 0h1m-6 4h1m4 0h1m-6 4h1m4 0h1"/></svg>'
          + '<span class="htl-dest-option-property-text"><span>' + escapeHtml(hotel.title) + '</span>'
          + (hotel.city ? '<span class="htl-dest-option-city">' + escapeHtml(hotel.city) + '</span>' : '')
          + '</span>';
        row.addEventListener('click', (e) => {
          e.stopPropagation();
          selectProperty(hotel);
        });
        propertyList.appendChild(row);
      });
      updateNoResults();
    }

    function escapeHtml(str) {
      const div = document.createElement('div');
      div.textContent = str;
      return div.innerHTML;
    }

    function fetchPropertySuggestions(q) {
      clearTimeout(propertyFetchTimer);
      if (q.length < 2) {
        propertyList.innerHTML = '';
        propGroupLabel.hidden = true;
        updateNoResults();
        return;
      }
      propertyFetchTimer = setTimeout(() => {
        if (propertyFetchController) propertyFetchController.abort();
        propertyFetchController = new AbortController();
        fetch('{{ route('hotels.search-suggestions') }}?q=' + encodeURIComponent(q), { signal: propertyFetchController.signal })
          .then(res => res.ok ? res.json() : { hotels: [] })
          .then(data => renderPropertyResults(data.hotels || []))
          .catch(err => { if (err.name !== 'AbortError') propertyList.innerHTML = ''; });
      }, 300);
    }

    function selectOption(val) {
      destInput.value = val;
      window.htlDestinationConfirmed = true;
      closeDropdown();
      // Picking a plain destination supersedes any earlier property pick —
      // don't let a stale pending property selection hijack this search.
      window.htlPendingPropertyNav = null;
      // Guided flow: if check-in date is not chosen, open datepicker
      const checkInIso = document.getElementById('htlCheckInIso');
      if (checkInIso && !checkInIso.value && window.hotelSearchFp) {
        window.hotelSearchFp.open();
      }
    }

    // Selecting a specific property skips the destination-filtered listing
    // entirely and takes the guest straight to that hotel, carrying over
    // whatever dates/guests they've already picked in this same search bar.
    function navigateToProperty(hotel) {
      // Lands on the listing page filtered to just this one property (a
      // real, clickable search result) rather than jumping straight to its
      // detail page — the guest should still choose to open it.
      const params = new URLSearchParams();
      params.set('hotel', hotel.slug);
      const checkIn = document.getElementById('htlCheckInIso');
      const checkOut = document.getElementById('htlCheckOutIso');
      const adults = document.getElementById('htlAdults');
      const children = document.getElementById('htlChildren');
      const rooms = document.getElementById('htlRooms');
      const childAges = document.getElementById('htlChildAges');
      if (checkIn && checkIn.value) params.set('check_in', checkIn.value);
      if (checkOut && checkOut.value) params.set('check_out', checkOut.value);
      if (adults && adults.value) params.set('adults', adults.value);
      if (children && children.value) params.set('children', children.value);
      if (rooms && rooms.value) params.set('rooms', rooms.value);
      if (childAges && childAges.value) params.set('child_ages', childAges.value);
      const roomConfig = document.getElementById('htlRoomConfig');
      if (roomConfig && roomConfig.value) params.set('room_config', roomConfig.value);
      const nationality = document.getElementById('htlNationalityInput');
      if (nationality && nationality.value) params.set('nationality', nationality.value);
      const residence = document.getElementById('htlResidenceInput');
      if (residence && residence.value) params.set('residence', residence.value);
      window.location.href = '{{ route('hotels') }}?' + params.toString();
    }
    // Shared with the guest-picker's Apply handler further down the page
    // (a separate closure), which finishes the navigation once dates AND
    // guests are both confirmed — see the guided flow below.
    window.htlNavigateToProperty = navigateToProperty;

    function selectProperty(hotel) {
      const checkIn = document.getElementById('htlCheckInIso');
      const checkOut = document.getElementById('htlCheckOutIso');

      window.htlDestinationConfirmed = true;

      // Dates already chosen — nothing left to collect, go straight there.
      if (checkIn && checkIn.value && checkOut && checkOut.value) {
        closeDropdown();
        navigateToProperty(hotel);
        return;
      }

      // No dates yet: don't jump to the hotel with a blank search context
      // (that's the bug this guards against). Show the property as picked,
      // then reuse the same check-in -> guests guided flow the destination
      // dropdown already uses, and finish navigating once the guest picker
      // is confirmed (see the Apply button handler).
      destInput.value = hotel.title;
      closeDropdown();
      window.htlPendingPropertyNav = hotel;
      if (window.hotelSearchFp) window.hotelSearchFp.open();
    }

    destInput.addEventListener('focus', openDropdown);
    destField.addEventListener('click', (e) => {
      if (e.target.closest('#htlDestPopover')) return;
      if (destPopover.classList.contains('open') && e.target !== destInput) {
        closeDropdown();
      } else {
        openDropdown();
        destInput.focus();
      }
    });

    destInput.addEventListener('input', () => {
      // Any manual edit invalidates a prior selection — including editing
      // text that still happens to spell a valid destination, since that's
      // no longer the option the guest actually clicked.
      window.htlDestinationConfirmed = false;
      if (!destPopover.classList.contains('open')) {
        openDropdown();
      } else {
        filterOptions();
      }
    });

    destInput.addEventListener('keydown', (e) => {
      const visibleOpts = allVisibleOptions();
      if (!destPopover.classList.contains('open')) {
        if (e.key === 'ArrowDown' || e.key === 'Enter') {
          openDropdown();
          e.preventDefault();
        }
        return;
      }

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = (activeIdx + 1) % visibleOpts.length;
        visibleOpts.forEach((opt, idx) => opt.classList.toggle('highlighted', idx === activeIdx));
        if (visibleOpts[activeIdx]) visibleOpts[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = (activeIdx - 1 + visibleOpts.length) % visibleOpts.length;
        visibleOpts.forEach((opt, idx) => opt.classList.toggle('highlighted', idx === activeIdx));
        if (visibleOpts[activeIdx]) visibleOpts[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') {
        e.preventDefault();
        const active = activeIdx >= 0 ? visibleOpts[activeIdx] : visibleOpts[0];
        if (active && active.dataset.url) {
          selectProperty({ title: active.dataset.value, url: active.dataset.url, slug: active.dataset.slug });
        } else if (active) {
          selectOption(active.dataset.value);
        } else {
          closeDropdown();
        }
      } else if (e.key === 'Escape') {
        closeDropdown();
      }
    });

    destOptions.forEach(opt => {
      opt.addEventListener('click', (e) => {
        e.stopPropagation();
        selectOption(opt.dataset.value);
      });
    });

    document.addEventListener('click', (e) => {
      if (!destField.contains(e.target)) {
        closeDropdown();
      }
    });
  })();

  /* ===== SEARCH BAR: DATE RANGE CALENDAR (flatpickr) ===== */
  function initHotelSearchDatePicker() {
    const rangeInput = document.getElementById('htlDateRangePicker');
    const checkInDisplay = document.getElementById('htlCheckIn');
    const checkOutDisplay = document.getElementById('htlCheckOut');
    const checkInIso = document.getElementById('htlCheckInIso');
    const checkOutIso = document.getElementById('htlCheckOutIso');
    const nightsBadge = document.getElementById('htlNightsBadge');
    if (!rangeInput || typeof flatpickr === 'undefined') return;

    const initialCheckIn = checkInIso.value || null;
    const initialCheckOut = checkOutIso.value || null;

    const fp = flatpickr(rangeInput, {
      mode: 'range',
      minDate: 'today',
      dateFormat: 'Y-m-d',
      showMonths: window.innerWidth > 768 ? 2 : 1,
      positionElement: document.getElementById('htlCheckInField'),
      defaultDate: initialCheckIn && initialCheckOut ? [initialCheckIn, initialCheckOut] : null,
      onChange: function (selectedDates, dateStr, instance) {
        // A hotel stay needs at least 1 night — clicking the same day twice
        // (a same-day "range") would otherwise submit check-in === check-out.
        // Nudge check-out to the next day instead of leaving a 0-night range.
        if (selectedDates.length === 2 && selectedDates[0].getTime() === selectedDates[1].getTime()) {
          const nextDay = new Date(selectedDates[0]);
          nextDay.setDate(nextDay.getDate() + 1);
          instance.setDate([selectedDates[0], nextDay], true);
          return;
        }
        // TripJack accepts at most 30 nights: once check-in is picked,
        // grey out check-out dates beyond that (cleared again after).
        if (selectedDates.length === 1) {
          const lastOut = new Date(selectedDates[0]);
          lastOut.setDate(lastOut.getDate() + 30);
          instance.set('maxDate', lastOut);
        } else {
          instance.set('maxDate', null);
        }
        if (selectedDates.length >= 1) {
          checkInDisplay.value = instance.formatDate(selectedDates[0], 'D, j M Y');
          checkInIso.value = instance.formatDate(selectedDates[0], 'Y-m-d');
        } else {
          checkInDisplay.value = ''; checkInIso.value = '';
        }
        if (selectedDates.length === 2) {
          checkOutDisplay.value = instance.formatDate(selectedDates[1], 'D, j M Y');
          checkOutIso.value = instance.formatDate(selectedDates[1], 'Y-m-d');
          const nights = Math.round((selectedDates[1] - selectedDates[0]) / 86400000);
          nightsBadge.textContent = nights + 'N';
          nightsBadge.hidden = false;
        } else {
          checkOutDisplay.value = ''; checkOutIso.value = '';
          nightsBadge.hidden = true;
        }
      },
      onClose: function (selectedDates) {
        // Guided flow: once both check-in and check-out are picked (range
        // complete, calendar auto-closes), open Rooms & Guests next.
        if (selectedDates.length === 2 && guestField && guestPopover) {
          guestPopover.classList.add('open');
          guestField.classList.add('open');
        }
      },
    });

    [checkInDisplay, checkOutDisplay].forEach(el => {
      if (el) el.addEventListener('click', (e) => { e.stopPropagation(); fp.open(); });
    });

    // Guided flow: once a destination is entered/selected, open the date
    // picker automatically instead of making the user click it themselves.
    const destInput = document.getElementById('htlDestinationSearch');
    if (destInput) {
      destInput.addEventListener('change', () => {
        if (destInput.value.trim() && !checkInIso.value) fp.open();
      });
    }

    if (initialCheckIn && initialCheckOut) {
      const d1 = new Date(initialCheckIn);
      const d2 = new Date(initialCheckOut);
      checkInDisplay.value = fp.formatDate(d1, 'D, j M Y');
      checkOutDisplay.value = fp.formatDate(d2, 'D, j M Y');
      const nights = Math.round((d2 - d1) / 86400000);
      if (nights > 0) { nightsBadge.textContent = nights + 'N'; nightsBadge.hidden = false; }
    }
    window.hotelSearchFp = fp;
  }
  initHotelSearchDatePicker();

  /* ===== REQUIRE DESTINATION + DATES BEFORE SEARCH ===== */
  (function () {
    const form = document.getElementById('htlSearchForm');
    if (!form) return;

    function flagError(fieldEl) {
      if (!fieldEl) return;
      fieldEl.classList.add('htl-sb-error');
      fieldEl.addEventListener('animationend', () => fieldEl.classList.remove('htl-sb-error'), { once: true });
    }

    form.addEventListener('submit', function (e) {
      // A property was picked from the search dropdown before dates/guests
      // were chosen (see selectProperty()'s guided flow) — whichever way the
      // guest is finishing (Apply, then Search; or straight to Search), send
      // them to that property instead of running a plain text search for its
      // name as if it were a destination (which always finds nothing).
      if (window.htlPendingPropertyNav && window.htlNavigateToProperty) {
        e.preventDefault();
        const hotel = window.htlPendingPropertyNav;
        window.htlPendingPropertyNav = null;
        window.htlNavigateToProperty(hotel);
        return;
      }

      const destInput = document.getElementById('htlDestinationSearch');
      const checkInIso = document.getElementById('htlCheckInIso');
      const checkOutIso = document.getElementById('htlCheckOutIso');

      let firstInvalid = null;
      const missing = [];

      if (!destInput || !destInput.value.trim()) {
        flagError(destInput ? destInput.closest('.htl-sb-field') : null);
        firstInvalid = firstInvalid || destInput;
        missing.push('where you\'d like to go');
      } else if (!window.htlDestinationConfirmed) {
        // Text is present but was never actually picked from the dropdown
        // (typed freely, or edited after a pick) — same as MakeMyTrip,
        // require a real selection rather than searching raw typed text.
        flagError(destInput.closest('.htl-sb-field'));
        firstInvalid = firstInvalid || destInput;
        missing.push('a destination from the suggestions list');
      }
      if (!checkInIso || !checkInIso.value) {
        flagError(document.getElementById('htlCheckInField'));
        firstInvalid = firstInvalid || document.getElementById('htlCheckIn');
        missing.push('a check-in date');
      }
      if (!checkOutIso || !checkOutIso.value) {
        flagError(document.getElementById('htlCheckOutField'));
        firstInvalid = firstInvalid || document.getElementById('htlCheckOut');
        missing.push('a check-out date');
      }

      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.focus();
        if (typeof showToast === 'function') {
          const list = missing.length > 1
            ? missing.slice(0, -1).join(', ') + ' and ' + missing[missing.length - 1]
            : missing[0];
          showToast('Almost there', `Let us know ${list} so we can find the best stays for you.`, 'error');
        }
      }
    });
  })();

  /* ===== FILTERS (server-side across the whole search result, TripJack-style) ===== */
  // Every filter reloads the results from the server, so it applies to all
  // matching hotels in the city rather than just the cards already loaded.
  const cards = document.querySelectorAll('.htl-card');
  const destinationSearch = document.getElementById('htlSidebarNameSearch');
  const ratingSelect = document.querySelector('select[name="min_rating"]');
  const ratingRadios = document.querySelectorAll('input[name="sidebar_rating"]');
  const anyRatingCheckbox = document.getElementById('sidebarRatingAny');
  const hiddenMinRating = document.getElementById('hiddenMinRating');
  const freeCancelCheckbox = document.getElementById('sidebar_free_cancellation');
  const priceSlider = document.getElementById('filterPriceSlider');
  const priceRadios = document.querySelectorAll('input[name="sidebar_price"]');
  const priceLabel = document.getElementById('filterPriceLabel');
  const mealCheckboxes = document.querySelectorAll('input[name="sidebar_meal"]');

  function formatPriceLabel(value) {
    return value == 250000 ? '₹250,000+' : 'Up to ₹' + parseInt(value, 10).toLocaleString();
  }

  // Multi-select: any number of star ratings can be checked at once. Only
  // the pre-search "More Options" pill (htlMinRatingInput/ratingSelect) is
  // still single-value — the post-search sidebar checkboxes support
  // multiple, so this always returns an array.
  function getSelectedRatings() {
    const minRatingInput = document.getElementById('htlMinRatingInput');
    if (minRatingInput) {
      const v = parseInt(minRatingInput.value, 10) || 0;
      return v > 0 ? [v] : [];
    }
    if (ratingSelect) {
      const v = parseInt(ratingSelect.value, 10) || 0;
      return v > 0 ? [v] : [];
    }
    return Array.from(ratingRadios)
      .filter(cb => cb.checked)
      .map(cb => parseInt(cb.value, 10))
      .filter(v => v > 0);
  }

  function applyFilters() {
    const url = new URL(window.location.href);
    const setOrDelete = (key, value) => {
      if (value) url.searchParams.set(key, value);
      else url.searchParams.delete(key);
    };
    const maxPrice = priceSlider ? parseInt(priceSlider.value, 10) : 250000;

    setOrDelete('min_rating', getSelectedRatings().join(','));
    setOrDelete('name', destinationSearch ? destinationSearch.value.trim() : '');
    setOrDelete('free_cancel', freeCancelCheckbox && freeCancelCheckbox.checked ? '1' : '');
    setOrDelete('max_price', maxPrice < 250000 ? String(maxPrice) : '');
    setOrDelete('meal', Array.from(mealCheckboxes).filter(cb => cb.checked).map(cb => cb.value).join(','));
    url.searchParams.delete('page');

    const grid = document.getElementById('htlGrid');
    if (grid) grid.classList.add('htl-grid-loading');
    window.location.assign(url.toString());
  }

  // Lets a mobile guest see at a glance which filter categories are active
  // without opening each pill — badge on "More Filters" (Search +
  // Cancellation, which don't get their own pill), gold outline on the
  // Star Rating / Price / Meal pills that have a non-default selection.
  (function markActiveFilterPills() {
    const search = destinationSearch ? destinationSearch.value.trim() : '';
    const requireFreeCancel = freeCancelCheckbox ? freeCancelCheckbox.checked : false;
    const filterCountBadge = document.getElementById('htlFilterCountBadge');
    if (filterCountBadge) {
      const moreCount = (search ? 1 : 0) + (requireFreeCancel ? 1 : 0);
      filterCountBadge.textContent = moreCount;
      filterCountBadge.hidden = moreCount === 0;
    }
    const pillSelection = {
      htlFilterGroupStars: getSelectedRatings().length > 0,
      htlFilterGroupPrice: priceSlider ? parseInt(priceSlider.value, 10) < 250000 : false,
      htlFilterGroupMeal: Array.from(mealCheckboxes).some(cb => cb.checked),
    };
    Object.entries(pillSelection).forEach(([target, hasSelection]) => {
      const pill = document.querySelector('.htl-filter-pill[data-target="' + target + '"]');
      if (pill) pill.classList.toggle('has-selection', hasSelection);
    });
    // Carry the star selection into a fresh search from the top search bar.
    if (hiddenMinRating) hiddenMinRating.value = getSelectedRatings().join(',');
  })();

  // Name search: apply on Enter, or once the guest pauses typing.
  if (destinationSearch) {
    let nameTimer = null;
    const initialName = destinationSearch.value.trim();
    destinationSearch.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        clearTimeout(nameTimer);
        applyFilters();
      }
    });
    destinationSearch.addEventListener('input', () => {
      clearTimeout(nameTimer);
      nameTimer = setTimeout(() => {
        const value = destinationSearch.value.trim();
        if (value !== initialName && (value.length === 0 || value.length >= 3)) applyFilters();
      }, 900);
    });
  }

  if (ratingSelect) ratingSelect.addEventListener('change', applyFilters);

  ratingRadios.forEach(cb => {
    cb.addEventListener('change', () => {
      // Any specific star selected turns off "Any Rating"; clearing every
      // specific star falls back to "Any Rating" so the list isn't left
      // showing nothing selected at all.
      if (cb.checked && anyRatingCheckbox) {
        anyRatingCheckbox.checked = false;
      } else if (anyRatingCheckbox && ! Array.from(ratingRadios).some(r => r.checked)) {
        anyRatingCheckbox.checked = true;
      }
      applyFilters();
    });
  });
  if (anyRatingCheckbox) {
    anyRatingCheckbox.addEventListener('change', () => {
      if (anyRatingCheckbox.checked) {
        ratingRadios.forEach(cb => { cb.checked = false; });
      } else if (! Array.from(ratingRadios).some(r => r.checked)) {
        // Can't leave nothing checked — re-check "Any Rating".
        anyRatingCheckbox.checked = true;
      }
      applyFilters();
    });
  }

  priceRadios.forEach(radio => {
    radio.addEventListener('change', (e) => {
      if (priceSlider) priceSlider.value = e.target.value;
      if (priceLabel) priceLabel.textContent = formatPriceLabel(e.target.value);
      applyFilters();
    });
  });
  if (priceSlider) {
    // Label follows the slider live; the search only reloads once it's released.
    priceSlider.addEventListener('input', (e) => {
      if (priceLabel) priceLabel.textContent = formatPriceLabel(e.target.value);
      const matchingRadio = document.querySelector(`input[name="sidebar_price"][value="${e.target.value}"]`);
      if (matchingRadio) matchingRadio.checked = true;
      else {
        const anyChecked = document.querySelector('input[name="sidebar_price"]:checked');
        if (anyChecked) anyChecked.checked = false;
      }
    });
    priceSlider.addEventListener('change', applyFilters);
  }

  if (freeCancelCheckbox) freeCancelCheckbox.addEventListener('change', applyFilters);
  mealCheckboxes.forEach(cb => cb.addEventListener('change', applyFilters));

  const sortWrap = document.getElementById('htlSortWrap');
  const sortTrigger = document.getElementById('htlSortTrigger');
  const sortMenu = document.getElementById('htlSortMenu');
  if (sortWrap && sortTrigger && sortMenu) {
    const setSortOpen = (open) => {
      sortMenu.hidden = !open;
      sortTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    sortTrigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const opening = sortMenu.hidden;
      setSortOpen(opening);
      if (opening) sortMenu.querySelector('.htl-sort-option.is-active, .htl-sort-option')?.focus();
    });

    sortMenu.querySelectorAll('.htl-sort-option').forEach(opt => {
      opt.addEventListener('click', () => {
        setSortOpen(false);
        if (opt.classList.contains('is-active')) return;
        const url = new URL(window.location.href);
        if (opt.dataset.sort === 'popular') url.searchParams.delete('sort');
        else url.searchParams.set('sort', opt.dataset.sort);
        url.searchParams.delete('page');
        sortTrigger.querySelector('.htl-sort-current').textContent = opt.textContent;
        const grid = document.getElementById('htlGrid');
        if (grid) grid.classList.add('htl-grid-loading');
        window.location.assign(url.toString());
      });
    });

    document.addEventListener('click', (e) => {
      if (!sortWrap.contains(e.target)) setSortOpen(false);
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !sortMenu.hidden) {
        setSortOpen(false);
        sortTrigger.focus();
      }
    });
  }

  /* ===== MOBILE FILTER PILLS (MakeMyTrip pattern) ===== */
  // Tapping a pill shows just its filter group(s) inline below the pill
  // row; tapping the same pill again (or another one) hides it. Reuses the
  // exact same inputs desktop renders — no duplicated filter state.
  (function () {
    const pillRow = document.getElementById('htlFilterPillRow');
    if (!pillRow) return;

    const groupMap = {
      htlFilterGroupStars: ['htlFilterGroupStars'],
      htlFilterGroupPrice: ['htlFilterGroupPrice'],
      htlFilterGroupMeal: ['htlFilterGroupMeal'],
      htlFilterGroupMore: ['htlFilterGroupSearch', 'htlFilterGroupCancel'],
    };
    const pills = Array.from(pillRow.querySelectorAll('.htl-filter-pill'));

    pills.forEach(pill => {
      pill.addEventListener('click', () => {
        const wasActive = pill.classList.contains('active');

        pills.forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.htl-sidebar .htl-filter-group').forEach(g => g.classList.remove('htl-filter-group-active'));

        if (!wasActive) {
          pill.classList.add('active');
          (groupMap[pill.dataset.target] || []).forEach(id => {
            const el = document.getElementById(id);
            if (el) el.classList.add('htl-filter-group-active');
          });
        }
      });
    });
  })();

  /* ===== FILTER ACCORDION SECTIONS (MakeMyTrip-style) ===== */
  // Each filter category expands/collapses independently, rather than the
  // whole panel being one long always-open list.
  document.querySelectorAll('.htl-accordion-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const isOpen = btn.getAttribute('aria-expanded') === 'true';
      btn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
    });
  });

  /* ===== CUSTOM RATING DROPDOWN ===== */
  const ratingWrap = document.getElementById('htlRatingDropdownWrap');
  const ratingTrigger = document.getElementById('htlRatingTrigger');
  const ratingVal = document.getElementById('htlRatingCurrentVal');
  const ratingInput = document.getElementById('htlMinRatingInput');
  const ratingOpts = document.querySelectorAll('.htl-mo-opt');

  if (ratingTrigger && ratingWrap) {
    ratingTrigger.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const isOpen = ratingWrap.classList.toggle('open');
      ratingTrigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    ratingOpts.forEach(opt => {
      opt.addEventListener('click', (e) => {
        e.stopPropagation();
        const val = opt.dataset.value;
        ratingOpts.forEach(o => o.classList.remove('selected'));
        opt.classList.add('selected');
        if (ratingVal) ratingVal.textContent = val === '0' ? 'Any' : val + ' Stars';
        if (ratingInput) ratingInput.value = val;
        ratingWrap.classList.remove('open');
        ratingTrigger.setAttribute('aria-expanded', 'false');
      });
    });

    document.addEventListener('click', (e) => {
      if (!ratingWrap.contains(e.target)) {
        ratingWrap.classList.remove('open');
        ratingTrigger.setAttribute('aria-expanded', 'false');
      }
    });
  }

  /* ===== SCROLL REVEAL ===== */
  const revealObs = new IntersectionObserver((entries) => {
    entries.forEach((e, i) => {
      if (e.isIntersecting) {
        e.target.style.animation = `htlCardIn 0.55s ease ${i * 70}ms both`;
        revealObs.unobserve(e.target);
      }
    });
  }, { threshold: 0.08 });
  cards.forEach(c => revealObs.observe(c));

  /* ===== ENQUIRY FORM ===== */
  const form    = document.getElementById('htlEnquiryForm');
  const success = document.getElementById('htlFormSuccess');

  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submitBtn = form.querySelector('button[type="submit"]');
      const originalHtml = submitBtn.innerHTML;
      const name  = document.getElementById('htlName').value.trim();
      const phone = document.getElementById('htlPhone').value.trim();

      if (!name || !phone) {
        showToast('Validation Error', 'Please enter your name and phone number.', 'error');
        return;
      }

      submitBtn.innerHTML = 'Sending...';
      submitBtn.disabled = true;

      const dest    = document.getElementById('htlDestination').value || 'Not specified';
      const checkin = document.getElementById('htlCheckin').value || '';
      const guests  = document.getElementById('htlGuests').value || 'Not specified';
      const email   = document.getElementById('htlEmail').value.trim();
      const message = document.getElementById('htlMessage').value.trim();

      const wa = `Hi TYT Luxe! I'd like to enquire about a hotel stay.\n\nName: ${name}\nPhone: ${phone}${email ? '\nEmail: ' + email : ''}\nDestination: ${dest}\nCheck-in: ${checkin}\nGuests: ${guests}${message ? '\nRequirements: ' + message : ''}`;

      try {
          await postEnquiry("{{ route('enquiries.store') }}", {
              method: 'POST',
              headers: {
                  'Content-Type': 'application/json',
                  'X-CSRF-TOKEN': '{{ csrf_token() }}'
              },
              body: JSON.stringify({
                  vertical: 'hotel',
                  reference_id: 0,
                  name: name,
                  phone: phone,
                  email: email,
                  checkin: checkin,
                  message: `Destination: ${dest}\nGuests: ${guests}\nRequirements: ${message}`
              })
          });
          
          window.open('{{ $company['whatsapp'] }}?text=' + encodeURIComponent(wa), '_blank');
    
          form.reset();
          submitBtn.innerHTML = originalHtml;
          submitBtn.disabled = false;
          showToast('Enquiry Sent', 'Thank you! Our travel expert will contact you within 2 hours with personalised hotel recommendations.');
      } catch (error) {
          console.error(error);
          submitBtn.innerHTML = originalHtml;
          submitBtn.disabled = false;
          showToast('Error', error.message, 'error');
      }
    });
  }

function truncateAmenityChips() {
    document.querySelectorAll('.htl-list-amenities').forEach(function (container) {
      var chips = Array.prototype.slice.call(container.querySelectorAll('.htl-amenity-chip'));
      var moreBadge = container.querySelector('.htl-amenity-more');
      if (!chips.length) return;

      chips.forEach(function (chip) { chip.style.display = ''; });
      if (moreBadge) moreBadge.style.display = 'none';

      var containerWidth = container.clientWidth;
      var reserved = 80; // space kept for the "+N more" badge
      var gap = 6;
      var used = 0;
      var hiddenCount = parseInt(container.getAttribute('data-extra-count'), 10) || 0;

      chips.forEach(function (chip, index) {
        var chipWidth = chip.offsetWidth + (index > 0 ? gap : 0);
        var budget = containerWidth - reserved;
        if (index > 0 && used + chipWidth > budget) {
          chip.style.display = 'none';
          hiddenCount++;
        } else {
          used += chipWidth;
        }
      });

      if (hiddenCount > 0 && moreBadge) {
        moreBadge.textContent = '+' + hiddenCount + ' more';
        moreBadge.style.display = 'inline-flex';
      }
    });
  }
  window.addEventListener('load', truncateAmenityChips);
  window.addEventListener('resize', truncateAmenityChips);

  /* ===== HOTEL CARD PHOTO SLIDER (listing thumbnails) ===== */
  function initGallery(gallery) {
    if (gallery.dataset.galleryReady) return;
    gallery.dataset.galleryReady = '1';
    var images = [];
    try { images = JSON.parse(gallery.dataset.images || '[]'); } catch (e) { images = []; }
    if (images.length < 2) return;

    var img = gallery.querySelector('.htl-thumb-gallery-img');
    var countLabel = gallery.querySelector('.htl-thumb-gallery-count');
    var index = 0;

    function render() {
      img.src = images[index];
      if (countLabel) countLabel.textContent = (index + 1) + ' / ' + images.length;
    }

    function prev(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      index = (index - 1 + images.length) % images.length;
      render();
    }

    function next(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      index = (index + 1) % images.length;
      render();
    }

    gallery.querySelector('.htl-thumb-gallery-prev')?.addEventListener('click', prev);
    gallery.querySelector('.htl-thumb-gallery-next')?.addEventListener('click', next);

    // Arrows only reveal on hover (desktop) — swipe covers touch devices,
    // where a hover-only control would otherwise be unreachable.
    var touchStartX = null;
    gallery.addEventListener('touchstart', function (e) {
      touchStartX = e.touches[0].clientX;
    }, { passive: true });
    gallery.addEventListener('touchend', function (e) {
      if (touchStartX === null) return;
      var deltaX = e.changedTouches[0].clientX - touchStartX;
      touchStartX = null;
      if (Math.abs(deltaX) < 30) return; // treat as a tap, not a swipe — let the card's link click through
      deltaX < 0 ? next() : prev();
    }, { passive: true });
  }
  document.querySelectorAll('.htl-thumb-gallery').forEach(initGallery);

  /* ===== INFINITE SCROLL (TripJack-style "Loading more hotels…") ===== */
  // Fetches the next server page and appends its cards to the list.
  (function () {
    var grid = document.getElementById('htlGrid');
    var sentinel = document.getElementById('htlLoadMore');
    if (!grid || !sentinel || !('IntersectionObserver' in window)) return;

    var nextUrl = sentinel.dataset.nextUrl || '';
    if (!nextUrl) return;

    var loading = false;
    var status = sentinel.querySelector('.htl-load-more-text');

    function done() {
      observer.disconnect();
      sentinel.hidden = true;
    }

    function loadMore() {
      if (loading || !nextUrl) return;
      loading = true;
      sentinel.classList.add('is-loading');
      if (status) status.textContent = 'Loading more hotels…';

      fetch(nextUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.text();
        })
        .then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var newCards = doc.querySelectorAll('#htlGrid .htl-card');
          var anchor = document.getElementById('htlNoFilterResults');

          newCards.forEach(function (card) {
            var imported = document.importNode(card, true);
            grid.insertBefore(imported, anchor && anchor.parentNode === grid ? anchor : null);
            imported.querySelectorAll('.htl-thumb-gallery').forEach(initGallery);
            revealObs.observe(imported);
          });

          truncateAmenityChips();
          if (window.tytWishlist && typeof window.tytWishlist.syncButtons === 'function') {
            window.tytWishlist.syncButtons();
          }

          var nextSentinel = doc.getElementById('htlLoadMore');
          nextUrl = nextSentinel ? (nextSentinel.dataset.nextUrl || '') : '';

          loading = false;
          sentinel.classList.remove('is-loading');
          if (!nextUrl || newCards.length === 0) done();
        })
        .catch(function () {
          loading = false;
          observer.disconnect();
          sentinel.classList.remove('is-loading');
          sentinel.classList.add('is-failed');
          if (status) status.textContent = 'Couldn\'t load more hotels. Please refresh the page to try again.';
        });
    }

    var observer = new IntersectionObserver(function (entries) {
      if (entries.some(function (e) { return e.isIntersecting; })) loadMore();
    }, { rootMargin: '600px 0px' });
    observer.observe(sentinel);
  })();

})();
</script>
@endpush
