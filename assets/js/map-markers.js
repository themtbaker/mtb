/**
 * Marker scaffold (POI/photo/route markers).
 * Real data + interactions wired in later chunks.
 */
(function () {
  function createIcon(opts = {}) {
    const isPhoto = opts.type === 'photo';
    const baseClass = isPhoto ? 'mtb-marker-photo' : 'mtb-marker-poi';
    const defaultColor = isPhoto ? '#FACC15' : '#F97316';
    const color = opts.color || defaultColor;
    const glyph = opts.icon || (isPhoto ? '◎' : '✚');
    const thumb = opts.thumb;
    const iconHtml = isPhoto
      ? `<div class="${baseClass}"><div class="glass"></div><div class="thumb" style="${thumb ? `background-image:url('${thumb}')` : ''}"></div></div>`
      : `<div class="${baseClass}"><div class="glass"></div><div class="glyph" style="color:${color}">${glyph}</div></div>`;
    return L.divIcon({
      className: baseClass + (opts.className ? ' ' + opts.className : ''),
      html: iconHtml,
      iconSize: opts.size || [30, 30],
      iconAnchor: opts.anchor || [15, 15],
    });
  }

  function buildPopup(item) {
    const isPhoto = (item.type || '').toLowerCase() === 'photo';
    const title = item.title || (isPhoto ? 'Photo' : 'POI');
    const desc = item.description || item.excerpt || '';
    const thumb = item.thumb || item.photo || '';
    const link = item.url || item.post_url || item.postUrl || '';
    const sidebarAction = `<button class="mtb-btn-popup" data-popup-marker="${item.id || ''}">Open details</button>`;
    const navigateAction = item.lat && item.lng ? `<button class="mtb-btn-popup" data-nav-marker="${item.id || ''}">Zoom here</button>` : '';
    const zoomBtn = item.lat && item.lng ? `<button class="mtb-btn-popup" data-zoom-marker="${item.id || ''}">Center here</button>` : '';
    const poiIcon = item.icon || (isPhoto ? 'photo' : 'pin');
    if (isPhoto) {
      return `
        <div class="mtb-popup mtb-popup-photo">
          ${thumb ? `<div class="mtb-popup-thumb" style="background-image:url('${thumb}')"></div>` : ''}
          <div class="mtb-popup__title">${title}</div>
          ${desc ? `<div class="mtb-popup__excerpt">${desc}</div>` : ''}
          <div class="mtb-popup-actions">
            ${link ? `<a class="mtb-btn-popup" href="${link}" target="_blank" rel="noopener">View post</a>` : ''}
            <button class="mtb-btn-popup" data-gallery="${thumb || link}">Open gallery</button>
            ${sidebarAction}
          </div>
        </div>`;
    }
    return `
      <div class="mtb-popup mtb-popup-poi">
        <div class="mtb-popup__title"><span class="mtb-popup-icon">${poiIcon}</span> ${title}</div>
        ${desc ? `<div class="mtb-popup__excerpt">${desc}</div>` : ''}
        <div class="mtb-popup-actions">
          ${sidebarAction}
          ${navigateAction}
          ${zoomBtn}
          ${link ? `<a class="mtb-btn-popup" href="${link}" target="_blank" rel="noopener">See details</a>` : ''}
        </div>
      </div>`;
  }

  function openLightbox(srcs) {
    if (!srcs) return;
    const list = Array.isArray(srcs) ? srcs.filter(Boolean) : [srcs];
    if (!list.length) return;
    let idx = 0;
    let lb = document.querySelector('.mtb-lightbox');
    if (!lb) {
      lb = document.createElement('div');
      lb.className = 'mtb-lightbox';
      lb.innerHTML = `<div class="mtb-lightbox__backdrop"></div><div class="mtb-lightbox__content"><button class="mtb-lightbox__close" aria-label="Close">×</button><img alt="photo"/><div class="mtb-lightbox__controls"><button data-prev>‹</button><button data-next>›</button></div></div>`;
      document.body.appendChild(lb);
      lb.addEventListener('click', (e) => {
        if (e.target.classList.contains('mtb-lightbox__backdrop') || e.target.classList.contains('mtb-lightbox__close')) {
          lb.classList.remove('is-open');
        }
      });
      lb.querySelector('[data-prev]').addEventListener('click', (e) => { e.stopPropagation(); idx = (idx - 1 + list.length) % list.length; renderImg(); });
      lb.querySelector('[data-next]').addEventListener('click', (e) => { e.stopPropagation(); idx = (idx + 1) % list.length; renderImg(); });
    }
    const img = lb.querySelector('img');
    function renderImg() {
      if (img) img.src = list[idx];
    }
    renderImg();
    lb.classList.add('is-open');
  }

  function addMarkers(map, items, clusterLayer) {
    if (!map || !items || !items.length) return [];
    const layer = clusterLayer || L.layerGroup();
    items.forEach(item => {
      const isPhoto = (item.type || '').toLowerCase() === 'photo';
      const marker = L.marker([item.lat, item.lng], { icon: createIcon({ color: item.color, type: item.type, thumb: item.thumb || item.photo, icon: item.icon }) });
      marker.bindPopup(buildPopup(item), { autoPan: true, closeButton: true, autoClose: true, closeOnClick: true });
      marker.on('click', () => {
        if (window.MTBMapEngine && MTBMapEngine.bus) MTBMapEngine.bus.emit('marker:selected', item);
        if (isPhoto && (item.thumb || item.photo || item.photos)) {
          openLightbox(item.photos || item.thumb || item.photo);
        } else if (item.url || item.post_url) {
          window.open(item.url || item.post_url, '_blank');
        }
        try {
          map.flyTo([item.lat, item.lng], Math.max(map.getZoom(), 12), { duration: 0.5 });
        } catch (e) {}
      });
      marker.on('popupopen', (evt) => {
        const el = evt?.popup?.getElement?.();
        if (!el) return;
        const galleryBtn = el.querySelector('[data-gallery]');
        if (galleryBtn) {
          galleryBtn.addEventListener('click', () => {
            const src = galleryBtn.dataset.gallery || item.thumb || item.photo;
            if (src) openLightbox(src);
          });
        }
        const sidebarBtn = el.querySelector('[data-popup-marker]');
        if (sidebarBtn && window.MTBMapEngine && MTBMapEngine.bus) {
          sidebarBtn.addEventListener('click', () => {
            MTBMapEngine.bus.emit('marker:selected', item);
            if (item.route_id || item.routeId) {
              MTBMapEngine.bus.emit('route:selected', { id: item.route_id || item.routeId });
            }
          });
        }
        const navBtn = el.querySelector('[data-nav-marker]');
        if (navBtn) {
          navBtn.addEventListener('click', () => {
            if (item.lat && item.lng) {
              map.panTo([item.lat, item.lng]);
            }
          });
        }
        const zoomBtn = el.querySelector('[data-zoom-marker]');
        if (zoomBtn) {
          zoomBtn.addEventListener('click', () => {
            if (item.lat && item.lng) {
              map.flyTo([item.lat, item.lng], Math.max(map.getZoom(), 12), { duration: 0.45 });
            }
          });
        }
      });
      marker.on('mouseover', () => {
        const iconEl = marker.getElement();
        if (iconEl) iconEl.classList.add('mtb-marker-active');
      });
      marker.on('mouseout', () => {
        const iconEl = marker.getElement();
        if (iconEl) iconEl.classList.remove('mtb-marker-active');
      });
      layer.addLayer(marker);
    });
    if (!clusterLayer) layer.addTo(map);
    return layer;
  }

  window.MTBMapMarkers = {
    addMarkers,
    createIcon,
  };
})();
