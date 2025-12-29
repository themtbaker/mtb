/**
 * GPX loader/simplifier scaffold (MTB_SPEC performance rules).
 * Provides tiered loading hooks: bbox → simplified → full.
 * Real fetching/parsing will be wired in next chunk.
 */
(function () {
  const cache = new Map();
  const tiers = ['bbox', 'simplified', 'full'];

  function setCache(id, tier, data) {
    if (!cache.has(id)) cache.set(id, {});
    cache.get(id)[tier] = data;
  }

  function getCache(id, tier) {
    const entry = cache.get(id);
    return entry ? entry[tier] : null;
  }

  async function loadTier(id, tier, loader) {
    const cached = getCache(id, tier);
    if (cached) return cached;
    const data = await loader(id, tier);
    if (data) setCache(id, tier, data);
    return data;
  }

  window.MTBMapGPX = {
    loadBBox(id, loader) {
      return loadTier(id, 'bbox', loader);
    },
    loadSimplified(id, loader) {
      return loadTier(id, 'simplified', loader);
    },
    loadFull(id, loader) {
      return loadTier(id, 'full', loader);
    },
    clear(id) {
      if (id) cache.delete(id);
      else cache.clear();
    },
    tiers,
  };
})();
