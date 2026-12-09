// Fungsi bersama dan layout
let DB = SEED, ACCOUNT = null;
const token = () => { try { return sessionStorage.getItem('bs_token'); } catch { return null; } };
const getUser = () => { try { return sessionStorage.getItem('bs_user'); } catch { return null; } };
const getRole = () => { try { return sessionStorage.getItem('bs_role'); } catch { return null; } };
const cache = () => { try { localStorage.setItem('banksampah', JSON.stringify(DB)); } catch {} };
const clearLegacyCache = () => { try { localStorage.removeItem('banksampah'); localStorage.removeItem('bs_dirty'); } catch {} };
const api = (path, opt = {}) => fetch('api' + path, { ...opt, headers: { 'Content-Type':'application/json', Accept:'application/json', Authorization:'Bearer ' + token() } }).then(async r => {
  const body = await r.json().catch(() => ({}));
  if (r.status === 401 && token()) { try { sessionStorage.clear(); } catch {} location.hash = 'login'; }
  if (!r.ok) {
    const validationError = Object.values(body.errors || {}).flat()[0];
    throw new Error(validationError || body.error || body.message || 'Server tidak dapat memproses permintaan.');
  }
  return body;
});
const push = () => api('/data', { method:'PUT', body:JSON.stringify(DB) }).then(() => localStorage.removeItem('bs_dirty'));
let tmr, syncTimer;
let saveVersion = 0;
function syncStatus(message, state) {
  const el = $('#syncStatus');
  if (!el) return;
  el.hidden = !message;
  el.dataset.state = state || '';
  el.innerHTML = message
    ? `${state === 'loading' ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>' : `<i class="bi bi-${state === 'error' ? 'exclamation-circle' : 'check-circle'}" aria-hidden="true"></i>`}<span class="sync-status-text">${esc(message)}</span>`
    : '';
}
const save = () => { cache(); try { localStorage.setItem('bs_dirty', '1'); } catch {}
  const version = ++saveVersion;
  clearTimeout(tmr);
  clearTimeout(syncTimer);
  syncStatus('Menyimpan perubahan…', 'loading');
  tmr = setTimeout(() => push().then(() => {
    if (version !== saveVersion) return;
    syncStatus('Tersinkron', 'success');
    syncTimer = setTimeout(() => {
      if (version === saveVersion) syncStatus('', '');
    }, 2500);
  }).catch(e => {
    if (version !== saveVersion) return;
    syncStatus('Belum tersinkron', 'error');
    toast('Gagal menyinkronkan perubahan ke server: ' + e.message, 'warning');
  }), 300);
};
const ready = !token() || !getRole() ? Promise.resolve() : getRole() === 'nasabah'
  ? api('/account').then(account => { ACCOUNT = account; clearLegacyCache(); })
  : api('/data').then(data => { DB = data; cache(); clearLegacyCache(); });
const $ = s => document.querySelector(s);
const angka = n => Number(n).toLocaleString('id-ID');
const rp = n => 'Rp' + angka(n);
const esc = s => String(s).replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);
const saldo = id => DB.trx.filter(t => t.nid === id).reduce((a,t) => a + (t.jenis === 'setor' ? t.jumlah : -t.jumlah), 0);
const sum = (list, key) => list.reduce((a,t) => a + (t[key] || 0), 0);
const today = () => {
  const date = new Date();
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
// Tema terang/gelap
const setTema = t => { document.documentElement.dataset.bsTheme = t; try { localStorage.setItem('bs_tema', t); } catch {} };
try { setTema(localStorage.getItem('bs_tema') || 'light'); } catch {}

// Ekspor CSV (dibuka rapi di Excel)
function csv(nama, baris) {
  const teks = baris.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\n');
  const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(new Blob(['\ufeff' + teks], { type:'text/csv' })), download: nama });
  a.click(); URL.revokeObjectURL(a.href);
  toast('File ' + nama + ' diunduh.');
}

function toast(pesan, warna = 'success') {
  const el = document.createElement('div');
  el.className = `toast text-bg-${warna} border-0`;
  el.innerHTML = `<div class="toast-body">${esc(pesan)}</div>`;
  $('#toasts').append(el);
  el.addEventListener('hidden.bs.toast', () => el.remove());
  new bootstrap.Toast(el).show();
}

