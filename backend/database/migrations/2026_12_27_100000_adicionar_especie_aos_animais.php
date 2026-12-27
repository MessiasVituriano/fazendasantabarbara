<?php

use App\Enums\Especie;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animais', function (Blueprint $table) {
            $table->string('especie', 20)->default(Especie::BOVINO->value)->after('id');
        });

        DB::table('animais')->whereNull('especie')->update(['especie' => Especie::BOVINO->value]);

        Schema::table('animais', function (Blueprint $table) {
            $table->string('categoria', 30)->change();
            $table->string('aptidao', 20)->nullable()->change();

            $table->dropUnique(['fazenda_id', 'brinco']);
            $table->unique(['fazenda_id', 'especie', 'brinco']);
        });
    }

    public function down(): void
    {
        Schema::table('animais', function (Blueprint $table) {
            $table->dropUnique(['fazenda_id', 'especie', 'brinco']);
            $table->unique(['fazenda_id', 'brinco']);
            $table->dropColumn('especie');
        });
    }
};
