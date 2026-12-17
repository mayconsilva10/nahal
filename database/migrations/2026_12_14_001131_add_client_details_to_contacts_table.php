<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cadastro de cliente (§7.3) no contato: o contato salvo (com nome) é o cliente da tela Clientes.
     * Clientes cadastrados à mão também viram contatos, com o wa_id montado do telefone.
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('email', 150)->nullable()->after('profile_name');
            $table->string('address', 150)->nullable()->after('email');
            $table->string('neighborhood', 100)->nullable()->after('address');
            $table->string('city', 100)->nullable()->after('neighborhood');
            $table->json('other_addresses')->nullable()->after('city');
            $table->string('interest', 120)->nullable()->after('other_addresses');
            $table->string('status')->default('Novo contato')->after('interest');
            $table->text('notes')->nullable()->after('status');
            $table->timestamp('last_contact_at')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['email', 'address', 'neighborhood', 'city', 'other_addresses', 'interest', 'status', 'notes', 'last_contact_at']);
        });
    }
};
