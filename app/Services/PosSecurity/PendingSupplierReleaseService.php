<?php

namespace App\Services\PosSecurity;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Models\PosSecurity\GaVisitorTransaction;
use App\Models\PosSecurity\GaVisitorTransactionPending;

class PendingSupplierReleaseService
{
    /**
     * Hitung jadwal rilis otomatis jika waktu berada di rentang hold, atau null jika langsung masuk.
     *
     * Aturan hold (WIB / Asia/Jakarta):
     * 1. Sabtu >= 16:00:00 (16:00 - 23:59) -> rilis Senin 07:00:00
     * 2. Minggu (00:00 - 23:59)            -> rilis Senin 07:00:00
     * 3. Senin - Sabtu 00:00 - 06:59       -> rilis hari yang sama 07:00:00
     *
     * @param  Carbon|null  $time
     * @return Carbon|null
     */
    public function getScheduledReleaseAt(?Carbon $time = null): ?Carbon
    {
        $now = $time ? $time->copy()->timezone('Asia/Jakarta') : Carbon::now('Asia/Jakarta');

        // Minggu seharian -> Senin 07:00:00
        if ($now->isSunday()) {
            return $now->copy()->addDay()->setTime(7, 0, 0);
        }

        // Sabtu setelah jam 16:00 (>= 16:00:00) -> Senin 07:00:00
        if ($now->isSaturday() && $now->hour >= 16) {
            return $now->copy()->addDays(2)->setTime(7, 0, 0);
        }

        // Daily biasa (Senin - Sabtu pagi) 00:00 - 06:59 -> hari yang sama 07:00:00
        if ($now->hour >= 0 && $now->hour < 7) {
            return $now->copy()->setTime(7, 0, 0);
        }

        return null;
    }

    /**
     * Cek apakah waktu saat ini berada di rentang hold check-in.
     *
     * @param  Carbon|null  $time
     * @return bool
     */
    public function isHoldWindow(?Carbon $time = null): bool
    {
        return $this->getScheduledReleaseAt($time) !== null;
    }

