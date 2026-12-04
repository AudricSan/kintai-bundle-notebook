<?php

declare(strict_types=1);

namespace Kintai\Bundles\Notebook;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Droits\DroitsMagasin;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règles du carnet de notes (table `notebook_entries`). Tout est revérifié à chaque appel (droits via `DroitsMagasin` du
 * contrat) : ni l'identifiant d'une note ni celui d'un magasin venus du client ne prouvent un droit.
 *
 *  - lecture : notes de l'organisation (`store_id` nul) et des magasins du périmètre `notebook.view` ;
 *  - publication : `notebook.create` dans le magasin visé ; une note d'organisation exige `create` global ;
 *  - modification et suppression : l'auteur (s'il peut encore écrire dans ce magasin) ou `notebook.manage` sur ce magasin
 *    (note d'organisation : `manage` global, « quelque part » ne suffit pas) ;
 *  - épinglage : `notebook.manage` sur le magasin de la note (même règle).
 */
final class Carnet
{
    public const TABLE = 'notebook_entries';

    public const LONGUEUR_MAX = 2000;

    public const LIMITE_WIDGET = 5;

    /**
     * Notes visibles, épinglées d'abord puis les plus récentes. Chaque ligne porte : `auteur`, `magasin` (noms), `expiree`,
     * `date_expiration` (Y-m-d, jour local), `peut_modifier`, `peut_epingler`.
     *
     * @return list<stdClass>
     */
    public static function lister(int $userId, bool $avecExpirees, ?CarbonImmutable $maintenant = null, ?int $limite = null): array
    {
        $maintenant ??= CarbonImmutable::now('UTC');
        $requete = self::notesVisibles($userId);

        if ($requete === null) {
            return [];
        }

        $instant = $maintenant->utc()->format('Y-m-d H:i:s');

        if (! $avecExpirees) {
            $requete->where(fn (Builder $q) => $q->whereNull('n.expire_le')->orWhere('n.expire_le', '>', $instant));
        }

        $requete->orderByDesc('n.epingle')->orderByDesc('n.created_at')->orderByDesc('n.id');

        if ($limite !== null) {
            $requete->limit($limite);
        }

        /** @var list<stdClass> $lignes */
        $lignes = $requete->get()->all();

        return array_map(fn (stdClass $note): stdClass => self::enrichir($userId, $note, $instant), $lignes);
    }

    /**
     * Notes du widget du tableau de bord : non expirées, au plus {@see LIMITE_WIDGET}.
     *
     * @return list<stdClass>
     */
    public static function pourWidget(int $userId, ?CarbonImmutable $maintenant = null): array
    {
        return self::lister($userId, false, $maintenant, self::LIMITE_WIDGET);
    }

    /**
     * Où l'utilisateur peut publier : `organisation` (note de toute l'organisation) et les magasins actifs (id => nom).
     *
     * @return array{organisation: bool, magasins: array<int, string>}
     */
    public static function magasinsPourEcrire(int $userId): array
    {
        $perimetre = self::droits()->magasinsPour($userId, 'notebook.create');
        // Périmètre nul = rôle global : toute l'organisation, donc tous les magasins.
        $global = $perimetre === null;
        $requete = DB::table('stores')->whereNull('deleted_at')->where('actif', true)->orderBy('nom');

        if (! $global) {
            $requete->whereIn('id', $perimetre);
        }

        $magasins = [];

        foreach ($requete->get(['id', 'nom']) as $magasin) {
            $magasins[(int) $magasin->id] = (string) $magasin->nom;
        }

        return ['organisation' => $global, 'magasins' => $magasins];
    }

    /**
     * Publie une note ; `$dateExpiration` (Y-m-d, facultative) = dernier jour où elle est visible. Renvoie son identifiant.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function creer(int $userId, ?int $magasinId, string $contenu, ?string $dateExpiration, ?CarbonImmutable $maintenant = null): int
    {
        $maintenant ??= CarbonImmutable::now('UTC');

        if (! self::droits()->peut($userId, 'notebook.create', $magasinId)) {
            throw new AuthorizationException(__('notebook.error_forbidden'));
        }

        $fuseau = null;

        if ($magasinId !== null) {
            $fuseau = DB::table('stores')->where('id', $magasinId)->whereNull('deleted_at')->where('actif', true)->value('fuseau');

            if (! is_string($fuseau)) {
                throw ValidationException::withMessages(['store_id' => __('notebook.error_store')]);
            }
        }

        $contenu = self::contenuValide($contenu);
        $expireLe = self::expiration($dateExpiration, $fuseau, $maintenant);
        $instant = $maintenant->utc()->format('Y-m-d H:i:s');

        return (int) DB::table(self::TABLE)->insertGetId([
            'author_id' => $userId,
            'store_id' => $magasinId,
            'contenu' => $contenu,
            'epingle' => false,
            'expire_le' => $expireLe,
            'created_at' => $instant,
            'updated_at' => $instant,
        ]);
    }

    /**
     * Change le texte et la date d'expiration d'une note (le magasin et l'épinglage ne changent pas).
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public static function modifier(int $userId, int $noteId, string $contenu, ?string $dateExpiration, ?CarbonImmutable $maintenant = null): void
    {
        $maintenant ??= CarbonImmutable::now('UTC');
        $note = self::noteModifiable($userId, $noteId);

        $contenu = self::contenuValide($contenu);
        $expireLe = self::expiration($dateExpiration, self::fuseauDe($note), $maintenant);

        DB::table(self::TABLE)->where('id', $noteId)->update([
            'contenu' => $contenu,
            'expire_le' => $expireLe,
            'updated_at' => $maintenant->utc()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     */
    public static function supprimer(int $userId, int $noteId): void
    {
        self::noteModifiable($userId, $noteId);

        DB::table(self::TABLE)->where('id', $noteId)->delete();
    }

    /**
     * Épingle ou désépingle ; renvoie le nouvel état (vrai = épinglée).
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     */
    public static function epingler(int $userId, int $noteId): bool
    {
        $note = self::noteVisible($userId, $noteId);

        if (! self::peutGerer($userId, self::magasinDe($note))) {
            throw new AuthorizationException(__('notebook.error_forbidden'));
        }

        $etat = ! (bool) $note->epingle;
        DB::table(self::TABLE)->where('id', $noteId)->update(['epingle' => $etat]);

        return $etat;
    }

    /** Requête des notes lisibles par l'utilisateur ; nulle s'il n'a la permission de lecture nulle part. */
    private static function notesVisibles(int $userId): ?Builder
    {
        $perimetre = self::droits()->magasinsPour($userId, 'notebook.view');
        $global = $perimetre === null;
        $magasins = $perimetre ?? [];

        if (! $global && $magasins === []) {
            return null;
        }

        $requete = DB::table(self::TABLE.' as n')
            ->leftJoin('users as u', 'u.id', '=', 'n.author_id')
            ->leftJoin('stores as s', 's.id', '=', 'n.store_id')
            ->select('n.*', 'u.nom as auteur', 's.nom as magasin', 's.fuseau as fuseau');

        if (! $global) {
            $requete->where(fn (Builder $q) => $q->whereNull('n.store_id')->orWhereIn('n.store_id', $magasins));
        }

        return $requete;
    }

    /** La note, si elle existe et que l'utilisateur peut la lire ; sinon elle « n'existe pas » pour lui. */
    private static function noteVisible(int $userId, int $noteId): stdClass
    {
        $requete = self::notesVisibles($userId);
        /** @var stdClass|null $note */
        $note = $requete?->where('n.id', $noteId)->first();

        return $note ?? throw new NotFoundHttpException(__('notebook.error_not_found'));
    }

    private static function noteModifiable(int $userId, int $noteId): stdClass
    {
        $note = self::noteVisible($userId, $noteId);

        if (! self::peutModifier($userId, $note)) {
            throw new AuthorizationException(__('notebook.error_forbidden'));
        }

        return $note;
    }

    private static function peutGerer(int $userId, ?int $magasinId): bool
    {
        return self::droits()->peut($userId, 'notebook.manage', $magasinId);
    }

    private static function peutModifier(int $userId, stdClass $note): bool
    {
        $magasinId = self::magasinDe($note);

        return self::peutGerer($userId, $magasinId)
            || ((int) $note->author_id === $userId && self::droits()->peut($userId, 'notebook.create', $magasinId));
    }

    /** Droits par magasin calculés par le noyau (contrat, révision 6). */
    private static function droits(): DroitsMagasin
    {
        return app(DroitsMagasin::class);
    }

    private static function magasinDe(stdClass $note): ?int
    {
        return $note->store_id === null ? null : (int) $note->store_id;
    }

    private static function fuseauDe(stdClass $note): ?string
    {
        return is_string($note->fuseau ?? null) ? $note->fuseau : null;
    }

    private static function enrichir(int $userId, stdClass $note, string $instant): stdClass
    {
        $fuseau = self::fuseauDe($note) ?? date_default_timezone_get();
        $note->epingle = (bool) $note->epingle;
        $note->expiree = $note->expire_le !== null && (string) $note->expire_le <= $instant;
        $note->date_expiration = $note->expire_le === null
            ? null
            : CarbonImmutable::parse((string) $note->expire_le, 'UTC')->setTimezone($fuseau)->format('Y-m-d');
        $note->peut_modifier = self::peutModifier($userId, $note);
        $note->peut_epingler = self::peutGerer($userId, self::magasinDe($note));

        return $note;
    }

    private static function contenuValide(string $contenu): string
    {
        $contenu = trim($contenu);

        if ($contenu === '') {
            throw ValidationException::withMessages(['contenu' => __('notebook.error_content_required')]);
        }

        if (mb_strlen($contenu) > self::LONGUEUR_MAX) {
            throw ValidationException::withMessages(['contenu' => __('notebook.error_content_too_long', ['max' => self::LONGUEUR_MAX])]);
        }

        return $contenu;
    }

    /**
     * Instant UTC d'expiration : fin du jour choisi dans le fuseau du magasin (fuseau de l'application pour une note
     * d'organisation). Une date passée, illisible ou inexistante est refusée ; vide = n'expire jamais.
     */
    private static function expiration(?string $date, ?string $fuseau, CarbonImmutable $maintenant): ?string
    {
        $date = trim((string) $date);

        if ($date === '') {
            return null;
        }

        $fuseau ??= date_default_timezone_get();

        try {
            $jour = CarbonImmutable::createFromFormat('!Y-m-d', $date, $fuseau);
        } catch (InvalidFormatException) {
            $jour = false;
        }

        // Le contrôle d'aller-retour refuse les dates qui « débordent » (30 février).
        if ($jour === false || $jour->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages(['expire_le' => __('notebook.error_date_invalid')]);
        }

        $fin = $jour->endOfDay();

        if ($fin->lessThanOrEqualTo($maintenant)) {
            throw ValidationException::withMessages(['expire_le' => __('notebook.error_date_past')]);
        }

        return $fin->utc()->format('Y-m-d H:i:s');
    }
}
