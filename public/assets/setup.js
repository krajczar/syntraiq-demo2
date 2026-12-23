// Beállítási segéd — mentés a böngésző helyi tárolójába (localStorage).
// Szövegek a szerverről, data-attribútumokból érkeznek (nyelvi fájlok).
(function () {
  var card = document.getElementById('savedCard');
  var form = document.getElementById('setupForm');
  if (!card || !form) return;
  var KEY = 'syntraiq-setup-saves';
  var list = document.getElementById('savedList');
  var msg = document.getElementById('savedMsg');
  var nameInput = document.getElementById('saveName');
  var FIELDS = ['material', 'shot_weight', 'part_weight', 'cavities',
    'runner_weight', 'wall', 'flow_length', 'screw', 'clamp',
    'projected_area', 'defect', 'severity'];

  function load() {
    try { return JSON.parse(localStorage.getItem(KEY)) || {}; }
    catch (e) { return {}; }
  }
  function store(data) { localStorage.setItem(KEY, JSON.stringify(data)); }
  function say(text) { msg.textContent = text; }

  function render() {
    var data = load();
    var names = Object.keys(data).sort();
    list.innerHTML = '';
    if (!names.length) {
      var li = document.createElement('li');
      li.className = 'muted';
      li.textContent = card.dataset.msgEmpty;
      list.appendChild(li);
      return;
    }
    names.forEach(function (name) {
      var li = document.createElement('li');
      var span = document.createElement('span');
      span.className = 'machine-name';
      span.textContent = name;
      var loadBtn = document.createElement('button');
      loadBtn.type = 'button';
      loadBtn.className = 'btn';
      loadBtn.textContent = card.dataset.labelLoad;
      loadBtn.addEventListener('click', function () { apply(data[name]); });
      var delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn ghost';
      delBtn.textContent = card.dataset.labelDelete;
      delBtn.addEventListener('click', function () {
        var current = load();
        delete current[name];
        store(current);
        render();
        say(card.dataset.msgDeleted);
      });
      li.appendChild(span);
      li.appendChild(loadBtn);
      li.appendChild(delBtn);
      list.appendChild(li);
    });
  }

  function collect() {
    var values = {};
    FIELDS.forEach(function (field) {
      var el = form.elements[field];
      if (el) values[field] = el.value;
    });
    return values;
  }
  function apply(values) {
    if (!values || typeof values !== 'object') return;
    FIELDS.forEach(function (field) {
      var el = form.elements[field];
      if (el && values[field] !== undefined) el.value = values[field];
    });
    say(card.dataset.msgLoaded);
  }

  document.getElementById('saveBtn').addEventListener('click', function () {
    var name = nameInput.value.trim();
    if (!name) { say(card.dataset.msgNameRequired); return; }
    var data = load();
    data[name] = collect();
    store(data);
    render();
    say(card.dataset.msgSaved);
  });

  document.getElementById('exportBtn').addEventListener('click', function () {
    var blob = new Blob([JSON.stringify(load(), null, 2)], { type: 'application/json' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'syntraiq-setup-saves.json';
    a.click();
    URL.revokeObjectURL(a.href);
  });

  document.getElementById('importFile').addEventListener('change', function (event) {
    var file = event.target.files[0];
    if (!file) return;
    file.text().then(function (text) {
      var parsed = JSON.parse(text);
      if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
        throw new Error('invalid');
      }
      var data = load();
      Object.keys(parsed).forEach(function (name) {
        if (parsed[name] && typeof parsed[name] === 'object') data[name] = parsed[name];
      });
      store(data);
      render();
      say(card.dataset.msgImported);
    }).catch(function () { say(card.dataset.msgImportError); });
    event.target.value = '';
  });

  var printBtn = document.getElementById('printBtn');
  if (printBtn) printBtn.addEventListener('click', function () { window.print(); });

  render();
})();
