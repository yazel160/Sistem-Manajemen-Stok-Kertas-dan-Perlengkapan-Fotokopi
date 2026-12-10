// Toggle lihat/sembunyikan password pada halaman login
(function () {
  var btn = document.getElementById('togglePassword');
  var inp = document.getElementById('password');
  if (!btn || !inp) return;
  btn.addEventListener('click', function () {
    var show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.classList.toggle('is-visible', show);
  });
})();

// Menampilkan sisa stok saat barang dipilih di form transaksi
(function () {
  var sel = document.getElementById('barang_id');
  var info = document.getElementById('stok-info');
  if (!sel || !info) return;

  function update() {
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.dataset.stok) { info.textContent = ''; return; }
    info.textContent = 'Stok saat ini: ' + opt.dataset.stok + ' ' + opt.dataset.satuan +
      ' (minimum ' + opt.dataset.min + ')';
  }
  sel.addEventListener('change', update);
  update();
})();

// Formulir bertanda data-sekali: tombol Simpan dimatikan setelah diklik supaya tidak terkirim dua kali.
document.querySelectorAll('form[data-sekali]').forEach(function (f) {
  f.addEventListener('submit', function () {
    setTimeout(function () {
      f.querySelectorAll('button[type=submit]').forEach(function (b) { b.disabled = true; });
    }, 0);
  });
});

// Animasi Count-Up angka statistik dari 0
(function () {
  var els = document.querySelectorAll('[data-count]');
  if (!els.length) return;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var fmt = new Intl.NumberFormat('id-ID');

  els.forEach(function (el) {
    var target = parseInt(el.getAttribute('data-count'), 10);
    if (isNaN(target)) return;
    if (reduce || target <= 0) {
      el.textContent = fmt.format(target);
      return;
    }
    var duration = 850;
    var start = null;
    function step(ts) {
      if (!start) start = ts;
      var progress = Math.min((ts - start) / duration, 1);
      var eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = fmt.format(Math.round(target * eased));
      if (progress < 1) {
        requestAnimationFrame(step);
      } else {
        el.textContent = fmt.format(target);
      }
    }
    el.textContent = '0';
    requestAnimationFrame(step);
  });
})();

// Animasi Progress Bar kategori dari 0% ke target%
(function () {
  var bars = document.querySelectorAll('[data-progress]');
  if (!bars.length) return;
  requestAnimationFrame(function () {
    setTimeout(function () {
      bars.forEach(function (bar) {
        var val = Math.max(0, Math.min(100, parseInt(bar.getAttribute('data-progress'), 10) || 0));
        bar.style.width = val + '%';
      });
    }, 140);
  });
})();

// Filter riwayat aktivitas (Semua / Masuk / Keluar) pada dashboard
(function () {
  var group = document.querySelector('[data-feed-filter]');
  var feed = document.getElementById('activityFeed');
  if (!group || !feed) return;
  var btns = Array.prototype.slice.call(group.querySelectorAll('button[data-filter]'));
  btns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      btns.forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      var f = btn.getAttribute('data-filter') || 'all';
      var shown = 0;
      feed.querySelectorAll('.feed-row[data-activity-type]').forEach(function (row) {
        var ok = f === 'all' || row.getAttribute('data-activity-type') === f;
        row.hidden = !ok;
        if (ok) shown++;
      });
      var empty = feed.querySelector('.feed-filter-empty');
      if (empty) empty.hidden = shown > 0;
    });
  });
})();

