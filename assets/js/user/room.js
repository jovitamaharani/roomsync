/**
 * Halaman Ruang Kelas (user): modal detail, modal jadwal, filter, pencarian, dan pagination.
 * Dimuat dari app/Views/user/rooms/index.php.
 *
 * Data dari PHP tidak ditulis di file ini, melainkan dibaca dari HTML:
 *   - #roomSchedulesData        : JSON jadwal mingguan semua ruangan
 *   - #modalRoomSchedule        : atribut data-today (hari ini) dan data-error
 *   - .room-card                : atribut data-room, data-room-id, data-name, data-floor, data-capacity, data-status
 */
// ===================== Modal detail dan modal jadwal =====================
document.addEventListener('DOMContentLoaded', function () {
  const detailEl = document.getElementById('modalRoomDetail');
  const scheduleEl = document.getElementById('modalRoomSchedule');

  // Modal dipindah langsung ke <body> agar tidak tertutup lapisan gelap (backdrop)
  [detailEl, scheduleEl].forEach(function (el) { if (el) document.body.appendChild(el); });

  let activeCard = null;   // kartu yang sedang dibuka, dipakai bersama kedua modal

  // Pemicu di dalam kartu: ambil kartunya. Pemicu di dalam modal: pakai kartu terakhir.
  const cardOf = function (trigger) {
    return (trigger && trigger.closest('.room-card')) || activeCard;
  };
  const dash = function (v) { return (v === null || v === undefined || v === '') ? '-' : v; };
  // Data jadwal mingguan semua ruangan (dari PHP), dipakai modal detail dan modal jadwal
  let allSchedules = {};
  try {
    allSchedules = JSON.parse(document.getElementById('roomSchedulesData').textContent) || {};
  } catch (e) { /* data kosong atau rusak: modal tetap terbuka tanpa jadwal */ }

  // Hari dan jam sekarang dalam WIB (1 = Senin ... 7 = Minggu; time = "HH:MM")
  const nowWib = function () {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Jakarta', weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    }).formatToParts(new Date());
    const get = function (t) { return parts.find(function (p) { return p.type === t; }).value; };
    return {
      day: { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 }[get('weekday')] || 0,
      time: get('hour') + ':' + get('minute')
    };
  };
  const todayLabel = function () {
    return new Intl.DateTimeFormat('id-ID', {
      timeZone: 'Asia/Jakarta', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
    }).format(new Date());
  };
  const formatDateId = function (isoDate) {
    if (!isoDate) return todayLabel();
    const parts = isoDate.split('-').map(Number);
    if (parts.length !== 3) return isoDate;
    const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2], 12, 0, 0));
    return new Intl.DateTimeFormat('id-ID', {
      timeZone: 'Asia/Jakarta', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
    }).format(dt);
  };
  const todayIsoWib = function () {
    return new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
  };
  const el = function (tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };

  // ---------- Modal detail ruang ----------
  // ---------- Modal detail ruang ----------
  if (detailEl) {
    const field = function (name) { return detailEl.querySelector('[data-field="' + name + '"]'); };
    const OPEN_TIME = '07:00', CLOSE_TIME = '17:30';   // jam operasional, dipakai bila rentang kosong tidak berujung
    const detailDateInput = document.getElementById('detailFilterTanggal');
    let detailRoomCard = null;
    let detailRoomId = null;
    let detailFetchSequence = 0;

    const renderDetailSessions = function (date, sessions) {
      const list = field('today-list');
      const title = field('timeline-title');
      const dateLabel = field('today-date');
      if (!list) return;
      list.replaceChildren();
      if (title) title.textContent = 'Jadwal Penggunaan';
      if (dateLabel) dateLabel.textContent = formatDateId(date);

      if (!Array.isArray(sessions) || sessions.length === 0) {
        list.appendChild(el('div', 'text-center text-muted small py-3',
          'Tidak ada jadwal perkuliahan atau peminjaman pada tanggal ini.'));
        return;
      }

      const now = nowWib();
      const isToday = date === todayIsoWib();
      const labels = { done: 'Selesai', live: 'Berlangsung', next: 'Akan Datang', scheduled: 'Terjadwal', booked: 'Dibooking' };
      const badges = { done: 'text-secondary bg-light', live: 'terpakai', next: 'kosong', scheduled: 'terpakai', booked: 'terpakai' };

      sessions.forEach(function (session) {
        const state = isToday
          ? ((session.is_reported || now.time >= session.end) ? 'done' : (now.time >= session.start ? 'live' : 'next'))
          : (session.type === 'booking' ? 'booked' : 'scheduled');
        const row = el('div', 'timeline-item' + (state === 'live' ? ' active-now' : '') + (state === 'done' ? ' opacity-75' : ''));
        row.appendChild(el('span', 'timeline-time', session.start + ' - ' + session.end));
        const subject = el('div', 'timeline-subject');
        const titleText = session.course || session.purpose || 'Peminjaman Ruang';
        const subjectTitle = el('div', 'fw-semibold', titleText);
        if (session.classroom) subjectTitle.appendChild(el('span', 'fw-normal text-muted', ' (' + session.classroom + ')'));
        subject.appendChild(subjectTitle);
        subject.appendChild(el('div', 'text-muted', session.lecturer || '-'));
        row.appendChild(subject);
        row.appendChild(el('span', 'timeline-status ' + badges[state], labels[state]));
        list.appendChild(row);
      });
    };

    const loadDetailDate = async function (date, roomId, card) {
      const sequence = ++detailFetchSequence;
      const list = field('today-list');
      if (list) list.replaceChildren(el('div', 'text-center text-muted small py-3', 'Memuat jadwal...'));

      // Jika tanggal sama dengan tanggal pada kartu, gunakan data yang sudah tersedia.
      let cardData = {};
      try { cardData = JSON.parse(card.dataset.room || '{}'); } catch (e) { cardData = {}; }
      if (cardData.filter_date === date && Array.isArray(cardData.date_sessions)) {
        renderDetailSessions(date, cardData.date_sessions);
        return;
      }

      try {
        const url = new URL(window.location.href);
        url.searchParams.set('format', 'json');
        url.searchParams.set('date', date);
        url.searchParams.delete('keyword');
        const response = await fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const payload = await response.json();
        if (sequence !== detailFetchSequence || roomId !== detailRoomId) return;
        const room = (payload.rooms || []).find(function (item) { return String(item.id) === String(roomId); });
        renderDetailSessions(date, room && Array.isArray(room.date_sessions) ? room.date_sessions : []);
      } catch (error) {
        if (sequence !== detailFetchSequence) return;
        if (list) list.replaceChildren(el('div', 'text-center text-danger small py-3', 'Gagal memuat jadwal. Silakan coba lagi.'));
      }
    };

    if (detailDateInput) {
      detailDateInput.addEventListener('change', function () {
        if (!detailRoomCard || !detailRoomId) return;
        const selectedDate = this.value || todayIsoWib();
        loadDetailDate(selectedDate, detailRoomId, detailRoomCard);
      });
    }

    detailEl.addEventListener('show.bs.modal', function (event) {
      const card = cardOf(event.relatedTarget);
      if (!card || !card.dataset.room) return;
      activeCard = card;
      detailRoomCard = card;
      detailRoomId = card.dataset.roomId;
      const d = JSON.parse(card.dataset.room);
      const used = d.status === 'terpakai';
      const type = d.room_type || 'Lain-Lain';

      // textContent (bukan innerHTML) agar isi database tidak bisa menyisipkan HTML
      // Judul
      field('name').textContent = d.name;
      field('title').textContent = type + ' - ' + dash(d.building) + ' Lantai ' + d.floor;

      // Banner status
      field('status-banner').className = 'room-detail-status-bar ' + (used ? 'terpakai' : 'kosong');
      field('status-label').textContent = used ? 'TERPAKAI (IN USE)' : 'KOSONG (AVAILABLE)';
      if (d.filter_date) {
        const count = Array.isArray(d.date_sessions) ? d.date_sessions.length : 1;
        field('status-text').textContent = used
          ? 'Terdapat ' + count + ' jadwal/peminjaman pada tanggal ini.'
          : 'Tidak ada jadwal atau peminjaman pada tanggal ini.';
      } else {
        field('status-text').textContent = used
          ? (d.current_course ? 'Sedang berlangsung: ' + d.current_course
            : d.current_purpose ? 'Sedang dipinjam: ' + d.current_purpose
              : 'Ruangan sedang digunakan.')
          : 'Ruangan tidak sedang digunakan dan siap dialokasikan.';
      }

      // Tombol peminjaman hanya untuk ruangan kosong
      field('borrow').classList.toggle('d-none', used);

      // Foto + keterangan lokasi
      field('location').textContent = dash(d.building) + ' · Lantai ' + d.floor;
      const img = field('image');
      const placeholder = field('image-placeholder');
      if (d.image_path) {
        img.src = d.image_path;
        img.alt = d.name;
        img.classList.remove('d-none');
        placeholder.classList.add('d-none');
      } else {
        img.removeAttribute('src');
        img.classList.add('d-none');
        placeholder.classList.remove('d-none');
      }

      // Kartu info
      field('capacity').textContent = d.capacity + ' Mahasiswa';
      field('seating').textContent = [
        d.chairs !== null && d.chairs !== undefined ? d.chairs + ' kursi' : '',
        d.tables !== null && d.tables !== undefined ? d.tables + ' meja' : ''
      ].filter(Boolean).join(' · ');
      field('room-type').textContent = type;

      const sessionValue = field('session');
      const sessionSub = field('session-sub');
      if (used && d.current_course) {
        sessionValue.textContent = d.current_course;
        sessionSub.textContent = [d.current_lecturer, d.current_class,
        (d.current_start || '') + ' - ' + (d.current_end || '') + ' WIB'].filter(Boolean).join(' • ');
      } else if (used) {
        sessionValue.textContent = d.current_purpose ? 'Dipinjam' : 'Sedang Digunakan';
        sessionSub.textContent = [d.current_purpose, d.booking_class,
        (d.current_start && d.current_end) ? (d.current_start + ' - ' + d.current_end + ' WIB') : ''].filter(Boolean).join(' • ');
      } else {
        sessionValue.textContent = d.filter_date ? 'Tidak Ada Jadwal' : 'Tidak Ada Sesi Aktif';
        sessionSub.textContent = (d.free_from || OPEN_TIME) + ' - ' + (d.free_until || CLOSE_TIME) + ' WIB' + '  |  ' + 'Tersedia untuk booking';
      }
      sessionSub.title = sessionSub.textContent;   // teks panjang dipotong "..." oleh CSS; isi lengkap tampil saat kursor diarahkan

      // Fasilitas: dipecah per koma; "-" berarti kosong
      const chips = field('facilities');
      chips.replaceChildren();
      const items = (d.facilities || '').split(',')
        .map(function (t) { return t.trim(); })
        .filter(function (t) { return t && t !== '-'; });
      if (items.length === 0) {
        chips.appendChild(el('span', 'text-muted', 'Belum ada data fasilitas.'));
      } else {
        items.forEach(function (text) {
          const chip = el('span', 'facility-pill');
          chip.appendChild(el('i', 'bi bi-check2'));
          chip.appendChild(el('span', '', text));
          chips.appendChild(chip);
        });
      }

      // Filter tanggal jadwal pada modal detail.
      const mainDateInput = document.getElementById('filterTanggal');
      const initialDate = d.filter_date || (mainDateInput && mainDateInput.value) || todayIsoWib();
      if (detailDateInput) {
        detailDateInput.value = initialDate;
        loadDetailDate(initialDate, detailRoomId, card);
      } else {
        const now = nowWib();
        const todays = (allSchedules[card.dataset.roomId] || []).filter(function (session) { return Number(session.day) === now.day; });
        renderDetailSessions(todayIsoWib(), todays);
      }
    });
  }

  // ---------- Modal jadwal ruang ----------
  if (scheduleEl) {
    const sField = function (name) { return scheduleEl.querySelector('[data-field="' + name + '"]'); };
    const tabsBox = sField('sch-tabs');
    const tbody = sField('sch-rows');
    const tableWrap = sField('sch-table');
    const emptyBox = sField('sch-empty');
    const hasError = scheduleEl.dataset.error === '1';

    const dayShort = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    const dayFull = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    const DAY_COUNT = 5;   // jadwal hanya Senin-Jumat; ubah ke 7 kalau akhir pekan dipakai
    const TODAY = Number(scheduleEl.dataset.today) || 1;   // 1 = Senin ... 7 = Minggu (dari atribut data-today)

    let current = [];

    function td(text, className) {
      const cell = document.createElement('td');
      if (className) cell.className = className;
      cell.textContent = text;
      return cell;
    }

    function renderDay(day) {
      tabsBox.querySelectorAll('button').forEach(function (b) {
        b.classList.toggle('active', Number(b.dataset.day) === day);
      });

      const rows = current.filter(function (s) { return s.day === day; });
      tbody.replaceChildren();
      tableWrap.classList.toggle('d-none', rows.length === 0);
      emptyBox.classList.toggle('d-none', rows.length > 0);

      if (hasError) {
        emptyBox.textContent = 'Data jadwal tidak tersedia.';
      } else if (current.length === 0) {
        emptyBox.textContent = 'Ruangan ini belum memiliki jadwal kuliah.';
      } else {
        emptyBox.textContent = 'Tidak ada jadwal kuliah pada hari ' + dayFull[day - 1] + '.';
      }

      rows.forEach(function (s) {
        const tr = document.createElement('tr');

        const courseCell = document.createElement('td');
        const name = document.createElement('div');
        name.className = 'fw-semibold';
        name.textContent = s.course;
        const code = document.createElement('small');
        code.className = 'text-muted';
        code.textContent = s.code;
        courseCell.append(name, code);

        tr.append(td(s.start + ' - ' + s.end, 'fw-semibold text-nowrap'), courseCell, td(s.lecturer), td(s.classroom));
        tbody.appendChild(tr);
      });
    }

    // Tab hari dibuat sekali
    for (let day = 1; day <= DAY_COUNT; day++) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm btn-outline-primary';
      btn.dataset.day = day;
      btn.title = dayFull[day - 1] + (day === TODAY ? ' (hari ini)' : '');
      btn.textContent = dayShort[day - 1];
      if (day === TODAY) {
        const dot = document.createElement('i');
        dot.className = 'bi bi-circle-fill ms-1';
        dot.style.fontSize = '6px';
        btn.appendChild(dot);
      }
      btn.addEventListener('click', function () { renderDay(day); });
      tabsBox.appendChild(btn);
    }

    scheduleEl.addEventListener('show.bs.modal', function (event) {
      const card = cardOf(event.relatedTarget);
      if (!card || !card.dataset.room) return;
      activeCard = card;
      const d = JSON.parse(card.dataset.room);

      current = allSchedules[card.dataset.roomId] || [];
      sField('sch-name').textContent = 'Jadwal ' + d.name;
      sField('sch-location').textContent =
        d.building + ' \u00b7 Lantai ' + d.floor + ' \u00b7 ' + current.length + ' sesi per minggu';
      let targetDay = TODAY;
      const selectedDate = d.filter_date || (document.getElementById('filterTanggal') && document.getElementById('filterTanggal').value);
      if (selectedDate) {
        const parts = selectedDate.split('-').map(Number);
        if (parts.length === 3) {
          const jsDay = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2], 12, 0, 0)).getUTCDay();
          targetDay = jsDay === 0 ? 7 : jsDay;
        }
      }
      renderDay(targetDay <= DAY_COUNT ? targetDay : 1);   // buka di tab hari terpilih/hari ini (akhir pekan: Senin)
    });
  }
});

