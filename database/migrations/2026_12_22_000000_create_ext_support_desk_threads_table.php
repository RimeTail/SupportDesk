<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_support_desk_threads', function (Blueprint $table) {
            $table->unsignedBigInteger('ticket_id')->primary();
            $table->string('thread_id');
            $table->boolean('ready')->default(false);
            $table->boolean('closed')->default(false);
            $table->unsignedBigInteger('last_message_id')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_support_desk_threads');
    }
};
