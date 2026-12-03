<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\Bundles\Notebook\Http\NotebookController;

// Chargé dans le groupe du noyau : préfixe /extensions/notebook, noms bundle.notebook.*, middlewares web, auth et bundle.
// Le middleware ne vérifie que « droit détenu quelque part » : le périmètre exact (magasin de la note, global pour une
// note d'organisation) est revérifié dans `Carnet`.
Route::get('/', [NotebookController::class, 'index'])->middleware('permission:notebook.view')->name('index');
Route::post('/', [NotebookController::class, 'store'])->middleware('permission:notebook.create')->name('store');
Route::post('/{note}/modifier', [NotebookController::class, 'update'])->middleware('permission:notebook.view')->whereNumber('note')->name('update');
Route::post('/{note}/supprimer', [NotebookController::class, 'destroy'])->middleware('permission:notebook.view')->whereNumber('note')->name('destroy');
Route::post('/{note}/epingler', [NotebookController::class, 'pin'])->middleware('permission:notebook.view')->whereNumber('note')->name('pin');
