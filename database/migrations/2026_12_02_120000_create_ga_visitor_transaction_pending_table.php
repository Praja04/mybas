<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateGaVisitorTransactionPendingTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('ga_visitor_transaction_pending', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('trnvisitorid', 50)->unique();
            $table->string('namavisitor', 150);
            $table->string('keterangan', 100)->nullable();
            $table->string('no_ktp_sim', 100)->nullable();
            $table->string('no_kartu', 100)->nullable()->index();
            $table->string('namacomp', 150)->nullable();
            $table->string('purpose', 100)->nullable();
            $table->string('nopol', 30)->nullable()->index();
            $table->string('gateidin', 20)->default('POS01');
            $table->string('gatelineidin', 20)->default('JGB01');

            // Waktu check-in asli (00:00 - 05:59 WIB)
            $table->date('actual_datein');
            $table->time('actual_timein');
            $table->timestamp('actual_createdon')->nullable();

            // Jadwal rilis otomatis ke tabel transaksi utama (06:00:00 WIB)
            $table->date('scheduled_datein')->index();
            $table->time('scheduled_timein')->default('06:00:00');

            $table->string('createdby', 100)->default('system');
            $table->integer('sumpeople')->default(1);
            $table->text('imgvisitorpathin')->nullable();
            $table->string('nohpdriver', 30)->nullable();
            $table->string('typevisitor', 10)->default('1');
            $table->string('flagtrx', 10)->default('X');
            $table->text('foto')->nullable();
            $table->text('qr_code_saat_ini')->nullable();
            $table->date('tgl_lahir')->nullable();

            // Status antrian hold: pending | released | cancelled
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('released_at')->nullable();
            $table->string('released_by', 100)->nullable();
            $table->unsignedBigInteger('released_transaction_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('ga_visitor_transaction_pending');
    }
}
