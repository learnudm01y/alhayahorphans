<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('re_people')) {
            return;
        }

        if (!Schema::hasColumn('re_people', 'person_health_note')) {
            Schema::table('re_people', function (Blueprint $table): void {
                $table->text('person_health_note')->nullable()->after('person_health_status');
            });
        }

        if (!Schema::hasColumn('re_people', 'person_academic_degree')) {
            Schema::table('re_people', function (Blueprint $table): void {
                $table->unsignedBigInteger('person_academic_degree')->nullable()->after('person_health_note');
                $table->foreign('person_academic_degree')->references('id')->on('academic_degrees');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('re_people')) {
            return;
        }

        if (Schema::hasColumn('re_people', 'person_academic_degree')) {
            Schema::table('re_people', function (Blueprint $table): void {
                $table->dropForeign(['person_academic_degree']);
                $table->dropColumn('person_academic_degree');
            });
        }

        if (Schema::hasColumn('re_people', 'person_health_note')) {
            Schema::table('re_people', function (Blueprint $table): void {
                $table->dropColumn('person_health_note');
            });
        }
    }
};
