<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Liên kết ticket với issue của kết nối đã gỡ: nối lại đúng nơi đó thì khớp như cũ, không tạo ticket trùng. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue_link_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 10);
            $table->string('base_url', 500)->nullable();
            $table->string('target');
            $table->string('remote_id', 64)->nullable();
            $table->timestamp('since')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->longText('links');
            $table->timestamp('created_at')->nullable();
            $table->index(['project_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_link_archives');
    }
};
