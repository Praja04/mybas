<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use App\Services\PosSecurity\PendingSupplierReleaseService;

class PosSecurityReleasePendingSupplier extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pos-security:release-pending-supplier {--force : Paksa rilis semua data pending tanpa menunggu jadwal 07:00 WIB}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Memindahkan data check-in supplier/transporter yang di-hold (00:00-06:59 WIB & Sabtu >=16:00 s/d Senin 07:00 WIB) ke tabel transaksi utama pada jam 07:00 WIB';

    /**
     * @var PendingSupplierReleaseService
     */
    protected $releaseService;

    /**
     * Create a new command instance.
     *
     * @param  PendingSupplierReleaseService  $releaseService
     * @return void
     */
    public function __construct(PendingSupplierReleaseService $releaseService)
    {
        parent::__construct();
        $this->releaseService = $releaseService;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $force = (bool) $this->option('force');
        $releasedBy = $force ? 'console:force' : 'scheduler';

        $summary = $this->releaseService->releaseDuePendingRecords($releasedBy, $force);

        if ($summary['total'] === 0) {
            if ($this->output->isVerbose() || $force) {
                $this->info('Tidak ada data check-in supplier pending yang perlu dirilis.');
            }
            return 0;
        }

        $msg = sprintf(
            '[PosSecurity] Rilis pending supplier selesai. Total: %d, Dirilis: %d, Dilewati: %d, Gagal: %d',
            $summary['total'],
            $summary['released'],
            $summary['skipped'],
            $summary['failed']
        );

        $this->info($msg);
        Log::info($msg);

        if (!empty($summary['errors'])) {
            foreach ($summary['errors'] as $err) {
                $this->error($err);
            }
            return 1;
        }

        return 0;
    }
}
