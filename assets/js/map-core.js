/**
 * MTB Map Core (spec-aligned scaffold)
 * Responsibilities:
 * - Initialize Leaflet map shell
 * - Manage shared state (viewport, selection, filters, theme)
 * - Wire basemaps and event bus
 * - Delegate GPX/markers/clusters/elevation to feature modules
 *
 * This is a scaffold aligned to MTB_SPEC_03/06/11/19/23/26/28.
 * Hook into real data + endpoints in later chunks.
 */
(function () {
  const defaults = {
    basemaps: {
      dark: {
        name: 'Dark Topo',
        url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
        attribution: '&copy; OpenStreetMap & OpenTopo',
        maxZoom: 17,
      },
      light: {
        name: 'Light Topo',
        url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 18,
      },
      satelliteLite: null, // fill when provider available
    },
    defaultView: {
      center: [37.5, -119],
      zoom: 6,
    },
  };

  const state = {
    map: null,
    layers: {
      base: null,
    },
    viewport: { bounds: null, zoom: null },
    selectedRouteId: null,
    selectedMarkerId: null,
    filters: {},
    theme: 'dark',
  };

  const bus = {
    listeners: {},
    on(event, fn) {
      this.listeners[event] = this.listeners[event] || [];
      this.listeners[event].push(fn);
    },
    emit(event, payload) {
      (this.listeners[event] || []).forEach(fn => fn(payload));
    },
  };

  function createMap(container, opts = {}) {
    if (!container || typeof L === 'undefined') return null;
    const view = opts.defaultView || defaults.defaultView;
    const map = L.map(container, {
      zoomControl: false,
      attributionControl: true,
      scrollWheelZoom: true,
    }).setView(view.center, view.zoom);
    state.map = map;
    state.viewport = { bounds: map.getBounds(), zoom: map.getZoom() };
    const baseKey = opts.base || 'dark';
    applyBasemap(baseKey, opts.basemaps);

    map.on('moveend zoomend', () => {
      state.viewport = { bounds: map.getBounds(), zoom: map.getZoom() };
      bus.emit('viewport:changed', state.viewport);
    });

    return map;
  }

  function applyBasemap(key, mapOptions = {}) {
    if (!state.map || typeof L === 'undefined') return;
    const cfg = (mapOptions && mapOptions[key]) || defaults.basemaps[key];
    if (!cfg) return;
    if (state.layers.base) {
      state.map.removeLayer(state.layers.base);
    }
    state.layers.base = L.tileLayer(cfg.url, {
      maxZoom: cfg.maxZoom || 18,
      attribution: cfg.attribution || '',
    }).addTo(state.map);
    state.currentBase = key;
    bus.emit('basemap:changed', key);
  }

  function setTheme(theme) {
    state.theme = theme === 'light' ? 'light' : 'dark';
    document.body.classList.toggle('theme-light', state.theme === 'light');
    document.body.classList.toggle('theme-dark', state.theme === 'dark');
    bus.emit('theme:changed', state.theme);
  }

  // Public API
  window.MTBMapEngine = {
    init(containerSelector, opts = {}) {
      const el = typeof containerSelector === 'string' ? document.querySelector(containerSelector) : containerSelector;
      if (!el) return null;
      const map = createMap(el, opts);
      // future: bootstrap modules here
      return map;
    },
    state,
    bus,
    setTheme,
    applyBasemap,
  };
})();
