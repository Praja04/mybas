<div class="tab-pane fade" id="supplier-pending" role="tabpanel" aria-labelledby="supplier-pending-tab">
    <div class="row justify-content-center my-4">
        <div class="col-lg-12">
            <div class="card shadow-sm">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light">
                    <div>
                        <h5 class="card-title mb-1 fw-bold text-dark">
                            <i class="mdi mdi-clock-outline text-warning me-1"></i>
                            Antrian Hold Check-in Supplier (00:00 – 06:59 WIB &amp; Akhir Pekan)
                        </h5>
                        <small class="text-muted">
                            Data check-in harian pukul <strong>00:00 – 06:59 WIB</strong> dan akhir pekan (<strong>Sabtu ≥ 16:00 WIB s/d Minggu</strong>) ditahan sementara di sini dan akan otomatis dipindahkan ke tabel transaksi utama oleh scheduler pada pukul <strong>07:00 WIB</strong> (Senin <strong>07:00 WIB</strong> untuk akhir pekan) dengan jam check-in <strong>07:00:00</strong>.
                        </small>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnRefreshPending">
                            <i class="mdi mdi-refresh me-1"></i> Refresh
                        </button>
                        @if (!empty($canReleasePending))
                            <button type="button" class="btn btn-sm btn-success" id="btnReleaseAllPending" disabled>
                                <i class="mdi mdi-send-check me-1"></i> Rilis Semua Sekarang
                            </button>
                        @endif
                    </div>
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0" id="tablePendingSupplier">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width: 50px;">No</th>
                                    <th>ID Transaksi</th>
                                    <th>Nama Supir / Kernet</th>
                                    <th>Keterangan</th>
                                    <th>Perusahaan</th>
                                    <th>No. Polisi</th>
                                    <th>No. Kartu</th>
                                    <th>Jam Check-in Asli</th>
                                    <th>Jadwal Rilis</th>
                                    <th class="text-center" style="width: 190px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="pendingSupplierBody">
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        Memuat data antrian...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Riwayat Rilis Hari Ini --}}
            <div class="card shadow-sm mt-4">
                <div class="card-header bg-light">
                    <h6 class="card-title mb-0 fw-semibold text-secondary">
                        <i class="mdi mdi-check-decagram text-success me-1"></i>
                        Riwayat Data Hold yang Sudah Dirilis Hari Ini
                    </h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width: 50px;">No</th>
                                    <th>ID Transaksi</th>
                                    <th>Nama Supir / Kernet</th>
                                    <th>Perusahaan</th>
                                    <th>No. Polisi</th>
                                    <th>Jam Asli Input</th>
                                    <th>Waktu Dirilis</th>
                                    <th>Dirilis Oleh</th>
                                </tr>
                            </thead>
                            <tbody id="releasedTodayBody">
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-3">
                                        Belum ada data yang dirilis hari ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const URL_PENDING_LIST = "{{ route('ajax.pos-security.visitor-transaksi.pending.list') }}";
    const URL_RELEASE_ALL = "{{ route('ajax.pos-security.visitor-transaksi.pending.release-all') }}";
    const URL_RELEASE_ONE = "{{ url('/supplier/pending') }}";
    const CSRF_TOKEN = "{{ csrf_token() }}";
    const IS_ADMIN_RELEASE = {{ !empty($canReleasePending) ? 'true' : 'false' }};

    function escapeHtml(text) {
        if (text === null || text === undefined) return '-';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function loadPendingList() {
        $('#pendingSupplierBody').html(
            '<tr><td colspan="10" class="text-center text-muted py-4"><i class="mdi mdi-loading mdi-spin me-1"></i> Memuat data antrian...</td></tr>'
        );

        $.ajax({
            url: URL_PENDING_LIST,
            type: 'GET',
            success: function (res) {
                const pending = res.data || [];
                const released = res.released_today || [];
                const count = res.pending_count || 0;
                const canRelease = IS_ADMIN_RELEASE && Boolean(res.can_release);

                $('#pendingBadgeCount').text(count);
                if (canRelease) {
                    $('#btnReleaseAllPending').prop('disabled', count === 0);
                }

                if (pending.length === 0) {
                    $('#pendingSupplierBody').html(
                        '<tr><td colspan="10" class="text-center text-muted py-4">Tidak ada data transporter yang sedang di-hold.</td></tr>'
                    );
                } else {
                    let rows = '';
                    pending.forEach(function (item, idx) {
                        const releaseBtnHtml = canRelease
                            ? `<button type="button" class="btn btn-sm btn-success btn-release-pending"
                                    data-id="${item.id}" data-trn="${escapeHtml(item.trnvisitorid)}" data-nopol="${escapeHtml(item.nopol)}">
                                    <i class="mdi mdi-send-check"></i> Rilis
                                </button>`
                            : '';

                        rows += `
                            <tr>
                                <td class="text-center">${idx + 1}</td>
                                <td><span class="fw-semibold text-primary">${escapeHtml(item.trnvisitorid)}</span></td>
                                <td class="text-uppercase">${escapeHtml(item.namavisitor)}</td>
                                <td><span class="badge bg-info-subtle text-info">${escapeHtml(item.keterangan)}</span></td>
                                <td>${escapeHtml(item.namacomp)}</td>
                                <td><span class="fw-bold">${escapeHtml(item.nopol)}</span></td>
                                <td>${escapeHtml(item.no_kartu || '-')}</td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        ${escapeHtml(item.actual_datein)} ${escapeHtml((item.actual_timein || '').substring(0, 5))} WIB
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-warning text-dark">
                                        ${escapeHtml(item.scheduled_datein)} ${escapeHtml((item.scheduled_timein || '07:00:00').substring(0, 5))} WIB
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-1">
                                        ${releaseBtnHtml}
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-cancel-pending"
                                            data-id="${item.id}" data-trn="${escapeHtml(item.trnvisitorid)}" data-nopol="${escapeHtml(item.nopol)}" title="Batalkan antrian">
                                            <i class="mdi mdi-close"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    });
                    $('#pendingSupplierBody').html(rows);
                }

                if (released.length === 0) {
                    $('#releasedTodayBody').html(
                        '<tr><td colspan="8" class="text-center text-muted py-3">Belum ada data hold yang dirilis hari ini.</td></tr>'
                    );
                } else {
                    let relRows = '';
                    released.forEach(function (item, idx) {
                        const byLabel = item.released_by_label || item.released_by || 'Manual';
                        const byBadge = item.released_by === 'scheduler'
                            ? '<span class="badge bg-primary">Scheduler Otomatis</span>'
                            : '<span class="badge bg-secondary">' + escapeHtml(byLabel) + '</span>';

                        relRows += `
                            <tr>
                                <td class="text-center">${idx + 1}</td>
                                <td><span class="fw-semibold">${escapeHtml(item.trnvisitorid)}</span></td>
                                <td class="text-uppercase">${escapeHtml(item.namavisitor)}</td>
                                <td>${escapeHtml(item.namacomp)}</td>
                                <td><span class="fw-bold">${escapeHtml(item.nopol)}</span></td>
                                <td>${escapeHtml(item.actual_datein)} ${escapeHtml((item.actual_timein || '').substring(0, 5))} WIB</td>
                                <td><span class="text-success fw-semibold">${escapeHtml(item.released_at || '-')}</span></td>
                                <td>${byBadge}</td>
                            </tr>
                        `;
                    });
                    $('#releasedTodayBody').html(relRows);
                }
            },
            error: function () {
                $('#pendingSupplierBody').html(
                    '<tr><td colspan="10" class="text-center text-danger py-4">Gagal memuat data antrian. Silakan coba refresh.</td></tr>'
                );
            }
        });
    }

    $(document).ready(function () {
        // Load saat tab Antrian Hold dibuka
        $('#supplier-pending-tab').on('shown.bs.tab', function () {
            loadPendingList();
        });

        $('#btnRefreshPending').on('click', function () {
            loadPendingList();
        });

        // Rilis manual satu item
        $(document).on('click', '.btn-release-pending', function () {
            const id = $(this).data('id');
            const trn = $(this).data('trn');
            const nopol = $(this).data('nopol');

            Swal.fire({
                icon: 'question',
                title: 'Rilis Manual ke Transaksi Utama?',
                html: `Data <strong>${trn}</strong> (Nopol: <strong>${nopol}</strong>) akan langsung dimasukkan ke tabel transaksi utama.<br><small class="text-muted">Jika sudah >= jadwal rilis (07:00 WIB), jam check-in diset ke 07:00:00. Jika sebelum jadwal rilis, menggunakan jam saat ini.</small>`,
                showCancelButton: true,
                confirmButtonText: 'Ya, Rilis Sekarang',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#198754'
            }).then(function (result) {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: `${URL_RELEASE_ONE}/${id}/release`,
                    type: 'POST',
                    data: { _token: CSRF_TOKEN },
                    success: function (res) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil Dirilis!',
                            text: res.message || 'Data berhasil dipindahkan ke transaksi utama.',
                        });
                        loadPendingList();
                    },
                    error: function (xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal merilis data.';
                        Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
                    }
                });
            });
        });

        // Rilis semua item pending
        $('#btnReleaseAllPending').on('click', function () {
            Swal.fire({
                icon: 'question',
                title: 'Rilis Semua Antrian Hold?',
                text: 'Seluruh data transporter yang masih berstatus pending akan langsung dipindahkan ke tabel transaksi utama.',
                showCancelButton: true,
                confirmButtonText: 'Ya, Rilis Semua',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#198754'
            }).then(function (result) {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: URL_RELEASE_ALL,
                    type: 'POST',
                    data: { _token: CSRF_TOKEN },
                    success: function (res) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Selesai!',
                            text: res.message || 'Semua antrian berhasil dirilis.',
                        });
                        loadPendingList();
                    },
                    error: function (xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal merilis semua antrian.';
                        Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
                    }
                });
            });
        });

        // Batalkan satu item pending
        $(document).on('click', '.btn-cancel-pending', function () {
            const id = $(this).data('id');
            const trn = $(this).data('trn');
            const nopol = $(this).data('nopol');

            Swal.fire({
                icon: 'warning',
                title: 'Batalkan Data Antrian?',
                html: `Data <strong>${trn}</strong> (Nopol: <strong>${nopol}</strong>) akan dibatalkan dan tidak akan dirilis ke transaksi utama.`,
                showCancelButton: true,
                confirmButtonText: 'Ya, Batalkan',
                cancelButtonText: 'Tutup',
                confirmButtonColor: '#dc3545'
            }).then(function (result) {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: `${URL_RELEASE_ONE}/${id}/cancel`,
                    type: 'POST',
                    data: { _token: CSRF_TOKEN },
                    success: function (res) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Dibatalkan',
                            text: res.message || 'Data antrian berhasil dibatalkan.',
                        });
                        loadPendingList();
                    },
                    error: function (xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal membatalkan data.';
                        Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
                    }
                });
            });
        });
    });
})();
</script>
@endpush
