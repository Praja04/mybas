<!-- Modal Edit Supplier/Transporter -->
<div class="modal fade" id="modalEditSupplier" tabindex="-1" aria-labelledby="modalEditSupplierLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form id="formEditSupplier">
                @csrf
                <input type="hidden" name="trnvisitorid" id="edit_sup_trnvisitorid">

                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold" id="modalEditSupplierLabel">
                        <i class="ri-pencil-fill text-primary me-1"></i> Edit Data Transporter / Supplier
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-info py-2 px-3 mb-3 d-flex align-items-center justify-content-between">
                        <span><i class="ri-information-line me-1"></i> ID Transaksi: <strong id="edit_sup_id_display">-</strong></span>
                        <span class="small text-muted">Waktu Masuk: <strong id="edit_sup_waktu_masuk">-</strong></span>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="edit_sup_nopol" class="form-label fw-semibold">
                                Nomor Polisi <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control text-uppercase fw-bold" id="edit_sup_nopol"
                                name="nopol" required maxlength="20" placeholder="Contoh: B 1234 CD">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_keterangan" class="form-label fw-semibold">
                                Keterangan <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="edit_sup_keterangan" name="keterangan" required>
                                <option value="SUPIR">SUPIR</option>
                                <option value="KERNET">KERNET</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_namavisitor" class="form-label fw-semibold">
                                Nama Supir / Kernet <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control text-uppercase" id="edit_sup_namavisitor"
                                name="namavisitor" required maxlength="100" placeholder="Masukkan nama supir/kernet">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_namacomp" class="form-label fw-semibold">
                                Nama Perusahaan <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control text-uppercase" id="edit_sup_namacomp"
                                name="namacomp" required maxlength="100" placeholder="Masukkan nama perusahaan">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_no_ktp_sim" class="form-label fw-semibold">
                                No. KTP / SIM <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control text-uppercase" id="edit_sup_no_ktp_sim"
                                name="no_ktp_sim" required maxlength="100" placeholder="Masukkan nomor identitas">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_nohpdriver" class="form-label fw-semibold">
                                Nomor HP Driver
                            </label>
                            <input type="text" class="form-control" id="edit_sup_nohpdriver"
                                name="nohpdriver" maxlength="20" placeholder="Masukkan nomor HP aktif">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_no_kartu" class="form-label fw-semibold">
                                No. Kartu <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control text-uppercase" id="edit_sup_no_kartu"
                                name="no_kartu" required maxlength="100" placeholder="Masukkan nomor kartu RFID">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_sup_purpose" class="form-label fw-semibold">
                                Tujuan
                            </label>
                            <input type="text" class="form-control text-uppercase" id="edit_sup_purpose"
                                name="purpose" maxlength="100" placeholder="BONGKAR / MUAT (Opsional)">
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveEditSupplier">
                        <i class="ri-save-line me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