function konfirmasi(pesan, aksi) {
  const el = document.createElement('div');
  el.className = 'modal fade';
  el.innerHTML = `<div class="modal-dialog modal-sm"><div class="modal-content p-3">
    <div class="confirm-heading"><span class="confirm-icon"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></span>
      <div><h2 class="h6 mb-1">Konfirmasi penghapusan</h2><p class="mb-0">${esc(pesan)}</p></div></div>
    <div class="text-end mt-3"><button class="btn btn-light" data-bs-dismiss="modal">Batal</button> <button class="btn btn-danger" data-ya><i class="bi bi-trash3 me-1" aria-hidden="true"></i>Hapus</button></div></div></div>`;
  document.body.append(el);
  const m = new bootstrap.Modal(el);
  el.querySelector('[data-ya]').onclick = () => { aksi(); m.hide(); };
  el.addEventListener('hidden.bs.modal', () => el.remove());
  m.show();
}

function emptyState(icon, title, detail = '') {
  return `<div class="empty-state"><span class="empty-icon"><i class="bi bi-${icon}" aria-hidden="true"></i></span>
    <strong>${esc(title)}</strong>${detail ? `<p>${esc(detail)}</p>` : ''}</div>`;
}
const emptyRow = (colspan, icon, title, detail = '') =>
  `<tr><td colspan="${colspan}">${emptyState(icon, title, detail)}</td></tr>`;
const badgeJenis = jenis => {
  const setor = jenis === 'setor';
  return `<span class="${setor ? 'badge-s' : 'badge-t'}"><i class="bi bi-${setor ? 'box-arrow-in-down' : 'cash-stack'}" aria-hidden="true"></i><span>${setor ? 'Setoran' : 'Penarikan'}</span></span>`;
};

// items: [label, nilai, format, ikon]
function stats(items) {
  $('#stats').innerHTML = items.map(([label,,, ic]) => `<div>${label}<strong></strong><i class="bi bi-${ic || 'graph-up'}"></i></div>`).join('');
  document.querySelectorAll('#stats strong').forEach((el,i) => {
    const [, nilai, format] = items[i], mulai = performance.now();
    requestAnimationFrame(function step(now) {
      const p = Math.max(0, Math.min((now - mulai) / 800, 1));
      el.textContent = format(Math.round(nilai * p * 10) / 10);
      if (p < 1) requestAnimationFrame(step);
    });
  });
}

function rows(list) {
  const sorted = [...list].sort((a,b) => b.tgl.localeCompare(a.tgl));
  $('#rows').innerHTML = sorted.map(t => {
    const setor = t.jenis === 'setor';
    return `<tr><td>${t.tgl.split('-').reverse().join('/')}</td>
      <td>${esc(DB.nasabah.find(n => n.id === t.nid)?.nama || '-')}</td>
      <td>${badgeJenis(t.jenis)}</td>
      <td>${setor ? `${esc(DB.kategori.find(k => k.id === t.kid)?.nama || '-')}, ${angka(t.berat)} kg` : 'Tunai'}</td>
      <td class="text-end ${setor ? 'plus' : 'minus'}">${setor ? '+' : '−'}${rp(t.jumlah)}</td></tr>`;
  }).join('') || emptyRow(5, 'receipt', 'Belum ada transaksi', 'Transaksi yang dicatat akan muncul di sini.');
}

const charts = {};
function chart(id, type, labels, data) {
  const canvas = $('#' + id);
  charts[id]?.destroy();
  const wrapper = canvas.closest('.chart');
  const hasData = data.some(value => Number(value) > 0);
  if (!hasData) {
    canvas.hidden = true;
    wrapper.querySelector('[data-chart-empty]')?.remove();
    wrapper.insertAdjacentHTML('beforeend', `<div data-chart-empty role="status" aria-live="polite">${emptyState('bar-chart', 'Belum ada data untuk ditampilkan', 'Data grafik akan muncul setelah transaksi dicatat.')}</div>`);
    charts[id] = null;
    return;
  }
  canvas.hidden = false;
  wrapper.querySelector('[data-chart-empty]')?.remove();
  charts[id] = new Chart(canvas, { type,
    data: { labels, datasets: [{ label:'kg', data, borderRadius: 6, backgroundColor: type === 'bar' ? '#1F9D55' : ['#0F3D2A','#1F9D55','#E9B824','#86a893','#c9c7bb','#5BC48A','#B4531A'] }] },
    options: { maintainAspectRatio:false, plugins:{ legend:{ display: type !== 'bar', position:'bottom' } }, scales: type === 'bar' ? { y:{ beginAtZero:true, grid:{ color:'#8883' } }, x:{ grid:{ display:false } } } : {} } });
}

