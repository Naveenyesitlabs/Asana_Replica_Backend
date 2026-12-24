<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->char('selected_workspace_id', 36)->charset('ascii')->collation('ascii_bin')
                ->nullable()->after('user_role');
            $table->foreign('selected_workspace_id', 'fk_users_selected_workspace')
                ->references('workspace_id')->on('workspaces')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('fk_users_selected_workspace');
            $table->dropColumn('selected_workspace_id');
        });
    }
};
