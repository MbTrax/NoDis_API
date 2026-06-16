<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_voice_participants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('mic_enabled')->default(false);
            $table->boolean('screen_sharing')->default(false);
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->index('room_id');
            $table->index('user_id');
            $table->unique(['room_id', 'user_id']);
            $table->index('last_heartbeat_at');

            $table->foreign('room_id')->references('id')->on('rooms')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_voice_participants');
    }
};
