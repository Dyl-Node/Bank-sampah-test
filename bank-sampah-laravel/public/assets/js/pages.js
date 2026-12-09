// Logika tiap halaman, dipilih lewat <body data-page>
function onSubmit(form, aksi) {
  const submit = form.querySelector('button[type="submit"],button:not([type])');
  const perbaruiValidasi = () => {
    if (!form.classList.contains('was-validated')) return;
    form.querySelectorAll('input,select,textarea').forEach(field => {
      field.setAttribute('aria-invalid', field.validity.valid ? 'false' : 'true');
    });
  };
  const hapusPesanError = () => form.querySelector('[data-form-error]')?.remove();
  form.addEventListener('input', () => {
    perbaruiValidasi();
    hapusPesanError();
  });
  form.addEventListener('change', perbaruiValidasi);
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (submit?.disabled) return;
    form.classList.add('was-validated');
    perbaruiValidasi();
    if (!form.checkValidity()) {
      form.querySelector(':invalid')?.focus();
      return;
    }

    hapusPesanError();
    const labelAwal = submit?.innerHTML;
    if (submit) {
      submit.disabled = true;
      submit.setAttribute('aria-busy', 'true');
      submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Memproses…';
    }

    try {
      await aksi(Object.fromEntries(new FormData(form)));
    } catch (error) {
      const pesan = document.createElement('div');
      pesan.className = 'alert alert-danger form-error';
      pesan.setAttribute('role', 'alert');
      pesan.dataset.formError = '';
      pesan.textContent = error.message || 'Permintaan gagal diproses. Silakan coba lagi.';
      const heading = form.querySelector('h1,h2');
      if (heading) heading.insertAdjacentElement('afterend', pesan);
      else form.prepend(pesan);
    } finally {
      if (submit) {
        submit.disabled = false;
        submit.removeAttribute('aria-busy');
        submit.innerHTML = labelAwal;
      }
    }
  });
}
const opsi = (el, list) => el.innerHTML = '<option value="">Pilih</option>' + list.map(x => `<option value="${x.id}">${esc(x.nama)}</option>`).join('');
const beratPer = list => DB.kategori.map(k => sum(list.filter(t => t.kid === k.id), 'berat'));
const namaKat = () => DB.kategori.map(k => k.nama);
const jenis = (list, j) => list.filter(t => t.jenis === j);
const ekspTrx = list => [['Tanggal','Nasabah','Jenis','Kategori','Berat (kg)','Jumlah (Rp)'],
  ...[...list].sort((a,b) => a.tgl.localeCompare(b.tgl)).map(t => [t.tgl, DB.nasabah.find(n => n.id === t.nid)?.nama || '-', t.jenis === 'setor' ? 'Setoran' : 'Penarikan', DB.kategori.find(k => k.id === t.kid)?.nama || '', t.berat || '', t.jumlah])];
const IKON = ['cup-straw','newspaper','nut','cup','cpu','box-seam','droplet','battery-half','bag','lightbulb'];
const masukKeAkun = data => {
  sessionStorage.setItem('bs_user', data.user);
  sessionStorage.setItem('bs_role', data.role);
  sessionStorage.setItem('bs_token', data.token);
  location.hash = data.role === 'nasabah' ? 'akun' : 'dashboard';
};

