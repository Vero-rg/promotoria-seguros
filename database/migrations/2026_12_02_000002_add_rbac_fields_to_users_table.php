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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')
                ->nullable()
                ->after('id')
                ->constrained('roles')
                ->nullOnDelete();

            // Vínculo con el directorio para aplicar el alcance de datos
            $table->foreignId('promoter_id')
                ->nullable()
                ->after('role_id')
                ->unique()
                ->constrained('promoters')
                ->nullOnDelete();

            $table->foreignId('agent_id')
                ->nullable()
                ->after('promoter_id')
                ->unique()
                ->constrained('agents')
                ->nullOnDelete();

            // Obliga a cambiar la contraseña temporal en el primer inicio de sesión
            $table->boolean('must_change_password')->default(false)->after('password');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
            $table->dropConstrainedForeignId('promoter_id');
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('must_change_password');
        });
    }
};
