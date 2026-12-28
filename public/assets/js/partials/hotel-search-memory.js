/* Hotel search memory, shared by the hotels page and the hotel page's
   "modify search" box:
   - suggestions: the answers to /hotels/search-suggestions are kept in the
     browser (this tab, 10 minutes), so typing "goa", deleting and typing it
     again shows the list at once instead of asking the server again.
   - recent: the last 5 places the guest searched, kept on this device, shown
     when the destination box is opened empty (just the place, no dates).
   - destinationHtml / hotelHtml: how one suggestion line looks (an icon for
     country, state, city, area, airport, station, landmark or beach, the
     hotel count, the TYT Select tag). */
(function () {
  // Includes the site's hotel-visibility version: when an admin switches a
  // star rating or city on/off, answers kept from before are not used.
  const SUGGEST_KEY = 'tyt.hotelSuggest.v3:' + (document.querySelector('meta[name="tyt-hotel-v"]')?.content || '0');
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

  const ICONS = {
    country: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/></svg>',
    state: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2-6-2z"/><path d="M9 4v14M15 6v14"/></svg>',
    city: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    area: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/><path d="M12 1v3M12 20v3M1 12h3M20 12h3"/></svg>',
    airport: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.8 19.2L16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/></svg>',
    station: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="3" width="14" height="13" rx="3"/><path d="M5 10h14M9 20l-2 2M15 20l2 2M9 16v.01M15 16v.01"/></svg>',
    landmark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21h18M5 21V10M19 21V10M9 21v-6h6v6M2 10l10-7 10 7z"/></svg>',
    beach: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="17" cy="6" r="3"/><path d="M2 18c2 0 2-1.5 4-1.5S8 18 10 18s2-1.5 4-1.5 2 1.5 4 1.5 2-1.5 4-1.5M2 22c2 0 2-1.5 4-1.5S8 22 10 22s2-1.5 4-1.5 2 1.5 4 1.5 2-1.5 4-1.5"/></svg>',
    hotel: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1m4 0h1m-6 4h1m4 0h1m-6 4h1m4 0h1"/></svg>',
  };

  function hotelCount(n) {
    n = Number(n) || 0;
    return n > 0 ? n.toLocaleString('en-IN') + (n === 1 ? ' hotel' : ' hotels') : '';
  }

  // Inside of one destination line: icon, name, "Goa, India · 120 hotels".
  function destinationHtml(d, esc) {
    const count = hotelCount(d.hotels);
    const sub = [d.subtitle ? esc(d.subtitle) : '', count ? '<span class="htl-dest-option-count">' + count + '</span>' : '']
      .filter(Boolean).join(' · ');
    return (ICONS[d.type] || ICONS.city)
      + '<span class="htl-dest-option-property-text"><span>' + esc(d.name) + '</span>'
      + (sub ? '<span class="htl-dest-option-city">' + sub + '</span>' : '')
      + '</span>';
  }

  // Inside of one hotel line: icon, name, city and the TYT Select tag.
  function hotelHtml(h, esc) {
    const tag = h.select ? ' <span class="tyt-select-tag is-mini">TYT Select</span>' : '';
    return ICONS.hotel
      + '<span class="htl-dest-option-property-text"><span>' + esc(h.title) + '</span>'
      + (h.city || tag ? '<span class="htl-dest-option-city">' + (h.city ? esc(h.city) : '') + tag + '</span>' : '')
      + '</span>';
  }

  window.HotelSearchMemory = { cached, suggestions, recent, saveRecent, destinationHtml, hotelHtml };
})();
