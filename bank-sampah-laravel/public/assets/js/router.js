// Pindah halaman lewat hash (#nasabah, #detail?id=1). Harus dimuat SEBELUM data.js, app.js, pages.js
(() => {
  const [nama, query] = location.hash.slice(1).split('?');
  const page = document.getElementById('p-' + nama) ? nama : 'login';
  const tpl = document.getElementById('p-' + page);
  const isi = page === 'login' ? tpl.innerHTML : `<main class="main">${tpl.innerHTML}</main>`;

  document.body.dataset.page = page;
  document.body.dataset.title = tpl.dataset.title;
  document.title = tpl.dataset.title + ' | Bank Sampah Digital';
  document.body.insertAdjacentHTML('afterbegin', isi);

  // Link lama seperti "nasabah.html" otomatis menjadi "#nasabah"
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href]');
    const m = a && a.getAttribute('href').match(/^(?:\.\/)?([\w-]+)\.html(\?.*)?$/);
    if (!m) return;
    e.preventDefault();
    location.hash = (m[1] === 'index' ? 'login' : m[1]) + (m[2] || '');
  }, true);

  // Muat ulang agar app.js dan pages.js berjalan bersih untuk halaman baru
  addEventListener('hashchange', () => location.reload());
})();
