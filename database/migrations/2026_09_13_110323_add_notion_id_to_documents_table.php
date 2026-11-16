<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Notion page uuid — matches Task.notion_id (see NotionTaskImportService),
            // lets the Notion document import find an already-imported Document
            // again on the next run instead of duplicating it.
            $table->string('notion_id')->nullable()->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('notion_id');
        });
    }
};
