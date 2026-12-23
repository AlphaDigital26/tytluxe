/* Hotel search memory, shared by the hotels page and the hotel page's
   "modify search" box:
   - suggestions: the answers to /hotels/search-suggestions are kept in the
     browser (this tab, 10 minutes), so typing "goa", deleting and typing it
     again shows the list at once instead of asking the server again.
   - recent: the guest's last 5 hotel searches, kept on this device, shown
     when the destination box is opened empty. */
(function () {
  const SUGGEST_KEY = 'tyt.hotelSuggest.v1';
  const RECENT_KEY = 'tyt.hotelRecent.v1';
  const SUGGEST_TTL_MS = 10 * 60 * 1000;
  const SUGGEST_MAX = 60;
  const RECENT_MAX = 5;
  // Only these URL parts make up a search; anything else (page, sort, filters) is left out.
  const SEARCH_KEYS = ['destination', 'dest', 'hotel', 'check_in', 'check_out', 'adults', 'children', 'rooms', 'child_ages', 'room_config', 'nationality', 'residence'];

  function read(store, key, fallback) {
    try {
      const raw = store.getItem(key);
      return raw ? JSON.parse(raw) : fallback;
    } catch (e) {
      return fallback;
    }
  }

  function write(store, key, value) {
    try { store.setItem(key, JSON.stringify(value)); } catch (e) { /* storage full or blocked: just don't remember */ }
  }

  const memory = new Map(Object.entries(read(sessionStorage, SUGGEST_KEY, {})));

  // The remembered answer for q, or null: lets the box show it without waiting.
  function cached(q) {
    const hit = memory.get(q.trim().toLowerCase());
    return hit && Date.now() - hit.at < SUGGEST_TTL_MS ? hit.data : null;
  }

  // Same answer as fetch(url?q=…).then(json), but from the browser when it was asked lately.
  function suggestions(url, q, signal) {
    const key = q.trim().toLowerCase();
    const hit = cached(q);
    if (hit) return Promise.resolve(hit);

    return fetch(url + '?q=' + encodeURIComponent(q), { signal: signal })
      .then(res => {
        if (!res.ok) return { destinations: [], hotels: [] };
        return res.json().then(data => {
          memory.delete(key);
          memory.set(key, { at: Date.now(), data: data });
          while (memory.size > SUGGEST_MAX) memory.delete(memory.keys().next().value);
          write(sessionStorage, SUGGEST_KEY, Object.fromEntries(memory));
          return data;
        });
      });
  }

  function recent() {
    const list = read(localStorage, RECENT_KEY, []);
    return Array.isArray(list) ? list.filter(r => r && r.label && r.query) : [];
  }

  // Called on the results page once a search has really run.
  function saveRecent(label, search) {
    const params = new URLSearchParams(search);
    const query = {};
    SEARCH_KEYS.forEach(k => { if (params.get(k)) query[k] = params.get(k); });
    if (!label || (!query.destination && !query.hotel)) return;

    const entry = {
      label: label,
      kind: query.hotel ? 'hotel' : 'dest',
      slug: query.hotel || query.dest || '',
      query: query,
    };
    const same = r => r.kind === entry.kind && (r.slug && entry.slug ? r.slug === entry.slug : r.label.toLowerCase() === label.toLowerCase());
    const list = [entry].concat(recent().filter(r => !same(r))).slice(0, RECENT_MAX);
    write(localStorage, RECENT_KEY, list);
  }

  function todayIso() {
    const d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }

  // Dates still ahead? Then the old search can simply be run again.
  function stillValid(entry) {
    return !!(entry.query.check_in && entry.query.check_out && entry.query.check_in >= todayIso());
  }

  // "10 Jan – 12 Jan · 2 guests · 1 room", or "Dates passed" when they have.
  function describe(entry) {
    const q = entry.query;
    const guests = (parseInt(q.adults, 10) || 0) + (parseInt(q.children, 10) || 0);
    const rooms = parseInt(q.rooms, 10) || 0;
    const people = (guests ? guests + (guests === 1 ? ' guest' : ' guests') : '')
      + (rooms ? (guests ? ' · ' : '') + rooms + (rooms === 1 ? ' room' : ' rooms') : '');
    if (!stillValid(entry)) return 'Dates passed · pick new dates';
    const fmt = iso => {
      const d = new Date(iso + 'T00:00:00');
      return isNaN(d) ? iso : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
    };
    return fmt(q.check_in) + ' – ' + fmt(q.check_out) + (people ? ' · ' + people : '');
  }

  function url(base, entry) {
    return base + '?' + new URLSearchParams(entry.query).toString();
  }

  window.HotelSearchMemory = { cached, suggestions, recent, saveRecent, stillValid, describe, url };
})();
