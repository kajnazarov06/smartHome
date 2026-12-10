<?php

declare(strict_types=1);

use App\Enums\DevicePermission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default(Role::Member->value)->index();
        });

        // One row per granted permission: portable to query ("devices this member may control").
        Schema::create('device_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64);
            $table->foreign('device_id')->references('id')->on('devices')->cascadeOnDelete();
            $table->string('permission', 32);
            $table->timestamps();
            $table->unique(['user_id', 'device_id', 'permission']);
            $table->index(['device_id', 'permission']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique(); // sha256 of the link token; the token itself is never stored
            $table->string('label', 64)->nullable();
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->assignExistingAccounts();
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('device_grants');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }

    /**
     * Existing installs: the oldest account becomes the owner. Other accounts become members with every
     * permission on the devices they paired, and those devices move to the owner (devices.user_id is
     * always the owner from now on, since only the owner pairs).
     */
    private function assignExistingAccounts(): void
    {
        $ownerId = DB::table('users')->orderBy('id')->value('id');
        if ($ownerId === null) {
            return;
        }

        DB::table('users')->where('id', $ownerId)->update(['role' => Role::Owner->value]);

        $now = now();
        $devices = DB::table('devices')->where('user_id', '!=', $ownerId)->get(['id', 'user_id']);
        foreach ($devices as $device) {
            DB::table('device_grants')->insert(array_map(fn (DevicePermission $p) => [
                'user_id' => $device->user_id,
                'device_id' => $device->id,
                'permission' => $p->value,
                'created_at' => $now,
                'updated_at' => $now,
            ], DevicePermission::cases()));
        }
        DB::table('devices')->where('user_id', '!=', $ownerId)->update(['user_id' => $ownerId]);
    }
};
