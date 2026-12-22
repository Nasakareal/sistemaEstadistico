<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('last_used_at')->index();
            $table->boolean('is_permanent')->default(false)->after('expires_at')->index();
            $table->index(['is_permanent', 'last_used_at'], 'pat_permanent_last_used_idx');
        });

        Schema::table('waze_alerts', function (Blueprint $table) {
            $table->unsignedBigInteger('duplicate_of_id')->nullable()->after('uuid');
            $table->index(['cell_key', 'type', 'published_at'], 'waze_cell_type_published_idx');
            $table->index(['type', 'last_seen_at', 'cell_key'], 'waze_type_seen_cell_idx');
            $table->index(['published_at', 'lat', 'lng'], 'waze_published_location_idx');
            $table->foreign('duplicate_of_id', 'waze_duplicate_fk')
                ->references('id')->on('waze_alerts')->nullOnDelete();
        });

        Schema::create('waze_alert_archives', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('waze_alert_id')->unique();
            $table->binary('raw_gzip');
            $table->unsignedInteger('raw_bytes');
            $table->timestamp('archived_at')->useCurrent()->index();
            $table->foreign('waze_alert_id')->references('id')->on('waze_alerts')->cascadeOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE waze_alert_archives MODIFY raw_gzip MEDIUMBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('waze_alert_archives');

        Schema::table('waze_alerts', function (Blueprint $table) {
            $table->dropForeign('waze_duplicate_fk');
            $table->dropIndex('waze_cell_type_published_idx');
            $table->dropIndex('waze_type_seen_cell_idx');
            $table->dropIndex('waze_published_location_idx');
            $table->dropColumn('duplicate_of_id');
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex('pat_permanent_last_used_idx');
            $table->dropIndex(['expires_at']);
            $table->dropIndex(['is_permanent']);
            $table->dropColumn(['expires_at', 'is_permanent']);
        });
    }
};
