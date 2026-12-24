<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('handle', 100)->nullable();
        });

        // Include the immutable primary key in every generated value. This gives
        // legacy rows deterministic, collision-free handles without reassignment.
        DB::table('businesses')->orderBy('id')->each(function (object $business): void {
            $base = Str::slug($business->name) ?: 'business';
            DB::table('businesses')->where('id', $business->id)->update([
                'handle' => substr($base, 0, 80).'-'.$business->id,
            ]);
        });
        DB::statement('ALTER TABLE businesses ALTER COLUMN handle SET NOT NULL');

        Schema::table('businesses', function (Blueprint $table) {
            $table->unique('handle');
        });

        Schema::table('business_memberships', function (Blueprint $table) {
            $table->string('status', 16)->default('active');
            $table->timestampTz('revoked_at')->nullable();
        });
        DB::statement("ALTER TABLE business_memberships ADD CONSTRAINT business_memberships_valid_status CHECK (status IN ('active','revoked'))");
        DB::statement("ALTER TABLE business_memberships ADD CONSTRAINT business_memberships_revocation_consistent CHECK ((status = 'active' AND revoked_at IS NULL) OR (status = 'revoked' AND revoked_at IS NOT NULL))");

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['business_id', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('businesses')->exists()
            || DB::table('business_memberships')->exists()
            || DB::table('branches')->exists()) {
            throw new RuntimeException('Business foundation rollback is blocked while business, membership, or branch records exist.');
        }

        Schema::dropIfExists('branches');
        DB::statement('ALTER TABLE business_memberships DROP CONSTRAINT IF EXISTS business_memberships_revocation_consistent');
        DB::statement('ALTER TABLE business_memberships DROP CONSTRAINT IF EXISTS business_memberships_valid_status');
        Schema::table('business_memberships', function (Blueprint $table) {
            $table->dropColumn(['status', 'revoked_at']);
        });
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropUnique(['handle']);
            $table->dropColumn('handle');
        });
    }
};
