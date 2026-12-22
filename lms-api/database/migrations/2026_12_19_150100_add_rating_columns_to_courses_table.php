<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->decimal('rating_average', 3, 2)->default(0)->after('price_cents');
            $table->unsignedInteger('reviews_count')->default(0)->after('rating_average');

            $table->index('rating_average');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropIndex(['rating_average']);
            $table->dropColumn(['rating_average', 'reviews_count']);
        });
    }
};
