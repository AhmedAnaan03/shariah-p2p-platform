<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-27: an administrator's notes on a campaign's risk assessment, so human judgement is recorded
 * alongside the model's grade.
 *
 * Append-only, like the Shariah rules versions: a note is never edited or deleted (the RiskNote
 * model refuses both), so the record of who thought what, and when, can be trusted. A later note
 * can correct an earlier one. risk_score_id is the score the note was written against, so a note
 * stays readable after the request is scored again (NULL when there was no score yet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('risk_score_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            // Append-only: a NOT NULL created_at and no updated_at.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['campaign_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_notes');
    }
};
