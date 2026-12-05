document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery;
    const tableEl = document.getElementById('userOccupancyTable');
    if (!$ || !$.fn.DataTable || !tableEl) return;

    const $table = $(tableEl);
    const $nav = $('#riwayatPaginationNav');
    const $wrap = $('#riwayatPagination');

    // 1. Inisialisasi Select2
    if (typeof $.fn.select2 === 'function') {
        $('#logFilterType').select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Pilih Jenis Riwayat',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#logFilterRoom').select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Pilih Ruangan',
            allowClear: true
        });
    }

    // 2. Inisialisasi DataTables dengan pagination custom di drawCallback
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
            const $wrap = $('#riwayatPagination');
            const $nav = $('#riwayatPaginationNav');

            // Rapikan padding baris kosong & jarak pagination agar tidak terlalu jauh
            $container.find('tbody td.dataTables_empty').css({
                paddingTop: '1.25rem',
                paddingBottom: '1.25rem'
            });
            $wrap.css({
                paddingTop: '0.5rem',
                paddingBottom: '0.5rem'
            });

            // Info ukuran kecil, rata tengah, dan disembunyikan saat 0 data
            const $info = $container.find('.riwayat-dt-footer, .dataTables_info');
            if (info.recordsDisplay === 0) {
                $info.hide().removeClass('w-100 text-center text-muted mt-1 mb-1');
            } else {
                $info.show()
                    .addClass('w-100 text-center text-muted mt-1 mb-1')
                    .css('font-size', '0.8125rem');
            }

            // Selalu tampilkan pagination
            $wrap.show();
            $nav.empty();

            const totalPages = Math.max(1, info.pages);
            const isFirstPage = info.page <= 0;
            const isLastPage = info.page >= totalPages - 1;

            $nav.append(
                `<button type="button" class="pagination-button btn-prev" ${isFirstPage ? 'disabled' : ''}>Sebelumnya</button>`
            );

            for (let i = 0; i < totalPages; i++) {
                const activeClass = info.page === i ? 'active' : '';
                $nav.append(
                    `<button type="button" class="pagination-button btn-page ${activeClass}" data-page="${i}">${i + 1}</button>`
                );
            }

            $nav.append(
                `<button type="button" class="pagination-button btn-next" ${isLastPage ? 'disabled' : ''}>Berikutnya</button>`
            );
        }
    });

    // Event klik pada tombol pagination buatan sendiri
    $nav.on('click', '.btn-page', function () {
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

    // 3. Event Filter
    $('#logSearchKeyword').on('input', applyFilters);
    $('#logFilterType').on('change', applyFilters);
    $('#logFilterRoom').on('change', applyFilters);

    // 4. Tombol Reset
    $('#btnResetFilter').on('click', function () {
        $('#logSearchKeyword').val('');

        if (typeof $.fn.select2 === 'function') {
            $('#logFilterType').val('').trigger('change.select2');
            $('#logFilterRoom').val('').trigger('change.select2');
        } else {
            $('#logFilterType').val('');
            $('#logFilterRoom').val('');
        }

        table.search('').columns().search('').draw();
    });
});