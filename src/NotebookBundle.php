<?php

declare(strict_types=1);

namespace Kintai\Bundles\Notebook;

use Illuminate\Support\Facades\Auth;
use Kintai\Contract\Bundle;
use Kintai\Contract\Navigation;
use Kintai\Contract\Widget;

/**
 * Bundle officiel « carnet de notes » : notes d'équipe (toute l'organisation ou un magasin), épinglage, expiration,
 * affichées sur le tableau de bord (widget) et sur une page dédiée. Il ne dépend que du contrat du noyau
 * (`Kintai\Contract`) et lit les tables `users`, `stores` et les rôles du noyau par requêtes.
 */
final class NotebookBundle extends Bundle
{
    public function routes(): string
    {
        return 'routes.php';
    }

    public function vues(): string
    {
        return 'resources/views';
    }

    public function langues(): string
    {
        return 'lang';
    }

    public function migrations(): string
    {
        return 'database/migrations';
    }

    /**
     * `view` : lire les notes ; `create` : publier (dans son périmètre) et modifier ses propres notes ; `manage` :
     * épingler, modifier et supprimer les notes des autres (par magasin ; note d'organisation : droit global).
     *
     * @return array<string, list<string>>
     */
    public function permissions(): array
    {
        return ['notebook' => ['view', 'create', 'manage']];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [new Navigation('notebook.nav', 'index', 'notebook.view', 60)];
    }

    /**
     * Widget « Notes d'équipe » : les notes non expirées que l'utilisateur connecté a le droit de lire (la fermeture
     * est appelée au rendu du tableau de bord, dans la requête de l'utilisateur).
     *
     * @return list<Widget>
     */
    public function widgets(): array
    {
        return [new Widget('notes', 'widgets.notes', 'notebook.view', 60, fn (): array => [
            'notes' => Carnet::pourWidget((int) Auth::id()),
        ])];
    }
}
