function openVisitorActionModal(trnvisitorid) {
    $.get(
        API_GET_VISITOR_DETAIL_SUPPLIER + "?id=" + trnvisitorid,
        function (response) {
            if (!response.success) {
                Swal.fire("Gagal", response.message, "error");
                return;
            }

            const data = response.data;

            // Kirim data ke masing-masing modal handler
            VisitorDetailModal.show(data); // Modal info utama
            LostCardReporter.prepare(data); // Modal kartu hilang
            BlacklistManager.prepare(data); // Modal blacklist
        }
    );
}

const VisitorDetailModal = {
    show(data) {
        $("#detailNamaVisitor").text(data.namavisitor);
        $("#detailNoKartu").text(data.no_kartu);
        $("#detailNoIdentitas").text(data.no_ktp_sim);
        $("#detailPerusahaan").text(data.namacomp);
        $("#detailPurpose").text(data.purpose);
        $("#detailNopol").text(data.nopol);
        $("#detailNamaKernet").text(data.nama_kernet);
        $("#detailNoHpDriver").text(data.nohpdriver);
        $("#detailTglLahir").text(data.tgl_lahir);
        $("#detailWaktuMasuk").text(`${data.datein} ${data.timein}`);
        $("#detailWaktuKeluar").text(
            `${data.dateout || "-"} ${data.timeout || "-"}`
        );

        // Foto KTP
        $("#detailKtpFoto").attr("src", data.imgvisitorpathin || "");
        $("#detailSelfieOutContainer").attr("src", data.foto_out || "");

        // Foto Selfie
        let selfieContainer = $("#detailSelfieContainer");
        selfieContainer.html(""); // clear
        try {
            const fotoList = JSON.parse(data.foto);
            fotoList.forEach((url) => {
                selfieContainer.append(
                    `<img src="${url}" class="img-thumbnail" style="max-width: 120px;">`
                );
            });
        } catch (e) {
            console.warn("Foto selfie tidak bisa dibaca", e);
        }

        // Buka modalnya
        const modalEl = document.getElementById("modalVisitorDetail");
        if (modalEl) {
            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();
        } else {
            console.error("Element modalVisitorDetail tidak ditemukan.");
        }
    },
};

// Tombol aksi lanjutan dari modal detail
function triggerReportLostCard(visitorId) {
    if (!visitorId) {
        LostCardReporter.open();
        return;
    }
    $.get(
        API_GET_VISITOR_DETAIL_SUPPLIER + "?id=" + visitorId,
        function (response) {
            if (!response.success) {
                Swal.fire("Gagal", response.message, "error");
                return;
            }

            LostCardReporter.prepare(response.data);
            LostCardReporter.open();
        }
    );
}

function triggerBlacklistVisitor(visitorId) {
    if (!visitorId) {
        BlacklistManager.open();
        return;
    }
    $.get(
        API_GET_VISITOR_DETAIL_SUPPLIER + "?id=" + visitorId,
        function (response) {
            if (!response.success) {
                Swal.fire("Gagal", response.message, "error");
                return;
            }

            BlacklistManager.prepare(response.data);
            BlacklistManager.open();
        }
    );
}

const LostCardReporter = {
    _data: {},

    prepare(data) {
        this._data = data;

        // Prefill form (hidden data)
        $("#lost_no_kartu").val(data.no_kartu);
        $("#lost_no_identitas").val(data.no_ktp_sim);
        $("#lost_nama").val(data.namavisitor);

        // Informasi tambahan
        $("#lost_info_nama").text(data.namavisitor || "-");
        $("#lost_info_no_identitas").text(data.no_ktp_sim || "-");
        $("#lost_info_no_kartu").text(data.no_kartu || "-");
        $("#lost_info_perusahaan").text(data.namacomp || "-");
        $("#lost_info_waktu_masuk").text(
            `${data.datein} ${data.timein}` || "-"
        );
        $("#lost_info_tujuan").text(data.purpose || "-");
        $("#lost_info_nopol").text(data.nopol || "-");
        $("#lost_info_nohp").text(data.nohpdriver || "-");
        $("#lost_info_kernet").text(data.nama_kernet || "-");
        $("#lost_info_plant").text(data.plant || "-");

        // Tampilkan info umum
        $("#lost_info_nama").text(data.namavisitor || "-");
        $("#lost_info_identitas").text(data.no_ktp_sim || "-");
        $("#lost_info_kartu").text(data.no_kartu || "-");
        $("#lost_info_perusahaan").text(data.namacomp || "-");
        $("#lost_info_masuk").text(`${data.datein} ${data.timein}` || "-");

        // Foto KTP
        $("#lostKtpFoto").attr(
            "src",
            data.imgvisitorpathin || "https://via.placeholder.com/150"
        );

        // Foto selfie
        let selfieContainer = $("#lostSelfieContainer");
        selfieContainer.html("");
        try {
            const fotoList = JSON.parse(data.foto);
            fotoList.forEach((url) => {
                selfieContainer.append(
                    `<img src="${url}" class="img-thumbnail" style="max-width: 120px;">`
                );
            });
        } catch (e) {
            console.warn("Selfie hilang", e);
        }
    },

    open() {
        const modalEl = document.getElementById("modalReportLostCard");
        if (modalEl) {
            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();
        } else {
            console.error("Element modalReportLostCard tidak ditemukan.");
        }
    },

    submit() {
        const payload = {
            no_kartu: $("#lost_no_kartu").val(),
            no_identitas: $("#lost_no_identitas").val(),
            nama: $("#lost_nama").val(),
            alasan_hilang: $("#alasan_hilang").val(),
            dilaporkan_oleh: $("#dilaporkan_oleh").val(),
        };

        $.post(API_REPORT_LOST_CARD_SUPPLIER, payload, function (res) {
            if (res.success) {
                Swal.fire(
                    "Berhasil",
                    "Laporan kartu hilang disimpan.",
                    "success"
                );
                $("#modalReportLostCard").modal("hide");
            } else {
                Swal.fire("Gagal", res.message, "error");
            }
        });
    },
};

