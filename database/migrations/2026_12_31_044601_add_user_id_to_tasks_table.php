<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $firstUserId = DB::table('users')->min('id');

        // MySQL ではテーブルの変更を元に戻せないので、変更を始める前に確かめる
        if ($firstUserId === null && DB::table('tasks')->exists()) {
            throw new RuntimeException('既存のタスクの作成者にするユーザーがいません。先にユーザーを登録してから、もう一度実行してください。');
        }

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id');
        });

        // 誰が登録したか分からない既存のタスクは、最初に登録したユーザーのものにする
        DB::table('tasks')->update(['user_id' => $firstUserId]);

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};
