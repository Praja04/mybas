<?php

namespace App\Http\Controllers\PosSecurity\Ajax\Formulir;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Models\PosSecurity\GaVisitorTransaction;
use App\Models\PosSecurity\GaVisitorTransactionPending;
use App\Models\PosSecurity\GaVisitorVendorTransaction;
use App\Models\PosSecurity\KantongParkir\ParkingSlot;
use App\Models\PosSecurity\KantongParkir\ParkingAssignment;
use App\Models\PosSecurity\KantongParkir\ParkingSlotStatusHistory;
use App\Services\PosSecurity\PendingSupplierReleaseService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class SupplierFormAjax extends Controller
{

    private function normalize_name($name)
    {
        // Ubah ke huruf kecil, hapus spasi berlebih
        return strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }


    public function getVisitorDetail(Request $request)
    {
        $id = $request->query('id');

        $visitor = DB::table('ga_visitor_transaction')
            ->where('trnvisitorid', $id)
            ->first();

        if ($visitor) {
            return response()->json([
                'success' => true,
                'data' => $visitor
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Data visitor tidak ditemukan.'
        ]);
    }

    /**
     * Update data transaksi supplier/transporter dari halaman History Supplier
     */
    public function updateSupplierHistory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'trnvisitorid' => 'required|string|max:50',
            'namavisitor'  => 'required|string|max:100',
            'keterangan'   => 'required|string|in:SUPIR,KERNET,supir,kernet',
            'namacomp'     => 'required|string|max:100',
            'nopol'        => 'required|string|max:20',
            'no_ktp_sim'   => 'required|string|max:100',
            'no_kartu'     => 'required|string|max:100',
            'nohpdriver'   => 'nullable|string|max:20',
            'purpose'      => 'nullable|string|max:100',
        ], [
            'namavisitor.required' => 'Nama Supir / Kernet harus diisi.',
            'keterangan.required'  => 'Keterangan harus dipilih.',
            'keterangan.in'        => 'Keterangan hanya boleh SUPIR atau KERNET.',
            'namacomp.required'    => 'Nama Perusahaan harus diisi.',
            'nopol.required'       => 'Nomor Polisi harus diisi.',
            'no_ktp_sim.required'  => 'Nomor KTP / SIM harus diisi.',
            'no_kartu.required'    => 'Nomor Kartu harus diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $visitor = GaVisitorTransaction::whereRaw(
                "CONVERT(trnvisitorid USING latin1) = CONVERT(? USING latin1)",
                [$request->input('trnvisitorid')]
            )->first();

            if (!$visitor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data transporter tidak ditemukan.',
                ], 404);
            }

            $newNoKartu = strtoupper(trim($request->input('no_kartu')));
            $oldNoKartu = strtoupper(trim($visitor->no_kartu ?? ''));

            // Jika nomor kartu diubah pada transaksi yang masih aktif, pastikan kartu baru tidak dipakai visitor lain
            if ($newNoKartu !== $oldNoKartu && is_null($visitor->dateout) && !$visitor->kartu_dikembalikan) {
                $checkInUse = function ($q) {
                    $q->whereNull('dateout')
                      ->where('kartu_dikembalikan', false);
                };

                $dipakaiSupplier = GaVisitorTransaction::where('no_kartu', $newNoKartu)
                    ->where('id', '!=', $visitor->id)
                    ->where($checkInUse)
                    ->exists();

                $dipakaiVendor = GaVisitorVendorTransaction::where('no_kartu', $newNoKartu)
                    ->where($checkInUse)
                    ->exists();

                $dipakaiPending = Schema::hasTable('ga_visitor_transaction_pending')
                    ? GaVisitorTransactionPending::where('no_kartu', $newNoKartu)
                        ->where('status', 'pending')
                        ->exists()
                    : false;

                if ($dipakaiSupplier || $dipakaiVendor || $dipakaiPending) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Nomor kartu ' . $newNoKartu . ' sedang digunakan oleh visitor lain.',
                    ], 400);
                }
            }

            $oldNopol = strtoupper(trim($visitor->nopol ?? ''));
            $newNopol = strtoupper(trim($request->input('nopol')));
            $newNama  = $this->normalize_name($request->input('namavisitor'));
            $newNoHp  = $request->filled('nohpdriver') ? trim($request->input('nohpdriver')) : null;

            DB::transaction(function () use ($visitor, $request, $newNoKartu, $oldNopol, $newNopol, $newNama, $newNoHp) {
                $visitor->namavisitor = $newNama;
                $visitor->keterangan  = strtoupper(trim($request->input('keterangan')));
                $visitor->namacomp    = strtoupper(trim($request->input('namacomp')));
                $visitor->nopol       = $newNopol;
                $visitor->no_ktp_sim  = strtoupper(trim($request->input('no_ktp_sim')));
                $visitor->no_kartu    = $newNoKartu;
                $visitor->nohpdriver  = $newNoHp;
                if ($request->has('purpose')) {
                    $visitor->purpose = $request->filled('purpose') ? strtoupper(trim($request->input('purpose'))) : null;
                }
                $visitor->changedon   = Carbon::now('Asia/Jakarta');
                $visitor->changedby   = auth()->user()->username ?? 'system';
                $visitor->save();

                // Sinkronkan nopol/driver pada parking_assignments aktif jika ada
                if ($newNopol !== $oldNopol && !empty($visitor->trnvisitorid)) {
                    ParkingAssignment::where('catatan', 'LIKE', '%' . $visitor->trnvisitorid . '%')
                        ->whereIn('status_assignment', ['assigned', 'parked'])
                        ->update([
                            'no_polisi'    => $newNopol,
                            'nama_driver'  => strtoupper($newNama),
                            'no_hp_driver' => $newNoHp,
                            'updated_by'   => auth()->id() ?? null,
                        ]);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Data transporter berhasil diperbarui.',
                'data'    => $visitor->fresh(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error updateSupplierHistory: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memperbarui data.',
            ], 500);
        }
    }


    public function blacklist(Request $request)
    {
        // $validated = $request->validate([
        //   'trnvisitorid'      => 'required|string|max:50',
        //   'no_identitas'      => 'required|string|max:100',
        //   'tanggal_lahir'     => 'required|date',
        //   'nama'              => 'nullable|string|max:255',
        //   'jenis_identitas'   => 'required|string|max:50',
        //   'alasan_blacklist'  => 'required|string',
        //   // 'diblacklist_oleh'  => 'required|string|max:100',
        // ]);

        // $visitor = DB::table('ga_visitor_transaction')
        //   ->where('trnvisitorid', $request->input('trnvisitorid'))
        //   ->first();


        // if (!$visitor) {
        //   return response()->json(['success' => false, 'message' => 'Data visitor tidak ditemukan']);
        // }

        // $normalized_nama = strtolower(trim(preg_replace('/\s+/', ' ', $visitor->namavisitor)));

        // $alreadyBlacklisted = DB::table('ga_lgtk_blacklist_identitas')
        //   ->where(function ($q) use ($visitor, $normalized_nama) {
        //     $q->where('no_identitas', $visitor->no_ktp_sim)
        //       ->orWhere(function ($q2) use ($visitor, $normalized_nama) {
        //         $q2->whereRaw('LOWER(TRIM(nama)) = ?', [$normalized_nama])
        //           ->where('tanggal_lahir', $visitor->tgl_lahir);
        //       });
        //   })
        //   ->where('aktif', true)
        //   ->exists();

        // if ($alreadyBlacklisted) {
        //   return response()->json([
        //     'success' => false,
        //     'message' => 'Identitas ini sudah diblacklist sebelumnya.'
        //   ]);
        // }

        // $normalized_nama = Str::lower($this->normalize_name($validated['nama'] ?? ''));


        // // Simpan ke tabel blacklist dengan trnvisitorid
        // DB::table('ga_lgtk_blacklist_identitas')->insert([
        //   'trnvisitorid'       => $validated['trnvisitorid'],
        //   'no_identitas'       => $validated['no_identitas'],
        //   'tanggal_lahir'      => $validated['tanggal_lahir'],
        //   'nama'               => $normalized_nama ?? null,
        //   'jenis_identitas'    => $validated['jenis_identitas'],
        //   'alasan_blacklist'   => $validated['alasan_blacklist'],
        //   'diblacklist_oleh'   => "system",
        //   'tanggal_blacklist'  => now(),
        //   'created_at'         => now(),
        //   'updated_at'         => now(),
        //   'aktif'              => true,
        // ]);

        // return response()->json([
        //   'success' => true,
        //   'message' => 'Visitor berhasil diblacklist.'
        // ]);

        $validated = $request->validate([
            'trnvisitorid'      => 'required|string|max:50',
            'no_identitas'      => 'required|string|max:100',
            'tanggal_lahir'     => 'required|date',
            'nama'              => 'nullable|string|max:255',
            'jenis_identitas'   => 'required|string|max:50',
            'alasan_blacklist'  => 'required|string',
        ]);

        $visitor = DB::table('ga_visitor_transaction')
            ->where('trnvisitorid', $validated['trnvisitorid'])
            ->first();

        if (!$visitor) {
            return response()->json(['success' => false, 'message' => 'Data visitor tidak ditemukan']);
        }

        $normalized_nama = strtolower(trim(preg_replace('/\s+/', ' ', $visitor->namavisitor)));

        $existing = DB::table('ga_lgtk_blacklist_identitas')
            ->where(function ($q) use ($visitor, $normalized_nama) {
                $q->where('no_identitas', $visitor->no_ktp_sim)
                    ->orWhere(function ($q2) use ($visitor, $normalized_nama) {
                        $q2->whereRaw('LOWER(TRIM(nama)) = ?', [$normalized_nama])
                            ->where('tanggal_lahir', $visitor->tgl_lahir);
                    });
            })
            ->where('aktif', true)
            ->orderByDesc('tanggal_blacklist')
            ->first();

        if ($existing) {
            // dd($existing);
            return response()->json([
                'success' => false,
                'message' =>
                "Identitas ini sudah diblacklist sebelumnya.<br>" .
                    "<strong>Nama:</strong> {$existing->nama}<br>" .
                    "<strong>No Identitas:</strong> {$existing->no_identitas}<br>" .
                    "<strong>Tanggal Lahir:</strong> " . ($existing->tanggal_lahir ? \Carbon\Carbon::parse($existing->tanggal_lahir)->format('d-m-Y') : '-') . "<br>" .
                    "<strong>Tanggal Blacklist:</strong> " . ($existing->tanggal_blacklist ? \Carbon\Carbon::parse($existing->tanggal_blacklist)->format('d-m-Y H:i') : '-') . "<br>" .
                    "<strong>Alasan:</strong> {$existing->alasan_blacklist}<br>" .
                    "<strong>Diblacklist Oleh:</strong> {$existing->diblacklist_oleh}",
                'data' => [
                    'nama' => $existing->nama,
                    'no_identitas' => $existing->no_identitas,
                    'tanggal_lahir' => $existing->tanggal_lahir ? \Carbon\Carbon::parse($existing->tanggal_lahir)->format('d-m-Y') : null,
                    'tanggal_blacklist' => $existing->tanggal_blacklist ? \Carbon\Carbon::parse($existing->tanggal_blacklist)->format('d-m-Y H:i') : null,
                    'alasan_blacklist' => $existing->alasan_blacklist,
                    'diblacklist_oleh' => $existing->diblacklist_oleh,
                    'aktif' => $existing->aktif,
                ]
            ]);
        }

        $normalized_nama = Str::lower($this->normalize_name($validated['nama'] ?? ''));

        // Simpan blacklist baru
        $blacklistId = DB::table('ga_lgtk_blacklist_identitas')->insertGetId([
            'trnvisitorid'       => $validated['trnvisitorid'],
            'no_identitas'       => $validated['no_identitas'],
            'tanggal_lahir'      => $validated['tanggal_lahir'],
            'nama'               => $normalized_nama ?? null,
            'jenis_identitas'    => $validated['jenis_identitas'],
            'alasan_blacklist'   => $validated['alasan_blacklist'],
            'diblacklist_oleh'   => "system",
            'tanggal_blacklist'  => now(),
            'created_at'         => now(),
            'updated_at'         => now(),
            'aktif'              => true,
        ]);

        $blacklist = DB::table('ga_lgtk_blacklist_identitas')->find($blacklistId);
        $visitor = DB::table('ga_visitor_transaction')
            ->where('trnvisitorid', $blacklist->trnvisitorid)
            ->first();

        $fotoJson = json_decode(optional($visitor)->foto, true);
        $fotoDiri = is_array($fotoJson) ? ($fotoJson[0] ?? null) : null;

        return response()->json([
            'success' => true,
            'message' => 'Visitor berhasil diblacklist.',
            'data' => [
                'id' => $blacklist->id,
                'nama' => $blacklist->nama,
                'no_identitas' => $blacklist->no_identitas,
                'jenis_identitas' => $blacklist->jenis_identitas,
                'tanggal_lahir' => optional($blacklist->tanggal_lahir)->format('d-m-Y'),
                'alasan_blacklist' => $blacklist->alasan_blacklist,
                'tanggal_blacklist' => optional($blacklist->tanggal_blacklist)->format('d-m-Y H:i'),
                'diblacklist_oleh' => $blacklist->diblacklist_oleh,
                'aktif' => $blacklist->aktif,

                'foto_diri_url' => $fotoDiri,
                'foto_ktp_url' => optional($visitor)->imgvisitorpathin,
            ]
        ]);
    }

    public function reportLostCard(Request $request)
    {
        $id = $request->input('visitor_id');

        $updated = DB::table('ga_visitor_transaction')
            ->where('trnvisitorid', $id)
            ->update([
                'kartu_dikembalikan' => false, // anggap false = hilang
                'lost_card_reported' => true, // atau tambahkan field khusus jika perlu
            ]);

        if ($updated) {
            return response()->json([
                'success' => true,
                'message' => 'Kartu telah dilaporkan hilang.'
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Gagal melaporkan kartu hilang.'
        ]);
    }


    // cari supplier
    public function search(Request $request)
    {
        $keyword = $request->input('keyword');

        $visitor = DB::table('ga_visitor_transaction')
            ->where(function ($query) use ($keyword) {
                $query->where('trnvisitorid', $keyword)
                    ->orWhere('no_ktp_sim', $keyword)
                    ->orWhere('no_kartu', $keyword);
            })
            // ->whereNull('dateout')
            // ->where(function ($q) {
            //     $q->whereNull('kartu_dikembalikan')
            //         ->orWhere('kartu_dikembalikan', false);
            // })
            ->where(function ($q) {
                $q->whereNull('dateout')  // belum keluar
                    ->orWhere('kartu_dikembalikan', true); // atau sudah dikembalikan
            })
            ->orderBy('createdon', 'desc')
            ->first();

        if ($visitor) {
            // cek apakah sudah keluar
            if (!is_null($visitor->dateout)) {
                $tanggalMasuk = Carbon::parse($visitor->datein)->translatedFormat('d F Y');
                $jamMasuk = $visitor->timein ?? '-';

                $tanggalKeluar = Carbon::parse($visitor->dateout)->translatedFormat('d F Y');
                $jamKeluar = $visitor->timeout ?? '-';

                return response()->json([
                    'success' => false,
                    'message' => 'Visitor atas nama ' . ($visitor->namavisitor ?? '-') .
                        ' telah keluar pada tanggal ' . $tanggalKeluar . ' pukul ' . $jamKeluar . ' WIB. ' .
                        'Kartu dengan nomor ' . ($visitor->no_kartu ?? '-') . ' sebelumnya digunakan untuk kunjungan pada tanggal ' .
                        $tanggalMasuk . ' pukul ' . $jamMasuk . ' WIB. ' .
                        'Kartu ini sekarang sudah bisa digunakan kembali.',
                ]);
            }

            // validasi apakah kendaraan sudah dilakukan cek kendaraan
            $cekKendaraan = DB::table('ga_cek_kendaraan')
                ->whereRaw("
                    CONVERT(REPLACE(REPLACE(UPPER(nomor_polisi), ' ', ''), '-', '') USING latin1)
                    =
                    CONVERT(REPLACE(REPLACE(UPPER(?), ' ', ''), '-', '') USING latin1)
                ", [$visitor->nopol])
                ->where('checked_in_at', '>=', $visitor->createdon)
                // ->where('checked_in_at', '>=', now()->subHours(24))
                ->orderBy('checked_in_at', 'desc')
                ->first();

            // belum pernah cek kendaraan sama sekali pada kedatangan ini
            if (!$cekKendaraan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kendaraan belum melakukan cek kendaraan masuk & keluar pada kedatangan ini.'
                ]);
            }

            // sudah cek masuk tapi belum cek keluar
            if ($cekKendaraan->checked_in_at && is_null($cekKendaraan->checked_out_at)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kendaraan belum melakukan cek keluar.'
                ]);
            }

            $cekKendaraan = DB::table('ga_cek_kendaraan')
                ->whereRaw("CONVERT(trnvisitorid USING latin1) = CONVERT(? USING latin1)", [$visitor->trnvisitorid])
                ->orderBy('checked_in_at', 'desc')
                ->first();

            $vehicleCheckStatus = 'NOT_CHECKED';

            if ($cekKendaraan) {
                if ($cekKendaraan->checked_in_at && $cekKendaraan->checked_out_at) {
                    $vehicleCheckStatus = 'COMPLETE';
                } elseif ($cekKendaraan->checked_in_at && is_null($cekKendaraan->checked_out_at)) {
                    $vehicleCheckStatus = 'IN_ONLY';
                }
            }

            return response()->json([
                'success' => true,
                'data' => $visitor,
                'vehicle_check' => [
                    'status' => $vehicleCheckStatus,
                    'checked_in_at' => $cekKendaraan->checked_in_at ?? null,
                    'checked_out_at' => $cekKendaraan->checked_out_at ?? null,
                ]
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Data pengunjung tidak ditemukan. Pastikan data sudah teregistrasi dan belum keluar.',
        ]);
    }

    // supplier
    public function store(Request $request)
    {
        // Validasi field wajib
        $validator = Validator::make($request->all(), [
            'namavisitor' => 'required|string|max:100',
            'keterangan'  => 'required|string|max:100',
            'nomorktp'    => 'required|string|max:100',
            'namacomp'    => 'required|string|max:100',
            'nopol'       => 'required|string|max:20',
            'nohpdriver'  => 'required|string|max:20',
            'rfid'        => 'required|string|max:100',
        ], [
            'namavisitor.required' => 'Nama Supir / Kernet harus diisi.',
            'keterangan.required'  => 'Keterangan Pengunjung harus diisi.',
            'nomorktp.required'    => 'Nomor KTP / SIM harus diisi.',
            'namacomp.required'    => 'Nama Perusahaan harus diisi.',
            'nopol.required'       => 'Nomor Polisi harus diisi.',
            'nohpdriver.required'  => 'Nomor HP harus diisi.',
            'rfid.required'        => 'Nomor Kartu ID (RFID) harus diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors()
            ], 422);
        }

        // Ambil input untuk pengecekan blacklist
        $normalized_nama = Str::lower($this->normalize_name($request->input('namavisitor')));

        // tgllahir boleh null
        $input_tanggal_lahir = $request->input('tgllahir')
            ? Carbon::parse($request->input('tgllahir'))->format('Y-m-d')
            : null;

        $input_no_identitas = $request->input('nomorktp');

        // 1. HARD BLACKLIST CHECK
        // Kriteria: No identitas sama persis, ATAU Kombinasi Nama + Tanggal Lahir sama persis (jika tanggal lahir diisi)
        $hardBlacklist = DB::table('ga_lgtk_blacklist_identitas')
            ->where('aktif', true)
            ->where(function ($q) use ($input_no_identitas, $normalized_nama, $input_tanggal_lahir) {
                $q->where('no_identitas', $input_no_identitas);
                if ($input_tanggal_lahir) {
                    $q->orWhere(function ($q2) use ($normalized_nama, $input_tanggal_lahir) {
                        $q2->whereRaw('LOWER(TRIM(nama)) = ?', [$normalized_nama])
                           ->where('tanggal_lahir', $input_tanggal_lahir);
                    });
                }
            })
            ->first();

        if ($hardBlacklist) {
            return response()->json([
                'success' => false,
                'blacklist_type' => 'hard',
                'message' => 'Data telah di-blacklist! Pengunjung dengan identitas ini dilarang masuk area perusahaan.',
                'blacklist_data' => [
                    'nama' => strtoupper($hardBlacklist->nama),
                    'no_identitas' => strtoupper($hardBlacklist->no_identitas),
                    'alasan_blacklist' => $hardBlacklist->alasan_blacklist,
                    'tanggal_blacklist' => $hardBlacklist->tanggal_blacklist ? Carbon::parse($hardBlacklist->tanggal_blacklist)->format('d-m-Y') : '-',
                ]
            ], 403);
        }

        // 2. SOFT BLACKLIST CHECK (Hanya jika bypass_warning tidak dikirim atau false)
        $bypassWarning = filter_var($request->input('bypass_warning'), FILTER_VALIDATE_BOOLEAN);
        if (!$bypassWarning) {
            // Kasus A: Nama sama persis dengan daftar blacklist (aktif), tetapi Tanggal Lahir berbeda / tidak diisi
            $softNameMatch = DB::table('ga_lgtk_blacklist_identitas')
                ->where('aktif', true)
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalized_nama])
                ->first();

            // Kasus B: Nama mirip (LIKE) DAN Tanggal Lahir sama (jika tanggal lahir diisi)
            $softSimilarMatch = null;
            if ($input_tanggal_lahir) {
                $softSimilarMatch = DB::table('ga_lgtk_blacklist_identitas')
                    ->where('aktif', true)
                    ->where('tanggal_lahir', $input_tanggal_lahir)
                    ->where(function ($q) use ($normalized_nama) {
                        $q->whereRaw('LOWER(TRIM(nama)) LIKE ?', ['%' . $normalized_nama . '%'])
                          ->orWhereRaw('? LIKE CONCAT("%", LOWER(TRIM(nama)), "%")', [$normalized_nama]);
                    })
                    ->first();
            }

            $softBlacklist = $softNameMatch ?: $softSimilarMatch;

            if ($softBlacklist) {
                return response()->json([
                    'success' => false,
                    'status' => 'warning_blacklist',
                    'message' => 'Peringatan: Terdapat kemiripan data dengan daftar blacklist!',
                    'blacklist_data' => [
                        'nama' => strtoupper($softBlacklist->nama),
                        'no_identitas' => strtoupper($softBlacklist->no_identitas),
                        'alasan_blacklist' => $softBlacklist->alasan_blacklist,
                        'tanggal_blacklist' => $softBlacklist->tanggal_blacklist ? Carbon::parse($softBlacklist->tanggal_blacklist)->format('d-m-Y') : '-',
                    ]
                ], 200);
            }
        }

        try {

            $releaseService = app(PendingSupplierReleaseService::class);
            $now = Carbon::now('Asia/Jakarta');
            $scheduledReleaseAt = $releaseService->getScheduledReleaseAt($now);
            $isHoldWindow = $scheduledReleaseAt !== null;

            $prefixMapping = [
                    'MUAT'    => 'BM',
                    'BONGKAR' => 'GB',
                    'VENDOR'  => 'VN',
                    'TAMU'    => 'TM',
                ];

            $jenis  = strtoupper($request->purpose ?? 'TAMU');
            $prefix = $prefixMapping[$jenis] ?? 'TM';
            $trnVisitorId = $releaseService->generateUniqueVisitorId($prefix, $now->format('Ymd'));

            $ktpImagePath = null;

            // Proses foto selfie
            $selfiePaths = [];

            $supplier_data = [
                    'trnvisitorid'       => $trnVisitorId,
                    'namavisitor'        => $normalized_nama,
                    'keterangan'         => strtoupper($request->keterangan),
                    'no_ktp_sim'         => strtoupper($request->nomorktp),
                    'no_kartu'           => $request->rfid ? strtoupper($request->rfid) : null,
                    'namacomp'           => strtoupper($request->namacomp),
                    'purpose'            => $request->purpose ?? null,
                    'nopol'              => strtoupper($request->nopol),
                    'gateidin'           => 'POS01',
                    'gatelineidin'       => 'JGB01',
                    'datein'             => $now->format('Y-m-d'),
                    'timein'             => $now->format('H:i:s'),
                    'createdby'          => auth()->user()->username ?? 'system',
                    'createdon'          => $now,
                    'sumpeople'          => $request->sumpeople ?? 1,
                    'imgvisitorpathin'   => $ktpImagePath,
                    'nohpdriver'         => $request->nohpdriver ?? null,
                    'typevisitor'        => '1',
                    'flagtrx'            => 'X',
                    'foto'               => json_encode($selfiePaths),
                    'kartu_dikembalikan' => false,
                    'qr_code_saat_ini'   => $request->qr_code_saat_ini ?? null,
                    'tgl_lahir'          => $request->tgllahir ?? null,
                ];

            $isNewRecord   = false;
            $isUpdated     = false;
            $isCardInUse   = false;
            $isHeldPending = false;

            DB::transaction(function () use ($supplier_data, $isHoldWindow, $scheduledReleaseAt, $now, &$isNewRecord, &$isUpdated, &$isCardInUse, &$isHeldPending) {
                // Jika no_kartu null/kosong, skip pengecekan kartu
                if (!empty($supplier_data['no_kartu'])) {
                    // Kartu dianggap "dipakai" jika visitor belum checkout DAN kartu belum dikembalikan
                    $checkInUse = function ($q) {
                        $q->whereNull('dateout')
                          ->where('kartu_dikembalikan', false);
                    };

                    $dipakaiSupplier = GaVisitorTransaction::where('no_kartu', $supplier_data['no_kartu'])
                        ->where($checkInUse)
                        ->exists();

                    $dipakaiVendor = GaVisitorVendorTransaction::where('no_kartu', $supplier_data['no_kartu'])
                        ->where($checkInUse)
                        ->exists();

                    $dipakaiPending = Schema::hasTable('ga_visitor_transaction_pending')
                        ? GaVisitorTransactionPending::where('no_kartu', $supplier_data['no_kartu'])
                            ->where('status', 'pending')
                            ->exists()
                        : false;

                    if ($dipakaiVendor || $dipakaiSupplier || $dipakaiPending) {
                        $isCardInUse = true;
                        return;
                    }
                }

                // Rentang hold (harian 00:00 - 06:59 WIB, serta Sabtu >= 16:00 s/d Minggu):
                // hold data di tabel sementara untuk dirilis scheduler pada jadwal 07:00 WIB
                if ($isHoldWindow && $scheduledReleaseAt) {
                    GaVisitorTransactionPending::create([
                        'trnvisitorid'     => $supplier_data['trnvisitorid'],
                        'namavisitor'      => $supplier_data['namavisitor'],
                        'keterangan'       => $supplier_data['keterangan'],
                        'no_ktp_sim'       => $supplier_data['no_ktp_sim'],
                        'no_kartu'         => $supplier_data['no_kartu'],
                        'namacomp'         => $supplier_data['namacomp'],
                        'purpose'          => $supplier_data['purpose'],
                        'nopol'            => $supplier_data['nopol'],
                        'gateidin'         => $supplier_data['gateidin'],
                        'gatelineidin'     => $supplier_data['gatelineidin'],
                        'actual_datein'    => $now->format('Y-m-d'),
                        'actual_timein'    => $now->format('H:i:s'),
                        'actual_createdon' => $now->format('Y-m-d H:i:s'),
                        'scheduled_datein' => $scheduledReleaseAt->format('Y-m-d'),
                        'scheduled_timein' => $scheduledReleaseAt->format('H:i:s'),
                        'createdby'        => $supplier_data['createdby'],
                        'sumpeople'        => $supplier_data['sumpeople'],
                        'imgvisitorpathin' => $supplier_data['imgvisitorpathin'],
                        'nohpdriver'       => $supplier_data['nohpdriver'],
                        'typevisitor'      => $supplier_data['typevisitor'],
                        'flagtrx'          => $supplier_data['flagtrx'],
                        'foto'             => $supplier_data['foto'],
                        'qr_code_saat_ini' => $supplier_data['qr_code_saat_ini'],
                        'tgl_lahir'        => $supplier_data['tgl_lahir'],
                        'status'           => 'pending',
                    ]);
                    $isHeldPending = true;
                    return;
                }

                $existing = GaVisitorTransaction::where('trnvisitorid', $supplier_data['trnvisitorid'])->first();

                if ($existing) {
                    if (
                        is_null($existing->gateidout) &&
                        is_null($existing->gatelineidout) &&
                        is_null($existing->dateout) &&
                        is_null($existing->timeout) &&
                        $existing->kartu_dikembalikan == false
                    ) {
                        $existing->update($supplier_data);
                        $isUpdated = true;
                    }
                } else {
                    GaVisitorTransaction::create($supplier_data);
                    $isNewRecord = true;
                }
            });

            if ($isCardInUse) {
                return response()->json([
                    'message' => 'Nomor kartu ini masih digunakan oleh visitor lain. Silakan gunakan kartu yang lain.'
                ], 400);
            }

            // Proses Plotting Area Parkir jika dipilih (hanya untuk Supir) - langsung assign agar tidak bentrok dengan truk lain
            if ($request->filled('parking_slot_id') && strtolower($request->keterangan ?? '') === 'supir') {
                try {
                    $slot = ParkingSlot::find($request->parking_slot_id);
                    if ($slot && $slot->status_slot === 'kosong') {
                        $catatanParkir = ($isHeldPending && $scheduledReleaseAt)
                            ? 'Penugasan otomatis dari Form Transporter (Hold ' . $scheduledReleaseAt->format('d-m-Y H:i') . '): ' . $trnVisitorId
                            : 'Penugasan otomatis dari Form Transporter: ' . $trnVisitorId;

                        $assignment = ParkingAssignment::create([
                            'parking_zone_id'        => $slot->parking_zone_id,
                            'parking_slot_id'        => $slot->id,
                            'no_polisi'              => strtoupper(trim($request->nopol)),
                            'jenis_kendaraan'        => strtoupper($request->keterangan ?? 'SUPIR'),
                            'nama_driver'            => strtoupper($request->namavisitor),
                            'no_hp_driver'           => $request->nohpdriver ?? null,
                            'visitor_transaction_id' => null,
                            'waktu_masuk'            => now(),
                            'status_assignment'      => 'assigned',
                            'catatan'                => $catatanParkir,
                            'created_by'             => auth()->id() ?? null,
                        ]);

                        $oldStatus = $slot->status_slot;
                        $slot->update(['status_slot' => 'terisi', 'updated_by' => auth()->id() ?? null]);

                        ParkingSlotStatusHistory::create([
                            'parking_slot_id'       => $slot->id,
                            'parking_assignment_id' => $assignment->id,
                            'status_sebelumnya'     => $oldStatus,
                            'status_baru'           => 'terisi',
                            'keterangan'            => 'Penugasan kendaraan ' . $assignment->no_polisi . ' (Transporter ID: ' . $trnVisitorId . ')',
                            'created_by'            => auth()->id() ?? null,
                        ]);
                    }
                } catch (\Exception $pe) {
                    Log::warning('Error assigning parking slot: ' . $pe->getMessage());
                }
            }

            $message = 'Data Transporter tidak diubah.';
            if ($isHeldPending && $scheduledReleaseAt) {
                $message = 'Check-in pukul ' . $now->format('H:i') . ' WIB. Data Transporter (ID: ' . $supplier_data['trnvisitorid'] . ') disimpan di antrian sementara dan akan otomatis masuk ke transaksi utama pada ' . $scheduledReleaseAt->format('d-m-Y H:i') . ' WIB.';
            } elseif ($isNewRecord) {
                $message = 'Data Transporter berhasil disimpan! ID: ' . $supplier_data['trnvisitorid'];
            } elseif ($isUpdated) {
                $message = 'Data Transporter berhasil diperbarui! ID: ' . $supplier_data['trnvisitorid'];
            }

            return response()->json([
                'is_pending' => $isHeldPending,
                'message'    => $message
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving visitor data: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada sistem saat menyimpan data. Silakan periksa kembali isian Anda atau hubungi tim IT.'
            ], 500);
        }
    }

    // 
    public function kembali_kartu(Request $request)
    {
        $request->validate([
            'trnvisitorid' => 'required|string|max:50',
            'foto_out'     => 'nullable|string',
        ]);

        try {
            // Gunakan whereRaw + CONVERT untuk menghindari collation conflict
            $visitor = GaVisitorTransaction::whereRaw("CONVERT(trnvisitorid USING latin1) = CONVERT(? USING latin1)", [$request->trnvisitorid])->first();

            if (!$visitor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Visitor tidak ditemukan.'
                ]);
            }

            // Proses foto hanya jika ada
            $fotoOutUrl = null;
            if ($request->filled('foto_out')) {
                $fotoOutUrl = $this->saveImageFromBase64(
                    $request->foto_out,
                    $visitor->trnvisitorid . '_foto_out',
                    'uploads/pos-security/suppliers/selfie_out'
                );
            }

            $now = Carbon::now('Asia/Jakarta');

            $visitor->kartu_dikembalikan = true;
            $visitor->gateidout = $visitor->gateidin;
            $visitor->gatelineidout = $visitor->gatelineidin;
            $visitor->dateout = $now->toDateString(); // YYYY-MM-DD
            $visitor->timeout = $now->format('H:i:s'); // HH:MM:SS
            $visitor->changedon = $now;
            $visitor->changedby = auth()->user()->username ?? 'system'; 
            
            // Simpan foto ke kolom 'foto' (array JSON) karena kolom 'foto_out' tidak ada di tabel ini
            if ($fotoOutUrl) {
                $currentFotos = json_decode($visitor->foto, true) ?: [];
                if (!in_array($fotoOutUrl, $currentFotos)) {
                    $currentFotos[] = $fotoOutUrl;
                }
                $visitor->foto = json_encode($currentFotos);
            }

            $visitor->save();

            // Release parking assignment jika ada
            try {
                $nopol = $visitor->nopol;
                if (!empty($nopol)) {
                    $activeAssignments = ParkingAssignment::where('no_polisi', strtoupper(trim($nopol)))
                        ->where('status_assignment', 'assigned')
                        ->get();

                    foreach ($activeAssignments as $assignment) {
                        $assignment->update([
                            'waktu_keluar'      => now(),
                            'status_assignment' => 'completed',
                            'updated_by'        => auth()->id() ?? null,
                        ]);

                        $slot = ParkingSlot::find($assignment->parking_slot_id);
                        if ($slot) {
                            $oldStatus = $slot->status_slot;
                            $slot->update(['status_slot' => 'kosong', 'updated_by' => auth()->id() ?? null]);

                            ParkingSlotStatusHistory::create([
                                'parking_slot_id'       => $slot->id,
                                'parking_assignment_id' => $assignment->id,
                                'status_sebelumnya'     => $oldStatus,
                                'status_baru'           => 'kosong',
                                'keterangan'            => 'Kendaraan ' . $assignment->no_polisi . ' keluar / kartu dikembalikan (ID: ' . $visitor->trnvisitorid . ')',
                                'created_by'            => auth()->id() ?? null,
                            ]);
                        }
                    }
                }
            } catch (\Exception $pe) {
                Log::warning('Error releasing parking assignment on return: ' . $pe->getMessage());
            }

            $this->syncCheckoutPos1ToWarehouse($visitor, $now->format('Y-m-d H:i:s'));

            return response()->json([
                'success' => true,
                'message' => 'Kartu berhasil dikembalikan untuk visitor ID: ' . $visitor->trnvisitorid
            ]);
        } catch (\Exception $e) {
            Log::error('Error saat mengembalikan kartu: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal: ' . $e->getMessage() // Tampilkan error aslinya agar bisa didiagnosa
            ]);
        }
    }

    /**
     * Cek apakah user yang login adalah Administrator.
     */
    private function isAdministrator(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        if ((int) $user->auth_group_id === 1) {
            return true;
        }

        $groupName = strtolower(trim(optional($user->group)->name ?? ''));
        return $groupName === 'administrator';
    }

    /**
     * Daftar antrian pending check-in supplier (00:00 - 05:59 WIB)
     */
    public function pendingList(Request $request)
    {
        $canRelease = $this->isAdministrator();

        if (!Schema::hasTable('ga_visitor_transaction_pending')) {
            return response()->json([
                'success'        => true,
                'can_release'    => $canRelease,
                'pending_count'  => 0,
                'data'           => [],
                'released_today' => [],
            ]);
        }

        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        $pending = GaVisitorTransactionPending::where('status', 'pending')
            ->orderBy('actual_datein', 'desc')
            ->orderBy('actual_timein', 'desc')
            ->get();

        $releasedToday = GaVisitorTransactionPending::where('status', 'released')
            ->whereDate('scheduled_datein', $today)
            ->orderBy('released_at', 'desc')
            ->limit(50)
            ->get();

        // Tambahkan nama user jika dirilis manual (bukan scheduler) agar mudah ditelusuri
        $manualUsernames = $releasedToday
            ->pluck('released_by')
            ->filter(function ($by) {
                return !empty($by) && $by !== 'scheduler' && strpos($by, 'console:') !== 0;
            })
            ->unique()
            ->values()
            ->all();

        $userMap = !empty($manualUsernames)
            ? DB::table('users')->whereIn('username', $manualUsernames)->pluck('name', 'username')->all()
            : [];

        $releasedToday->transform(function ($item) use ($userMap) {
            $by = $item->released_by;
            $item->released_by_label = ($by && isset($userMap[$by]))
                ? ($userMap[$by] . ' (' . $by . ')')
                : $by;
            return $item;
        });

        return response()->json([
            'success'        => true,
            'can_release'    => $canRelease,
            'pending_count'  => $pending->count(),
            'data'           => $pending,
            'released_today' => $releasedToday,
        ]);
    }

    /**
     * Rilis manual 1 data pending ke tabel transaksi utama (khusus Administrator)
     */
    public function releasePending(Request $request, $id)
    {
        if (!$this->isAdministrator()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya Administrator yang diperbolehkan merilis antrian hold secara manual.',
            ], 403);
        }

        try {
            $releaseService = app(PendingSupplierReleaseService::class);
            $releasedBy = auth()->user()->username ?? (auth()->user()->name ?? 'manual');

            $result = $releaseService->releasePendingRecord((int) $id, $releasedBy, true);

            return response()->json($result, $result['success'] ? 200 : 400);
        } catch (\Throwable $e) {
            Log::error('Error releasePending ID ' . $id . ': ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal merilis data pending: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Rilis manual semua data pending yang masih menunggu ke tabel transaksi utama (khusus Administrator)
     */
    public function releaseAllPending(Request $request)
    {
        if (!$this->isAdministrator()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya Administrator yang diperbolehkan merilis antrian hold secara manual.',
            ], 403);
        }

        try {
            $releaseService = app(PendingSupplierReleaseService::class);
            $releasedBy = auth()->user()->username ?? (auth()->user()->name ?? 'manual');

            $summary = $releaseService->releaseDuePendingRecords($releasedBy, true);

            if ($summary['total'] === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data antrian pending yang perlu dirilis.',
                ], 400);
            }

            return response()->json([
                'success' => $summary['failed'] === 0,
                'summary' => $summary,
                'message' => sprintf(
                    'Berhasil merilis %d dari %d data antrian ke transaksi utama%s.',
                    $summary['released'],
                    $summary['total'],
                    $summary['failed'] > 0 ? " ({$summary['failed']} gagal)" : ''
                ),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error releaseAllPending: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal merilis semua antrian: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Batalkan / hapus 1 data pending dari antrian (jika ada kesalahan input sebelum dirilis)
     */
    public function cancelPending(Request $request, $id)
    {
        try {
            $pending = GaVisitorTransactionPending::where('id', $id)
                ->where('status', 'pending')
                ->first();

            if (!$pending) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data antrian pending tidak ditemukan atau sudah diproses.',
                ], 404);
            }

            DB::transaction(function () use ($pending) {
                $pending->update([
                    'status'      => 'cancelled',
                    'released_at' => Carbon::now('Asia/Jakarta'),
                    'released_by' => auth()->user()->username ?? 'manual',
                ]);

                // Release parking slot jika sudah di-assign untuk trnvisitorid ini
                $activeAssignments = ParkingAssignment::where('catatan', 'LIKE', '%' . $pending->trnvisitorid . '%')
                    ->where('status_assignment', 'assigned')
                    ->get();

                foreach ($activeAssignments as $assignment) {
                    $assignment->update([
                        'waktu_keluar'      => now(),
                        'status_assignment' => 'cancelled',
                        'updated_by'        => auth()->id() ?? null,
                    ]);

                    $slot = ParkingSlot::find($assignment->parking_slot_id);
                    if ($slot) {
                        $oldStatus = $slot->status_slot;
                        $slot->update(['status_slot' => 'kosong', 'updated_by' => auth()->id() ?? null]);

                        ParkingSlotStatusHistory::create([
                            'parking_slot_id'       => $slot->id,
                            'parking_assignment_id' => $assignment->id,
                            'status_sebelumnya'     => $oldStatus,
                            'status_baru'           => 'kosong',
                            'keterangan'            => 'Pembatalan antrian pending transporter ' . $assignment->no_polisi . ' (ID: ' . $pending->trnvisitorid . ')',
                            'created_by'            => auth()->id() ?? null,
                        ]);
                    }
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Data antrian ' . $pending->trnvisitorid . ' berhasil dibatalkan.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Error cancelPending ID ' . $id . ': ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal membatalkan data antrian: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate unique visitor ID
     */
    private function generateVisitorId($prefix)
    {
        return app(PendingSupplierReleaseService::class)->generateUniqueVisitorId($prefix);
    }


    private function saveImageFromBase64($base64Image, $filename, $folder = 'suppliers')
    {
        // Bersihkan base64 prefix jika ada
        if (strpos($base64Image, 'base64,') !== false) {
            $base64Image = explode('base64,', $base64Image)[1];
        }

        // Decode
        $imageData = base64_decode($base64Image);

        // Buat nama file (png misalnya)
        $fileName = $filename . '.png';

        // Folder + tanggal (misal pakai per hari)
        $datePath = now()->format('Y/m/d');
        $relativePath = "{$folder}/{$datePath}";

        $fullPath = public_path($relativePath);

        if (!File::exists($fullPath)) {
            File::makeDirectory($fullPath, 0755, true);
        }

        File::put($fullPath . '/' . $fileName, $imageData);

        // Return URL public
        return asset($relativePath . '/' . $fileName);
    }


    /**
     * Generate QR Code data
     */
    private function generateQRCode($visitorId, $namaVisitor)
    {
        $qrData = [
            'visitor_id' => $visitorId,
            'nama' => $namaVisitor,
            'timestamp' => time(),
            'status' => 'active'
        ];

        return base64_encode(json_encode($qrData));
    }


    /**
     * Show visitor detail
     */
    public function show($id)
    {
        $visitor = GaVisitorTransaction::findOrFail($id);

        return view('visitor.show', compact('visitor'));
    }

    /**
     * Update visitor checkout
     */
    public function checkout(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'gateidout' => 'required|string|max:20',
            'gatelineidout' => 'required|string|max:20'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $visitor = GaVisitorTransaction::findOrFail($id);

            if ($visitor->dateout) {
                return response()->json([
                    'success' => false,
                    'message' => 'Visitor sudah checkout sebelumnya'
                ], 400);
            }

            // $cekKendaraan = DB::table('ga_cek_kendaraan')
            //     ->where('trnvisitorid', $visitor->trnvisitorid)
            //     ->orderBy('checked_in_at', 'desc')
            //     ->first();

            // if (!$cekKendaraan) {
            //     return response()->json([
            //         'success' => false,
            //         'message' => 'Kendaraan belum melakukan cek kendaraan masuk & keluar.'
            //     ], 400);
            // }

            // if ($cekKendaraan->checked_in_at && is_null($cekKendaraan->checked_out_at)) {
            //     return response()->json([
            //         'success' => false,
            //         'message' => 'Kendaraan belum melakukan cek keluar.'
            //     ], 400);
            // }

            $now = Carbon::now('Asia/Jakarta');

            $updateData = [
                'gateidout' => $request->gateidout,
                'gatelineidout' => $request->gatelineidout,
                'dateout' => $now->format('Y-m-d'),
                'timeout' => $now->format('H:i:s'),
                'changedon' => $now,
                'kartu_dikembalikan' => true
            ];

            GaVisitorTransaction::where('id', $id)->update($updateData);

            $this->syncCheckoutPos1ToWarehouse($visitor, $now->format('Y-m-d H:i:s'));


            return response()->json([
                'success' => true,
                'message' => 'Visitor berhasil checkout'
            ]);
        } catch (\Exception $e) {
            Log::error('Error checkout visitor: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat checkout'
            ], 500);
        }
    }

    /**
     * Sinkronkan waktu checkout Pos 1 (formulir keluar supplier) ke API project_warehouse.
     * Gagal koneksi/404 tidak boleh menggagalkan proses pengembalian kartu di Pos Security.
     */
    private function syncCheckoutPos1ToWarehouse(GaVisitorTransaction $visitor, string $checkoutPos1): void
    {
        if (strtoupper(trim((string) ($visitor->keterangan ?? ''))) !== 'SUPIR') {
            return;
        }

        if (empty($visitor->trnvisitorid) && empty($visitor->nopol)) {
            return;
        }

        $rawUrl = rtrim(config('services.warehouse.api_url', 'http://10.11.10.130:8087/api'), '/');
        $baseUrl = str_ends_with($rawUrl, '/api') ? $rawUrl : "{$rawUrl}/api";
        $timeout = (float) config('services.warehouse.timeout', 3);

        try {
            $response = Http::timeout($timeout)->post("{$baseUrl}/vehicle/checkout-pos1", [
                'trnvisitorid'  => $visitor->trnvisitorid,
                'no_pol'        => $visitor->nopol,
                'checkout_pos1' => $checkoutPos1,
            ]);

            if ($response->successful()) {
                Log::info("Warehouse API checkout-pos1 berhasil disinkronkan.", [
                    'trnvisitorid'  => $visitor->trnvisitorid,
                    'nopol'         => $visitor->nopol,
                    'checkout_pos1' => $checkoutPos1,
                ]);
            } else {
                Log::warning("Warehouse API checkout-pos1 merespons HTTP {$response->status()}.", [
                    'trnvisitorid'  => $visitor->trnvisitorid,
                    'nopol'         => $visitor->nopol,
                    'checkout_pos1' => $checkoutPos1,
                    'body'          => $response->body(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning("Gagal sinkronisasi checkout-pos1 ke Warehouse API: " . $e->getMessage(), [
                'trnvisitorid'  => $visitor->trnvisitorid,
                'nopol'         => $visitor->nopol,
                'checkout_pos1' => $checkoutPos1,
            ]);
        }
    }

    /**
     * Update data in both databases
     */
    private function updateInBothDatabases($id, $data)
    {
        DB::beginTransaction();

        try {
            // Update main database
            GaVisitorTransaction::where('id', $id)->update($data);

            // Update backup database
            $backupDb = DB::connection('backup_db');
            $backupDb->beginTransaction();
            $backupDb->table('TRNVISITORINOUT')->where('id', $id)->update($data);
            $backupDb->commit();

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();
            if (isset($backupDb)) {
                $backupDb->rollback();
            }
            throw $e;
        }
    }
}
