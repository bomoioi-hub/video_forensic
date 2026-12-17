<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan append-only. Trigger menolak UPDATE dan DELETE biasa; rantai HMAC memungkinkan perubahan
 * yang melewati trigger (misalnya oleh administrator database) terdeteksi. Ini bukan jaminan immutable.
 */
return new class extends Migration
{
    private const LEDGERS = ['chain_of_custody', 'audit_logs'];

    public function up(): void
    {
        Schema::create('chain_of_custody', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('activity', 40)->index();
            $t->dateTime('occurred_at')->index();
            $t->char('evidence_sha256', 64)->nullable();
            $t->text('description')->nullable();
            $t->longText('details')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->char('previous_hash', 64);
            $t->char('current_hash', 64)->unique();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('activity', 60)->index();
            $t->dateTime('occurred_at')->index();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->text('description')->nullable();
            $t->longText('details')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->char('previous_hash', 64);
            $t->char('current_hash', 64)->unique();
            $t->index(['subject_type', 'subject_id']);
        });
        Schema::create('application_logs', function (Blueprint $t) {
            $t->id();
            $t->string('level', 20)->index();
            $t->string('source', 40);
            $t->text('message');
            $t->json('context')->nullable();
            $t->dateTime('created_at')->index();
        });

        foreach (self::LEDGERS as $table) {
            foreach (['UPDATE', 'DELETE'] as $event) {
                $name = $table.'_no_'.strtolower($event);
                DB::unprepared(DB::getDriverName() === 'sqlite'
                    ? "CREATE TRIGGER $name BEFORE $event ON $table BEGIN SELECT RAISE(ABORT, '$table is append-only'); END"
                    : "CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$table is append-only'");
            }
        }
    }

    public function down(): void
    {
        foreach (['application_logs', ...self::LEDGERS] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
