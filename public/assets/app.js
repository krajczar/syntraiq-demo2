// Syntraiq Demo 2.0 — felületi viselkedés (szövegek a szerverről, kulcsokból)
(function () {
  var themeBtn = document.getElementById('themeBtn');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = next;
      localStorage.setItem('theme', next);
    });
  }
  var collapseBtn = document.getElementById('collapseBtn');
  if (collapseBtn) {
    collapseBtn.addEventListener('click', function () {
      var collapsed = document.documentElement.dataset.sidebar === 'collapsed';
      document.documentElement.dataset.sidebar = collapsed ? '' : 'collapsed';
      localStorage.setItem('sidebar', collapsed ? '' : 'collapsed');
    });
  }
  var menuBtn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
  }
  // Rendelés-összesítő élő frissítése (sablon a szerverről érkezik)
  var summary = document.getElementById('orderSummary');
  var qty = document.getElementById('qtyInput');
  var due = document.getElementById('dueInput');
  function updateSummary() {
    if (!summary || !qty || !due) return;
    summary.textContent = summary.dataset.template
      .replace('{qty}', qty.value || '0')
      .replace('{due}', due.value || '—');
  }
  if (qty && due) {
    qty.addEventListener('input', updateSummary);
    due.addEventListener('input', updateSummary);
    updateSummary();
  }
  // Toast a szerver által küldött üzenetből
  var notice = document.querySelector('[data-toast]');
  var toast = document.getElementById('toast');
  if (notice && toast) {
    toast.textContent = notice.dataset.toast;
    toast.classList.add('show');
    setTimeout(function () { toast.classList.remove('show'); }, 4000);
  }
})();
