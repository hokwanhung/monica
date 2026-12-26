<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAiAssistantTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->uuid('id');
            $table->primary('id');
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('user_id');
            $table->json('gemini_contents')->nullable();
            $table->timestamps();

            $table->foreign('account_id')->references('id')->on('accounts')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('ai_conversation_id');
            $table->string('role');
            $table->text('body');
            $table->timestamps();

            $table->foreign('ai_conversation_id')->references('id')->on('ai_conversations')->onDelete('cascade');
        });

        Schema::create('ai_pending_actions', function (Blueprint $table) {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('ai_conversation_id');
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('user_id');
            $table->string('status');
            $table->json('plan');
            $table->json('summaries');
            $table->timestamps();

            $table->foreign('ai_conversation_id')->references('id')->on('ai_conversations')->onDelete('cascade');
            $table->foreign('account_id')->references('id')->on('accounts')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });

        Schema::create('ai_action_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('ai_conversation_id');
            $table->uuid('ai_pending_action_id')->nullable();
            $table->unsignedInteger('user_id');
            $table->string('tool');
            $table->json('arguments');
            $table->json('result')->nullable();
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->foreign('ai_conversation_id')->references('id')->on('ai_conversations')->onDelete('cascade');
            $table->foreign('ai_pending_action_id')->references('id')->on('ai_pending_actions')->onDelete('set null');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('ai_action_logs');
        Schema::dropIfExists('ai_pending_actions');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
}
