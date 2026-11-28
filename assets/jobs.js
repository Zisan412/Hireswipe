(() => {
  const $ = (s, r = document) => r.querySelector(s);

  /* G4: salary accepts digits only and is shown with thousand separators (30,000) */
  const money = $('[data-money]');
  if (money) {
    const fmt = () => {
      const d = money.value.replace(/\D/g, '').slice(0, 9);
      money.value = d ? Number(d).toLocaleString('en-US') : '';
    };
    money.addEventListener('input', fmt);
    fmt();
  }

  /* G7: confirm before deleting */
  document.querySelectorAll('form[data-confirm]').forEach(f =>
    f.addEventListener('submit', e => { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); }));

  /* description counter ("Character limit reached.") */
  const ta = $('textarea[name=description]'), cnt = $('#dcount');
  if (ta && cnt) {
    const upd = () => {
      const n = ta.value.length, max = ta.maxLength;
      cnt.textContent = n >= max ? 'Character limit reached.' : n + ' / ' + max;
      cnt.classList.toggle('max', n >= max);
    };
    ta.addEventListener('input', upd); upd();
  }

  /* G1: address + map pin (Leaflet + OpenStreetMap; no API key needed) */
  const box = $('#map');
  if (!box) return;
  if (!window.L) {
    box.textContent = 'The map could not be loaded. Check your internet connection and refresh the page.';
    box.classList.add('nomap');
    return;
  }
  const latIn = $('#lat'), lngIn = $('#lng'), addr = $('#location'), find = $('#find');
  const saved = latIn.value !== '' && lngIn.value !== '' ? [parseFloat(latIn.value), parseFloat(lngIn.value)] : null;
  const map = L.map(box).setView(saved || [20.5937, 78.9629], saved ? 15 : 4);   // India overview until a pin is set
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);

  let pin = null;
  const write = ll => { latIn.value = ll.lat.toFixed(7); lngIn.value = ll.lng.toFixed(7); };
  const place = (ll, zoom) => {
    if (!pin) {
      pin = L.marker(ll, { draggable: true }).addTo(map);
      pin.on('dragend', () => { write(pin.getLatLng()); reverse(pin.getLatLng()); });
    } else pin.setLatLng(ll);
    write(pin.getLatLng());
    if (zoom) map.setView(ll, zoom);
  };
  const reverse = async ll => {                    // fills the address box only when it is still empty
    if (addr.value.trim()) return;
    try {
      const r = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${ll.lat}&lon=${ll.lng}`);
      const j = await r.json();
      if (j.display_name && !addr.value.trim()) addr.value = j.display_name.slice(0, 255);
    } catch (_) { /* user can type the address */ }
  };
  const search = async () => {
    const q = addr.value.trim();
    if (q.length < 2) { addr.focus(); return; }
    find.disabled = true; find.textContent = 'Searching…';
    try {
      const r = await fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&q=' + encodeURIComponent(q));
      const j = await r.json();
      if (j[0]) place(L.latLng(parseFloat(j[0].lat), parseFloat(j[0].lon)), 16);
      else alert('We could not find that address. Click the map to place the pin yourself.');
    } catch (_) { alert('Something went wrong please try again later.'); }
    find.disabled = false; find.textContent = 'Find on map';
  };

  if (saved) place(L.latLng(saved[0], saved[1]));
  map.on('click', e => { place(e.latlng); reverse(e.latlng); });
  find.addEventListener('click', search);
  addr.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
  setTimeout(() => map.invalidateSize(), 200);
})();