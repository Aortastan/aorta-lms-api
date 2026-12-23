<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateQuestionReportsTable extends Migration
{
    public function up()
    {
        Schema::create('question_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('user_uuid')->index();
            $table->uuid('question_uuid')->index();
            $table->uuid('test_uuid')->nullable()->index();
            $table->string('source_type', 20);
            $table->uuid('attempt_uuid')->index();
            $table->longText('content');
            $table->longText('reply')->nullable();
            $table->uuid('replied_by')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('question_reports');
    }
}
