/**
 * Markers admin compact table + drawer.
 */
(function () {
  const data = window.omtbMarkersData || { markers: [] };
  let markers = data.markers || [];

  function findMarker(id) {
    return markers.find(m => String(m.id) === String(id));
  }

  function renderDrawer(marker) {
    const drawer = document.getElementById('mtb-marker-drawer');
    if (!drawer) return;
    if (!marker) {
      drawer.innerHTML = '<div class="mtb-panel-map-sidebar__empty">Select a marker to view details.</div>';
      return;
    }
    const routes = window.omtbMarkersData?.routes || [];
    const posts = window.omtbMarkersData?.posts || [];
    drawer.innerHTML = `
      <div class="mtb-map-sidebar__section">
        <div class="mtb-map-sidebar__header">
          <div>
            <div class="mtb-popup__title">${marker.title || 'Marker'}</div>
            <div class="mtb-popup__stats">${marker.type || ''} · ${marker.lat}, ${marker.lng}</div>
          </div>
          <span class="mtb-pill metric">${marker.route_title || 'No route'}</span>
        </div>
        <div class="mtb-map-sidebar__section">
          ${marker.post_title ? `<div class="mtb-pill metric">Post: <a href="${marker.post_url}" target="_blank">${marker.post_title}</a></div>` : '<div class="mtb-pill metric">No post linked</div>'}
        </div>
        <div class="mtb-map-sidebar__section">
          <label>Type
            <select data-marker-type>
              <option value="poi" ${marker.type === 'poi' ? 'selected' : ''}>POI</option>
              <option value="photo" ${marker.type === 'photo' ? 'selected' : ''}>Photo</option>
            </select>
          </label>
          <label>Route
            <select data-marker-route>
              <option value="">None</option>
              ${routes.map(r=>`<option value="${r.id}" ${String(marker.route_id||'')===String(r.id)?'selected':''}>${r.name||('Route #'+r.id)}</option>`).join('')}
            </select>
          </label>
          <label>Post
            <select data-marker-post>
              <option value="">None</option>
              ${posts.map(p=>`<option value="${p.id}" ${String(marker.post_id||'')===String(p.id)?'selected':''}>${p.title||('Post #'+p.id)}</option>`).join('')}
            </select>
          </label>
        </div>
        <div class="mtb-map-sidebar__section">
          <label class="mtb-pill metric"><input type="checkbox" data-visible ${marker.visible ? 'checked' : ''}> Visible</label>
          <label class="mtb-pill metric"><input type="checkbox" data-hidden ${!marker.visible ? 'checked' : ''}> Hidden</label>
        </div>
        <div class="mtb-map-sidebar__section">
          <button class="mtb-btn mtb-btn-primary" type="button" data-save-marker="${marker.id}">Save</button>
        </div>
        <div class="mtb-map-sidebar__section">
          <div id="mtb-marker-minimap" style="height:180px;border:1px solid rgba(255,255,255,0.1);border-radius:10px;overflow:hidden;"></div>
        </div>
      </div>`;

    const visCb = drawer.querySelector('[data-visible]');
    if (visCb) {
      visCb.addEventListener('change', () => {
        marker.visible = visCb.checked;
      });
    }
    const saveBtn = drawer.querySelector('[data-save-marker]');
    if (saveBtn) {
      saveBtn.addEventListener('click', async () => {
        const routeSel = drawer.querySelector('[data-marker-route]');
        const postSel = drawer.querySelector('[data-marker-post]');
        const typeSel = drawer.querySelector('[data-marker-type]');
        marker.route_id = routeSel ? parseInt(routeSel.value || '0', 10) || 0 : 0;
        marker.post_id = postSel ? parseInt(postSel.value || '0', 10) || 0 : 0;
        marker.type = typeSel ? typeSel.value : marker.type;
        await saveMarker(marker.id, { visible: marker.visible, route_id: marker.route_id, post_id: marker.post_id, type: marker.type });
      });
    }

    // minimap
    const mmEl = drawer.querySelector('#mtb-marker-minimap');
    if (mmEl && typeof L !== 'undefined' && marker.lat && marker.lng) {
      if (mmEl._mm) mmEl._mm.remove();
      const mm = L.map(mmEl, { zoomControl: false, attributionControl: false }).setView([parseFloat(marker.lat), parseFloat(marker.lng)], 12);
      mmEl._mm = mm;
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(mm);
      L.marker([parseFloat(marker.lat), parseFloat(marker.lng)]).addTo(mm);
    }
  }

  async function saveMarker(id, fields) {
    if (!window.omtbMarkersData || !window.omtbMarkersData.endpoint) return;
    try {
      await fetch(window.omtbMarkersData.endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': window.omtbMarkersData.nonce || '',
        },
        body: JSON.stringify({ id, fields }),
      });
    } catch (e) {
      console.warn('Marker save failed', e);
    }
  }

  function inlineBind(row, marker) {
    row.querySelectorAll('[data-inline]').forEach(el => {
      const field = el.getAttribute('data-inline');
      el.addEventListener('change', async () => {
        const val = el.value;
        if (field === 'route_id') marker.route_id = parseInt(val || '0', 10) || 0;
        if (field === 'post_id') marker.post_id = parseInt(val || '0', 10) || 0;
        if (field === 'type') marker.type = val;
        if (field === 'title') marker.title = val;
        await saveMarker(marker.id, {
          route_id: marker.route_id,
          post_id: marker.post_id,
          type: marker.type,
          title: marker.title,
        });
      });
    });
  }

  function bindRows() {
    document.querySelectorAll('[data-marker-id]').forEach(row => {
      row.addEventListener('click', () => {
        document.querySelectorAll('[data-marker-id]').forEach(r => r.classList.remove('is-selected'));
        row.classList.add('is-selected');
        const marker = findMarker(row.getAttribute('data-marker-id'));
        renderDrawer(marker);
      });
      const m = findMarker(row.getAttribute('data-marker-id'));
      if (m) inlineBind(row, m);
    });

    const bulkShow = document.getElementById('mtb-marker-show');
    const bulkHide = document.getElementById('mtb-marker-hide');
    function selected() {
      return Array.from(document.querySelectorAll('[data-marker-id].is-selected')).map(r => r.getAttribute('data-marker-id'));
    }
    if (bulkShow) {
      bulkShow.addEventListener('click', async () => {
        for (const id of selected()) {
          await saveMarker(id, { visible: true });
        }
      });
    }
    if (bulkHide) {
      bulkHide.addEventListener('click', async () => {
        for (const id of selected()) {
          await saveMarker(id, { visible: false });
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    bindRows();
    renderDrawer(null);
  });
})();
