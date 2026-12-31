<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTitleAndUsageToAiConversations extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->string('title')->nullable()->after('user_id');
            $table->unsignedInteger('prompt_token_count')->default(0)->after('gemini_contents');
            $table->unsignedInteger('candidates_token_count')->default(0)->after('prompt_token_count');
            $table->unsignedInteger('thoughts_token_count')->default(0)->after('candidates_token_count');
            $table->unsignedInteger('total_token_count')->default(0)->after('thoughts_token_count');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropColumn([
                'title',
                'prompt_token_count',
                'candidates_token_count',
                'thoughts_token_count',
                'total_token_count',
            ]);
        });
    }
}