    /**
     * Generate trnvisitorid unik dengan mempertimbangkan tabel utama maupun tabel pending.
     *
     * @param  string       $prefix
     * @param  string|null  $dateYmd
     * @return string
     */
    public function generateUniqueVisitorId(string $prefix, ?string $dateYmd = null): string
    {
        $date = $dateYmd ?: Carbon::now('Asia/Jakarta')->format('Ymd');
        $likePattern = $prefix . $date . '%';

        $lastMain = GaVisitorTransaction::where('trnvisitorid', 'LIKE', $likePattern)
            ->orderBy('trnvisitorid', 'desc')
            ->value('trnvisitorid');

        $lastPending = Schema::hasTable('ga_visitor_transaction_pending')
            ? GaVisitorTransactionPending::where('trnvisitorid', 'LIKE', $likePattern)
                ->orderBy('trnvisitorid', 'desc')
                ->value('trnvisitorid')
            : null;

        $lastMainNum = $lastMain ? (int) substr($lastMain, -3) : 0;
        $lastPendingNum = $lastPending ? (int) substr($lastPending, -3) : 0;

        $newNumber = max($lastMainNum, $lastPendingNum) + 1;

        return $prefix . $date . str_pad((string) $newNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Memindahkan satu data pending ke tabel utama ga_visitor_transaction.
     *
     * @param  int     $pendingId
     * @param  string  $releasedBy
     * @param  bool    $force
     * @return array
     */
    public function releasePendingRecord(int $pendingId, string $releasedBy = 'scheduler', bool $force = false): array
    {
        return DB::transaction(function () use ($pendingId, $releasedBy, $force) {
            $pending = GaVisitorTransactionPending::where('id', $pendingId)
                ->lockForUpdate()
                ->first();

            if (!$pending) {
                return [
                    'success'  => false,
                    'released' => false,
                    'message'  => 'Data antrian pending tidak ditemukan.',
                ];
            }

            if ($pending->status !== 'pending') {
                return [
                    'success'  => false,
                    'released' => false,
                    'message'  => 'Data antrian ini sudah diproses sebelumnya (status: ' . $pending->status . ').',
                ];
            }

            $now = Carbon::now('Asia/Jakarta');
            $scheduledTime = $pending->scheduled_timein ?: '07:00:00';
            $scheduledAt = Carbon::parse($pending->scheduled_datein . ' ' . $scheduledTime, 'Asia/Jakarta');

            if (!$force && $now->lt($scheduledAt)) {
                return [
                    'success'  => false,
                    'released' => false,
                    'message'  => 'Belum mencapai waktu rilis terjadwal (' . $scheduledAt->format('d-m-Y H:i') . ' WIB).',
                ];
            }

            // Saat dirilis oleh scheduler (atau manual setelah >= jadwal rilis 07:00), jam check-in otomatis diset ke 07:00:00 WIB.
            // Jika petugas melakukan rilis manual paksa SEBELUM jadwal rilis, gunakan jam saat ini agar
            // pengecekan kendaraan & keluar (yang membandingkan checked_in_at >= created_at) tetap valid.
            if ($releasedBy === 'scheduler' || $now->gte($scheduledAt)) {
                $effectiveCheckin = $scheduledAt->copy();
            } else {
                $effectiveCheckin = $now->copy();
            }

            $trnVisitorId = $pending->trnvisitorid;

            // Pastikan tidak bentrok dengan trnvisitorid di tabel utama
            if (GaVisitorTransaction::where('trnvisitorid', $trnVisitorId)->exists()) {
                $prefix = strtoupper(substr($trnVisitorId, 0, 2)) ?: 'TM';
                $trnVisitorId = $this->generateUniqueVisitorId($prefix, $effectiveCheckin->format('Ymd'));
            }

            $insertedId = DB::table('ga_visitor_transaction')->insertGetId([
                'trnvisitorid'       => $trnVisitorId,
                'namavisitor'        => $pending->namavisitor,
                'keterangan'         => $pending->keterangan,
                'no_ktp_sim'         => $pending->no_ktp_sim,
                'no_kartu'           => $pending->no_kartu ?? '',
                'namacomp'           => $pending->namacomp,
                'purpose'            => $pending->purpose,
                'nopol'              => $pending->nopol,
                'gateidin'           => $pending->gateidin ?: 'POS01',
                'gatelineidin'       => $pending->gatelineidin ?: 'JGB01',
                'datein'             => $effectiveCheckin->format('Y-m-d'),
                'timein'             => $effectiveCheckin->format('H:i:s'),
                'createdby'          => $pending->createdby ?: 'system',
                'createdon'          => $effectiveCheckin->format('Y-m-d H:i:s'),
                'sumpeople'          => $pending->sumpeople ?? 1,
                'imgvisitorpathin'   => $pending->imgvisitorpathin,
                'nohpdriver'         => $pending->nohpdriver,
                'typevisitor'        => $pending->typevisitor ?: '1',
                'flagtrx'            => $pending->flagtrx ?: 'X',
                'foto'               => $pending->foto ?: json_encode([]),
                'kartu_dikembalikan' => false,
                'qr_code_saat_ini'   => $pending->qr_code_saat_ini,
                'tgl_lahir'          => $pending->tgl_lahir,
                'created_at'         => $effectiveCheckin->format('Y-m-d H:i:s'),
                'updated_at'         => $now->format('Y-m-d H:i:s'),
            ]);

            $pending->update([
                'trnvisitorid'            => $trnVisitorId,
                'status'                  => 'released',
                'released_at'             => $now->format('Y-m-d H:i:s'),
                'released_by'             => $releasedBy,
                'released_transaction_id' => $insertedId,
            ]);

            return [
                'success'        => true,
                'released'       => true,
                'trnvisitorid'   => $trnVisitorId,
                'transaction_id' => $insertedId,
                'checkin_time'   => $effectiveCheckin->format('Y-m-d H:i:s'),
                'message'        => 'Data Transporter ' . $trnVisitorId . ' berhasil dirilis ke transaksi utama dengan jam check-in ' . $effectiveCheckin->format('H:i:s') . ' WIB.',
            ];
        });
    }

    /**
     * Rilis seluruh data pending yang sudah masuk waktunya (atau semuanya jika $force = true).
     *
     * @param  string  $releasedBy
     * @param  bool    $force
     * @return array
     */
    public function releaseDuePendingRecords(string $releasedBy = 'scheduler', bool $force = false): array
    {
        $now = Carbon::now('Asia/Jakarta');

        $query = GaVisitorTransactionPending::where('status', 'pending')
            ->orderBy('id', 'asc');

        if (!$force) {
            $query->whereRaw("CONCAT(scheduled_datein, ' ', scheduled_timein) <= ?", [$now->format('Y-m-d H:i:s')]);
        }

        $pendingIds = $query->pluck('id')->all();

        $summary = [
            'total'    => count($pendingIds),
            'released' => 0,
            'skipped'  => 0,
            'failed'   => 0,
            'errors'   => [],
        ];

        foreach ($pendingIds as $id) {
            try {
                $result = $this->releasePendingRecord((int) $id, $releasedBy, $force);
                if (!empty($result['released'])) {
                    $summary['released']++;
                } else {
                    $summary['skipped']++;
                }
            } catch (\Throwable $e) {
                $summary['failed']++;
                $summary['errors'][] = "Pending ID #{$id}: " . $e->getMessage();
                Log::error('[PosSecurity] Gagal merilis pending supplier ID ' . $id . ': ' . $e->getMessage());
            }
        }

        return $summary;
    }
}
