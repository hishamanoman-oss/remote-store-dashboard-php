<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_sources', function (Blueprint $table): void {
            $table->json('discovered_schema_json')->nullable()->after('last_error_summary');
            $table->timestamp('schema_discovered_at')->nullable()->after('discovered_schema_json');
        });
    }

    public function down(): void
    {
        Schema::table('data_sources', function (Blueprint $table): void {
            $table->dropColumn(['discovered_schema_json', 'schema_discovered_at']);
        });
    }
};
