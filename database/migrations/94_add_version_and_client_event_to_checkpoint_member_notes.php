<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gk_checkpoint_member_notes', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1)->after('note');
            $table->uuid('id_client_event')->nullable()->after('version');
        });
    }

    public function down(): void
    {
        Schema::table('gk_checkpoint_member_notes', function (Blueprint $table) {
            $table->dropColumn(['version', 'id_client_event']);
        });
    }
};
