{{--
  Hotel search loading screen (client-approved "Option A"): the outline of the
  results page as shimmering skeleton blocks, with a small card in the middle.

  Used in two places so the guest sees one screen from click to results:
  - pages/hotels-searching (the server's screen while TripJack prices the city)
  - pages/hotels, inside <template id="htlSearchingTpl">, cloned by hotels.js
    the moment Search is clicked; rendered there with an empty $place, and the
    script fills [data-hs="place"], [data-hs="summary"] and [data-hs="title"].

  Self-contained: its styles are inline here, so it looks right even before
  the site's stylesheets and fonts have loaded.

  @param string $place    e.g. "Jaipur"
  @param string $summary  e.g. "23 Jan – 24 Jan 2027 · 1 room, 2 adults"
--}}
<style>
  .hsk { position: fixed; inset: 0; z-index: 100000; overflow: hidden; background: #0b0b0b; font-family: 'Outfit', 'Jost', system-ui, sans-serif; }
  .hsk-top { height: 72px; display: flex; align-items: center; justify-content: space-between; padding: 0 56px; border-bottom: 1px solid #1e1e1e; }
  .hsk-top img { width: 64px; height: auto; }
  .hsk-bar { margin: 22px 56px 0; min-height: 60px; border: 1px solid #2a2a2a; border-radius: 14px; background: #121212; display: flex; align-items: center; flex-wrap: wrap; gap: 8px 22px; padding: 10px 22px; box-sizing: border-box; color: #cfcfcf; font-size: 14px; }
  .hsk-bar strong { color: #fff; font-weight: 600; }
  .hsk-body { display: flex; gap: 24px; margin: 22px 56px 0; }
  .hsk-side { width: 240px; flex: none; display: flex; flex-direction: column; gap: 14px; background: #121212; border: 1px solid #1f1f1f; border-radius: 14px; padding: 20px; box-sizing: border-box; align-self: flex-start; }
  .hsk-grid { flex: 1; min-width: 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
  .hsk-card { background: #121212; border: 1px solid #1f1f1f; border-radius: 14px; overflow: hidden; }
  .hsk-card-in { padding: 16px; display: flex; flex-direction: column; gap: 10px; }
  .hsk-row { display: flex; justify-content: space-between; align-items: center; margin-top: 14px; }
  .hsk-s { display: block; border-radius: 6px; background: linear-gradient(90deg, #1c1c1c 0%, #262626 40%, #1c1c1c 80%); background-size: 200% 100%; animation: hskShine 1.4s ease-in-out infinite; }
  @keyframes hskShine { from { background-position: 100% 0; } to { background-position: -100% 0; } }
  .hsk-box { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); width: 430px; max-width: calc(100% - 40px); box-sizing: border-box; background: #151411; border: 1px solid rgba(201,168,76,.35); border-radius: 18px; box-shadow: 0 24px 60px rgba(0,0,0,.6); padding: 30px 32px; text-align: center; }
  .hsk-spin { display: block; width: 40px; height: 40px; margin: 0 auto 16px; border-radius: 50%; border: 3px solid rgba(201,168,76,.22); border-top-color: #C9A84C; box-sizing: border-box; animation: hskSpin .9s linear infinite; }
  @keyframes hskSpin { to { transform: rotate(360deg); } }
  .hsk-title { margin: 0 0 8px; font-family: 'Playfair Display', Georgia, serif; font-size: 22px; font-weight: 700; color: #fff; line-height: 1.3; }
  .hsk-sub { margin: 0; color: rgba(255,255,255,.72); font-size: 14px; line-height: 1.5; }
  @media (max-width: 900px) {
    .hsk-top { padding: 0 20px; } .hsk-bar, .hsk-body { margin-left: 20px; margin-right: 20px; }
    .hsk-side { display: none; } .hsk-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 560px) { .hsk-grid { grid-template-columns: 1fr; } .hsk-box { padding: 24px 22px; } .hsk-title { font-size: 20px; } }
  @media (prefers-reduced-motion: reduce) { .hsk-s, .hsk-spin { animation: none; } }
</style>
<div class="hsk" role="status" aria-live="polite">
  <div class="hsk-top" aria-hidden="true">
    <img src="/assets/images/tyt-logo.webp" alt="" width="64" height="48">
    <span class="hsk-s" style="width:38px;height:38px;border-radius:8px"></span>
  </div>
  <div class="hsk-bar" aria-hidden="true">
    <strong data-hs="place">{{ $place }}</strong>
    <span data-hs="summary">{{ $summary }}</span>
  </div>
  <div class="hsk-body" aria-hidden="true">
    <div class="hsk-side">
      <span class="hsk-s" style="height:14px;width:60%"></span>
      <span class="hsk-s" style="height:36px"></span>
      <span class="hsk-s" style="height:14px;width:45%;margin-top:10px"></span>
      <span class="hsk-s" style="height:12px;width:80%"></span>
      <span class="hsk-s" style="height:12px;width:70%"></span>
      <span class="hsk-s" style="height:12px;width:75%"></span>
      <span class="hsk-s" style="height:14px;width:50%;margin-top:10px"></span>
      <span class="hsk-s" style="height:12px;width:85%"></span>
      <span class="hsk-s" style="height:12px;width:65%"></span>
    </div>
    <div class="hsk-grid">
      @for ($i = 0; $i < 6; $i++)
        <div class="hsk-card">
          <span class="hsk-s" style="height:170px;border-radius:0"></span>
          <div class="hsk-card-in">
            <span class="hsk-s" style="height:12px;width:40%"></span>
            <span class="hsk-s" style="height:18px;width:85%"></span>
            <span class="hsk-s" style="height:12px;width:60%"></span>
            <div class="hsk-row">
              <span class="hsk-s" style="height:22px;width:38%"></span>
              <span class="hsk-s" style="height:34px;width:34%;border-radius:17px"></span>
            </div>
          </div>
        </div>
      @endfor
    </div>
  </div>
  <div class="hsk-box">
    <span class="hsk-spin" aria-hidden="true"></span>
    <h1 class="hsk-title" data-hs="title">{{ $place !== '' ? 'Finding the best hotels in '.$place : '' }}</h1>
    <p class="hsk-sub">Checking live prices and availability for your dates. This can take up to 20 seconds.</p>
  </div>
</div>
