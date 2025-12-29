/**
 * Cluster scaffold (MTB_SPEC 19/23).
 * Manages creation and styling of clusters; real data wiring later.
 */
(function () {
  const defaults = {
    small: '#e5e7eb',
    medium: '#fbbf24',
    large: '#34d399',
    gradient: 'linear-gradient(135deg, #00E5FF, #FACC15, #F97316)',
  };

  function makeClusterIcon(count) {
    const sizePx = count < 5 ? 32 : count < 20 ? 48 : 64;
    return L.divIcon({
      html: `<div class="mtb-cluster" style="width:${sizePx}px;height:${sizePx}px;"><span>${count}</span></div>`,
      className: '',
      iconSize: [sizePx, sizePx],
      iconAnchor: [sizePx / 2, sizePx / 2],
    });
  }

  function createClusterLayer(options = {}) {
    if (typeof L === 'undefined' || !L.markerClusterGroup) return null;
    const dynRadius = typeof options.dynamicRadius === 'function' ? options.dynamicRadius : null;
    const map = options.map || null;
    const baseRadius = options.radius || 35;
    const layer = L.markerClusterGroup({
      showCoverageOnHover: false,
      maxClusterRadius: (zoom) => {
        if (dynRadius) return dynRadius(zoom);
        const z = typeof zoom === 'number' ? zoom : (map && map.getZoom ? map.getZoom() : 10);
        return Math.max(22, baseRadius - Math.max(0, (z - 8) * 2));
      },
      spiderfyOnMaxZoom: true,
      spiderfyDistanceMultiplier: 1.1,
      iconCreateFunction: (cluster) => makeClusterIcon(cluster.getChildCount()),
      zoomToBoundsOnClick: true,
    });

    layer.on('clusterclick', (e) => {
      const count = e.layer.getChildCount();
      if (count > 20 || (map && map.getZoom && map.getZoom() >= map.getMaxZoom() - 1)) {
        e.layer.spiderfy();
      }
    });

    return layer;
  }

  window.MTBMapClusters = {
    createClusterLayer,
    makeClusterIcon,
    defaults,
  };
})();