const PAGES = {
  login() {
    if (getUser() && getRole()) { location.hash = getRole() === 'nasabah' ? 'akun' : 'dashboard'; return; }

    const formLogin = $('#fLogin'), formRegister = $('#fRegister');
    $('#keDaftar').onclick = () => { formLogin.classList.add('d-none'); formRegister.classList.remove('d-none'); };
    $('#keMasuk').onclick = () => { formRegister.classList.add('d-none'); formLogin.classList.remove('d-none'); };
    const password = formRegister.elements.password;
    const konfirmasiPassword = formRegister.elements.password_confirmation;
    const validasiPassword = () => konfirmasiPassword.setCustomValidity(
      konfirmasiPassword.value && konfirmasiPassword.value !== password.value
        ? 'Konfirmasi kata sandi harus sama.'
        : '',
    );
    formRegister.addEventListener('input', validasiPassword);

    onSubmit(formLogin, data => api('/login', {
      method:'POST',
      body:JSON.stringify(data),
    }).then(masukKeAkun));

    onSubmit(formRegister, data => api('/register', {
      method:'POST',
      body:JSON.stringify(data),
    }).then(masukKeAkun));
  },
  akun() {
    const formProfile = $('#fCustomerProfile'), formPassword = $('#fCustomerPassword');
    const renderProfile = () => {
      const { id, nama, email, alamat, hp } = ACCOUNT.nasabah;
      $('#customerName').textContent = nama;
      $('#customerAddress').textContent = alamat;
      $('#customerPhone').textContent = hp;
      $('#customerEmail').textContent = email;
      $('#customerCode').textContent = 'BS-' + String(id).padStart(4, '0');
      formProfile.elements.nama.value = nama;
      formProfile.elements.email.value = email;
      formProfile.elements.alamat.value = alamat;
      formProfile.elements.hp.value = hp;
    };
    const renderBalance = () => {
      $('#customerBalance').textContent = rp(ACCOUNT.saldo);
      $('#customerAvailableBalance').textContent = rp(ACCOUNT.saldo_tersedia);
      formWithdrawal.elements.jumlah.max = ACCOUNT.saldo_tersedia;
    };
    const renderGoal = () => {
      const target = ACCOUNT.target_tabungan;
      const progress = target ? Math.min(100, ACCOUNT.saldo / target * 100) : 0;
      $('#savingsGoalStatus').innerHTML = target
        ? `<div class="d-flex justify-content-between gap-2"><span>${rp(ACCOUNT.saldo)} terkumpul</span><strong>${rp(target)}</strong></div>
          <div class="progress customer-goal-progress" role="progressbar" aria-label="Pencapaian target tabungan" aria-valuenow="${Math.round(progress)}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:${progress}%"></div></div>
          <small>${Math.round(progress)}% dari target tabungan</small>`
        : '<p class="text-secondary small">Tetapkan target agar kemajuan tabungan mudah dipantau.</p>';
      formGoal.elements.target_tabungan.value = target || '';
    };
    const renderRequests = () => {
      $('#withdrawalRequests').innerHTML = ACCOUNT.permintaan_penarikan.map(request => {
        const status = { pending: 'Menunggu persetujuan', approved: 'Disetujui', rejected: 'Ditolak' }[request.status];
        const statusClass = { pending: 'status-pending', approved: 'status-approved', rejected: 'status-rejected' }[request.status];
        return `<div class="customer-request"><div><strong>${rp(request.jumlah)}</strong><small>${esc(String(request.dibuat_pada).slice(0, 10))}</small></div><span class="${statusClass}">${status}</span>
          ${request.catatan_admin ? `<p>${esc(request.catatan_admin)}</p>` : ''}</div>`;
      }).join('') || '<p class="text-secondary small mb-0">Belum ada permintaan penarikan.</p>';
    };
    const renderNotifications = () => {
      $('#customerNotifications').innerHTML = ACCOUNT.notifikasi.map(notification => `
        <article class="customer-notification ${notification.read_at ? '' : 'is-unread'}">
          <div><strong>${esc(notification.title)}</strong><p>${esc(notification.message)}</p><small>${esc(String(notification.created_at).slice(0, 16).replace('T', ' '))}</small></div>
          ${notification.read_at ? '<span class="notification-read">Dibaca</span>' : `<button class="btn btn-sm btn-outline-primary" type="button" data-read-notification="${notification.id}">Tandai dibaca</button>`}
        </article>`).join('') || emptyState('bell-slash', 'Belum ada notifikasi', 'Pembaruan transaksi dan permintaan akan tampil di sini.');
    };
    const renderSummary = () => {
      const select = $('#customerMonth');
      const summaries = ACCOUNT.ringkasan_bulanan;
      if (!summaries.length) {
        select.innerHTML = '<option value="">Belum ada data</option>';
        ['monthDeposits', 'monthWithdrawals', 'monthNet'].forEach(id => $('#' + id).textContent = rp(0));
        $('#monthWeight').textContent = '0 kg';
        return;
      }
      select.innerHTML = summaries.map(summary => `<option value="${summary.bulan}">${esc(new Date(`${summary.bulan}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }))}</option>`).join('');
      const update = () => {
        const summary = summaries.find(item => item.bulan === select.value) || summaries[0];
        $('#monthDeposits').textContent = rp(summary.setoran);
        $('#monthWithdrawals').textContent = rp(summary.penarikan);
        $('#monthNet').textContent = rp(summary.bersih);
        $('#monthWeight').textContent = `${angka(summary.berat)} kg`;
      };
      select.onchange = update;
      update();
    };
    const visibleTransactions = () => ACCOUNT.transaksi.filter(transaction => {
      const from = $('#customerFrom').value, to = $('#customerTo').value, type = $('#customerType').value;
      return (!from || transaction.tgl >= from) && (!to || transaction.tgl <= to) && (!type || transaction.jenis === type);
    });
    const renderTransactions = () => {
      $('#customerRows').innerHTML = visibleTransactions().map(transaction => {
        const setor = transaction.jenis === 'setor';
        const details = setor
          ? `${esc(transaction.kategori || 'Setoran')}${transaction.berat ? `, ${angka(transaction.berat)} kg` : ''}`
          : 'Penarikan tunai';
        return `<tr><td>${transaction.tgl.split('-').reverse().join('/')}</td>
          <td>${badgeJenis(transaction.jenis)}</td><td>${details}</td>
          <td class="text-end ${setor ? 'plus' : 'minus'}">${setor ? '+' : '−'}${rp(transaction.jumlah)}</td></tr>`;
      }).join('') || emptyRow(4, 'receipt', 'Belum ada transaksi', 'Ubah filter atau tunggu transaksi dicatat oleh petugas.');
    };
    const formGoal = $('#fSavingsGoal'), formWithdrawal = $('#fWithdrawalRequest');
    renderProfile();
    renderBalance();
    renderGoal();
    renderRequests();
    renderNotifications();
    renderSummary();
    renderTransactions();

    ['customerFrom', 'customerTo', 'customerType'].forEach(id => $('#' + id).addEventListener('change', renderTransactions));
    $('#exportCustomerStatement').onclick = () => csv('rekening-bank-sampah.csv', [
      ['Tanggal', 'Jenis', 'Keterangan', 'Jumlah (Rp)'],
      ...visibleTransactions().map(transaction => [
        transaction.tgl,
        transaction.jenis === 'setor' ? 'Setoran' : 'Penarikan',
        transaction.jenis === 'setor' ? transaction.kategori || 'Setoran' : 'Penarikan tunai',
        transaction.jumlah,
      ]),
    ]);
    $('#printCustomerStatement').onclick = () => window.print();

    onSubmit(formProfile, async data => {
      const result = await api('/account/profile', { method: 'PUT', body: JSON.stringify(data) });
      ACCOUNT.nasabah = result.nasabah;
      renderProfile();
      bootstrap.Modal.getOrCreateInstance($('#customerProfileModal')).hide();
      toast('Profil berhasil diperbarui.');
    });
    const passwordConfirmation = formPassword.elements.password_confirmation;
    const validatePasswordConfirmation = () => passwordConfirmation.setCustomValidity(
      passwordConfirmation.value && passwordConfirmation.value !== formPassword.elements.password.value
        ? 'Konfirmasi kata sandi harus sama.'
        : '',
    );
    formPassword.addEventListener('input', validatePasswordConfirmation);
    onSubmit(formPassword, async data => {
      await api('/account/password', { method: 'PUT', body: JSON.stringify(data) });
      formPassword.reset();
      bootstrap.Modal.getOrCreateInstance($('#customerPasswordModal')).hide();
      toast('Kata sandi berhasil diubah. Perangkat lain telah dikeluarkan.');
    });
    onSubmit(formGoal, async data => {
      const result = await api('/account/goal', {
        method: 'PUT',
        body: JSON.stringify({ target_tabungan: Number(data.target_tabungan) }),
      });
      ACCOUNT.target_tabungan = result.target_tabungan;
      renderGoal();
      toast('Target tabungan berhasil disimpan.');
    });
    $('#clearSavingsGoal').onclick = async () => {
      try {
        const result = await api('/account/goal', {
          method: 'PUT',
          body: JSON.stringify({ target_tabungan: null }),
        });
        ACCOUNT.target_tabungan = result.target_tabungan;
        renderGoal();
        toast('Target tabungan dihapus.');
      } catch (error) {
        toast(error.message, 'danger');
      }
    };
    onSubmit(formWithdrawal, async data => {
      const amount = Number(data.jumlah);
      if (!window.confirm(`Ajukan penarikan ${rp(amount)}? Saldo tersebut akan dicadangkan hingga admin menyetujui atau menolak permintaan.`)) return;
      const result = await api('/account/withdrawal-requests', {
        method: 'POST',
        body: JSON.stringify({ jumlah: amount }),
      });
      ACCOUNT.permintaan_penarikan.unshift(result.permintaan);
      ACCOUNT.saldo_tersedia = result.saldo_tersedia;
      formWithdrawal.reset();
      renderBalance();
      renderRequests();
      toast('Permintaan penarikan dikirim untuk ditinjau admin.');
    });
    $('#customerNotifications').addEventListener('click', async event => {
      const button = event.target.closest('[data-read-notification]');
      if (!button) return;
      button.disabled = true;
      try {
        const result = await api(`/account/notifications/${button.dataset.readNotification}/read`, { method: 'PATCH' });
        const notification = ACCOUNT.notifikasi.find(item => item.id === result.notifikasi.id);
        if (notification) notification.read_at = result.notifikasi.read_at;
        renderNotifications();
      } catch (error) {
        button.disabled = false;
        toast(error.message, 'danger');
      }
    });
  },
  dashboard() {
    const setor = jenis(DB.trx, 'setor'), jam = new Date().getHours(), bln = today().slice(0, 7), blnIni = setor.filter(t => t.tgl.startsWith(bln));
    $('#sapa').textContent = `Selamat ${jam < 11 ? 'pagi' : jam < 15 ? 'siang' : jam < 18 ? 'sore' : 'malam'}, ${getUser() || 'admin'}`;
    $('#ringkas').textContent = blnIni.length ? `Bulan ini terkumpul ${angka(sum(blnIni, 'berat'))} kg sampah dari ${new Set(blnIni.map(t => t.nid)).size} nasabah.` : 'Belum ada setoran bulan ini. Catat setoran pertama hari ini.';
    stats([['Total nasabah', DB.nasabah.length, angka, 'people'], ['Berat sampah (kg)', sum(setor,'berat'), angka, 'recycle'],
      ['Total saldo', DB.nasabah.reduce((a,n) => a + saldo(n.id), 0), rp, 'wallet2'], ['Total penarikan', sum(jenis(DB.trx,'tarik'),'jumlah'), rp, 'cash-stack']]);
    const bulan = [...new Set(setor.map(t => t.tgl.slice(0,7)))].sort().slice(-6);
    chart('c1', 'bar', bulan, bulan.map(b => sum(setor.filter(t => t.tgl.startsWith(b)), 'berat')));
    chart('c2', 'doughnut', namaKat(), beratPer(setor));
    $('#top').innerHTML = DB.nasabah.map(n => ({ n, kg: sum(setor.filter(t => t.nid === n.id), 'berat') }))
      .sort((a,b) => b.kg - a.kg).slice(0,5).map(({ n, kg }) => `<li><a href="detail.html?id=${n.id}">${esc(n.nama)}</a><span>${angka(kg)} kg</span></li>`).join('')
      || `<li class="rank-empty">${emptyState('people', 'Belum ada nasabah', 'Nasabah yang aktif akan tampil di sini.')}</li>`;
    rows(DB.trx.slice(-6));
  },
  nasabah() {
    const form = $('#fNasabah'), modal = new bootstrap.Modal($('#mForm'));
    const tampil = () => {
      const q = $('#cari').value.toLowerCase();
      const filtered = DB.nasabah.filter(n => (n.nama + ' ' + n.alamat).toLowerCase().includes(q));
      $('#rows').innerHTML = filtered.map(n => `<tr>
        <td><a class="fw-semibold" href="detail.html?id=${n.id}">${esc(n.nama)}</a></td><td>${esc(n.alamat)}</td><td>${esc(n.hp)}</td><td class="fw-semibold">${rp(saldo(n.id))}</td>
        <td class="text-end"><button class="btn btn-sm btn-light" data-ubah="${n.id}" aria-label="Ubah"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" data-hapus="${n.id}" aria-label="Hapus"><i class="bi bi-trash"></i></button></td></tr>`).join('')
        || emptyRow(5, DB.nasabah.length ? 'search' : 'people',
          DB.nasabah.length ? 'Nasabah tidak ditemukan' : 'Belum ada nasabah',
          DB.nasabah.length ? 'Coba ubah kata pencarian Anda.' : 'Tambahkan nasabah untuk mulai mencatat transaksi.');
    };
    const buka = n => {
      form.reset();
      form.classList.remove('was-validated');
      form.querySelectorAll('[aria-invalid]').forEach(field => field.removeAttribute('aria-invalid'));
      form.querySelector('[data-form-error]')?.remove();
      for (const k of ['id','nama','alamat','hp']) form.elements[k].value = n[k] || '';
      modal.show();
    };
    $('#cari').oninput = tampil;
    $('#tambah').onclick = () => buka({});
    $('#ekspor').onclick = () => csv('nasabah.csv', [['Nama','Alamat','No. HP','Saldo (Rp)'], ...DB.nasabah.map(n => [n.nama, n.alamat, n.hp, saldo(n.id)])]);
    $('#rows').onclick = e => {
      const b = e.target.closest('button'); if (!b) return;
      const { ubah, hapus } = b.dataset;
      if (ubah) buka(DB.nasabah.find(n => n.id === +ubah));
      if (hapus) konfirmasi('Nasabah dan seluruh riwayat transaksinya akan dihapus. Tindakan ini tidak dapat dibatalkan.', () => {
        DB.nasabah = DB.nasabah.filter(n => n.id !== +hapus);
        DB.trx = DB.trx.filter(t => t.nid !== +hapus);
        save(); tampil(); toast('Nasabah dihapus.');
      });
    };
    onSubmit(form, d => {
      const id = +d.id || Date.now(), i = DB.nasabah.findIndex(n => n.id === id);
      DB.nasabah[i < 0 ? DB.nasabah.length : i] = { ...d, id };
      save(); tampil(); modal.hide(); toast('Data nasabah disimpan.');
    });
    tampil();
    const mScan = new bootstrap.Modal($('#mScan')), scanModal = $('#mScan');
    const vid = $('#vid'), scanInfo = $('#scanInfo'), fotoQr = $('#fotoQr');
    let stream = null, timer = null, scanToken = 0;
    const pesanScan = teks => { scanInfo.textContent = teks; };
    const henti = () => {
      scanToken++;
      clearTimeout(timer);
      timer = null;
      stream?.getTracks().forEach(track => track.stop());
      stream = null;
      vid.pause();
      vid.srcObject = null;
      vid.hidden = true;
    };
    const lompat = kode => {
      const nilai = String(kode).trim().toUpperCase().replace(/^BS-?/, '');
      const id = /^\d+$/.test(nilai) ? Number(nilai) : NaN;
      if (Number.isSafeInteger(id) && DB.nasabah.some(n => n.id === id)) {
        henti();
        mScan.hide();
        location.hash = 'detail?id=' + id;
      } else toast('Kartu tidak dikenali.', 'danger');
    };
    const bacaFoto = file => new Promise((resolve, reject) => {
      const url = URL.createObjectURL(file), image = new Image();
      const bersihkan = () => URL.revokeObjectURL(url);
      image.onload = () => {
        try {
          const skala = Math.min(1, 1600 / Math.max(image.naturalWidth, image.naturalHeight));
          const canvas = document.createElement('canvas');
          canvas.width = Math.max(1, Math.round(image.naturalWidth * skala));
          canvas.height = Math.max(1, Math.round(image.naturalHeight * skala));
          const context = canvas.getContext('2d', { willReadFrequently: true });
          if (!context) throw new Error('Canvas tidak dapat digunakan.');
          context.drawImage(image, 0, 0, canvas.width, canvas.height);
          const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
          resolve(window.jsQR(pixels.data, canvas.width, canvas.height, { inversionAttempts: 'attemptBoth' })?.data || null);
        } catch (error) {
          reject(error);
        } finally {
          bersihkan();
        }
      };
      image.onerror = () => {
        bersihkan();
        reject(new Error('Gambar tidak dapat dibuka.'));
      };
      image.src = url;
    });
    const fotoDipilih = async file => {
      if (!file) return;
      henti();
      if (typeof window.jsQR !== 'function') {
        pesanScan('Pemindai foto tidak tersedia. Muat ulang halaman atau ketik kode kartu.');
        return;
      }
      pesanScan('Membaca kode QR dari foto…');
      try {
        const hasil = await bacaFoto(file);
        if (hasil) lompat(hasil);
        else pesanScan('QR tidak terbaca. Coba foto ulang dengan kode memenuhi layar atau ketik kode kartu.');
      } catch (error) {
        console.error('Gagal membaca QR dari foto.', error);
        pesanScan('Foto tidak dapat dibaca. Coba foto lain atau ketik kode kartu.');
      }
    };
    const pesanAksesKamera = error => {
      if (error?.name === 'NotAllowedError' || error?.name === 'PermissionDeniedError') return 'Izin kamera ditolak. Izinkan kamera di pengaturan browser, atau ambil foto QR.';
      if (error?.name === 'NotFoundError' || error?.name === 'DevicesNotFoundError') return 'Kamera tidak ditemukan. Anda masih dapat mengambil foto QR atau mengetik kode.';
      if (error?.name === 'NotReadableError' || error?.name === 'TrackStartError') return 'Kamera sedang digunakan aplikasi lain. Tutup aplikasi tersebut atau ambil foto QR.';
      return 'Kamera gagal diakses. Periksa izin kamera atau gunakan Ambil foto QR.';
    };
    const mulaiPindai = async () => {
      henti();
      const sesi = scanToken;
      if (!window.isSecureContext) {
        pesanScan('Pemindaian langsung memerlukan HTTPS atau localhost. Gunakan Ambil foto QR, atau ketik kode kartu.');
        return;
      }
      if (!navigator.mediaDevices?.getUserMedia) {
        pesanScan('Browser tidak menyediakan akses kamera langsung. Gunakan Ambil foto QR atau ketik kode kartu.');
        return;
      }
      if (typeof window.BarcodeDetector !== 'function') {
        pesanScan('Browser ini tidak mendukung pemindaian langsung. Gunakan Ambil foto QR atau ketik kode kartu.');
        return;
      }

      let detector;
      try {
        const formats = await window.BarcodeDetector.getSupportedFormats?.();
        if (formats && !formats.includes('qr_code')) {
          pesanScan('Browser tidak mendukung pemindaian QR langsung. Gunakan Ambil foto QR atau ketik kode kartu.');
          return;
        }
        detector = new window.BarcodeDetector({ formats: ['qr_code'] });
      } catch (error) {
        console.error('Browser gagal menyiapkan pemindai QR.', error);
        pesanScan('Pemindai langsung tidak tersedia di browser ini. Gunakan Ambil foto QR atau ketik kode kartu.');
        return;
      }
      if (sesi !== scanToken) return;

      try {
        const kamera = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' } },
          audio: false
        });
        if (sesi !== scanToken) {
          kamera.getTracks().forEach(track => track.stop());
          return;
        }
        stream = kamera;
        vid.hidden = false;
        vid.srcObject = stream;
        await vid.play();
        pesanScan('Arahkan kamera ke kode QR pada kartu.');
        const deteksi = async () => {
          if (sesi !== scanToken) return;
          if (vid.readyState < HTMLMediaElement.HAVE_CURRENT_DATA || !vid.videoWidth) {
            timer = setTimeout(deteksi, 200);
            return;
          }
          try {
            const hasil = await detector.detect(vid);
            if (hasil[0]) {
              lompat(hasil[0].rawValue);
              return;
            }
          } catch (error) {
            console.error('Pemindaian kamera gagal.', error);
            henti();
            pesanScan('Pemindaian langsung terhenti. Gunakan Ambil foto QR atau ketik kode kartu.');
            return;
          }
          timer = setTimeout(deteksi, 250);
        };
        void deteksi();
      } catch (error) {
        if (sesi !== scanToken) return;
        henti();
        pesanScan(pesanAksesKamera(error));
      }
    };
    $('#pindai').onclick = () => {
      fotoQr.value = '';
      pesanScan('Menyiapkan kamera…');
      mScan.show();
      void mulaiPindai();
    };
    $('#ambilFoto').onclick = () => {
      henti();
      fotoQr.click();
    };
    fotoQr.onchange = () => {
      const file = fotoQr.files?.[0];
      fotoQr.value = '';
      void fotoDipilih(file);
    };
    scanModal.addEventListener('hidden.bs.modal', henti);
    $('#cariKode').onclick = () => lompat($('#kode').value);
  },
  detail() {
    const n = DB.nasabah.find(x => x.id === +new URLSearchParams(location.hash.split('?')[1]).get('id'));
    const list = n ? DB.trx.filter(t => t.nid === n.id) : [], setor = jenis(list, 'setor');
    $('#info').innerHTML = n ? `<div class="d-flex flex-wrap align-items-center gap-3"><span class="avatar" style="width:56px;height:56px;font-size:1.3rem">${esc(n.nama[0])}</span>
      <div><h2 class="mb-0">${esc(n.nama)}</h2><div class="text-secondary">${esc(n.alamat)} · ${esc(n.hp)}</div></div>
      <div class="ms-auto text-end"><small class="text-secondary">Saldo</small><strong class="fs-3 d-block">${rp(saldo(n.id))}</strong></div></div>
      <hr><div class="d-flex gap-4 text-secondary"><span>Total setoran <strong class="text-body">${angka(sum(setor,'berat'))} kg</strong></span><span>Jumlah transaksi <strong class="text-body">${list.length}</strong></span></div>` : emptyState('person-x', 'Nasabah tidak ditemukan', 'Kembali ke daftar untuk memilih nasabah lain.');
    rows(list);
    if (n) {
      const kode = 'BS-' + String(n.id).padStart(4, '0');
      $('#kartu').innerHTML = `<div class="qr" id="qr"></div><div><small>Bank Sampah Digital</small><strong>${esc(n.nama)}</strong><span class="kode">${kode}</span></div>`;
      new QRCode($('#qr'), { text: kode, width: 96, height: 96 });
      $('#cetakKartu').onclick = () => { document.body.classList.add('cetak-kartu'); print(); };
      addEventListener('afterprint', () => document.body.classList.remove('cetak-kartu'));
    } else $('.kartu-wrap').remove();
  },
  kategori() {
    const form = $('#fKat'), modal = new bootstrap.Modal($('#mKat'));
    form.elements.icon.innerHTML = IKON.map(i => `<option>${i}</option>`).join('');
    const tampil = () => $('#grid').innerHTML = DB.kategori.map(k => `<div class="col-sm-6 col-xl-4"><div class="panel kat"><div class="d-flex align-items-start"><i class="bi bi-${k.icon} ic"></i>
      <div class="ms-auto"><button class="btn btn-sm btn-light" data-ubah="${k.id}" aria-label="Ubah"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" data-hapus="${k.id}" aria-label="Hapus"><i class="bi bi-trash"></i></button></div></div>
      <h2 class="mt-3 mb-1">${esc(k.nama)}</h2><strong>${rp(k.harga)}</strong> <span class="text-secondary">per kg</span><div class="text-secondary small mt-1">${angka(sum(DB.trx.filter(t => t.kid === k.id), 'berat'))} kg terkumpul</div></div></div>`).join('')
      || `<div class="col-12">${emptyState('tags', 'Belum ada kategori', 'Tambahkan kategori sampah agar setoran dapat dicatat.')}</div>`;
    const buka = k => {
      form.reset();
      form.classList.remove('was-validated');
      form.querySelectorAll('[aria-invalid]').forEach(field => field.removeAttribute('aria-invalid'));
      form.querySelector('[data-form-error]')?.remove();
      for (const f of ['id','nama','harga','icon']) form.elements[f].value = k[f] ?? (f === 'icon' ? IKON[0] : '');
      modal.show();
    };
    $('#tambah').onclick = () => buka({});
    $('#grid').onclick = e => {
      const b = e.target.closest('button'); if (!b) return;
      const { ubah, hapus } = b.dataset;
      if (ubah) buka(DB.kategori.find(k => k.id === +ubah));
      if (hapus) {
        if (DB.trx.some(t => t.kid === +hapus)) return toast('Kategori sudah dipakai transaksi, tidak bisa dihapus.', 'danger');
        konfirmasi('Kategori ini akan dihapus. Tindakan ini tidak dapat dibatalkan.', () => { DB.kategori = DB.kategori.filter(k => k.id !== +hapus); save(); tampil(); toast('Kategori dihapus.'); });
      }
    };
    onSubmit(form, d => {
      const id = +d.id || Date.now(), i = DB.kategori.findIndex(k => k.id === id);
      DB.kategori[i < 0 ? DB.kategori.length : i] = { ...d, id, harga: +d.harga };
      save(); tampil(); modal.hide(); toast('Kategori disimpan.');
    });
    tampil();
  },
  setoran() {
    const f = $('#fSetor'), { nid, kid, berat } = f.elements;
    opsi(nid, DB.nasabah); opsi(kid, DB.kategori);
    const total = () => Math.round((DB.kategori.find(k => k.id === +kid.value)?.harga || 0) * Math.max(+berat.value, 0));
    f.oninput = () => $('#total').textContent = rp(total());
    onSubmit(f, d => {
      DB.trx.push({ tgl:today(), nid:+d.nid, jenis:'setor', kid:+d.kid, berat:+d.berat, jumlah:total() });
      save(); toast('Setoran disimpan: ' + rp(total()));
      f.reset(); f.classList.remove('was-validated'); $('#total').textContent = rp(0);
    });
  },
  penarikan() {
    const f = $('#fTarik'), { nid, jumlah } = f.elements;
    opsi(nid, DB.nasabah);
    const cek = () => {
      const s = saldo(+nid.value);
      $('#saldo').textContent = rp(s);
      jumlah.setCustomValidity(+jumlah.value > s ? 'Melebihi saldo' : '');
    };
    f.oninput = cek;
    $('#semua').onclick = () => { jumlah.value = Math.max(saldo(+nid.value), 0); cek(); };
    onSubmit(f, d => {
      DB.trx.push({ tgl:today(), nid:+d.nid, jenis:'tarik', jumlah:+d.jumlah });
      save(); toast('Penarikan berhasil.');
      jumlah.value = ''; f.classList.remove('was-validated'); cek();
    });
    f.addEventListener('submit', () => { if (+jumlah.value > saldo(+nid.value)) toast('Jumlah melebihi saldo.', 'danger'); });
  },
  peringkat() {
    const sel = $('#per'), bln = today().slice(0, 7);
    const tampil = () => {
      const list = jenis(DB.trx, 'setor').filter(t => sel.value === 'semua' || t.tgl.startsWith(bln)), g = {};
      DB.nasabah.forEach(n => {
        const k = 'RT ' + ((n.alamat.match(/RT\s*0*(\d+)/i) || [])[1] || '?'), x = g[k] ||= { k, n: 0, kg: 0, rp: 0 };
        const s = list.filter(t => t.nid === n.id); x.n++; x.kg += sum(s, 'berat'); x.rp += sum(s, 'jumlah');
      });
      const urut = Object.values(g).sort((a, b) => b.kg - a.kg);
      chart('c1', 'bar', urut.map(x => x.k), urut.map(x => x.kg));
      $('#rows').innerHTML = urut.map((x, i) => `<tr class="${i ? '' : 'rank-top'}"><td>${i ? i + 1 : '<i class="bi bi-trophy-fill"></i>'}</td><td class="fw-semibold">${x.k}</td><td>${x.n}</td><td class="text-end">${angka(x.kg)} kg</td><td class="text-end">${rp(x.rp)}</td></tr>`).join('')
        || emptyRow(5, 'trophy', 'Belum ada data peringkat', 'Data akan muncul setelah setoran dicatat.');
    };
    sel.onchange = tampil; tampil();
  },
  laporan() {
    const bln = $('#bln'), thn = $('#thn'), now = today();
    bln.innerHTML = Array.from({ length:12 }, (_,i) => `<option value="${String(i+1).padStart(2,'0')}">${new Date(2026,i).toLocaleString('id-ID',{ month:'long' })}</option>`).join('');
    thn.innerHTML = [...new Set([now.slice(0,4), ...DB.trx.map(t => t.tgl.slice(0,4))])].sort().map(y => `<option>${y}</option>`).join('');
    bln.value = now.slice(5,7); thn.value = now.slice(0,4);
    let list = [];
    const tampil = () => {
      list = DB.trx.filter(t => t.tgl.startsWith(`${thn.value}-${bln.value}`));
      const setor = jenis(list,'setor'), nilai = sum(setor,'jumlah'), tarik = sum(jenis(list,'tarik'),'jumlah');
      stats([['Berat (kg)', sum(setor,'berat'), angka, 'recycle'], ['Nilai setoran', nilai, rp, 'box-arrow-in-down'], ['Penarikan', tarik, rp, 'cash-stack'], ['Selisih bersih', nilai - tarik, rp, 'graph-up-arrow']]);
      chart('c1', 'bar', namaKat(), beratPer(setor));
      rows(list);
    };
    bln.onchange = thn.onchange = tampil;
    $('#ekspor').onclick = () => csv(`laporan-${thn.value}-${bln.value}.csv`, ekspTrx(list));
    tampil();
  },
  withdrawals() {
    const rows = $('#withdrawalRows'), loading = $('#withdrawalLoading');
    const form = $('#fWithdrawalReview');
    const modal = bootstrap.Modal.getOrCreateInstance($('#withdrawalReviewModal'));
    let requests = [];
    const render = () => {
      rows.innerHTML = requests.map(request => {
        const status = { pending: 'Menunggu', approved: 'Disetujui', rejected: 'Ditolak' }[request.status];
        const statusClass = { pending: 'status-pending', approved: 'status-approved', rejected: 'status-rejected' }[request.status];
        return `<tr><td><strong>${esc(request.nasabah.nama)}</strong><small class="d-block text-secondary">${esc(request.nasabah.hp)}</small></td>
          <td>${esc(String(request.dibuat_pada).slice(0, 10))}</td><td class="text-end">${rp(request.jumlah)}</td>
          <td><span class="${statusClass}">${status}</span></td><td>${esc(request.catatan_admin || '—')}</td>
          <td class="text-end">${request.status === 'pending' ? `<button class="btn btn-sm btn-outline-primary" type="button" data-review="${request.id}">Tinjau</button>` : ''}</td></tr>`;
      }).join('') || emptyRow(6, 'cash-stack', 'Belum ada permintaan', 'Permintaan penarikan nasabah akan tampil di sini.');
    };
    const load = async () => {
      loading.hidden = false;
      try {
        const status = $('#withdrawalStatus').value;
        const query = status ? `?status=${encodeURIComponent(status)}` : '';
        requests = (await api('/admin/withdrawal-requests' + query)).permintaan;
        render();
      } catch (error) {
        rows.innerHTML = emptyRow(6, 'exclamation-triangle', 'Gagal memuat permintaan', error.message);
      } finally {
        loading.hidden = true;
      }
    };
    $('#withdrawalStatus').onchange = load;
    rows.addEventListener('click', event => {
      const button = event.target.closest('[data-review]');
      if (!button) return;
      const request = requests.find(item => item.id === Number(button.dataset.review));
      if (!request) return;
      form.reset();
      form.elements.id.value = request.id;
      $('#withdrawalReviewSummary').textContent = `${request.nasabah.nama} meminta penarikan ${rp(request.jumlah)}.`;
      modal.show();
    });
    onSubmit(form, async data => {
      await api(`/admin/withdrawal-requests/${data.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status: data.status, catatan_admin: data.catatan_admin }),
      });
      const refreshedData = await api('/data');
      DB = refreshedData;
      cache();
      modal.hide();
      await load();
      toast(data.status === 'approved' ? 'Penarikan disetujui dan dicatat.' : 'Permintaan penarikan ditolak.');
    });
    load();
  }
};
// Hindari indikator memuat berkedip saat respons sangat cepat.
const tunggu = $('#loader') ? new Promise(r => setTimeout(r, 500)) : 0;
ready.then(() => {
  const page = document.body.dataset.page;
  const role = getRole();
  const canRenderPage = page === 'login'
    || (role === 'admin' && page !== 'akun')
    || (role === 'nasabah' && page === 'akun');

  if (canRenderPage) {
    PAGES[page]();
  }
}).catch(error => {
  const main = $('.main');
  if (main) {
    const alert = document.createElement('div');
    alert.className = 'alert alert-danger page-error';
    alert.setAttribute('role', 'alert');
    alert.setAttribute('aria-live', 'assertive');
    const message = document.createElement('p');
    message.textContent = `Gagal memuat data: ${error.message}`;
    const retry = document.createElement('button');
    retry.type = 'button';
    retry.className = 'btn btn-sm btn-outline-danger';
    retry.textContent = 'Coba lagi';
    retry.onclick = () => location.reload();
    alert.append(message, retry);
    main.prepend(alert);
  } else {
    toast(error.message, 'danger');
  }
}).finally(() => Promise.resolve(tunggu).then(() => {
  const l = $('#loader'); l?.classList.add('hide'); setTimeout(() => l?.remove(), 400);
}));