// Submit handler
$("#formReportLostCard").on("submit", function (e) {
    e.preventDefault();
    LostCardReporter.submit();
});

const BlacklistManager = {
    _data: {},

    prepare(data) {
        this._data = data;

        // Prefill form field
        $("#bl_no_identitas").val(data.no_ktp_sim || "");
        $("#bl_nama").val(data.namavisitor || "");
        $("#tanggal_lahir").val(data.tgl_lahir || "");
        $("#jenis_identitas").val(data.jenis_identitas || "");

        // Informasi tambahan
        $("#bl_trnvisitorid").val(data.trnvisitorid || data.id || "");
        $("#bl_info_nama").text(data.namavisitor || "-");
        $("#bl_info_no_identitas").text(data.no_ktp_sim || "-");
        $("#bl_info_no_kartu").text(data.no_kartu || "-");
        $("#bl_info_perusahaan").text(data.namacomp || "-");
        $("#bl_info_waktu_masuk").text(`${data.datein} ${data.timein}` || "-");
        $("#bl_info_tujuan").text(data.purpose || "-");
        $("#bl_info_nopol").text(data.nopol || "-");
        $("#bl_info_nohp").text(data.nohpdriver || "-");
        $("#bl_info_kernet").text(data.nama_kernet || "-");
        $("#bl_info_plant").text(data.plant || "-");

        $("#blKtpFoto").attr("src", data.imgvisitorpathin || "");
        let selfieContainer = $("#blSelfieContainer");
        selfieContainer.html("");
        try {
            const fotoList = JSON.parse(data.foto);
            fotoList.forEach((url) => {
                selfieContainer.append(
                    `<img src="${url}" class="img-thumbnail" style="max-width: 120px;">`
                );
            });
        } catch (e) {
            console.warn("Selfie hilang", e);
        }
    },

    open() {
        const modalEl = document.getElementById("modalBlacklistVisitor");
        if (modalEl) {
            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();
        } else {
            console.error("Element modalBlacklistVisitor tidak ditemukan.");
        }
    },

    submit() {
        const payload = {
            trnvisitorid: $("#bl_trnvisitorid").val(),
            no_identitas: $("#bl_no_identitas").val(),
            nama: $("#bl_nama").val(),
            tanggal_lahir: $("#tanggal_lahir").val(),
            jenis_identitas: $("#jenis_identitas").val(),
            alasan_blacklist: $("#alasan_blacklist").val(),
            diblacklist_oleh: $("#diblacklist_oleh").val(),
        };

        $.ajaxSetup({
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
            },
        });

        $.post(API_BLOCK_SUPPLIER, payload, function (res) {
            if (res.success) {
                Swal.fire("Sukses", "Visitor diblacklist.", "success");
                $("#modalBlacklistVisitor").modal("hide");
            } else {
                if (res.data) {
                    const detail = res.data;

                    console.log("Blacklist detail:", detail);

                    const statusBadge = detail.aktif
                        ? '<span class="badge bg-success">Aktif</span>'
                        : '<span class="badge bg-danger">Nonaktif</span>';

                    const html = `
                        <div class="text-start mb-2">Identitas ini sudah diblacklist sebelumnya:</div>
                        <table class="table table-sm table-bordered text-start">
                            <tr><th>Nama</th><td>${detail.nama}</td></tr>
                            <tr><th>No Identitas</th><td>${detail.no_identitas}</td></tr>
                            <tr><th>Tanggal Lahir</th><td>${detail.tanggal_lahir}</td></tr>
                            <tr><th>Alasan</th><td>${detail.alasan_blacklist}</td></tr>
                            <tr><th>Tanggal Blacklist</th><td>${detail.tanggal_blacklist}</td></tr>
                            <tr><th>Diblacklist Oleh</th><td>${detail.diblacklist_oleh}</td></tr>
                            <tr><th>Status</th><td>${statusBadge}</td></tr>
                        </table>
                    `;

                    Swal.fire({
                        title: "Sudah diblacklist",
                        html: html,
                        icon: "warning",
                        width: 600,
                    });
                } else {
                    Swal.fire({
                        title: "Gagal",
                        html: res.message.replace(/\n/g, "<br>"),
                        icon: "error",
                    });
                }
            }
        });
    },
};

