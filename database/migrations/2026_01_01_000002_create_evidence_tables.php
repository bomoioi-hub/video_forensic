<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cases', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('case_number', 100)->unique();
            $t->string('name');
            $t->date('case_date')->index();
            $t->text('description')->nullable();
            $t->foreignId('investigator_id')->constrained('users');
            $t->string('unit')->nullable();
            $t->string('status', 20)->default('open')->index();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->dateTime('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::create('evidences', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('case_id')->constrained('cases');
            $t->string('evidence_number', 100)->unique();
            $t->text('description')->nullable();
            $t->dateTime('received_at');
            $t->string('received_from')->nullable();
            $t->string('received_by');
            $t->string('original_name');
            $t->string('stored_path')->unique();
            $t->string('working_path')->nullable();
            $t->unsignedBigInteger('size');
            $t->string('extension', 10)->index();
            $t->string('format')->nullable();
            $t->string('mime_type', 100);
            $t->char('sha256', 64)->index();
            $t->char('source_sha256', 64)->nullable();
            $t->foreignId('uploaded_by')->constrained('users');
            $t->foreignId('custodian_id')->constrained('users');
            $t->string('status', 20)->default('processing')->index();
            $t->string('integrity', 20)->default('pending')->index();
            $t->dateTime('verified_at')->nullable();
            $t->string('poster_path')->nullable();
            $t->string('preview_path')->nullable();
            $t->double('duration')->nullable();
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->double('frame_rate')->nullable();
            $t->string('codec', 50)->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
        });
        Schema::create('evidence_hashes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->string('algorithm', 20)->default('sha256');
            $t->char('hash', 64);
            $t->string('context', 40);
            $t->boolean('matches');
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->dateTime('computed_at');
            $t->index(['evidence_id', 'computed_at']);
        });
        Schema::create('upload_sessions', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('case_id')->constrained('cases');
            $t->string('original_name');
            $t->string('extension', 10);
            $t->unsignedBigInteger('size');
            $t->unsignedBigInteger('received')->default(0);
            $t->text('hash_state')->nullable();
            $t->json('meta');
            $t->string('status', 20)->default('open')->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['upload_sessions', 'evidence_hashes', 'evidences', 'cases'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
