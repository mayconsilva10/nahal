<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('plan_status')->default('trial')->after('trial_ends_at');
            $table->timestamp('billing_cycle_started_at')->nullable()->after('plan_status');
        });

        DB::table('organizations')->whereNull('trial_ends_at')->orderBy('id')->each(function (object $organization): void {
            $createdAt = Carbon::parse($organization->created_at ?? now());

            DB::table('organizations')->where('id', $organization->id)->update([
                'trial_ends_at' => $createdAt->copy()->addDays((int) config('billing.trial_days')),
                'billing_cycle_started_at' => $createdAt,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['plan_status', 'billing_cycle_started_at']);
        });
    }
};
