<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table du bundle « carnet de notes », dans la base de chaque organisation où il est activé :
 *  - notebook_entries : une note d'équipe. `store_id` nul = note de toute l'organisation, sinon note d'un magasin.
 *    `expire_le` est un instant UTC (fin du jour choisi dans le fuseau du magasin) ; nul = n'expire jamais.
 * Pas de clés étrangères : `users` et `stores` appartiennent au noyau, pas au bundle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notebook_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->text('contenu');
            $table->boolean('epingle')->default(false);
            $table->dateTime('expire_le')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'epingle']);
            $table->index('expire_le');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notebook_entries');
    }
};