// ===================== Filter, pencarian, dan pagination =====================
document.addEventListener('DOMContentLoaded', function () {

  const PER_PAGE = 9;
  const grid = document.getElementById('roomCardsGrid');
  if (!grid) return;

  let allSchedules = {};
  try {
    allSchedules = JSON.parse(document.getElementById('roomSchedulesData')?.textContent || '{}') || {};
  } catch (e) { allSchedules = {}; }

  const nowWibHm = () => {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Jakarta', weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    }).formatToParts(new Date());
    const get = (t) => parts.find(p => p.type === t).value;
    return {
      day: { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 }[get('weekday')] || 0,
      time: get('hour') + ':' + get('minute')
    };
  };

  const computeFreeRange = (roomId) => {
    const now = nowWibHm();
    let from = '07:00', until = '17:30';
    (allSchedules[roomId] || []).forEach(s => {
      if (Number(s.day) !== now.day) return;
      if (s.end <= now.time && s.end > from) from = s.end;
      if (s.start > now.time && s.start < until) until = s.start;
    });
    return [from, until];
  };

  const fmtDot = (t) => (t ? String(t).slice(0, 5).replace(':', '.') : '');

  const formatShortDateId = (iso) => {
    if (!iso) return 'Status Saat Ini';
    const parts = iso.split('-').map(Number);
    if (parts.length !== 3) return 'Tanggal: ' + iso;
    const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2], 12, 0, 0));
    const formatted = new Intl.DateTimeFormat('id-ID', {
      timeZone: 'Asia/Jakarta', weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'
    }).format(dt);
    return 'Tanggal: ' + formatted;
  };

  const createEl = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };

  const cards = Array.from(grid.querySelectorAll('.room-card'));
  const dateInput = document.getElementById('filterTanggal');
  const state = {
    keyword: '',
    status: 'ALL',
    floor: 'ALL',
    cap: 'ALL',
    kelas: 'ALL',
    date: dateInput ? dateInput.value : '',
    page: 1
  };
  let fetchSeq = 0;

  const parseClasses = (c) => {
    try {
      const list = JSON.parse(c.dataset.classes || '[]');
      return Array.isArray(list) ? list : [];
    } catch (e) {
      return [];
    }
  };

  const matches = (c) => {
    const cap = +c.dataset.capacity;
    const classes = parseClasses(c);
    return (!state.keyword || c.dataset.name.includes(state.keyword))
      && (state.status === 'ALL' || c.dataset.status === state.status)
      && (state.floor === 'ALL' || c.dataset.floor === state.floor)
      && (state.cap === 'ALL'
        || (state.cap === 'LT30' && cap < 30)
        || (state.cap === '30-35' && cap >= 30 && cap <= 35)
        || (state.cap === 'GT35' && cap > 35))
      ;
  };

  const syncCardOccupancy = (card, d) => {
    const box = card.querySelector('.card-occupancy-info');
    if (!box) return;
    const status = (d.status || 'kosong').toLowerCase();
    box.className = 'card-occupancy-info ' + status;
    box.replaceChildren();

    if (d.filter_date) {
      const sessions = Array.isArray(d.date_sessions) ? d.date_sessions : [];
      if (status === 'terpakai' && sessions.length > 0) {
        const picked = (state.kelas !== 'ALL'
          ? sessions.find(s => s.classroom === state.kelas)
          : null) || sessions[0];
        const extra = sessions.length > 1 ? ` (+${sessions.length - 1} sesi lain)` : '';
        const titleWrap = createEl('div', 'occupancy-title');
        titleWrap.appendChild(createEl('span', 'card-status-dot red'));
        titleWrap.appendChild(createEl('span', '', picked.type === 'booking'
          ? 'Dibooking : ' + (picked.purpose || 'Peminjaman Ruang')
          : 'Terjadwal : ' + (picked.course || '-')));
        const subText = [
          picked.lecturer || '',
          picked.classroom || '',
          `${fmtDot(picked.start)} - ${fmtDot(picked.end)} WIB`
        ].filter(Boolean).join(' • ') + extra;
        box.append(titleWrap, createEl('div', 'occupancy-detail-sub', subText));
      } else {
        const titleWrap = createEl('div', 'occupancy-title');
        titleWrap.appendChild(createEl('span', 'card-status-dot green'));
        titleWrap.appendChild(createEl('span', '', 'Tidak Ada Jadwal pada Tanggal Ini'));
        box.append(titleWrap, createEl('div', 'occupancy-detail-sub', '07.00 - 17.30 WIB'));
      }
      return;
    }

    if (status === 'terpakai') {
      const titleWrap = createEl('div', 'occupancy-title');
      titleWrap.appendChild(createEl('span', 'card-status-dot red'));
      if (d.current_course) {
        titleWrap.appendChild(createEl('span', '', 'Saat Aktif : ' + d.current_course));
        const subText = `${d.current_lecturer || '-'} • ${d.current_class || '-'} • ${fmtDot(d.current_start)} - ${fmtDot(d.current_end)} WIB`;
        box.append(titleWrap, createEl('div', 'occupancy-detail-sub', subText));
      } else if (d.current_purpose) {
        titleWrap.appendChild(createEl('span', '', 'Saat Aktif : Dipinjam'));
        const subText = d.current_purpose + (d.booking_class ? ' • ' + d.booking_class : '');
        box.append(titleWrap, createEl('div', 'occupancy-detail-sub', subText));
      } else {
        titleWrap.appendChild(createEl('span', '', 'Saat Aktif : Sedang digunakan'));
        box.appendChild(titleWrap);
      }
    } else {
      const [from, until] = computeFreeRange(card.dataset.roomId);
      const titleWrap = createEl('div', 'occupancy-title');
      titleWrap.appendChild(createEl('span', 'card-status-dot green'));
      titleWrap.appendChild(createEl('span', '', 'Ruangan Kosong - Siap Digunakan'));
      box.append(titleWrap, createEl('div', 'occupancy-detail-sub', `${fmtDot(from)} - ${fmtDot(until)} WIB`));
    }
  };

  const syncCardAction = (card, status) => {
    const btn = card.querySelector('.btn-card-action');
    if (!btn) return;
    const isEmpty = status === 'kosong';
    btn.setAttribute('data-bs-target', isEmpty ? '#bookingModal' : '#modalRoomSchedule');
    const label = btn.querySelector('span:first-child');
    if (label) label.textContent = isEmpty ? 'Pinjam Ruangan' : 'Cek Jadwal';
  };

  const updateModeBadge = (isoDate, loading = false) => {
    const badge = document.getElementById('filterModeBadge');
    if (!badge) return;
    const isDate = Boolean(isoDate);
    badge.className = 'badge rounded-pill fw-semibold ' + (isDate
      ? 'bg-primary-subtle text-primary border border-primary-subtle'
      : 'bg-light text-secondary border');
    badge.textContent = loading ? 'Memuat data...' : formatShortDateId(isoDate);
  };

  const applyRoomPayload = (payload) => {
    const stats = payload.stats || {};
    const totalEl = document.getElementById('statTotalRooms');
    const inUseEl = document.getElementById('statInUseRooms');
    const availEl = document.getElementById('statAvailableRooms');
    const inUseSub = document.getElementById('statInUseSub');
    const availSub = document.getElementById('statAvailableSub');

    if (totalEl && stats.total !== undefined) totalEl.textContent = stats.total;
    if (inUseEl && stats.terpakai !== undefined) inUseEl.textContent = stats.terpakai;
    if (availEl && stats.kosong !== undefined) availEl.textContent = stats.kosong;
    if (inUseSub) inUseSub.textContent = payload.date ? 'Terjadwal / Dibooking' : 'Perkuliahan Aktif';
    if (availSub) availSub.textContent = payload.date ? 'Kosong Sepanjang Hari' : 'Siap Digunakan';

    const byId = new Map((payload.rooms || []).map(r => [String(r.id), r]));
    cards.forEach(card => {
      const r = byId.get(String(card.dataset.roomId));
      if (!r) return;
      const status = (r.status || 'kosong').toLowerCase();
      card.dataset.status = status.toUpperCase();
      card.dataset.classes = JSON.stringify(r.classes || []);
      card.dataset.room = JSON.stringify({
        name: r.name,
        building: r.building,
        floor: r.floor,
        capacity: r.capacity,
        chairs: r.chairs,
        tables: r.tables,
        facilities: r.facilities || '',
        is_active: r.is_active,
        status: status,
        image_path: r.image_path,
        room_type: r.room_type || 'Lain-Lain',
        current_course: r.current_course,
        current_lecturer: r.current_lecturer,
        current_class: r.current_class,
        current_start: r.current_start,
        current_end: r.current_end,
        current_purpose: r.current_purpose,
        booking_class: r.booking_class,
        free_from: r.free_from,
        free_until: r.free_until,
        classes: r.classes || [],
        date_sessions: r.date_sessions,
        filter_date: r.filter_date
      });

      const badge = card.querySelector('.room-status-badge');
      if (badge) {
        badge.className = 'room-status-badge ' + status;
        badge.replaceChildren(createEl('span', 'status-dot'), document.createTextNode(status.toUpperCase()));
      }
      syncCardAction(card, status);
      syncCardOccupancy(card, r);
    });

    updateModeBadge(payload.date || '');
  };

  const pageItems = (total, cur) => {
    const items = [];
    for (let p = 1; p <= total; p++) {
      if (p === 1 || p === total || Math.abs(p - cur) <= 1) items.push(p);
      else if (items[items.length - 1] !== '\u2026') items.push('\u2026');
    }
    return items;
  };

  const renderPagination = (totalPages) => {
    const wrap = document.getElementById('roomPagination');
    const nav = document.getElementById('roomPaginationNav');
    if (!wrap || !nav) return;
    if (totalPages === 0) {
      wrap.style.display = 'none';
      nav.innerHTML = '';
      return;
    }

    wrap.style.display = '';
    const isFirstPage = state.page <= 1;
    const isLastPage = state.page >= totalPages;

    let html = `<button type="button" class="pagination-button btn-prev" ${isFirstPage ? 'disabled' : `data-page="${state.page - 1}"`}>Sebelumnya</button>`;
    pageItems(totalPages, state.page).forEach(p => {
      if (p === '\u2026') {
        html += '<button type="button" class="pagination-button btn-page" disabled>\u2026</button>';
      } else {
        const activeClass = p === state.page ? 'active' : '';
        html += `<button type="button" class="pagination-button btn-page ${activeClass}" data-page="${p}">${p}</button>`;
      }
    });
    html += `<button type="button" class="pagination-button btn-next" ${isLastPage ? 'disabled' : `data-page="${state.page + 1}"`}>Berikutnya</button>`;
    nav.innerHTML = html;
  };

  const render = () => {
    const filtered = cards.filter(matches);
    const totalPages = Math.max(1, Math.ceil(filtered.length / PER_PAGE));
    state.page = Math.min(Math.max(1, state.page), totalPages);

    const start = (state.page - 1) * PER_PAGE;
    const visible = new Set(filtered.slice(start, start + PER_PAGE));
    cards.forEach(c => {
      // .room-card memakai "display: flex !important", jadi perlu style inline dengan !important
      if (visible.has(c)) {
        c.style.removeProperty('display');
        if (state.date && c.dataset.room) {
          try { syncCardOccupancy(c, JSON.parse(c.dataset.room)); } catch (e) { /* ignore */ }
        }
      } else {
        c.style.setProperty('display', 'none', 'important');
      }
    });

    const countEl = document.getElementById('showingCountText');
    if (countEl) {
      countEl.textContent = filtered.length
        ? `Menampilkan ${start + 1}\u2013${start + visible.size} dari ${filtered.length} Ruangan`
        : 'Tidak ada ruangan';
    }
    const empty = document.getElementById('noResultsState');
    if (empty) empty.style.display = filtered.length ? 'none' : '';

    renderPagination(filtered.length ? totalPages : 0);
  };

  // klik tombol halaman (event delegation)
  document.getElementById('roomPagination')?.addEventListener('click', (e) => {
    const btn = e.target.closest('button[data-page]');
    if (!btn) return;
    state.page = parseInt(btn.dataset.page, 10);
    render();
    grid.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  const setActivePill = (btn) => {
    document.querySelectorAll('.status-tab-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
  };

  Object.assign(window.app || (window.app = {}), {
    handleSearchInput(v) {
      state.keyword = v.trim().toLowerCase();
      state.page = 1;
      const clearBtn = document.getElementById('btnClearSearch');
      if (clearBtn) clearBtn.style.display = v ? 'flex' : 'none';
      const nextUrl = new URL(window.location.href);
      if (v.trim()) nextUrl.searchParams.set('keyword', v.trim());
      else nextUrl.searchParams.delete('keyword');
      window.history.replaceState({}, '', nextUrl.toString());
      render();
    },
    clearSearch() {
      const input = document.getElementById('quickSearchInput');
      if (input) input.value = '';
      this.handleSearchInput('');
    },
    applyFilters() {
      state.status = document.getElementById('filterStatus').value;
      state.floor = document.getElementById('filterLantai').value;
      state.cap = document.getElementById('filterKapasitas').value;
      state.page = 1;
      setActivePill(null);
      render();
    },
    handleDateChange(dateVal) {
      const nextDate = (dateVal || '').trim();
      const seq = ++fetchSeq;
      state.date = nextDate;
      state.page = 1;
      updateModeBadge(nextDate, true);

      const apiUrl = new URL(window.location.href);
      apiUrl.searchParams.delete('keyword');
      apiUrl.searchParams.set('format', 'json');
      if (nextDate) apiUrl.searchParams.set('date', nextDate);
      else apiUrl.searchParams.delete('date');

      const pageUrl = new URL(window.location.href);
      if (nextDate) pageUrl.searchParams.set('date', nextDate);
      else pageUrl.searchParams.delete('date');
      if (window.history && window.history.replaceState) {
        window.history.replaceState({}, '', pageUrl.toString());
      }

      fetch(apiUrl.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(res => {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.json();
        })
        .then(payload => {
          if (seq !== fetchSeq) return;
          applyRoomPayload(payload);
          render();
        })
        .catch(() => {
          if (seq !== fetchSeq) return;
          updateModeBadge(state.date);
          if (window.app && typeof window.app.showToast === 'function') {
            window.app.showToast('Gagal memuat data ruangan untuk tanggal tersebut.', 'error');
          }
        });
    },
    setQuickFilter(type, value, btn) {
      state.status = type === 'status' ? value : 'ALL';
      state.floor = type === 'floor' ? value : 'ALL';
      state.page = 1;
      document.getElementById('filterStatus').value = state.status;
      document.getElementById('filterLantai').value = state.floor;
      setActivePill(btn);
      render();
    },
    resetFilters() {
      const hadDate = Boolean(state.date);
      Object.assign(state, { keyword: '', status: 'ALL', floor: 'ALL', cap: 'ALL', page: 1 });
      ['filterStatus', 'filterLantai', 'filterKapasitas']
        .forEach(id => {
          const sel = document.getElementById(id);
          if (sel) sel.value = 'ALL';
        });
      const input = document.getElementById('quickSearchInput');
      if (input) input.value = '';
      const clearBtn = document.getElementById('btnClearSearch');
      if (clearBtn) clearBtn.style.display = 'none';
      if (dateInput) dateInput.value = '';
      setActivePill(document.querySelector('.status-tab-btn'));
      if (hadDate) {
        this.handleDateChange('');
      } else {
        render();
      }
    }
  });

  const initialSearchEl = document.getElementById('quickSearchInput');
  if (initialSearchEl && initialSearchEl.value.trim() !== '') {
    state.keyword = initialSearchEl.value.trim().toLowerCase();
    const clearBtn = document.getElementById('btnClearSearch');
    if (clearBtn) clearBtn.style.display = 'flex';
  }

  render();
});