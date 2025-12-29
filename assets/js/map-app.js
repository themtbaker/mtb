/**
 * Map application bootstrap.
 * Safe to include anywhere; only runs if data-mtb-map-app exists.
 */
(function () {
  const mapNodes = document.querySelectorAll('[data-mtb-map-app]');
    if (!mapNodes.length || typeof L === 'undefined' || !window.MTBMapEngine) return;

  const globalData = window.omtbMapData || {};
  const globalUnits = (globalData.units || 'imperial').toLowerCase();
  const categoryColors = Object.assign({
    hiking: '#22C55E',
    backpack: '#16A34A',
    mtb: '#0EA5E9',
    gravel: '#38BDF8',
    snow: '#A855F7',
    overland: '#F97316',
    water: '#06B6D4',
    default: '#F97316',
  }, globalData.categoryColors || {});
  let uiBound = false;
  const colorForRoute = (route) => {
    const slug = ((route && (route.category || route.activity)) || '').toLowerCase();
    return route.color || categoryColors[slug] || categoryColors.default;
  };
  const updateRouteVisibility = async (routeId, vis) => {
    try {
      await fetch('/wp-json/openmtb/v1/routes/update', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id: routeId,
          fields: { visibility: {
            show_on_main_map: !!vis.show_on_main_map,
            heatmap_only: !!vis.heatmap_only,
            hide_details: !!vis.hide_details,
          } },
        }),
      });
    } catch (e) {
      console.warn('Visibility update failed', e);
    }
  };

  function ensureGradient(map, id, color) {
    if (!map || !map.getPanes) return;
    const pane = map.getPanes().overlayPane;
    if (!pane) return;
    const svg = pane.querySelector('svg');
    if (!svg) return;
    let defs = svg.querySelector('defs');
    if (!defs) {
      defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
      svg.insertBefore(defs, svg.firstChild);
    }
    let grad = defs.querySelector(`#${id}`);
    if (!grad) {
      grad = document.createElementNS('http://www.w3.org/2000/svg', 'linearGradient');
      grad.setAttribute('id', id);
      grad.setAttribute('x1', '0%');
      grad.setAttribute('x2', '100%');
      grad.setAttribute('y1', '0%');
      grad.setAttribute('y2', '0%');
      defs.appendChild(grad);
    } else {
      while (grad.firstChild) grad.removeChild(grad.firstChild);
    }
    const stops = [
      { offset: '0%', stopColor: color || '#00E5FF', stopOpacity: 1 },
      { offset: '50%', stopColor: '#FACC15', stopOpacity: 1 },
      { offset: '100%', stopColor: '#F97316', stopOpacity: 1 },
    ];
    stops.forEach(s => {
      const stop = document.createElementNS('http://www.w3.org/2000/svg', 'stop');
      stop.setAttribute('offset', s.offset);
      stop.setAttribute('stop-color', s.stopColor);
      stop.setAttribute('stop-opacity', s.stopOpacity);
      grad.appendChild(stop);
    });
  }
  function toast(message, type = 'info') {
    const box = document.createElement('div');
    box.className = `mtb-toast mtb-toast-${type}`;
    box.textContent = message;
    document.body.appendChild(box);
    setTimeout(() => box.classList.add('show'), 10);
    setTimeout(() => box.classList.remove('show'), 4600);
    setTimeout(() => box.remove(), 5200);
  }

  function bindUIOnce() {
    if (uiBound || !window.MTBMapUI) return;
    MTBMapUI.bindRail();
    MTBMapUI.bindFilters();
    uiBound = true;
  }

  function showSkeleton() {
    const listEl = document.getElementById('mtb-route-list');
    const detailEl = document.getElementById('mtb-route-detail');
    if (listEl) listEl.innerHTML = '<div class="mtb-skeleton list"></div><div class="mtb-skeleton list"></div><div class="mtb-skeleton list"></div>';
    if (detailEl) detailEl.innerHTML = '<div class="mtb-skeleton panel"></div>';
  }

  function clearSkeleton() {
    const listEl = document.getElementById('mtb-route-list');
    const detailEl = document.getElementById('mtb-route-detail');
    if (listEl && listEl.querySelector('.mtb-skeleton')) listEl.innerHTML = '';
    if (detailEl && detailEl.querySelector('.mtb-skeleton')) detailEl.innerHTML = '';
  }

  mapNodes.forEach((el) => {
    const parsedConfig = (() => {
      if (!el.dataset.config) return {};
      try {
        return JSON.parse(el.dataset.config);
      } catch (e) {
        return {};
      }
    })();
    const data = Object.assign({}, globalData, parsedConfig);
    const units = (data.units || globalUnits || 'imperial').toLowerCase();
    const basemaps = {};
    if (Array.isArray(data.tileLayers) && data.tileLayers.length) {
      data.tileLayers.forEach((layer, layerIdx) => {
        const key = (layer.name || 'layer' + layerIdx).toLowerCase().replace(/\s+/g, '_');
        basemaps[key] = {
          name: layer.name || ('Layer ' + layerIdx),
          url: layer.url,
          attribution: layer.attrib || '',
          maxZoom: layer.maxZoom || 18,
        };
      });
    } else {
      basemaps.default = {
        name: 'OSM',
        url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
      };
    }

    const defaultView = {
      center: data.center || [37.5, -119],
      zoom: data.zoom || 6,
    };
    const map = MTBMapEngine.init(el, {
      defaultView: {
        center: defaultView.center,
        zoom: defaultView.zoom,
      },
      basemaps: Object.keys(basemaps).length ? basemaps : undefined,
      base: data.base || (Object.keys(basemaps)[0] || 'dark'),
    });

    const layerState = {
      routes: L.layerGroup().addTo(map),
      markers: L.layerGroup().addTo(map),
      routeMarkers: L.layerGroup().addTo(map),
      clusters: null,
    };
  const routePolys = new Map();
  let lastPayload = null;
  const distanceCache = new Map(); // routeId -> cumulative distance array

    const shell = el.closest('.mtb-map-shell') || document;
    const sidebar = shell.querySelector('.mtb-panel-map-sidebar');
    const baseSelect = shell.querySelector('[data-mtb-base]');
    const statusEl = shell.querySelector('.mtb-map-status');
    const elevEl = shell.querySelector('#mtb-elev-summary');
    const searchInput = shell.querySelector('.mtb-pill-input input[type="search"]');
    const searchSuggest = shell.querySelector('.mtb-search-suggest');
    const railButtons = shell.querySelectorAll('.mtb-rail-btn');
    const sections = shell.querySelectorAll('.mtb-sidebar-section');
    const filterForm = shell.querySelector('[data-mtb-filters]');
    const listTargetId = data.listTarget || el.dataset.listTarget;
    const listEl = listTargetId
      ? document.getElementById(listTargetId)
      : (el.closest('.mtb-map-shell') || document).querySelector('.mtb-map-list, #mtb-map-list');
    const legendEl = shell.querySelector('.mtb-category-legend');
    const filtersDrawerToggle = shell.querySelector('[data-toggle-filters]');
    const mobileDrawer = shell.querySelector('.mtb-panel-map-sidebar');
    const mobileFiltersBtn = shell.querySelector('[data-mobile-filters]');
    const dockButtons = shell.querySelectorAll('.mtb-dock-btn');
    let touchStartY = null;
    const flyToMs = 500;
    const detailEl = shell.querySelector('.mtb-route-detail') || (() => {
      const div = document.createElement('div');
      div.className = 'mtb-route-detail';
      const postsSection = shell.querySelector('[data-section="posts"]');
      (postsSection || shell).appendChild(div);
      return div;
    })();
    const isMobile = window.innerWidth < 900;
    const distLabel = (km) => {
      if (!km) return '—';
      return units === 'imperial' ? `${(km * 0.621371).toFixed(1)} mi` : `${km.toFixed(1)} km`;
    };
    const gainLabel = (m) => {
      if (!m) return '—';
      return units === 'imperial' ? `+${(m * 3.28084).toFixed(0)} ft` : `+${m.toFixed(0)} m`;
    };
    const distLabel = (km) => {
      if (!km) return '—';
      return units === 'imperial' ? `${(km * 0.621371).toFixed(1)} mi` : `${km.toFixed(1)} km`;
    };
    const gainLabel = (m) => {
      if (!m) return '—';
      return units === 'imperial' ? `+${(m * 3.28084).toFixed(0)} ft` : `+${m.toFixed(0)} m`;
    };

    function setStatus(msg, kind) {
      if (!statusEl) return;
      statusEl.textContent = msg;
      statusEl.classList.remove('error', 'ok', 'info');
      if (kind === 'error') statusEl.classList.add('error');
      if (kind === 'ok') statusEl.classList.add('ok');
      if (kind === 'info') statusEl.classList.add('info');
    }

    bindUIOnce();

    // Rail buttons simply trigger bus actions now; no accordion syncing
    railButtons.forEach(btn => {
      const target = btn.dataset.rail;
      if (!target || target === 'collapse') return;
      btn.addEventListener('click', () => {
        if (window.MTBMapEngine?.bus) {
          MTBMapEngine.bus.emit('ui:rail', target);
        }
      });
    });

    if (mobileFiltersBtn && mobileDrawer) {
      mobileFiltersBtn.addEventListener('click', () => {
        mobileDrawer.classList.toggle('is-open');
      });
    }

    let hoverMarker = null;
    let selectedRoute = null;
    let elevCollapsed = false;
    let currentHoverUpdate = null;
    let lastMarkers = [];
    const payloadCache = new Map();
    const openRoutePopup = (route, anchorLatLng = null) => {
      if (!route || !route.id) return;
      const poly = routePolys.get(route.id);
      if (!poly || !poly.openPopup) return;
      const target = anchorLatLng || (poly.getCenter ? poly.getCenter() : null) || (route.coords && route.coords[0]);
      if (target) poly.openPopup(target);
      else poly.openPopup();
    };

    map.on('popupopen', (evt) => {
      const elPopup = evt?.popup?.getElement?.() || null;
      if (!elPopup) return;
      const btn = elPopup.querySelector('[data-popup-route]');
      if (btn) {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          const rid = parseInt(btn.dataset.popupRoute, 10);
          const found = lastPayload?.routes?.find?.(r => parseInt(r.id, 10) === rid);
          if (found) {
            selectedRoute = found;
            renderElevationSummary(found);
            renderRouteDetail(found, lastPayload);
            if (window.MTBMapEngine?.bus) {
              MTBMapEngine.bus.emit('route:selected', found);
            }
            if (found.post_url) {
              window.open(found.post_url, '_blank', 'noopener');
            }
          }
        });
      }
    });

    function syncFiltersFromForm() {
      if (!filterForm) return;
      const fd = new FormData(filterForm);
      const filters = {};
      fd.forEach((val, key) => {
        if (!filters[key]) filters[key] = [];
        filters[key].push(val);
      });
      data.currentFilters = filters;
      try { localStorage.setItem('mtb_filters', JSON.stringify(filters)); } catch (e) {}
    }

    if (baseSelect) {
      baseSelect.addEventListener('change', () => {
        if (window.MTBMapEngine && typeof MTBMapEngine.applyBasemap === 'function') {
          MTBMapEngine.applyBasemap(baseSelect.value, basemaps);
        }
      });
    }

    if (searchInput) {
      const debounce = (fn, wait = 200) => {
        let t;
        return (...args) => {
          clearTimeout(t);
          t = setTimeout(() => fn(...args), wait);
        };
      };
      const runSearch = debounce(() => {
        syncFiltersFromForm();
        data.currentFilters = data.currentFilters || {};
        data.currentFilters.q = searchInput.value.trim();
        if (data.currentFilters.tags === undefined && filterForm) {
          const tagsInput = filterForm.querySelector('input[name="tags"]');
          if (tagsInput && tagsInput.value) {
            data.currentFilters.tags = tagsInput.value;
          }
        }
        refreshData('Searching…');
        if (searchSuggest) searchSuggest.innerHTML = '';
      }, 250);

      searchInput.addEventListener('input', () => {
        const q = searchInput.value.trim().toLowerCase();
        if (lastPayload && searchSuggest && q.length >= 2) {
          const pool = []
            .concat(lastPayload.routes || [])
            .concat(lastPayload.posts || [])
            .concat(lastPayload.markers || []);
          const matches = pool.filter(item => {
            const titleMatch = (item.title || '').toLowerCase().includes(q);
            const tagMatch = Array.isArray(item.tags) && item.tags.some(t => (t || '').toLowerCase().includes(q));
            const placeMatch = (item.place || '').toLowerCase().includes(q);
            return titleMatch || tagMatch || placeMatch;
          }).slice(0, 6);
          searchSuggest.innerHTML = matches.map(m => {
            const type = m.activity ? 'route' : (m.url ? 'post' : 'marker');
            const icon = type === 'route' ? '🛣' : (type === 'post' ? '📄' : '📍');
            return `<button type="button" class="mtb-suggest-item" data-type="${type}" data-id="${m.id || ''}" data-title="${m.title || ''}"><span class="icon">${icon}</span><span class="title">${m.title || ''}</span><span class="type">${type}</span></button>`;
          }).join('');
          searchSuggest.querySelectorAll('.mtb-suggest-item').forEach(btn => {
            btn.addEventListener('click', () => {
              searchInput.value = btn.dataset.title || '';
              if (searchSuggest) searchSuggest.innerHTML = '';
              runSearch();
              const id = parseInt(btn.dataset.id || '0', 10);
              const type = btn.dataset.type;
              if (type === 'route' && routePolys.has(id)) {
                const poly = routePolys.get(id);
                if (poly) {
                  map.fitBounds(poly.getBounds(), { padding: [18, 18] });
                  poly.fire('click');
                }
              } else {
                // find marker/post coords
                const item = (lastPayload.routes || []).concat(lastPayload.posts || []).concat(lastPayload.markers || []).find(x => parseInt(x.id, 10) === id);
                if (item && item.lat && item.lng) {
                  map.setView([parseFloat(item.lat), parseFloat(item.lng)], Math.max(map.getZoom(), 11));
                }
              }
            });
          });
        } else if (searchSuggest) {
          searchSuggest.innerHTML = '';
        }
        runSearch();
      });
      if (searchSuggest) {
        searchInput.addEventListener('focus', () => {
          if (searchSuggest.children.length) searchSuggest.classList.add('is-open');
        });
        searchInput.addEventListener('blur', () => {
          setTimeout(() => searchSuggest.classList.remove('is-open'), 120);
        });
      }
    }

    if (railButtons.length) {
      railButtons.forEach(btn => {
        btn.addEventListener('click', () => {
          const action = btn.getAttribute('data-rail');
          if (action === 'collapse') {
            shell.classList.toggle('mtb-collapsed');
            return;
          }
          const target = shell.querySelector(`[data-section="${action}"]`);
          shell.querySelectorAll('[data-section]').forEach(sec => sec.classList.toggle('is-active', sec === target));
          sections.forEach(sec => sec.style.display = sec.dataset.section === action || !action ? 'grid' : 'none');
        });
      });
    }

    let heatToggle = shell.querySelector('[data-toggle-heatmap]');
    if (!heatToggle) {
      const rail = shell.querySelector('.mtb-map-toolbar');
      if (rail) {
        heatToggle = document.createElement('button');
        heatToggle.type = 'button';
        heatToggle.className = 'mtb-btn-icon';
        heatToggle.setAttribute('data-toggle-heatmap', '1');
        heatToggle.title = 'Toggle heatmap';
        heatToggle.textContent = 'Heat';
        rail.appendChild(heatToggle);
      }
    }
    if (heatToggle) {
      heatToggle.addEventListener('click', () => {
        data.currentFilters = data.currentFilters || {};
        const layers = new Set(data.currentFilters.layer || []);
        if (layers.has('heatmap')) {
          layers.delete('heatmap');
          heatToggle.classList.remove('is-active');
        } else {
          layers.add('heatmap');
          heatToggle.classList.add('is-active');
        }
        data.currentFilters.layer = Array.from(layers);
        updateHashFromFilters();
        refreshData('Heatmap toggle');
      });
    }

    const viewToggles = shell.querySelectorAll('[data-view-toggle]');
    if (viewToggles.length && listEl) {
      viewToggles.forEach(btn => {
        btn.addEventListener('click', () => {
          const view = btn.dataset.viewToggle;
          listEl.classList.toggle('is-grid', view === 'grid');
          listEl.classList.toggle('is-list', view === 'list');
          viewToggles.forEach(b => b.classList.toggle('is-active', b === btn));
          try { localStorage.setItem('mtb_view_mode', view); } catch (e) {}
        });
      });
      const savedView = (() => { try { return localStorage.getItem('mtb_view_mode'); } catch(e){ return null; }})();
      if (savedView) {
        listEl.classList.toggle('is-grid', savedView === 'grid');
        listEl.classList.toggle('is-list', savedView === 'list');
        viewToggles.forEach(b => b.classList.toggle('is-active', b.dataset.viewToggle === savedView));
      }
    }

    const tabButtons = shell.querySelectorAll('.tab-btn');
    if (tabButtons.length) {
      tabButtons.forEach(btn => {
        btn.addEventListener('click', () => {
          const tab = btn.dataset.tab;
          tabButtons.forEach(b => b.classList.toggle('is-active', b === btn));
          shell.querySelectorAll('[data-tab-panel]').forEach(panel => {
            panel.style.display = panel.dataset.tabPanel === tab ? 'block' : 'none';
          });
        });
      });
    }

    if (filterForm) {
      const syncAndRefresh = () => {
        syncFiltersFromForm();
        updateHashFromFilters();
        refreshData('Filtering…');
      };
      filterForm.addEventListener('change', syncAndRefresh);
      filterForm.addEventListener('input', syncAndRefresh);
      syncFiltersFromForm();
      filterForm.querySelectorAll('input, select').forEach(el => {
        const wrap = el.closest('.mtb-pill');
        const toggleSelected = () => {
          if (!wrap) return;
          const active = (el.type === 'checkbox' && el.checked) || (el.type === 'select-multiple' && el.selectedOptions && el.selectedOptions.length) || (el.value && el.value !== '');
          wrap.classList.toggle('is-selected', !!active);
        };
        el.addEventListener('change', toggleSelected);
        el.addEventListener('input', toggleSelected);
        toggleSelected();
      });
    }
    if (filtersDrawerToggle && mobileDrawer) {
      filtersDrawerToggle.addEventListener('click', () => {
        mobileDrawer.classList.toggle('is-open');
      });
    }

    if (dockButtons.length && mobileDrawer) {
      dockButtons.forEach(btn => {
        btn.addEventListener('click', () => {
          const target = btn.dataset.panel || 'posts';
          shell.querySelectorAll('[data-section]').forEach(sec => {
            sec.classList.toggle('is-active', sec.dataset.section === target);
            sec.style.display = sec.dataset.section === target ? 'grid' : 'none';
          });
          mobileDrawer.classList.add('is-open');
        });
      });
      // swipe to close/open
      mobileDrawer.addEventListener('touchstart', (e) => {
        if (!e.touches || !e.touches.length) return;
        touchStartY = e.touches[0].clientY;
      }, { passive: true });
      mobileDrawer.addEventListener('touchend', (e) => {
        if (touchStartY === null) return;
        const endY = (e.changedTouches && e.changedTouches[0]) ? e.changedTouches[0].clientY : touchStartY;
        const delta = endY - touchStartY;
        if (delta > 60) {
          mobileDrawer.classList.remove('is-open');
        } else if (delta < -40) {
          mobileDrawer.classList.add('is-open');
        }
        touchStartY = null;
      });
    }

    function buildQuery() {
      const filters = data.currentFilters || {};
      const params = new URLSearchParams();
      Object.entries(filters).forEach(([k, v]) => {
        if (Array.isArray(v)) {
          v.forEach(val => params.append(k, val));
        } else if (v !== undefined && v !== null && v !== '') {
          params.append(k, v);
        }
      });
      try {
        const b = map.getBounds();
        params.append('bbox', `${b.getWest()},${b.getSouth()},${b.getEast()},${b.getNorth()}`);
      } catch (e) {}
      return params.toString() ? '?' + params.toString() : '';
    }

    function buildProfile(route) {
      if (route && Array.isArray(route.elevations) && route.elevations.length) {
        return route.elevations.map(v => (Number(v) || 0) * 3.28084);
      }
      const pts = [];
      const samples = Math.max(20, Math.min(80, (route.coords && route.coords.length) ? route.coords.length : 40));
      const gain = (route.elevation_gain_m || 0) * 3.28084;
      let accum = 0;
      for (let i = 0; i < samples; i++) {
        const step = gain ? (gain / samples) : 5;
        accum += step + (Math.random() * step * 0.2 - step * 0.1);
        pts.push(Math.max(0, accum));
        }
        return pts;
    }

    function clearMapHover() {
      if (hoverMarker) {
        map.removeLayer(hoverMarker);
        hoverMarker = null;
      }
    }

    function buildDistanceLut(route) {
      if (!route || !route.coords || route.coords.length < 2) return [];
      if (distanceCache.has(route.id)) return distanceCache.get(route.id);
      let total = 0;
      const lut = [0];
      for (let i = 1; i < route.coords.length; i++) {
        try {
          total += map.distance(route.coords[i - 1], route.coords[i]);
        } catch (e) {
          total += 0;
        }
        lut.push(total);
      }
      distanceCache.set(route.id, lut);
      return lut;
    }

    function renderRouteDetail(route, payload) {
      if (!route || !detailEl) return;
      detailEl.classList.remove('is-empty', 'is-closed');
      if (sidebar) sidebar.classList.add('has-detail');
      lastMarkers = Array.isArray(payload?.markers) ? payload.markers : lastMarkers;
      const routeMarkers = lastMarkers.filter(m => parseInt(m.route_id || m.routeId, 10) === route.id);
      const photo = route.thumb_url || route.photo || '';
      const dist = distLabel(route.distance_km);
      const gain = gainLabel(route.elevation_gain_m);
      const time = route.moving_time ? `${(route.moving_time/3600).toFixed(1)} h` : '—';
      const postLink = route.post_url ? `<a class="mtb-btn-outline" href="${route.post_url}" target="_blank" rel="noopener">Open Full Report</a>` : '';
      const markersList = routeMarkers.length
        ? routeMarkers.slice(0, 6).map(m => {
            const icon = (m.type || '').toLowerCase() === 'photo' ? '🖼' : '📍';
            const thumb = (m.type || '').toLowerCase() === 'photo' && (m.thumb || m.photo) ? `<span class="mtb-marker-thumb" style="background-image:url('${m.thumb || m.photo}')"></span>` : '';
            return `<li data-marker-jump="${m.id || m.marker_id}">${thumb}<span class="pill">${icon}</span> ${m.title || 'Marker'}</li>`;
              
          }).join('')
        : '<li class="muted">No markers</li>';
      const vis = {
        show_on_main_map: route.show_on_main_map !== false && route.show_on_main_map !== 0,
        heatmap_only: !!route.heatmap_only,
        hide_details: !!route.hide_details,
      };
      detailEl.innerHTML = `
        <div class="mtb-card-detail">
          ${photo ? `<div class="mtb-detail-hero" style="background-image:url('${photo}')"></div>` : `<div class="mtb-detail-hero placeholder"></div>`}
          <div class="mtb-detail-body">
            <div class="mtb-detail-header">
              <div>
                <div class="mtb-detail-title">${route.title || 'Route'}</div>
                <div class="mtb-detail-meta">${[route.activity || '', dist].filter(Boolean).join(' • ')}</div>
              </div>
              ${postLink}
            </div>
            <div class="mtb-detail-stats">
              <span class="mtb-chip"><span class="dot" style="background:${route.color || '#00E5FF'}"></span>${dist}</span>
              <span class="mtb-chip">⛰️ ${gain}</span>
              <span class="mtb-chip">⏱ ${time}</span>
              ${route.activity ? `<span class="mtb-chip"><span class="dot" style="background:${route.color || '#00E5FF'}"></span>${route.activity}</span>` : ''}
            </div>
            <div class="mtb-detail-section">
              <div class="mtb-section-title">Markers</div>
              <ul class="mtb-detail-list">${markersList}</ul>
            </div>
            <div class="mtb-detail-section">
              <div class="mtb-section-title">Visibility</div>
              <label class="mtb-pill metric"><input type="checkbox" data-vis-main ${vis.show_on_main_map ? 'checked' : ''}/> Show on main map</label>
              <label class="mtb-pill metric"><input type="checkbox" data-vis-heat ${vis.heatmap_only ? 'checked' : ''}/> Heatmap only</label>
              <label class="mtb-pill metric"><input type="checkbox" data-vis-hide ${vis.hide_details ? 'checked' : ''}/> Hide details</label>
            </div>
          </div>
        </div>
      `;
      const markerItems = detailEl.querySelectorAll('[data-marker-jump]');
      markerItems.forEach(node => {
        node.addEventListener('click', () => {
          const mid = parseInt(node.getAttribute('data-marker-jump') || '0', 10);
          const m = lastMarkers.find(x => parseInt(x.id || x.marker_id, 10) === mid);
          if (m && m.lat && m.lng) {
            try { map.flyTo([parseFloat(m.lat), parseFloat(m.lng)], Math.max(map.getZoom(), 12), { duration: 0.5 }); } catch(e) {}
            if (layerState.markers && layerState.markers.eachLayer) {
              layerState.markers.eachLayer(layer => {
                if (layer.getLatLng && m.lat && m.lng) {
                  const ll = layer.getLatLng();
                  if (Math.abs(ll.lat - parseFloat(m.lat)) < 0.0001 && Math.abs(ll.lng - parseFloat(m.lng)) < 0.0001) {
                    layer.openPopup();
                  }
                }
              });
            }
          }
        });
      });
      const visMain = detailEl.querySelector('[data-vis-main]');
      const visHeat = detailEl.querySelector('[data-vis-heat]');
      const visHide = detailEl.querySelector('[data-vis-hide]');
      [visMain, visHeat, visHide].forEach(cb => {
        if (!cb) return;
        cb.addEventListener('change', async () => {
          const nextVis = {
            show_on_main_map: visMain ? visMain.checked : vis.show_on_main_map,
            heatmap_only: visHeat ? visHeat.checked : vis.heatmap_only,
            hide_details: visHide ? visHide.checked : vis.hide_details,
          };
          route.show_on_main_map = nextVis.show_on_main_map;
          route.heatmap_only = nextVis.heatmap_only;
          route.hide_details = nextVis.hide_details;
          await updateRouteVisibility(route.id, nextVis);
          refreshData('Visibility updated');
        });
      });
      const closeBtn = detailEl.querySelector('[data-detail-close]');
      if (closeBtn) {
        closeBtn.addEventListener('click', () => {
          detailEl.classList.add('is-closed');
          detailEl.innerHTML = '<div class="mtb-card-route mtb-card-compact">Select a route to view details.</div>';
          if (sidebar) sidebar.classList.remove('has-detail');
        });
      }
    }

    function syncMapHover(idx) {
      if (!selectedRoute || !selectedRoute.coords || !selectedRoute.coords.length) return;
      const coords = selectedRoute.coords;
      const safeIdx = Math.max(0, Math.min(coords.length - 1, idx));
      const latlng = coords[safeIdx];
      if (!latlng) return;
      const clr = colorForRoute(selectedRoute);
      if (!hoverMarker) {
        hoverMarker = L.circleMarker(latlng, { radius: 6, color: clr, weight: 2, fillColor: clr, fillOpacity: 0.6 }).addTo(map);
      } else {
        hoverMarker.setLatLng(latlng);
        hoverMarker.setStyle({ color: clr, fillColor: clr });
      }
    }

    function renderElevationChart(container, route, color = '#00E5FF', scrubEl = null) {
      if (!container) return null;
      const points = buildProfile(route);
      if (!points.length) {
        container.textContent = 'No elevation data';
        return null;
      }
      const distLut = buildDistanceLut(route);
      const max = Math.max(...points);
      const min = Math.min(...points);
      const h = 160;
      const w = container.clientWidth || container.offsetWidth || 320;
      const svgNS = 'http://www.w3.org/2000/svg';
      const svg = document.createElementNS(svgNS, 'svg');
      svg.setAttribute('width', '100%');
      svg.setAttribute('height', h);
      // gridlines
      const gridGroup = document.createElementNS(svgNS, 'g');
      const gridColor = '#1E293B';
      for (let i = 1; i <= 3; i++) {
        const y = (h / 4) * i;
        const line = document.createElementNS(svgNS, 'line');
        line.setAttribute('x1', '0');
        line.setAttribute('x2', w);
        line.setAttribute('y1', y);
        line.setAttribute('y2', y);
        line.setAttribute('stroke', gridColor);
        line.setAttribute('stroke-width', '1');
        gridGroup.appendChild(line);
      }
      for (let i = 1; i <= 4; i++) {
        const x = (w / 5) * i;
        const line = document.createElementNS(svgNS, 'line');
        line.setAttribute('y1', '0');
        line.setAttribute('y2', h);
        line.setAttribute('x1', x);
        line.setAttribute('x2', x);
        line.setAttribute('stroke', gridColor);
        line.setAttribute('stroke-width', '1');
        gridGroup.appendChild(line);
      }
      svg.appendChild(gridGroup);

      const lineD = points.map((p, idx) => {
        const x = (idx / (points.length - 1 || 1)) * w;
        const y = h - ((p - min) / (max - min || 1)) * h;
        return `${idx === 0 ? 'M' : 'L'}${x},${y}`;
      }).join(' ');

      // area fill for gain zone
      const area = document.createElementNS(svgNS, 'path');
      const areaD = `${lineD} L ${w},${h} L 0,${h} Z`;
      area.setAttribute('d', areaD);
      area.setAttribute('fill', `url(#grad-${route.id || 'route'})`);
      area.setAttribute('opacity', '0.18');
      svg.appendChild(area);

      // define gradient
      const defs = document.createElementNS(svgNS, 'defs');
      const grad = document.createElementNS(svgNS, 'linearGradient');
      grad.setAttribute('id', `grad-${route.id || 'route'}`);
      grad.setAttribute('x1', '0%');
      grad.setAttribute('x2', '100%');
      grad.setAttribute('y1', '0%');
      grad.setAttribute('y2', '0%');
      [
        { offset: '0%', stopColor: color, stopOpacity: 0.5 },
        { offset: '100%', stopColor: color, stopOpacity: 0.05 },
      ].forEach(stopDef => {
        const stop = document.createElementNS(svgNS, 'stop');
        stop.setAttribute('offset', stopDef.offset);
        stop.setAttribute('stop-color', stopDef.stopColor);
        stop.setAttribute('stop-opacity', stopDef.stopOpacity);
        grad.appendChild(stop);
      });
      defs.appendChild(grad);
      svg.appendChild(defs);

      const path = document.createElementNS(svgNS, 'path');
      path.setAttribute('d', lineD);
      path.setAttribute('fill', 'none');
      path.setAttribute('stroke', color);
      path.setAttribute('stroke-width', '2.5');
      svg.appendChild(path);

      const hoverDot = document.createElementNS(svgNS, 'circle');
      hoverDot.setAttribute('r', '5');
      hoverDot.setAttribute('fill', color);
      hoverDot.setAttribute('stroke', '#fff');
      hoverDot.setAttribute('stroke-width', '1.5');
      hoverDot.setAttribute('class', 'mtb-elev-dot');
      hoverDot.style.display = 'none';
      hoverDot.style.transition = 'all 140ms ease-out';
      svg.appendChild(hoverDot);

      const hoverPulse = document.createElementNS(svgNS, 'circle');
      hoverPulse.setAttribute('r', '5');
      hoverPulse.setAttribute('fill', 'none');
      hoverPulse.setAttribute('stroke', color);
      hoverPulse.setAttribute('stroke-width', '1');
      hoverPulse.setAttribute('class', 'mtb-elev-dot-pulse');
      hoverPulse.style.display = 'none';
      svg.appendChild(hoverPulse);

      const hoverBar = document.createElementNS(svgNS, 'line');
      hoverBar.setAttribute('x1', 0);
      hoverBar.setAttribute('x2', 0);
      hoverBar.setAttribute('y1', 0);
      hoverBar.setAttribute('y2', h);
      hoverBar.setAttribute('stroke', 'rgba(255,255,255,0.4)');
      hoverBar.setAttribute('stroke-width', '1');
      hoverBar.style.display = 'none';
      svg.appendChild(hoverBar);

      // tooltip
      const tip = document.createElement('div');
      tip.className = 'mtb-elev-tip';
      tip.style.display = 'none';
      container.appendChild(tip);

      function updateHover(idx) {
        const x = (idx / (points.length - 1 || 1)) * w;
        const y = h - ((points[idx] - min) / (max - min || 1)) * h;
        hoverDot.setAttribute('cx', x);
        hoverDot.setAttribute('cy', y);
        hoverDot.style.display = 'block';
        hoverPulse.style.display = 'block';
        hoverBar.setAttribute('x1', x);
        hoverBar.setAttribute('x2', x);
        hoverBar.style.display = 'block';
        if (tip) {
          const pct = (idx / (points.length - 1 || 1));
          const distMeters = distLut.length ? distLut[Math.min(distLut.length - 1, idx)] : 0;
          const distKm = distMeters ? distMeters / 1000 : (route.distance_km ? route.distance_km * pct : null);
          const elev = units === 'imperial' ? `${points[idx].toFixed(0)} ft` : `${(points[idx]/3.28084).toFixed(0)} m`;
          const distText = distKm ? distLabel(distKm) : '';
          tip.innerHTML = `${elev}${distText ? ' • ' + distText : ''}`;
          tip.style.left = `${x}px`;
          tip.style.top = `${Math.max(0, y - 28)}px`;
          tip.style.display = 'block';
        }
        if (scrubEl && route.moving_time) {
          const pct = (idx / (points.length - 1 || 1));
          const seconds = route.moving_time * pct;
          const hours = (seconds / 3600).toFixed(2);
          scrubEl.textContent = `Time ~ ${hours} h`;
        }
      }

      svg.addEventListener('mousemove', (evt) => {
        const rect = svg.getBoundingClientRect();
        const x = evt.clientX - rect.left;
        const idx = Math.max(0, Math.min(points.length - 1, Math.round((x / (rect.width || 1)) * (points.length - 1))));
        updateHover(idx);
        syncMapHover(idx);
      });
      svg.addEventListener('mouseleave', () => {
        hoverDot.style.display = 'none';
        hoverBar.style.display = 'none';
        if (tip) tip.style.display = 'none';
        clearMapHover();
      });

      container.innerHTML = '';
      container.appendChild(svg);
      return updateHover;
    }

    function renderElevationSummary(route) {
      if (!elevEl) return;
      selectedRoute = route || null;
      if (!route) {
        elevEl.innerHTML = '<div class="mtb-elev-empty">No route selected.</div>';
        if (sidebar) sidebar.classList.remove('has-detail');
        return;
      }
      const dist = distLabel(route.distance_km);
      const gain = gainLabel(route.elevation_gain_m);
      const profile = buildProfile(route);
      const maxRaw = profile.length ? Math.max(...profile) : null;
      const maxElev = maxRaw !== null ? (units === 'imperial' ? `${maxRaw.toFixed(0)} ft` : `${(maxRaw/3.28084).toFixed(0)} m`) : '—';
      const time = route.moving_time ? `${(route.moving_time/3600).toFixed(1)} h` : '—';
      const activity = route.activity || '';
      const color = route.color || '#00E5FF';
      const svgId = `elev-${route.id}`;
      elevEl.innerHTML = `
        <div class="mtb-elev-panel ${elevCollapsed ? 'is-collapsed' : ''}" data-route-id="${route.id}">
          <div class="mtb-elev-header">
            <div>
              <div class="mtb-elev-title">${route.title || 'Route'}</div>
              <div class="mtb-elev-meta">${dist}</div>
            </div>
            <button type="button" class="mtb-elev-toggle" aria-label="Toggle elevation">${elevCollapsed ? '▸' : '▾'}</button>
          </div>
          ${photo ? `<div class="mtb-elev-hero" style="background-image:url('${photo}')"></div>` : ''}
          <div class="mtb-elev-chips">
            <span class="mtb-chip"><span class="dot" style="background:${color}"></span>${dist}</span>
            <span class="mtb-chip">⛰️ ${gain}</span>
            <span class="mtb-chip">▲ ${maxElev}</span>
            <span class="mtb-chip">⏱ ${time}</span>
            ${activity ? `<span class="mtb-chip"><span class="dot" style="background:${color}"></span>${activity}</span>` : ''}
          </div>
          <div class="mtb-elev-chart-wrap" style="${elevCollapsed ? 'display:none;' : ''}">
            <div class="mtb-elev-scrub" id="scrub-${route.id}">Time —</div>
      const toggleBtn = elevEl.querySelector('.mtb-elev-toggle');
      if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
          elevCollapsed = !elevCollapsed;
          renderElevationSummary(selectedRoute);
        });
      }
      const chartEl = document.getElementById(svgId);
      const scrubEl = elevEl.querySelector(`#scrub-${route.id}`);
      currentHoverUpdate = renderElevationChart(chartEl, route, color, scrubEl);
      ensureElevationVisible();
      ensureElevationVisible();
    }

    function updateHashFromFilters() {
      if (!filterForm) return;
      const params = new URLSearchParams(new FormData(filterForm));
      const hash = params.toString();
      if (hash) location.hash = hash;
    }

    function restoreFiltersFromHash() {
      if (!filterForm) return;
      let params = null;
      if (location.hash) {
        params = new URLSearchParams(location.hash.replace('#',''));
      } else {
        try {
          const saved = localStorage.getItem('mtb_filters');
          if (saved) params = new URLSearchParams(JSON.parse(saved));
        } catch (e) {}
      }
      if (!params) return;
      params.forEach((v,k) => {
        const input = filterForm.querySelector(`[name="${k}"]`);
        if (input) input.value = v;
      });
    }

    restoreFiltersFromHash();

    // Keyboard shortcuts
    document.addEventListener('keydown', (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === '/') {
        if (searchInput) {
          searchInput.focus();
          searchInput.select();
          e.preventDefault();
        }
      } else if (e.key.toLowerCase() === 'f') {
        if (filtersDrawerToggle) filtersDrawerToggle.click();
        e.preventDefault();
      } else if (e.key.toLowerCase() === 'h') {
        if (heatToggle) heatToggle.click();
        e.preventDefault();
      } else if (e.key.toLowerCase() === 'l') {
        if (baseSelect && baseSelect.options.length > 1) {
          const idx = baseSelect.selectedIndex;
          const next = (idx + 1) % baseSelect.options.length;
          baseSelect.selectedIndex = next;
          baseSelect.dispatchEvent(new Event('change'));
          e.preventDefault();
        }
      } else if (e.key === 'Escape') {
        if (mobileDrawer) mobileDrawer.classList.remove('is-open');
        if (map) map.closePopup();
      }
    });

    async function fetchMapData() {
      if (!isLoading) { isLoading = true; showSkeleton(); }
      if (!data.endpoint) return {};
      const key = buildQuery();
      const cached = payloadCache.get(key);
      const now = Date.now();
      if (cached && (now - cached.ts) < 60000) {
        isLoading = false;
        clearSkeleton();
        return cached.payload;
      }
      try {
        const res = await fetch(data.endpoint + key);
        const json = await res.json();
        const payload = json || {};
        payloadCache.set(key, { ts: now, payload });
        setStatus(`Loaded ${payload.routes ? payload.routes.length : 0} routes`, 'ok');
        return payload;
      } catch (err) {
        setStatus('Error loading map data', 'error');
        return { routes: [], markers: [], posts: [] };
      } finally {
        isLoading = false;
        clearSkeleton();
      }
    }

    async function renderData(payload) {
      lastPayload = payload;
      layerState.routes.clearLayers();
      routePolys.clear();
      if (layerState.clusters) {
        map.removeLayer(layerState.clusters);
        layerState.clusters = null;
      }
      if (layerState.routeMarkers && layerState.routeMarkers.clearLayers) {
        layerState.routeMarkers.clearLayers();
      }

      const markerItems = Array.isArray(payload.markers) ? payload.markers : [];
      const postItems = Array.isArray(payload.posts) ? payload.posts : [];
      const layersSelected = (data.currentFilters && data.currentFilters.layer) ? data.currentFilters.layer : ['routes', 'markers', 'posts'];
      const allowMarkers = layersSelected.includes('markers') || layersSelected.includes('markers[]');
      const allowRoutes = layersSelected.includes('routes') || layersSelected.includes('routes[]');
      const allowPosts = layersSelected.includes('posts') || layersSelected.includes('posts[]');
      const heatmapMode = layersSelected.includes('heatmap');
      const includeHeatmap = !!(data.currentFilters && ((data.currentFilters.include_heatmap && data.currentFilters.include_heatmap.length) || data.currentFilters.include_heatmap === '1'));

      // Split route-tied markers to lazy load on selection
      const routeMarkersMap = new Map();
      const freeMarkers = [];
      markerItems.forEach(m => {
        const rid = parseInt(m.route_id || m.routeId || 0, 10);
        if (rid) {
          if (!routeMarkersMap.has(rid)) routeMarkersMap.set(rid, []);
          routeMarkersMap.get(rid).push(m);
        } else {
          freeMarkers.push(m);
        }
      });
      // Filtered routes (exclude heatmap-only unless requested)
      const routes = (Array.isArray(payload.routes) ? payload.routes : []).filter(r => {
        const showMain = (r.show_on_main_map !== false && r.show_on_main_map !== 0);
        const isHeatmapOnly = !!r.heatmap_only;
        if (!showMain && !includeHeatmap) return false;
        if (isHeatmapOnly && !includeHeatmap) return false;
        return true;
      });
      // Route centroids for clustering (skip heatmap-only)
      const routeCentroids = routes
        .filter(r => !r.heatmap_only)
        .map(r => {
          if (!r.coords || !r.coords.length) return null;
          const bounds = L.latLngBounds(r.coords);
          const c = bounds.getCenter();
          return { lat: c.lat, lng: c.lng, type: 'route-centroid', route_id: r.id, title: r.title || 'Route' };
        })
        .filter(Boolean);

      if (markerItems.length && window.MTBMapMarkers) {
        let clusterLayer = null;
        if (allowMarkers && window.MTBMapClusters && L.markerClusterGroup) {
          clusterLayer = MTBMapClusters.createClusterLayer({
            radius: (data.clusterRadius || 45),
            disableAtZoom: data.clusterDisableZoom || 12,
            dynamicRadius: (z) => Math.max(26, (data.clusterRadius || 55) - Math.max(0, (z - 5) * 2.5)),
            map,
          });
          if (clusterLayer) clusterLayer.addTo(map);
          layerState.clusters = clusterLayer;
        }
        const bundle = [];
        if (allowMarkers) bundle.push(...freeMarkers);
        if (allowPosts) bundle.push(...postItems);
        if (allowRoutes && routeCentroids.length) bundle.push(...routeCentroids);
        if (bundle.length) {
          MTBMapMarkers.addMarkers(map, bundle, clusterLayer || layerState.markers);
        }
      }
      lastMarkers = markerItems;

      const heatmapPoints = [];
      const polys = [];
      const pointBounds = [];
      if (allowMarkers) {
        markerItems.forEach(m => {
          if (m.lat && m.lng) pointBounds.push([parseFloat(m.lat), parseFloat(m.lng)]);
        });
      }
      if (allowPosts) {
        postItems.forEach(p => {
          if (p.lat && p.lng) pointBounds.push([parseFloat(p.lat), parseFloat(p.lng)]);
        });
      }
      if (heatmapMode && heatmapPoints.length && window.L && L.heatLayer) {
        const heat = L.heatLayer(heatmapPoints, { radius: data.heatRadius || 25, blur: 20, maxZoom: 12, gradient: { 0.2: '#00E5FF', 0.5: '#FACC15', 0.8: '#F97316' } });
        heat.addTo(layerState.routes);
      }
      if (allowRoutes) {
        routes.forEach(route => {
          if (!route.coords || !route.coords.length) return;
          const simplified = route.preview_coords || route.coords;
          const routeCoords = simplified;
      const routeColor = colorForRoute(route);
          if (route.heatmap_only && heatmapMode) {
            if (route.coords) { route.coords.forEach(pt => { if (Array.isArray(pt) && pt.length===2) heatmapPoints.push([pt[0],pt[1]]); }); }
            return;
          }
          const polyStyle = heatmapMode ? {
            color: routeColor,
            weight: 1.8,
            opacity: 0.45,
            smoothFactor: 1.2,
            className: 'mtb-route-line',
          } : {
            color: routeColor,
            weight: window.innerWidth < 900 ? 2 : 3,
            opacity: 0.95,
            smoothFactor: 1.2,
            className: 'mtb-route-line',
          };
          const poly = L.polyline(routeCoords, polyStyle).addTo(layerState.routes);
          poly.defaultStyle = polyStyle;
          routePolys.set(route.id, poly);
          polys.push(poly);

          function buildPopup() {
            const dist = route.distance_km ? `${route.distance_km.toFixed(1)} km` : '—';
            const gain = route.elevation_gain_m ? `+${route.elevation_gain_m.toFixed(0)} m` : '—';
            const time = route.moving_time ? `${(route.moving_time/3600).toFixed(1)} h` : '—';
            const photo = route.thumb_url || route.photo || '';
            return `
              <div class="mtb-popup">
                ${photo ? `<div class="mtb-popup-thumb" style="background-image:url('${photo}')"></div>` : ''}
                <div class="mtb-popup__title">${route.title || 'Route'}</div>
                <div class="mtb-popup__stats">${[route.activity || '', dist, gain, time].filter(Boolean).join(' • ')}</div>
                <button class="mtb-btn-popup" data-popup-route="${route.id}">View Full Details</button>
              </div>`;
          }
          poly.bindPopup(buildPopup(), {
            className: 'mtb-popup-glass',
            autoPan: true,
            autoPanPadding: [120, 120],
            maxWidth: 320,
            closeButton: true,
          });
          // Hover tooltip disabled to avoid double popups
          function nearestIdx(latlng) {
            let closest = 0;
            let best = Number.POSITIVE_INFINITY;
            routeCoords.forEach((pt, idx) => {
              const d = map.distance(latlng, pt);
              if (d < best) {
                best = d;
                closest = idx;
              }
            });
            return closest;
          }

          poly.on('click', (evt) => {
            if (window.MTBMapEngine && MTBMapEngine.bus) {
              MTBMapEngine.bus.emit('route:selected', route);
            }
            // lazy-load route markers
            if (layerState.routeMarkers && layerState.routeMarkers.clearLayers) {
              layerState.routeMarkers.clearLayers();
              const rm = routeMarkersMap.get(route.id);
              if (rm && rm.length && window.MTBMapMarkers) {
                MTBMapMarkers.addMarkers(map, rm, layerState.routeMarkers);
              }
            }
            if (route.full_coords && route.full_coords.length && poly) {
              poly.setLatLngs(route.full_coords);
              poly.fullLoaded = true;
            } else if (!poly.fullLoaded && route.coords && route.coords.length && route.coords.length > (route.preview_coords ? route.preview_coords.length : 0) * 2) {
              poly.setLatLngs(route.coords);
              poly.fullLoaded = true;
            }
            const center = poly.getCenter ? poly.getCenter() : (evt?.latlng || route.coords[0]);
            try {
              map.flyTo(center, Math.max(map.getZoom(), 11), { duration: flyToMs / 1000 });
            } catch (e) {}
            selectedRoute = route;
            renderElevationSummary(route);
            if (listEl) {
              listEl.querySelectorAll('[data-route-id]').forEach(card => card.classList.toggle('is-active', parseInt(card.dataset.routeId, 10) === route.id));
            }
            if (poly.defaultStyle) {
              const bump = (poly.defaultStyle.weight || 2.5) + 1;
            const gradId = `mtb-grad-${route.id}`;
            ensureGradient(map, gradId, routeColor);
            poly.setStyle(Object.assign({}, poly.defaultStyle, { weight: bump, opacity: 1, className: 'mtb-route-line mtb-route-line--selected', color: `url(#${gradId})` }));
            // clear selection on others
            routePolys.forEach((p, pid) => {
                if (pid !== route.id && p.defaultStyle) {
                  const rObj = routes.find(r => r.id === pid);
                  p.setStyle(Object.assign({}, p.defaultStyle, { className: 'mtb-route-line', color: p.defaultStyle.color || colorForRoute(rObj || {}) }));
                }
            });
          }
            renderRouteDetail(route, payload);
            ensureElevationVisible();
            openRoutePopup(route, center);
            map.once('moveend', () => openRoutePopup(route, center));
          });
          // Hover interactions disabled to prevent flicker/double UI
        });
      }

      if (polys.length) {
        map.fitBounds(L.featureGroup(polys).getBounds(), { padding: [24, 24] });
      } else if (pointBounds.length) {
        map.fitBounds(L.latLngBounds(pointBounds), { padding: [24, 24] });
      }

      const countEl = shell.querySelector('[data-route-count]');
      if (countEl) {
        const total = Array.isArray(payload.routes) ? payload.routes.length : routes.length;
        countEl.textContent = `${routes.length}/${total || routes.length} routes`;
      }

      if (listEl) {
        const hasPosts = allowPosts && postItems.length;
        const hasRoutes = allowRoutes && routes.length;
        if (!hasPosts && !hasRoutes) {
          listEl.innerHTML = '<div class="mtb-panel-map-sidebar__empty">No items.</div>';
        } else {
          let items = [];
          if (hasPosts) {
            items = postItems.map(p => {
              const link = p.url ? `<a class="mtb-card-link" href="${p.url}" target="_blank" rel="noopener">Open post</a>` : '';
              return `<div class="mtb-card-route" data-post-id="${p.id}"><div class="mtb-popup__title">${p.title || 'Post'}</div><div class="mtb-popup__stats">Post</div>${link}</div>`;
            });
          }
          if (hasRoutes) {
            items = items.concat(routes.map(r => {
              const distance = typeof r.distance_km === 'number' ? distLabel(r.distance_km) : '';
              const activity = r.activity || '';
              return `<div class="mtb-card-route" data-route-id="${r.id}"><div class="mtb-popup__title">${r.title}</div><div class="mtb-popup__stats">${[activity, distance].filter(x => x && x !== '—').join(' • ')}</div></div>`;
            }));
          }
          // insert ad card placeholder every 8 items (mobile-friendly)
          const withAds = [];
          items.forEach((item, idx) => {
            withAds.push(item);
            if ((idx + 1) % 8 === 0) {
              withAds.push('<div class="mtb-ad-card">Ad slot</div>');
            }
          });
          if (withAds.length === items.length && items.length > 8) {
            withAds.push('<div class="mtb-ad-card">Ad slot</div>');
          }
          listEl.innerHTML = items.join('');
          listEl.querySelectorAll('[data-route-id]').forEach(card => {
            const rid = parseInt(card.dataset.routeId, 10);
            card.addEventListener('click', () => {
              const poly = routePolys.get(rid);
              if (poly) {
                map.fitBounds(poly.getBounds(), { padding: [18, 18] });
                const bump = (poly.defaultStyle?.weight || 2.5) + 1;
                poly.setStyle(Object.assign({}, poly.defaultStyle, { weight: bump, opacity: 1 }));
                try {
                  map.flyTo(poly.getCenter ? poly.getCenter() : poly.getLatLngs()[0], Math.max(map.getZoom(), 11), { duration: flyToMs / 1000 });
                } catch (e) {}
              }
              listEl.querySelectorAll('[data-route-id]').forEach(c => c.classList.toggle('is-active', parseInt(c.dataset.routeId, 10) === rid));
              const routeObj = routes.find(rt => rt.id === rid);
              if (routeObj) {
                renderElevationSummary(routeObj);
                renderRouteDetail(routeObj, payload);
              }
            });
            card.addEventListener('mouseenter', () => {
              const poly = routePolys.get(rid);
              if (poly && poly.defaultStyle) {
                const bump = (poly.defaultStyle.weight || 2.5) + 0.5;
                poly.setStyle(Object.assign({}, poly.defaultStyle, { weight: bump, opacity: 1 }));
              }
            });
            card.addEventListener('mouseleave', () => {
              const poly = routePolys.get(rid);
              if (poly && poly.defaultStyle) poly.setStyle(poly.defaultStyle);
            });
          });
        }
      }

      const totalMarkers = allowMarkers ? markerItems.length : 0;
      const totalPosts = allowPosts ? postItems.length : 0;
      const summary = `Routes: ${routes.length} • Markers: ${totalMarkers} • Posts: ${totalPosts}`;
      setStatus(summary, 'info');
      if (elevEl && routes.length) {
        renderElevationSummary(routes[0]);
        renderRouteDetail(routes[0], payload);
      }
    }

    let pendingFetch = null;
    let lastFetchTs = 0;
    async function refreshData(reason) {
      const now = Date.now();
      if (pendingFetch && now - lastFetchTs < 200) {
        return;
      }
      lastFetchTs = now;
      setStatus(reason || 'Updating…', 'info');
      pendingFetch = fetchMapData().then(payload => renderData(payload)).finally(() => {
        setStatus('Ready');
        pendingFetch = null;
      });
      return pendingFetch;
    }

    const debouncedViewportRefresh = (() => {
      let t = null;
      return (reason) => {
        if (t) clearTimeout(t);
        t = setTimeout(() => refreshData(reason || 'Viewport…'), 280);
      };
    })();

    (async function initLayers() {
      if (!data.currentFilters || !Object.keys(data.currentFilters).length) {
        syncFiltersFromForm();
      }
      await refreshData('Loading…');
      MTBMapEngine.bus.emit('status', 'Map initialized');

      if (window.MTBMapEngine && MTBMapEngine.bus) {
        MTBMapEngine.bus.on('filters:changed', async (filters) => {
          data.currentFilters = filters;
          await refreshData('Filtering…');
        });
        MTBMapEngine.bus.on('ui:action', (action) => {
          if (action === 'reset') {
            map.setView(defaultView.center, defaultView.zoom);
            refreshData('Reset');
          } else if (action === 'fit-data' && lastPayload) {
            renderData(lastPayload);
          }
        });
      }

      // lazy reload on map move/zoom
      map.on('moveend', () => debouncedViewportRefresh('Viewport…'));
    })();
  });
})();
