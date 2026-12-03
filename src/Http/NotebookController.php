<?php

declare(strict_types=1);

namespace Kintai\Bundles\Notebook\Http;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Kintai\Bundles\Notebook\Carnet;

/**
 * Page du carnet et actions sur les notes. Le contrôleur ne décide rien : droits, périmètre et validation sont dans
 * `Carnet`, qui lève 403/404/422 (rendus par le noyau).
 */
final class NotebookController
{
    public function __construct(private readonly Factory $vues) {}

    public function index(Request $request): View
    {
        $utilisateur = $this->utilisateur($request);

        return $this->vues->first(['notebook::index'], [
            'notes' => Carnet::lister($utilisateur, $request->boolean('expirees')),
            'ecriture' => Carnet::magasinsPourEcrire($utilisateur),
            'avecExpirees' => $request->boolean('expirees'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $magasin = $request->input('store_id');

        Carnet::creer(
            $this->utilisateur($request),
            is_scalar($magasin) && $magasin !== '' ? (int) $magasin : null,
            $this->texte($request, 'contenu'),
            $this->texte($request, 'expire_le') ?: null,
        );

        return $this->retour()->with('statut', __('notebook.created'));
    }

    public function update(Request $request): RedirectResponse
    {
        Carnet::modifier($this->utilisateur($request), (int) $request->route('note'), $this->texte($request, 'contenu'), $this->texte($request, 'expire_le') ?: null);

        return $this->retour()->with('statut', __('notebook.updated'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Carnet::supprimer($this->utilisateur($request), (int) $request->route('note'));

        return $this->retour()->with('statut', __('notebook.deleted'));
    }

    public function pin(Request $request): RedirectResponse
    {
        $epinglee = Carnet::epingler($this->utilisateur($request), (int) $request->route('note'));

        return $this->retour()->with('statut', __($epinglee ? 'notebook.pinned' : 'notebook.unpinned'));
    }

    private function utilisateur(Request $request): int
    {
        return (int) $request->user()?->id;
    }

    private function texte(Request $request, string $champ): string
    {
        $valeur = $request->input($champ);

        return is_string($valeur) ? $valeur : '';
    }

    private function retour(): RedirectResponse
    {
        return redirect()->route('bundle.notebook.index');
    }
}