// Grafik batang Masuk vs Keluar (Chart.js, dengan cadangan SVG bila CDN tidak termuat)
(function () {
  var canvas = document.getElementById('stockChart');
  if (!canvas) return;
  var payload;
  try { payload = JSON.parse(canvas.getAttribute('data-chart') || ''); } catch (e) { return; }
  if (!payload) return;

  var COL_IN = '#166534', COL_OUT = '#C6F36B';
  var period = payload.default === 'bulanan' ? 'bulanan' : 'harian';
  var chart = null;
  var stage = canvas.parentElement;
  var toggles = document.querySelectorAll('[data-chart-period]');

  function setActive() {
    toggles.forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-chart-period') === period);
    });
  }

  function svgFallback() {
    var d = payload[period];
    var old = stage.querySelector('.svg-fallback-chart');
    if (old) old.remove();
    canvas.style.display = 'none';
    var W = 640, H = 230, padB = 26, padT = 10;
    var max = Math.max.apply(null, d.masuk.concat(d.keluar).concat([1]));
    var n = d.labels.length, slot = W / n, bw = Math.min(14, slot / 3.2);
    var s = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img" aria-label="Grafik batang stok masuk dan keluar">';
    for (var i = 0; i < n; i++) {
      var cx = slot * i + slot / 2;
      var hIn = (H - padB - padT) * d.masuk[i] / max;
      var hOut = (H - padB - padT) * d.keluar[i] / max;
      s += '<rect x="' + (cx - bw - 2) + '" y="' + (H - padB - hIn) + '" width="' + bw + '" height="' + Math.max(hIn, 2) + '" rx="' + (bw / 2) + '" fill="' + COL_IN + '"/>';
      s += '<rect x="' + (cx + 2) + '" y="' + (H - padB - hOut) + '" width="' + bw + '" height="' + Math.max(hOut, 2) + '" rx="' + (bw / 2) + '" fill="' + COL_OUT + '"/>';
      s += '<text x="' + cx + '" y="' + (H - 8) + '" text-anchor="middle" font-size="11" fill="#86948B">' + d.labels[i] + '</text>';
    }
    s += '</svg>';
    var wrap = document.createElement('div');
    wrap.className = 'svg-fallback-chart';
    wrap.style.height = '100%';
    wrap.innerHTML = s;
    stage.appendChild(wrap);
  }

  function render() {
    setActive();
    if (typeof window.Chart === 'undefined') { svgFallback(); return; }
    var d = payload[period];
    if (chart) {
      chart.data.labels = d.labels;
      chart.data.datasets[0].data = d.masuk;
      chart.data.datasets[1].data = d.keluar;
      chart.update();
      return;
    }
    Chart.defaults.font.family = '"Plus Jakarta Sans", sans-serif';
    chart = new Chart(canvas.getContext('2d'), {
      type: 'bar',
      data: {
        labels: d.labels,
        datasets: [
          { label: 'Masuk', data: d.masuk, backgroundColor: COL_IN, borderRadius: 999, borderSkipped: false, maxBarThickness: 14 },
          { label: 'Keluar', data: d.keluar, backgroundColor: COL_OUT, borderRadius: 999, borderSkipped: false, maxBarThickness: 14 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: '#14201A', padding: 10, cornerRadius: 10, boxPadding: 4,
            callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + c.parsed.y + ' unit'; } }
          }
        },
        scales: {
          x: { grid: { display: false }, border: { display: false }, ticks: { color: '#86948B', font: { size: 11 } } },
          y: { beginAtZero: true, border: { display: false }, grid: { color: '#ECEFEA' }, ticks: { color: '#86948B', font: { size: 11 }, precision: 0, maxTicksLimit: 5 } }
        }
      }
    });
  }

  toggles.forEach(function (b) {
    b.addEventListener('click', function () {
      period = b.getAttribute('data-chart-period') === 'bulanan' ? 'bulanan' : 'harian';
      render();
    });
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', render);
  } else {
    render();
  }
  // Chart.js dimuat dengan "defer"; jika belum siap saat render pertama, coba lagi setelah semua termuat
  window.addEventListener('load', function () {
    if (typeof window.Chart !== 'undefined' && !chart) {
      var f = stage.querySelector('.svg-fallback-chart');
      if (f) f.remove();
      canvas.style.display = '';
      render();
    }
  });
})();
