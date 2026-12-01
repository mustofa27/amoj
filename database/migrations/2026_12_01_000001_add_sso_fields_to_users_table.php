<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sso_sub', 64)->nullable()->unique()->after('id');
            $table->string('sso_user_type', 32)->nullable()->after('role');
            $table->string('sso_nip', 64)->nullable()->after('sso_user_type');
            $table->string('sso_department', 160)->nullable()->after('sso_nip');
            $table->string('sso_avatar', 512)->nullable()->after('sso_department');
            $table->timestamp('sso_session_invalidated_at')->nullable()->after('sso_avatar');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'sso_sub',
                'sso_user_type',
                'sso_nip',
                'sso_department',
                'sso_avatar',
                'sso_session_invalidated_at',
            ]);
        });
    }
};
