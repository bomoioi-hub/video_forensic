<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forensic_reports', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('report_number', 100)->unique();
            $t->string('verification_token', 64)->unique();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('case_id')->constrained('cases');
            $t->foreignId('examiner_id')->constrained('users');
            $t->foreignId('reviewer_id')->nullable()->constrained('users');
            $t->string('status', 20)->default('draft')->index();
            $t->unsignedInteger('current_version')->default(0);
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('report_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('forensic_report_id')->constrained('forensic_reports');
            $t->unsignedInteger('version');
            $t->string('kind', 10)->default('draft');
            $t->string('system_classification', 40);
            $t->string('classification', 40);
            $t->text('justification')->nullable();
            $t->text('examiner_notes')->nullable();
            $t->text('change_note')->nullable();
            $t->longText('snapshot');
            $t->string('status', 20)->default('pending');
            $t->string('pdf_path')->nullable();
            $t->char('pdf_sha256', 64)->nullable()->index();
            $t->unsignedBigInteger('pdf_size')->nullable();
            $t->text('error')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->dateTime('generated_at')->nullable();
            $t->timestamps();
            $t->unique(['forensic_report_id', 'version']);
        });
        Schema::create('report_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('forensic_report_id')->constrained('forensic_reports');
            $t->foreignId('report_version_id')->nullable()->constrained('report_versions');
            $t->foreignId('user_id')->constrained('users');
            $t->string('action', 30);
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->text('comment')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['report_reviews', 'report_versions', 'forensic_reports'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
