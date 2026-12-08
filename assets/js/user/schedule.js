document.addEventListener('DOMContentLoaded', function () {
    const initScheduleTable = () => {
        const $ = window.jQuery;
        const tableEl = document.getElementById('masterScheduleTable');
        if (!$ || !$.fn || !$.fn.DataTable || !tableEl) return;

        // Hindari inisialisasi ganda jika sudah terpasang
        if ($.fn.DataTable.isDataTable(tableEl)) {
            return;
        }

        // Ambil pesan dinamis dari data-attribute tabel
        const emptyMsg = tableEl.dataset.emptyMsg || 'Tidak ada jadwal perkuliahan hari ini.';

        // Elemen kontrol filter
        const el = {
            q: document.getElementById('scheduleSearch'),
            room: document.getElementById('scheduleRoomFilter'),
            kelas: document.getElementById('scheduleClassFilter'),
            status: document.getElementById('scheduleStatusFilter'),
            date: document.getElementById('scheduleDateFilter'),
            reset: document.getElementById('scheduleResetBtn')
        };

        // Helper pesan kosong dinamis (akhir pekan berdasarkan tanggal terpilih vs hasil filter)
        const getEmptyTableMessage = () => {
            if (el.date && el.date.value) {
                const selectedDate = new Date(el.date.value + 'T00:00:00');
                if (!Number.isNaN(selectedDate.getTime())) {
                    const day = selectedDate.getDay() || 7;
                    if (day >= 6) {
                        const dayNames = { 6: 'Sabtu', 7: 'Minggu' };
                        return `Hari ini ${dayNames[day]} (akhir pekan), tidak ada perkuliahan. Jadwal hanya tersedia Senin–Jumat.`;
                    }
                }
            }
            return 'Tidak ada jadwal yang cocok dengan filter.';
        };

        // Helper gaya pesan kosong (akhir pekan / hasil filter kosong)
        const applyEmptyMessageStyle = ($container) => {
            $container.find('tbody td.dataTables_empty')
                .text(getEmptyTableMessage())
                .addClass('text-muted small')
                .css({
                    paddingTop: '1.15rem',
                    paddingBottom: '1.15rem'
                })
                .each(function () {
                    this.style.setProperty('font-size', '0.8125rem', 'important');
                    this.style.setProperty('font-weight', '400', 'important');
                    this.style.setProperty('color', '#6c757d', 'important');
                });
        };

        let table = null;

        // Daftarkan filter hari berdasarkan tanggal terpilih secara aman
        const hasDayFilter = Array.isArray($.fn.dataTable.ext.search) &&
            $.fn.dataTable.ext.search.some((fn) => fn._rimoraScheduleDayFilter);

        if (!hasDayFilter) {
            const dayFilterFn = function (settings, data, dataIndex) {
                if (settings.nTable !== tableEl) return true;
                if (!el.date || !el.date.value) return true;

                const selectedDate = new Date(el.date.value + 'T00:00:00');
                if (Number.isNaN(selectedDate.getTime())) return true;

                const selectedDay = selectedDate.getDay() || 7; // Senin=1 .. Jumat=5
                if (selectedDay >= 6) return false;

                if (!table) return true;
                const row = table.row(dataIndex).node();
                if (!row || !row.dataset) return false;

                const scheduleDay = parseInt(row.dataset.day, 10);
                if (Number.isNaN(scheduleDay)) return false;

                return scheduleDay === selectedDay;
            };
            dayFilterFn._rimoraScheduleDayFilter = true;
            $.fn.dataTable.ext.search.push(dayFilterFn);
        }

        // Inisialisasi DataTables
        table = $(tableEl).DataTable({
            dom: 't<"schedule-dt-footer"i>',
            paging: true,
            pageLength: 10,
            autoWidth: false,
            language: {
                zeroRecords: 'Tidak ada jadwal yang cocok dengan filter.',
                emptyTable: emptyMsg,
                info: 'Menampilkan _START_–_END_ dari _TOTAL_ jadwal',
                infoEmpty: '',
                infoFiltered: ''
            },
            drawCallback: function () {
                const api = this.api();
                const info = api.page.info();
                const $container = $(api.table().container());
                const $wrap = $('#schedulePagination');
                const $nav = $('#customPaginationNav');

                $wrap.css({
                    paddingTop: '0.4rem',
                    paddingBottom: '0.5rem'
                });

                // Pesan kosong (akhir pekan / hasil filter) & penyembunyian info saat 0 data
                const $info = $container.find('.schedule-dt-footer, .dataTables_info, #masterScheduleTable_info');
                if (info.recordsDisplay === 0) {
                    applyEmptyMessageStyle($container);
                    $info.each(function () {
                        this.style.setProperty('display', 'none', 'important');
                    });
                    $info.removeClass('w-100 text-center text-muted small');
                } else {
                    $info.each(function () {
                        this.style.setProperty('display', 'block', 'important');
                        this.style.setProperty('width', '100%', 'important');
                        this.style.setProperty('text-align', 'center', 'important');
                        this.style.setProperty('font-size', '0.8125rem', 'important');
                        this.style.setProperty('font-weight', '400', 'important');
                        this.style.setProperty('color', '#6c757d', 'important');
                        this.style.setProperty('line-height', '1.4', 'important');
                        this.style.setProperty('margin-top', '0.25rem', 'important');
                        this.style.setProperty('margin-bottom', '0.15rem', 'important');
                    });
                    $info.addClass('w-100 text-center text-muted small');
                }

                // Selalu tampilkan pagination
                $wrap.show();
                $nav.empty();

                const totalPages = Math.max(1, info.pages);
                const currentPage = Math.min(Math.max(0, info.page), totalPages - 1);
                const isFirstPage = currentPage <= 0;
                const isLastPage = currentPage >= totalPages - 1;

                $nav.append(
                    `<button type="button" class="pagination-button btn-prev" ${isFirstPage ? 'disabled' : ''}>Sebelumnya</button>`
                );

                const delta = 1;
                const pagesToShow = new Set([0, totalPages - 1]);

                for (let i = Math.max(0, currentPage - delta); i <= Math.min(totalPages - 1, currentPage + delta); i++) {
                    pagesToShow.add(i);
                }

                const sortedPages = Array.from(pagesToShow).sort((a, b) => a - b);
                let prevPage = null;

                sortedPages.forEach((p) => {
                    if (prevPage !== null && p - prevPage > 1) {
                        $nav.append(
                            `<span class="pagination-ellipsis d-inline-flex align-items-center justify-content-center px-2" aria-hidden="true">...</span>`
                        );
                    }

                    const activeClass = currentPage === p ? 'active' : '';
                    $nav.append(
                        `<button type="button" class="pagination-button btn-page ${activeClass}" data-page="${p}">${p + 1}</button>`
                    );

                    prevPage = p;
                });

                $nav.append(
                    `<button type="button" class="pagination-button btn-next" ${isLastPage ? 'disabled' : ''}>Berikutnya</button>`
                );
            }
        });

        // Event klik pada tombol pagination kustom
        $('#customPaginationNav').off('click').on('click', '.btn-page', function () {
            const pageNum = parseInt($(this).data('page'), 10);
            if (!isNaN(pageNum)) {
                table.page(pageNum).draw('page');
            }
        });

        $('#customPaginationNav').on('click', '.btn-prev', function () {
            table.page('previous').draw('page');
        });

        $('#customPaginationNav').on('click', '.btn-next', function () {
            table.page('next').draw('page');
        });

        const exact = (value) => {
            return value ? '^\\s*' + value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*$' : '';
        };
    const exactToken = (value) => {
        return value ? '(?:^|\\/)\\s*' + value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*(?:$|\\/)' : '';
    };

        let isApplyingFilters = false;
        const applyFilters = () => {
            if (!table || isApplyingFilters) return;
            isApplyingFilters = true;
            try {
                if (el.q) table.search(el.q.value || '');
                if (el.room) table.column(1).search(exact(el.room.value), true, false);
                if (el.kelas) table.column(4).search(exact(el.kelas.value), true, false);
                if (el.status) table.column(5).search(exact(el.status.value), true, false);
                table.draw();
            } finally {
                isApplyingFilters = false;
            }
        };

        if (el.q) el.q.addEventListener('input', applyFilters);
        if (el.date) el.date.addEventListener('change', applyFilters);

        // Inisialisasi Searchable Select (Select2 atau TomSelect) secara aman
        try {
            if (typeof $.fn.select2 === 'function') {
                $('.js-searchable-select').each(function () {
                    const $this = $(this);
                    if (!$this.hasClass('select2-hidden-accessible')) {
                        $this.select2({
                            theme: 'bootstrap-5',
                            placeholder: $this.find('option:first').text() || 'Pilih opsi',
                            allowClear: true,
                            width: '100%'
                        });
                    }
                });
                $('.js-searchable-select').off('change.rimoraSchedule').on('change.rimoraSchedule', applyFilters);

                if (el.status && !$(el.status).hasClass('select2-hidden-accessible')) {
                    $(el.status).select2({
                        theme: 'bootstrap-5',
                        minimumResultsForSearch: Infinity,
                        width: '100%'
                    });
                }
                if (el.status) {
                    $(el.status).off('change.rimoraScheduleStatus').on('change.rimoraScheduleStatus', applyFilters);
                }
            } else if (window.TomSelect) {
                document.querySelectorAll('select.js-searchable-select').forEach((sel) => {
                    if (!sel.tomselect) {
                        new TomSelect(sel, {
                            placeholder: sel.options.length ? sel.options[0].text : '',
                            maxOptions: null,
                            plugins: { clear_button: { title: 'Hapus pilihan' } },
                            onChange: applyFilters
                        });
                    }
                });
                if (el.status) el.status.addEventListener('change', applyFilters);
            } else {
                if (el.room) el.room.addEventListener('change', applyFilters);
                if (el.kelas) el.kelas.addEventListener('change', applyFilters);
                if (el.status) el.status.addEventListener('change', applyFilters);
            }
        } catch (err) {
            console.warn('Inisialisasi dropdown filter mengalami kendala:', err);
        }

        // Tombol Reset
        if (el.reset) {
            el.reset.addEventListener('click', function () {
                if (el.q) el.q.value = '';

                if (el.date) {
                    const today = new Date();
                    const year = today.getFullYear();
                    const month = String(today.getMonth() + 1).padStart(2, '0');
                    const day = String(today.getDate()).padStart(2, '0');
                    el.date.value = `${year}-${month}-${day}`;
                }

                if (typeof $.fn.select2 === 'function') {
                    if (el.status) $(el.status).val('').trigger('change.select2');
                    $('#scheduleRoomFilter').val('').trigger('change.select2');
                    $('#scheduleClassFilter').val('').trigger('change.select2');
                } else {
                    if (el.status) el.status.value = '';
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

        // Terapkan filter awal setelah semua kontrol siap
        applyFilters();
    };

    initScheduleTable();
    window.addEventListener('load', initScheduleTable);
});