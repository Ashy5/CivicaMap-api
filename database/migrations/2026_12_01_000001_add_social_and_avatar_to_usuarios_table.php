<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            // Identificador "sub" de Google (OAuth 2.0) y avatar alojado en Cloudinary
            $table->string('google_id', 64)->nullable()->unique();
            $table->string('avatar_url', 500)->nullable();
            $table->string('avatar_public_id', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'avatar_url', 'avatar_public_id']);
        });
    }
};
