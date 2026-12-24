/* Hotel search memory, shared by the hotels page and the hotel page's
   "modify search" box:
   - suggestions: the answers to /hotels/search-suggestions are kept in the
     browser (this tab, 10 minutes), so typing "goa", deleting and typing it
     again shows the list at once instead of asking the server again.
   - recent: the last 5 places the guest searched, kept on this device, shown
     when the destination box is opened empty (just the place, no dates). */
(function () {
  // Includes the site's hotel-visibility version: when an admin switches a
  // star rating or city on/off, answers kept from before are not used.
  const SUGGEST_KEY = 'tyt.hotelSuggest.v1:' + (document.querySelector('meta[name="tyt-hotel-v"]')?.content || '0');
  const RECENT_KEY = 'tyt.hotelRecent.v1';
  const SUGGEST_TTL_MS = 10 * 60 * 1000;
  const SUGGEST_MAX = 60;
  const RECENT_MAX = 5;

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

  // [{label, kind: 'dest'|'hotel', slug}], newest first. Only the place is kept.
  function recent() {
    const list = read(localStorage, RECENT_KEY, []);
    return Array.isArray(list) ? list.filter(r => r && r.label) : [];
  }

  // Called on the results page once a search has really run.
  function saveRecent(label, search) {
    const params = new URLSearchParams(search);
    if (!label || (!params.get('destination') && !params.get('hotel'))) return;

    const entry = {
      label: label,
      kind: params.get('hotel') ? 'hotel' : 'dest',
      slug: params.get('hotel') || params.get('dest') || '',
    };
    const same = r => r.kind === entry.kind && (r.slug && entry.slug ? r.slug === entry.slug : r.label.toLowerCase() === label.toLowerCase());
    const list = [entry].concat(recent().filter(r => !same(r))).slice(0, RECENT_MAX);
    write(localStorage, RECENT_KEY, list);
  }

  window.HotelSearchMemory = { cached, suggestions, recent, saveRecent };
})();
