<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('address_line');
            $table->string('announcement_text', 255)->nullable()->after('description');
            $table->string('contact_email', 120)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn(['description', 'announcement_text', 'contact_email']);
        });
    }
};
