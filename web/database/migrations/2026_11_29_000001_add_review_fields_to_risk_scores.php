<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-24 to PB-26: two things the scoring service now returns that the administrator sees next
 * to the grade.
 *
 * - `flagged`: whether the probability is at or above the model's saved decision threshold
 *   (0.1587 for v1.0.0). Shown as "Above the model's review threshold — look closer", never as
 *   "likely to default": at that threshold precision is 0.21 and recall 0.52.
 * - `out_of_range`: the features outside what the model was trained on (a tenure other than 36
 *   or 60 months, a value beyond the 0.5th to 99.5th percentile, a sparse category). NULL when
 *   the model has no training ranges to check against, [] when it was checked and is inside.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('risk_scores', function (Blueprint $table) {
            $table->boolean('flagged')->nullable()->after('grade');
            $table->json('out_of_range')->nullable()->after('top_factors');
        });
    }

    public function down(): void
    {
        Schema::table('risk_scores', function (Blueprint $table) {
            $table->dropColumn(['flagged', 'out_of_range']);
        });
    }
};
