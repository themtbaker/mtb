/**
 * Elevation panel scaffold: manages hover sync events.
 */
(function () {
  let lastProfile = [];

  function setProfile(profile = []) {
    lastProfile = profile;
  }

  function handleHover(ratio) {
    if (!lastProfile.length) return;
    const idx = Math.min(lastProfile.length - 1, Math.floor(ratio * lastProfile.length));
    const point = lastProfile[idx];
    if (window.MTBMapEngine && MTBMapEngine.bus) {
      MTBMapEngine.bus.emit('elevation:hover', { idx, point });
    }
  }

  window.MTBMapElevation = {
    setProfile,
    handleHover,
  };
})();
