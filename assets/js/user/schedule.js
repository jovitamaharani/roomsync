document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery;
    const tableEl = document.getElementById('masterScheduleTable');
    if (!$ || !$.fn.DataTable || !tableEl) return;

    // Ambil pesan dinamis dari data-attribute tabel
    const emptyMsg = tableEl.dataset.emptyMsg || 'Tidak ada jadwal perkuliahan hari ini.';

    // 1. Inisialisasi DataTables
    const table = $('#masterScheduleTable').DataTable({
        dom: 't<"schedule-dt-footer"i>',
        paging: true,
        pageLength: 2,
        autoWidth: false,
        language: {
            zeroRecords: 'Tidak ada jadwal yang cocok dengan filter.',
            emptyTable: emptyMsg,
            info: 'Menampilkan _START_–_END_ dari _TOTAL_ jadwal',
            infoEmpty: '',
            infoFiltered: ''
        },
        drawCallback: function () {
            const info = this.api().page.info();
            const $nav = $('#customPaginationNav');
            $nav.empty();

            if (info.pages <= 1) {
                $('#schedulePagination').hide();
                return;
            }
            $('#schedulePagination').show();

            const prevDisabled = info.page === 0 ? 'disabled' : '';
            $nav.append(`<button type="button" class="pagination-button btn-prev" ${prevDisabled}>Sebelumnya</button>`);

            for (let i = 0; i < info.pages; i++) {
                const activeClass = info.page === i ? 'active' : '';
                $nav.append(`<button type="button" class="pagination-button btn-page ${activeClass}" data-page="${i}">${i + 1}</button>`);
            }

            const nextDisabled = info.page === info.pages - 1 ? 'disabled' : '';
            $nav.append(`<button type="button" class="pagination-button btn-next" ${nextDisabled}>Berikutnya</button>`);
        }
    });

    // Event klik pada tombol pagination buatan sendiri
    $('#customPaginationNav').on('click', '.btn-page', function () {
        const pageNum = parseInt($(this).data('page'), 10);
        table.page(pageNum).draw('page');
    });

    $('#customPaginationNav').on('click', '.btn-prev', function () {
        table.page('previous').draw('page');
    });

    $('#customPaginationNav').on('click', '.btn-next', function () {
        table.page('next').draw('page');
    });

    // 2. Elemen Kontrol Filter
    const el = {
        q: document.getElementById('scheduleSearch'),
        room: document.getElementById('scheduleRoomFilter'),
        kelas: document.getElementById('scheduleClassFilter'),
        status: document.getElementById('scheduleStatusFilter'),
        date: document.getElementById('scheduleDateFilter'),
        reset: document.getElementById('scheduleResetBtn')
    };

    // Filter jadwal berdasarkan hari dari tanggal yang dipilih
    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
        if (settings.nTable !== tableEl) return true;

        if (!el.date || !el.date.value) return true;

        const selectedDate = new Date(el.date.value + 'T00:00:00');
        const selectedDay = selectedDate.getDay() || 7;

        const row = table.row(dataIndex).node();
        const scheduleDay = parseInt(row.dataset.day, 10);

        return scheduleDay === selectedDay;
    });


    const exact = (value) => {
        return value ? '^\\s*' + value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*$' : '';
    };

    const applyFilters = () => {
        if (el.q) table.search(el.q.value);
        if (el.room) table.column(1).search(exact(el.room.value), true, false);
        if (el.kelas) table.column(4).search(exact(el.kelas.value), true, false);
        if (el.status) table.column(5).search(exact(el.status.value), true, false);
        table.draw();
    };

    if (el.q) el.q.addEventListener('input', applyFilters);
    if (el.status) el.status.addEventListener('change', applyFilters);
    if (el.date) el.date.addEventListener('change', applyFilters);

    // 3. Inisialisasi Searchable Select (Mendukung Select2 atau TomSelect)
    if (typeof $.fn.select2 === 'function') {
        $('.js-searchable-select').each(function () {
            const $this = $(this);
            $this.select2({
                theme: 'bootstrap-5',
                placeholder: $this.find('option:first').text() || 'Pilih opsi',
                allowClear: true,
                width: '100%'
            });
        });
        $('.js-searchable-select').on('change', applyFilters);
    } else if (window.TomSelect) {
        document.querySelectorAll('select.js-searchable-select').forEach((sel) => {
            new TomSelect(sel, {
                placeholder: sel.options.length ? sel.options[0].text : '',
                maxOptions: null,
                plugins: { clear_button: { title: 'Hapus pilihan' } },
                onChange: applyFilters
            });
        });
    } else {
        if (el.room) el.room.addEventListener('change', applyFilters);
        if (el.kelas) el.kelas.addEventListener('change', applyFilters);
    }

    // 4. Tombol Reset
    if (el.reset) {
        el.reset.addEventListener('click', function () {
            if (el.q) el.q.value = '';

            if (el.status) {
                $(el.status).val('').trigger('change');
            }

            if (el.date) {
                const today = new Date();
                const year = today.getFullYear();
                const month = String(today.getMonth() + 1).padStart(2, '0');
                const day = String(today.getDate()).padStart(2, '0');

                el.date.value = `${year}-${month}-${day}`;
            }

            if (typeof $.fn.select2 === 'function') {
                $('#scheduleRoomFilter').val('').trigger('change.select2');
                $('#scheduleClassFilter').val('').trigger('change.select2');
            } else {
                if (el.room) {
                    if (el.room.tomselect) el.room.tomselect.clear(true);
                    else el.room.value = '';
                }
                if (el.kelas) {
                    if (el.kelas.tomselect) el.kelas.tomselect.clear(true);
                    else el.kelas.value = '';
                }
            }

            applyFilters();
        });
    }

    // Terapkan seluruh filter saat halaman pertama kali dibuka
    applyFilters();

    // Inisialisasi Select2 khusus Status (Tampilan seragam, TANPA kotak pencarian)
    $('#scheduleStatusFilter').select2({
        theme: 'bootstrap-5',
        minimumResultsForSearch: Infinity,
        width: '100%'
    }).on('change', applyFilters);
});