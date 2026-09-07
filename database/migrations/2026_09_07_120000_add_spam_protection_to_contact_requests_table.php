<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_requests', function (Blueprint $table) {
            $table->json('spam_reasons')->nullable();
            $table->string('submission_fingerprint', 64)->nullable();
            $table->index(['submission_fingerprint', 'created_at'], 'contact_requests_fingerprint_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('contact_requests', function (Blueprint $table) {
            $table->dropIndex('contact_requests_fingerprint_created_index');
            $table->dropColumn(['spam_reasons', 'submission_fingerprint']);
        });
    }
};