const { page, title } = document.body.dataset;
if (page !== 'login') {
  const user = getUser(), role = getRole();
  if (!user || !role) { try { sessionStorage.clear(); } catch {} location.replace('#login'); }
  else if (role === 'nasabah') {
    if (page !== 'akun') location.replace('#akun');
    document.body.insertAdjacentHTML('afterbegin', `<header class="customer-topbar"><a class="brand" href="#akun"><i class="bi bi-recycle"></i> Bank Sampah</a><button class="btn btn-light" id="keluar"><i class="bi bi-box-arrow-left"></i> Keluar</button></header>`);
  } else if (role === 'admin') {
    if (page === 'akun') {
      location.replace('#dashboard');
    } else {
      const menu = [['dashboard','grid','Dashboard'],['nasabah','people','Nasabah'],['kategori','tags','Kategori sampah'],['setoran','box-arrow-in-down','Setoran'],['penarikan','cash-stack','Penarikan'],['withdrawals','clipboard-check','Permintaan tarik'],['peringkat','trophy','Peringkat RT'],['laporan','file-earmark-text','Laporan']];
      document.body.insertAdjacentHTML('afterbegin', `<aside class="offcanvas-lg offcanvas-start sidebar" id="sidebar" tabindex="-1" aria-labelledby="sidebarTitle"><div class="side">
        <div class="side-head"><div class="brand" id="sidebarTitle"><i class="bi bi-recycle" aria-hidden="true"></i> Bank Sampah</div>
          <button type="button" class="btn btn-light d-lg-none menu-close" data-bs-dismiss="offcanvas" aria-label="Tutup menu"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
        <nav class="nav flex-column gap-1" aria-label="Navigasi utama">${menu.map(([p,i,l]) => `<a class="nav-link ${p === page || (page === 'detail' && p === 'nasabah') ? 'active' : ''}" href="${p}.html" ${p === page || (page === 'detail' && p === 'nasabah') ? 'aria-current="page"' : ''}><i class="bi bi-${i}" aria-hidden="true"></i><span>${l}</span></a>`).join('')}</nav>
        <div class="foot mt-auto"><a class="nav-link" href="index.html" id="keluar"><i class="bi bi-box-arrow-left"></i>Keluar</a></div></div></aside>`);
      $('.main').insertAdjacentHTML('afterbegin', `<header class="topbar"><button class="btn btn-light d-lg-none menu-open" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu"><i class="bi bi-list" aria-hidden="true"></i></button>
        <div><h1>${title}</h1><div class="sub">${new Date().toLocaleDateString('id-ID',{ dateStyle:'full' })}</div></div>
        <div class="user"><span id="syncStatus" class="sync-status" role="status" aria-live="polite" hidden></span><button class="btn btn-light" id="tema" aria-label="Ganti tema"><i class="bi bi-moon-stars"></i></button><span class="avatar">${esc(user[0].toUpperCase())}</span><span class="d-none d-sm-inline fw-semibold">${esc(user)}</span></div></header>`);
      const sidebar = $('#sidebar'), menuButton = $('.menu-open');
      sidebar.addEventListener('show.bs.offcanvas', () => menuButton.setAttribute('aria-expanded', 'true'));
      sidebar.addEventListener('hidden.bs.offcanvas', () => menuButton.setAttribute('aria-expanded', 'false'));
      sidebar.querySelector('nav').addEventListener('click', event => {
        if (event.target.closest('a.nav-link') && window.matchMedia('(max-width: 991.98px)').matches) {
          bootstrap.Offcanvas.getOrCreateInstance(sidebar).hide();
        }
      });
      $('#tema').onclick = () => setTema(document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark');
    }
  } else {
    try { sessionStorage.clear(); } catch {}
    location.replace('#login');
  }
  $('#keluar')?.addEventListener('click', () => {
    try { sessionStorage.clear(); localStorage.removeItem('banksampah'); localStorage.removeItem('bs_dirty'); } catch {}
    location.hash = 'login';
  });
}
