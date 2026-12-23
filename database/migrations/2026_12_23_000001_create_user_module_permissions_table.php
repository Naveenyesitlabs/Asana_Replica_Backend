<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_module_permissions', function (Blueprint $table): void {
            $table->char('user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->string('module_code', 32);
            $table->boolean('can_read')->default(false);
            $table->boolean('can_write')->default(false);
            $table->char('granted_by_user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->timestamps(6);

            $table->primary(['user_id', 'module_code']);
            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->foreign('granted_by_user_id')->references('user_id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_module_permissions');
    }
};
