<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Studies, current activity (college / exam preparation / job), home town and a plain-words move-in choice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roommate_profiles', function (Blueprint $table) {
            $table->string('move_in_when', 12)->nullable()->after('move_in_date'); // now|15_days|next_month|2_3_months|flexible
            $table->string('qualification', 16)->nullable()->after('occupation_type');
            $table->string('qualification_subject', 80)->nullable()->after('qualification');
            $table->json('activities')->nullable()->after('qualification_subject'); // studying|preparing|working|job_seeking
            $table->string('course', 80)->nullable()->after('activities');
            $table->string('college', 120)->nullable()->after('course');
            $table->json('exams')->nullable()->after('college');
            $table->string('exam_other', 60)->nullable()->after('exams');
            $table->string('coaching', 120)->nullable()->after('exam_other');
            $table->string('home_state', 60)->nullable()->after('coaching');
            $table->string('home_district', 80)->nullable()->after('home_state');
            $table->string('home_village', 80)->nullable()->after('home_district'); // shown only after a connection is accepted
        });
        Schema::table('roommate_preferences', function (Blueprint $table) {
            $table->string('study_hours', 10)->nullable()->after('sleep_schedule'); // morning|day|night
        });
    }

    public function down(): void
    {
        Schema::table('roommate_profiles', function (Blueprint $table) {
            $table->dropColumn(['move_in_when', 'qualification', 'qualification_subject', 'activities', 'course', 'college', 'exams', 'exam_other', 'coaching', 'home_state', 'home_district', 'home_village']);
        });
        Schema::table('roommate_preferences', fn (Blueprint $table) => $table->dropColumn('study_hours'));
    }
};
