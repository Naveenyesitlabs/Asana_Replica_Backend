<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->uuid('project_id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignUuid('workspace_id')->charset('ascii')->collation('ascii_bin')->constrained('workspaces', 'workspace_id');
            $table->uuid('team_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('project_name', 150);
            $table->text('description')->nullable();
            $table->foreignUuid('owner_user_id')->charset('ascii')->collation('ascii_bin')->constrained('users', 'user_id');
            $table->string('default_view', 20)->default('LIST');
            $table->string('visibility', 20)->default('PRIVATE');
            $table->string('project_status', 20)->default('ON_TRACK');
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignUuid('created_by_user_id')->charset('ascii')->collation('ascii_bin')->constrained('users', 'user_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->index(['workspace_id', 'archived_at', 'deleted_at']);
        });

        Schema::create('project_members', function (Blueprint $table): void {
            $table->uuid('project_member_id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignUuid('project_id')->charset('ascii')->collation('ascii_bin')->constrained('projects', 'project_id');
            $table->foreignUuid('user_id')->charset('ascii')->collation('ascii_bin')->constrained('users', 'user_id');
            $table->string('member_status', 20);
            $table->foreignUuid('added_by_user_id')->charset('ascii')->collation('ascii_bin')->constrained('users', 'user_id');
            $table->dateTime('added_at', 6);
            $table->dateTime('removed_at', 6)->nullable();
            $table->foreignUuid('removed_by_user_id')->charset('ascii')->collation('ascii_bin')->nullable()->constrained('users', 'user_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['user_id', 'member_status', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
    }
};
