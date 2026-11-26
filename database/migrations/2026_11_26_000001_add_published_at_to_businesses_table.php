<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A business page used to go public the moment it was created, with no way
     * back (usability audit 2026-11-24, H-nexoagenda-04). From here on a new
     * business starts as a draft (published_at null) and its owner publishes,
     * unpublishes or deletes it from Settings.
     *
     * Every business that already exists was public the day it was created, and
     * its link may already be on a client's phone: the backfill keeps all of
     * them published, dated at their creation. Additive only — no row loses
     * anything, nothing that is public today stops being public.
     */
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->after('in_directory');
        });

        DB::table('businesses')
            ->whereNull('published_at')
            ->update(['published_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
    }
};