// Submit handler
$("#formBlacklistVisitor").on("submit", function (e) {
    e.preventDefault();
    BlacklistManager.submit();
});

// =====================================================
// EDIT DATA TRANSPORTER / SUPPLIER
// =====================================================
let _lastDetailSupplierData = null;

const _origVisitorDetailShow = VisitorDetailModal.show.bind(VisitorDetailModal);
VisitorDetailModal.show = function (data) {
    _lastDetailSupplierData = data;
    _origVisitorDetailShow(data);
};

function openEditFromDetailModal() {
    if (!_lastDetailSupplierData || !_lastDetailSupplierData.trnvisitorid) {
        return;
    }
    const detailEl = document.getElementById("modalVisitorDetail");
    if (detailEl) {
        const detailInstance = bootstrap.Modal.getInstance(detailEl);
        if (detailInstance) detailInstance.hide();
    }
    SupplierEditModal.open(_lastDetailSupplierData);
}

function openEditSupplierModal(trnvisitorid) {
    $.get(
        API_GET_VISITOR_DETAIL_SUPPLIER + "?id=" + encodeURIComponent(trnvisitorid),
        function (response) {
            if (!response.success) {
                Swal.fire("Gagal", response.message || "Data tidak ditemukan.", "error");
                return;
            }
            SupplierEditModal.open(response.data);
        }
    ).fail(function () {
        Swal.fire("Gagal", "Tidak dapat mengambil data transporter.", "error");
    });
}

const SupplierEditModal = {
    open(data) {
        $("#edit_sup_trnvisitorid").val(data.trnvisitorid || "");
        $("#edit_sup_id_display").text(data.trnvisitorid || "-");
        $("#edit_sup_waktu_masuk").text(`${data.datein || "-"} ${data.timein || ""}`.trim());

        $("#edit_sup_nopol").val((data.nopol || "").toUpperCase());
        $("#edit_sup_keterangan").val((data.keterangan || "SUPIR").toUpperCase());
        $("#edit_sup_namavisitor").val((data.namavisitor || "").toUpperCase());
        $("#edit_sup_namacomp").val((data.namacomp || "").toUpperCase());
        $("#edit_sup_no_ktp_sim").val((data.no_ktp_sim || "").toUpperCase());
        $("#edit_sup_nohpdriver").val(data.nohpdriver || "");
        $("#edit_sup_no_kartu").val((data.no_kartu || "").toUpperCase());
        $("#edit_sup_purpose").val((data.purpose || "").toUpperCase());

        const modalEl = document.getElementById("modalEditSupplier");
        if (modalEl) {
            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();
        }
    },

    submit() {
        const $btn = $("#btnSaveEditSupplier");
        const origHtml = $btn.html();
        $btn.prop("disabled", true).html('<i class="mdi mdi-loading mdi-spin me-1"></i> Menyimpan...');

        const payload = {
            _token: $('meta[name="csrf-token"]').attr("content"),
            trnvisitorid: $("#edit_sup_trnvisitorid").val(),
            nopol: $("#edit_sup_nopol").val(),
            keterangan: $("#edit_sup_keterangan").val(),
            namavisitor: $("#edit_sup_namavisitor").val(),
            namacomp: $("#edit_sup_namacomp").val(),
            no_ktp_sim: $("#edit_sup_no_ktp_sim").val(),
            nohpdriver: $("#edit_sup_nohpdriver").val(),
            no_kartu: $("#edit_sup_no_kartu").val(),
            purpose: $("#edit_sup_purpose").val(),
        };

        $.ajax({
            url: API_UPDATE_VISITOR_SUPPLIER,
            type: "POST",
            data: payload,
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (res) {
                $btn.prop("disabled", false).html(origHtml);

                if (res.success) {
                    const modalEl = document.getElementById("modalEditSupplier");
                    if (modalEl) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }

                    if (window._supplierTable) {
                        window._supplierTable.ajax.reload(null, false);
                    }

                    Swal.fire({
                        icon: "success",
                        title: "Berhasil!",
                        text: res.message || "Data transporter berhasil diperbarui.",
                        timer: 2000,
                        showConfirmButton: false,
                    });
                } else {
                    Swal.fire("Gagal", res.message || "Gagal memperbarui data.", "error");
                }
            },
            error: function (xhr) {
                $btn.prop("disabled", false).html(origHtml);
                let msg = "Terjadi kesalahan saat memperbarui data.";
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                    const allErrors = Object.values(xhr.responseJSON.errors).flat();
                    if (allErrors.length > 0) msg = allErrors.join("\n");
                } else if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                Swal.fire("Gagal", msg, "error");
            },
        });
    },
};

$(document).on("submit", "#formEditSupplier", function (e) {
    e.preventDefault();
    SupplierEditModal.submit();
});

window.openEditSupplierModal = openEditSupplierModal;
window.openEditFromDetailModal = openEditFromDetailModal;
