<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Switch boards: `devices.channels` (what the board reports) and one light per channel. */
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->unsignedSmallInteger('channels')->nullable()->after('capabilities'); // switch boards only
        });

        Schema::create('lights', function (Blueprint $table) {
            $table->id(); // the light ID the API exposes
            $table->string('device_id', 64);
            $table->unsignedSmallInteger('channel'); // 1-based relay channel on the board
            $table->string('name', 64);
            $table->string('room', 64)->nullable();
            $table->boolean('is_on')->default(false); // last state reported by the board
            $table->timestamps();

            $table->foreign('device_id')->references('id')->on('devices')->cascadeOnDelete();
            $table->unique(['device_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::drop('lights');

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('channels');
        });
    }
};
