<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddHiddenAndDownloadedAtToContracts extends Migration
{
    public function up()
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->boolean('is_hidden')->default(false)->after('description');
            $table->timestamp('last_downloaded_at')->nullable()->after('is_hidden');
        });
    }

    public function down()
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['is_hidden', 'last_downloaded_at']);
        });
    }
}