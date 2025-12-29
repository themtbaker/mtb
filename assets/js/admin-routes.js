/**
 * Minimal routes table interactions: row select + detail drawer.
 */
(function () {
  const data = window.omtbRoutesData || { routes: [] };
  const routes = data.routes || [];

  function findRoute(id) {
    return routes.find(r => String(r.id) === String(id));
  }

  function selectedIds() {
    return Array.from(document.querySelectorAll('.mtb-table tbody tr.is-selected')).map(r => r.getAttribute('data-route-id'));
  }

  function updateSelectionCount() {
    const countEl = document.getElementById('mtb-selection-count');
    if (!countEl) return;
    const count = selectedIds().length;
    countEl.textContent = `${count} selected`;
  }

  function renderMiniMap(route) {
    const mapEl = document.getElementById('mtb-route-minimap');
    if (!mapEl || typeof L === 'undefined' || !route || !route.coords || !route.coords.length) return;
    // Destroy previous map if any
    if (mapEl._mtbMiniMap) {
      mapEl._mtbMiniMap.remove();
    }
    const mm = L.map(mapEl, { zoomControl: false, attributionControl: false });
    mapEl._mtbMiniMap = mm;
    L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', { maxZoom: 17 }).addTo(mm);
    const line = L.polyline(route.coords, {
      color: route.color || '#00E5FF',
      weight: 3,
      opacity: 0.9,
      smoothFactor: 1.3,
    }).addTo(mm);
    mm.fitBounds(line.getBounds(), { padding: [10, 10] });
  }

  function renderDrawer(route) {
    const drawer = document.getElementById('mtb-route-drawer');
    if (!drawer) return;
    if (!route) {
      drawer.innerHTML = '<div class="mtb-panel-map-sidebar__empty">Select a route to view details.</div>';
      return;
    }
    const vis = route.visibility || { show_on_main_map: true, heatmap_only: false, hide_details: false };
    const stats = [
      route.distance_mi ? `${route.distance_mi} mi` : '—',
      route.gain_ft ? `+${route.gain_ft} ft` : '—',
      route.status || 'Status',
    ].join(' · ');
    const cats = window.omtbRoutesData && Array.isArray(window.omtbRoutesData.categories) ? window.omtbRoutesData.categories : [];
    const catOptions = cats.map(c => `<option value="${c.slug}" ${c.slug === route.activity_slug ? 'selected' : ''}>${c.label}</option>`).join('');

    drawer.innerHTML = `
      <div class="mtb-map-sidebar__section">
        <div class="mtb-map-sidebar__header">
          <div>
            <div class="mtb-popup__title">${route.title || 'Route'}</div>
            <div class="mtb-popup__stats">${stats}</div>
          </div>
          <select class="mtb-pill metric" data-activity-picker>
            ${catOptions || `<option value="${route.activity_slug || 'misc'}">${route.activity || 'Activity'}</option>`}
          </select>
        </div>
        <div class="mtb-map-sidebar__section">
          <div class="mtb-pill metric">${route.points || 0} pts</div>
          ${route.post_title ? `<div class="mtb-pill metric">Post: <a href="${route.post_url}" target="_blank">${route.post_title}</a></div>` : '<div class="mtb-pill metric">No post linked</div>'}
        </div>
        <div class="mtb-map-sidebar__section">
          <div class="mtb-card-route">
            <div id="mtb-route-minimap" class="mtb-card-route__map" style="height:140px;border:1px solid rgba(255,255,255,0.08);border-radius:12px;"></div>
          </div>
        </div>
        <div class="mtb-map-sidebar__section">
          <label class="mtb-pill metric"><input type="checkbox" data-visibility="show_on_main_map" ${vis.show_on_main_map ? 'checked' : ''}> Show on main map</label>
          <label class="mtb-pill metric"><input type="checkbox" data-visibility="heatmap_only" ${vis.heatmap_only ? 'checked' : ''}> Heatmap only</label>
          <label class="mtb-pill metric"><input type="checkbox" data-visibility="hide_details" ${vis.hide_details ? 'checked' : ''}> Hide details</label>
        </div>
        <div class="mtb-map-sidebar__section">
          <button class="mtb-btn mtb-btn-primary" type="button" data-save-route="${route.id}">Save</button>
          <button class="mtb-btn mtb-btn-secondary" type="button" data-open-map="${route.id}">Open in map</button>
        </div>
      </div>`;

    drawer.querySelectorAll('input[data-visibility]').forEach(cb => {
      cb.addEventListener('change', () => {
        const key = cb.getAttribute('data-visibility');
        route.visibility = route.visibility || {};
        route.visibility[key] = cb.checked;
      });
    });
    const activityPicker = drawer.querySelector('[data-activity-picker]');
    if (activityPicker) {
      activityPicker.addEventListener('change', () => {
        route.activity_slug = activityPicker.value;
      });
    }
    renderMiniMap(route);
    const saveBtn = drawer.querySelector('[data-save-route]');
    if (saveBtn) {
      saveBtn.addEventListener('click', async () => {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving…';
        await saveInline(route.id, {
          title: route.title,
          distance_mi: route.distance_mi,
          gain_ft: route.gain_ft,
          status: route.status,
          visibility: route.visibility,
        });
        saveBtn.textContent = 'Saved';
        setTimeout(() => {
          saveBtn.textContent = 'Save';
          saveBtn.disabled = false;
        }, 800);
      });
    }
  }

  function bindRows() {
    document.querySelectorAll('[data-route-id]').forEach(row => {
      row.addEventListener('click', () => {
        const id = row.getAttribute('data-route-id');
        const route = findRoute(id);
        renderDrawer(route);
        document.querySelectorAll('.mtb-table tbody tr').forEach(r => r.classList.remove('is-selected'));
        row.classList.add('is-selected');
        updateSelectionCount();
      });
      const editableCells = row.querySelectorAll('[data-edit-field]');
      editableCells.forEach(cell => {
        if (cell.tagName === 'SELECT') {
          cell.addEventListener('change', () => {
            const field = cell.getAttribute('data-edit-field');
            const id = row.getAttribute('data-route-id');
            const route = findRoute(id);
            if (route) {
              route[field] = cell.value;
              saveInline(route.id, { [field]: route[field] });
            }
          });
        } else {
          cell.addEventListener('blur', () => {
            const field = cell.getAttribute('data-edit-field');
            const id = row.getAttribute('data-route-id');
            const route = findRoute(id);
            if (route) {
              route[field] = cell.textContent.trim();
              saveInline(route.id, { [field]: route[field] });
            }
          });
        }
      });
    });

    document.querySelectorAll('.mtb-table tbody tr').forEach(row => {
      row.addEventListener('click', () => {
        document.querySelectorAll('.mtb-table tbody tr').forEach(r => r.classList.remove('is-selected'));
        row.classList.add('is-selected');
        updateSelectionCount();
      });
    });

    const bulkMain = document.getElementById('mtb-bulk-mainmap');
    const bulkHeat = document.getElementById('mtb-bulk-heatmap');
    const bulkHide = document.getElementById('mtb-bulk-hide');
    const bulkActivity = document.getElementById('mtb-bulk-activity');
    const bulkActivityValue = document.getElementById('mtb-bulk-activity-value');
    [bulkMain, bulkHeat, bulkHide].forEach(btn => {
      if (!btn) return;
      btn.addEventListener('click', async () => {
        const ids = selectedIds();
        if (!ids.length) return;
        let fields = { visibility: {} };
        if (btn === bulkMain) {
          fields.visibility = { show_on_main_map: true, heatmap_only: false, hide_details: false };
        } else if (btn === bulkHeat) {
          fields.visibility = { show_on_main_map: false, heatmap_only: true, hide_details: false };
        } else if (btn === bulkHide) {
          fields.visibility = { show_on_main_map: false, heatmap_only: false, hide_details: true };
        }
        for (const id of ids) {
          await saveInline(id, fields);
        }
      });
    });
    if (bulkActivity && bulkActivityValue) {
      bulkActivity.addEventListener('click', async () => {
        const ids = selectedIds();
        const activity = bulkActivityValue.value;
        if (!ids.length || !activity) return;
        for (const id of ids) {
          await saveInline(id, { activity_slug: activity });
        }
      });
    }
    const bulkSelectAll = document.getElementById('mtb-select-all-compact');
    const bulkClear = document.getElementById('mtb-clear-compact');
    if (bulkSelectAll) {
      bulkSelectAll.addEventListener('click', () => {
        document.querySelectorAll('.mtb-table tbody tr').forEach(r => r.classList.add('is-selected'));
        updateSelectionCount();
      });
    }
    if (bulkClear) {
      bulkClear.addEventListener('click', () => {
        document.querySelectorAll('.mtb-table tbody tr').forEach(r => r.classList.remove('is-selected'));
        updateSelectionCount();
      });
    }
  }

  async function saveInline(id, fields) {
    if (!window.omtbRoutesData || !window.omtbRoutesData.endpoint) return;
    try {
      await fetch(window.omtbRoutesData.endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': (window.omtbRoutesData && window.omtbRoutesData.nonce) || '',
        },
        body: JSON.stringify({ id, fields }),
      });
    } catch (e) {
      console.warn('Inline save failed (stub)', e);
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    bindRows();
    renderDrawer(null);
    updateSelectionCount();
  });
})();
