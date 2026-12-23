// Andon élő tábla: 30 másodpercenkénti frissítés, de nem űrlapkitöltés közben.
(function () {
  var form = document.getElementById('andonForm');
  var dirty = false;
  if (form) {
    form.addEventListener('change', function () { dirty = true; });
  }
  setInterval(function () {
    if (!dirty && !document.hidden) {
      window.location.reload();
    }
  }, 30000);
})();
