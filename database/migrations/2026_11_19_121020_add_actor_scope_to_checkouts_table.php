<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('checkouts', function (Blueprint $table): void {
            $table->string('actor_scope', 80)->default('')->after('guest_access_token_hash');
        });

        DB::table('checkouts')
            ->orderBy('id')
            ->select(['id', 'user_id', 'guest_token_hash'])
            ->chunkById(500, static function ($rows): void {
                foreach ($rows as $row) {
                    $scope = $row->user_id !== null
                        ? 'user:'.$row->user_id
                        : (is_string($row->guest_token_hash) && $row->guest_token_hash !== ''
                            ? 'guest:'.$row->guest_token_hash
                            : 'legacy:'.$row->id);

                    DB::table('checkouts')
                        ->where('id', $row->id)
                        ->update(['actor_scope' => $scope]);
                }
            });

        Schema::table('checkouts', function (Blueprint $table): void {
            $table->dropUnique(['idempotency_key']);
            $table->unique(['actor_scope', 'idempotency_key'], 'checkouts_actor_scope_idempotency_key_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasCrossActorDuplicates = DB::table('checkouts')
            ->select('idempotency_key')
            ->groupBy('idempotency_key')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasCrossActorDuplicates) {
            throw new RuntimeException('Rollback dibatalkan: terdapat idempotency_key identik lintas aktor pada tabel checkouts.');
        }

        Schema::table('checkouts', function (Blueprint $table): void {
            $table->dropUnique('checkouts_actor_scope_idempotency_key_unique');
            $table->unique('idempotency_key');
            $table->dropColumn('actor_scope');
        });
    }
};
