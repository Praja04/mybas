<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Log;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Rilis otomatis data check-in supplier/transporter yang di-hold
        // (harian 00:00 - 06:59 WIB -> 07:00 WIB; Sabtu >= 16:00 s/d Minggu -> Senin 07:00 WIB)
        // ke tabel transaksi utama pada pukul 07:00 WIB dengan jam check-in 07:00:00.
        // Dijalankan setiap menit dengan filter scheduled_datein + scheduled_timein <= now()
        // agar tetap aman/auto-catchup bila container sempat restart tepat pada jam 07:00.
        $schedule->command('pos-security:release-pending-supplier')
            ->everyMinute()
            ->withoutOverlapping();

        // Cek sigra expired every mondey at 07:00
        // $schedule->command('sigra:check-kontrak-vendor')->mondays()->at('07:00');
        // $schedule->command('sigra:check-legalitas')->mondays()->at('07:00');
        // $schedule->command('sigra:check-operasional')->mondays()->at('07:00');
        // $schedule->command('sigra:check-sio')->mondays()->at('07:00');
        // $schedule->command('sigra:check-sio')->everyMinute(); // testing
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
