<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendedores', function (Blueprint $table) {

            $table->unsignedBigInteger('pos_id')
                ->nullable()
                ->unique()
                ->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('vendedores', function (Blueprint $table) {

            $table->dropUnique([
                'pos_id'
            ]);

            $table->dropColumn('pos_id');
        });
    }
};