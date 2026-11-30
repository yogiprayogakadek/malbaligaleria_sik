<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permit_notifications', function (Blueprint $table) {
            $table->string('workspace_division', 3)->nullable()->after('work_permit_id');
            $table->index(['user_id', 'workspace_division', 'read_at'], 'permit_notifications_workspace_unread_index');
        });
    }

    public function down(): void
    {
        Schema::table('permit_notifications', function (Blueprint $table) {
            $table->dropIndex('permit_notifications_workspace_unread_index');
            $table->dropColumn('workspace_division');
        });
    }
};
