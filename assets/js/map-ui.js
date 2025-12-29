/**
 * Map UI scaffold for sidebar/drawer + tool rail events.
 * Real DOM integration will follow when wiring map pages.
 */
(function () {
  function toggleDrawer(open) {
    const drawer = document.querySelector('.mtb-panel-drawer');
    if (!drawer) return;
    drawer.classList.toggle('is-open', !!open);
  }

  function setActiveTab(tab) {
    document.querySelectorAll('[data-mtb-tab]').forEach(el => {
      el.classList.toggle('active', el.dataset.mtbTab === tab);
    });
  }

  function bindRail() {
    document.querySelectorAll('[data-mtb-action]').forEach(btn => {
      btn.addEventListener('click', () => {
        const action = btn.dataset.mtbAction;
        if (window.MTBMapEngine && MTBMapEngine.bus) {
          MTBMapEngine.bus.emit('ui:action', action);
        }
      });
    });
  }

  function bindFilters() {
    const filterForm = document.querySelector('[data-mtb-filters]');
    if (!filterForm) return;
    filterForm.addEventListener('change', () => {
      const formData = new FormData(filterForm);
      const filters = {};
      formData.forEach((val, key) => {
        if (!filters[key]) filters[key] = [];
        filters[key].push(val);
      });
      if (window.MTBMapEngine && MTBMapEngine.bus) {
        MTBMapEngine.bus.emit('filters:changed', filters);
      }
    });
    filterForm.addEventListener('input', () => {
      const formData = new FormData(filterForm);
      const filters = {};
      formData.forEach((val, key) => {
        if (!filters[key]) filters[key] = [];
        filters[key].push(val);
      });
      if (window.MTBMapEngine && MTBMapEngine.bus) {
        MTBMapEngine.bus.emit('filters:changed', filters);
      }
    });
  }

  window.MTBMapUI = {
    toggleDrawer,
    setActiveTab,
    bindRail,
    bindFilters,
  };
})();
