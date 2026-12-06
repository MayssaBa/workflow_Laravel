<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('request_replies', function (Blueprint $table) {
            $table->foreignId('internal_request_id')
                ->after('id')
                ->constrained('internal_requests')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->after('internal_request_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->text('body')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('request_replies', function (Blueprint $table) {
            $table->dropForeign(['internal_request_id']);
            $table->dropForeign(['user_id']);

            $table->dropColumn([
                'internal_request_id',
                'user_id',
                'body',
            ]);
        });
    }
};

