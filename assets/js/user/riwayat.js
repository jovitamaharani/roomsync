document.addEventListener('DOMContentLoaded', function () {
    const initRiwayatTable = () => {
        const $ = window.jQuery;
        const tableEl = document.getElementById('userOccupancyTable');
        if (!$ || !$.fn || !$.fn.DataTable || !tableEl) return;

        if ($.fn.DataTable.isDataTable(tableEl)) {
            return;
        }

        const $table = $(tableEl);
        const $nav = $('#riwayatPaginationNav');
        const $wrap = $('#riwayatPagination');

        // 1. Inisialisasi Select2 secara aman
        try {
            if (typeof $.fn.select2 === 'function') {
                if (!$('#logFilterType').hasClass('select2-hidden-accessible')) {
                    $('#logFilterType').select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        placeholder: 'Pilih Jenis Riwayat',
                        allowClear: true,
                        minimumResultsForSearch: Infinity
                    });
                }

                if (!$('#logFilterRoom').hasClass('select2-hidden-accessible')) {
                    $('#logFilterRoom').select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        placeholder: 'Pilih Ruangan',
                        allowClear: true
                    });
                }
            }
        } catch (err) {
            console.warn('Inisialisasi Select2 Riwayat mengalami kendala:', err);
        }

        // 2. Inisialisasi DataTables dengan pagination ellipsis di drawCallback
        const table = $table.DataTable({
            dom: 't<"riwayat-dt-footer"i>',
            paging: true,
            pageLength: 10,
            autoWidth: false,
            order: [[0, 'desc']],
            columnDefs: [
                { targets: 6, orderable: false, searchable: false }
            ],
            language: {
                emptyTable: 'Belum ada riwayat penggunaan ruangan pada periode ini.',
                zeroRecords: 'Tidak ada riwayat aktivitas yang cocok dengan filter.',
                info: 'Menampilkan _START_–_END_ dari _TOTAL_ riwayat',
                infoEmpty: '',
                infoFiltered: ''
            },
            drawCallback: function () {
                const api = this.api();
                const info = api.page.info();
                const $container = $(api.table().container());
                const $currentWrap = $('#riwayatPagination');
                const $currentNav = $('#riwayatPaginationNav');

                $container.find('tbody td.dataTables_empty').css({
                    paddingTop: '1.25rem',
                    paddingBottom: '1.25rem'
                });
                $currentWrap.css({
                    paddingTop: '0.5rem',
                    paddingBottom: '0.5rem'
                });

                const $info = $container.find('.riwayat-dt-footer, .dataTables_info, #userOccupancyTable_info');
                if (info.recordsDisplay === 0) {
                    $info.hide().removeClass('w-100 text-center text-muted mt-1 mb-1');
                } else {
                    $info.show()
                        .addClass('w-100 text-center text-muted mt-1 mb-1')
                        .css('font-size', '0.8125rem');
                }

                $currentWrap.show();
                $currentNav.empty();

                const totalPages = Math.max(1, info.pages);
                const currentPage = Math.min(Math.max(0, info.page), totalPages - 1);
                const isFirstPage = currentPage <= 0;
                const isLastPage = currentPage >= totalPages - 1;

                $currentNav.append(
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
                        $currentNav.append(
                            `<span class="pagination-ellipsis d-inline-flex align-items-center justify-content-center px-2" aria-hidden="true">...</span>`
                        );
                    }

                    const activeClass = currentPage === p ? 'active' : '';
                    $currentNav.append(
                        `<button type="button" class="pagination-button btn-page ${activeClass}" data-page="${p}">${p + 1}</button>`
                    );

                    prevPage = p;
                });

                $currentNav.append(
                    `<button type="button" class="pagination-button btn-next" ${isLastPage ? 'disabled' : ''}>Berikutnya</button>`
                );
            }
        });

        // 3. Event klik pagination
        $nav.off('click').on('click', '.btn-page', function () {
            const pageNum = parseInt($(this).data('page'), 10);
            if (!isNaN(pageNum)) {
                table.page(pageNum).draw('page');
            }
        });

        $nav.on('click', '.btn-prev', function () {
            table.page('previous').draw('page');
        });

        $nav.on('click', '.btn-next', function () {
            table.page('next').draw('page');
        });

        const exact = (value) => {
            return value ? '^\\s*' + value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*$' : '';
        };

        const labelMap = {
            booking: 'Peminjaman',
            schedule: 'Jadwal Kuliah',
            report: 'Laporan Kelas',
            bubar: 'Laporan Kelas',
            other: 'Lainnya'
        };

        const applyFilters = () => {
            const keyword = $('#logSearchKeyword').val() || '';
            const typeVal = $('#logFilterType').val() || '';
            const roomVal = $('#logFilterRoom').val() || '';

            table.search(keyword);

            if (!typeVal || typeVal === 'ALL') {
                table.column(2).search('');
            } else {
                const targetText = labelMap[typeVal] || typeVal;
                table.column(2).search(exact(targetText), true, false);
            }

            if (!roomVal || roomVal === 'ALL') {
                table.column(1).search('');
            } else {
                table.column(1).search(exact(roomVal), true, false);
            }

            table.draw();
        };

        // 4. Event Filter
        $('#logSearchKeyword').off('input.rimoraRiwayat').on('input.rimoraRiwayat', applyFilters);
        $('#logFilterType').off('change.rimoraRiwayat').on('change.rimoraRiwayat', applyFilters);
        $('#logFilterRoom').off('change.rimoraRiwayat').on('change.rimoraRiwayat', applyFilters);

        // 5. Tombol Reset
        $('#btnResetFilter').off('click.rimoraRiwayat').on('click.rimoraRiwayat', function () {
            $('#logSearchKeyword').val('');

            try {
                if (typeof $.fn.select2 === 'function') {
                    $('#logFilterType').val('').trigger('change.select2');
                    $('#logFilterRoom').val('').trigger('change.select2');
                } else {
                    $('#logFilterType').val('');
                    $('#logFilterRoom').val('');
                }
            } catch (err) {
                $('#logFilterType').val('');
                $('#logFilterRoom').val('');
            }

            table.search('').columns().search('').draw();
        });
    };

    initRiwayatTable();
    window.addEventListener('load', initRiwayatTable);
});