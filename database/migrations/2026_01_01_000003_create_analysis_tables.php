<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $t) {
            $t->id();
            $t->string('model_id', 64);
            $t->string('version', 50);
            $t->string('name');
            $t->string('license');
            $t->string('source', 500)->nullable();
            $t->string('task', 40);
            $t->char('sha256', 64)->nullable();
            $t->string('status', 40);
            $t->text('message')->nullable();
            $t->text('limitations')->nullable();
            $t->text('evaluation')->nullable();
            $t->json('manifest')->nullable();
            $t->boolean('is_enabled')->default(false);
            $t->timestamps();
            $t->unique(['model_id', 'version']);
        });
        Schema::create('analysis_methods', function (Blueprint $t) {
            $t->id();
            $t->string('code', 50)->unique();
            $t->string('name');
            $t->string('category', 20);
            $t->boolean('is_required')->default(false);
            $t->text('description');
            $t->text('limitations');
            $t->timestamps();
        });
        Schema::create('analysis_jobs', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('requested_by')->constrained('users');
            $t->string('status', 20)->default('queued')->index();
            $t->decimal('progress', 5, 1)->default(0);
            $t->string('stage')->nullable();
            $t->json('parameters');
            $t->json('environment')->nullable();
            $t->json('warnings')->nullable();
            $t->json('frames_summary')->nullable();
            $t->json('charts')->nullable();
            $t->char('input_sha256', 64)->nullable();
            $t->unsignedInteger('finding_count')->default(0);
            $t->string('classification', 40)->nullable()->index();
            $t->text('error')->nullable();
            $t->dateTime('heartbeat_at')->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
        });
        Schema::create('video_metadata', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('analysis_job_id')->nullable()->unique()->constrained('analysis_jobs');
            $t->json('summary');
            $t->longText('raw')->nullable();
            $t->timestamps();
        });
        Schema::create('analysis_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->foreignId('analysis_method_id')->constrained('analysis_methods');
            $t->string('status', 20);
            $t->json('parameters')->nullable();
            $t->json('measurements')->nullable();
            $t->text('result');
            $t->text('interpretation');
            $t->text('limitations');
            $t->json('charts')->nullable();
            $t->unsignedInteger('finding_count')->default(0);
            $t->timestamps();
            $t->unique(['analysis_job_id', 'analysis_method_id']);
        });
        Schema::create('extracted_frames', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->unsignedBigInteger('frame_number');
            $t->double('timestamp');
            $t->string('file');
            $t->string('thumb')->nullable();
            $t->unsignedInteger('width');
            $t->unsignedInteger('height');
            $t->string('pict_type', 2)->nullable();
            $t->string('reason', 30);
            $t->char('sha256', 64);
            $t->boolean('is_bookmarked')->default(false);
            $t->text('note')->nullable();
            $t->foreignId('bookmarked_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['analysis_job_id', 'frame_number']);
        });
        Schema::create('detected_scenes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->unsignedInteger('scene_number');
            $t->unsignedBigInteger('start_frame');
            $t->unsignedBigInteger('end_frame');
            $t->double('start_time');
            $t->double('end_time');
            $t->double('duration');
            $t->unsignedBigInteger('thumb_frame')->nullable();
            $t->timestamps();
            $t->unique(['analysis_job_id', 'scene_number']);
        });
        Schema::create('audio_analysis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->unique()->constrained('analysis_jobs');
            $t->string('status', 20);
            $t->text('note')->nullable();
            $t->json('measurements')->nullable();
            $t->json('sync')->nullable();
            $t->timestamps();
        });
        Schema::create('manipulation_indicators', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->foreignId('analysis_method_id')->constrained('analysis_methods');
            $t->string('domain', 20);
            $t->string('category', 50);
            $t->string('severity', 10);
            $t->string('title');
            $t->text('observation');
            $t->text('interpretation');
            $t->double('start_time')->nullable();
            $t->double('end_time')->nullable();
            $t->unsignedBigInteger('start_frame')->nullable();
            $t->unsignedBigInteger('end_frame')->nullable();
            $t->unsignedInteger('scene_number')->nullable();
            $t->json('metrics')->nullable();
            $t->text('examiner_note')->nullable();
            $t->foreignId('noted_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['analysis_job_id', 'severity']);
            $t->index('category');
        });
        Schema::create('deepfake_analysis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->foreignId('ai_model_id')->nullable()->constrained('ai_models');
            $t->string('status', 40);
            $t->text('message')->nullable();
            $t->double('mean_score')->nullable();
            $t->double('max_score')->nullable();
            $t->double('share_above_threshold')->nullable();
            $t->unsignedInteger('frames_examined')->nullable();
            $t->json('parameters')->nullable();
            $t->longText('scores')->nullable();
            $t->timestamps();
        });
        Schema::create('forensic_timeline', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->foreignId('manipulation_indicator_id')->nullable()->constrained('manipulation_indicators');
            $t->string('lane', 20);
            $t->string('title');
            $t->string('severity', 10);
            $t->double('start_time');
            $t->double('end_time');
            $t->unsignedBigInteger('frame_number')->nullable();
            $t->unsignedInteger('scene_number')->nullable();
            $t->timestamps();
            $t->index(['analysis_job_id', 'lane', 'start_time']);
        });
        Schema::create('assistant_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs');
            $t->foreignId('user_id')->constrained('users');
            $t->string('mode', 20);
            $t->string('model')->nullable();
            $t->text('question');
            $t->longText('answer');
            $t->json('warnings')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['assistant_messages', 'forensic_timeline', 'deepfake_analysis', 'manipulation_indicators', 'audio_analysis', 'detected_scenes',
            'extracted_frames', 'analysis_results', 'video_metadata', 'analysis_jobs', 'analysis_methods', 'ai_models'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
