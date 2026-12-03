<?php

declare(strict_types=1);

namespace Kintai\Bundles\Notebook\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\Notebook\Carnet;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règles du carnet. Acteurs : 1 = propriétaire (tous droits, globaux) ; 2 = gérant du magasin 10 (voir, écrire, gérer) ;
 * 3 = employé du magasin 10 (voir seulement) ; 4 = employé du magasin 11 (voir et écrire) ; 5 = sans aucun droit.
 * Magasin 10 à Paris, magasin 11 à Tokyo.
 */
final class CarnetTest extends TestCase
{
    private CarbonImmutable $maintenant;

    private string $fuseauInitial;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fuseauInitial = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
        $this->maintenant = CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC');

        foreach ([1 => 'Olivier', 2 => 'Manon', 3 => 'Emma', 4 => 'Hugo', 5 => 'Zed'] as $id => $nom) {
            $this->utilisateur($id, $nom);
        }

        $this->magasin(10);
        $this->magasin(11, 'Asia/Tokyo');
        $this->droits(1, ['notebook.view', 'notebook.create', 'notebook.manage']);
        $this->droits(2, ['notebook.view', 'notebook.create', 'notebook.manage'], 10);
        $this->droits(3, ['notebook.view'], 10);
        $this->droits(4, ['notebook.view', 'notebook.create'], 11);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->fuseauInitial);

        parent::tearDown();
    }

    private function note(int $auteur, ?int $magasin, string $contenu = 'Bonjour', ?string $expireLe = null, bool $epingle = false, string $creeLe = '2027-03-01 08:00:00'): int
    {
        return (int) DB::table('notebook_entries')->insertGetId([
            'author_id' => $auteur, 'store_id' => $magasin, 'contenu' => $contenu, 'epingle' => $epingle,
            'expire_le' => $expireLe, 'created_at' => $creeLe, 'updated_at' => $creeLe,
        ]);
    }

    private function ligne(int $id): object
    {
        return DB::table('notebook_entries')->where('id', $id)->first() ?? throw new LogicException("Note {$id} absente.");
    }

    private function existe(int $id): bool
    {
        return DB::table('notebook_entries')->where('id', $id)->exists();
    }

    /**
     * @param  list<object>  $notes
     * @return list<int>
     */
    private function ids(array $notes): array
    {
        return array_map(fn (object $n): int => (int) $n->id, $notes);
    }

    // --- Visibilité -------------------------------------------------------------------------------------------

    public function test_chacun_voit_l_organisation_et_ses_magasins_seulement(): void
    {
        $org = $this->note(1, null);
        $m10 = $this->note(2, 10);
        $m11 = $this->note(4, 11);

        $this->assertEqualsCanonicalizing([$org, $m10, $m11], $this->ids(Carnet::lister(1, false, $this->maintenant)));
        $this->assertEqualsCanonicalizing([$org, $m10], $this->ids(Carnet::lister(3, false, $this->maintenant)));
        $this->assertEqualsCanonicalizing([$org, $m11], $this->ids(Carnet::lister(4, false, $this->maintenant)));
    }

    public function test_sans_droit_de_lecture_rien_n_est_visible_pas_meme_l_organisation(): void
    {
        $this->note(1, null);

        $this->assertSame([], Carnet::lister(5, false, $this->maintenant));
        $this->assertSame([], Carnet::pourWidget(5, $this->maintenant));
    }

    public function test_la_liste_donne_le_nom_de_l_auteur_et_du_magasin(): void
    {
        $this->note(2, 10, 'Dans 10');

        $notes = Carnet::lister(3, false, $this->maintenant);
        $this->assertSame('Magasin 10', $notes[0]->magasin);
        $this->assertSame('Manon', $notes[0]->auteur);

        $this->note(1, null, 'Pour tous');
        $organisation = array_column(Carnet::lister(3, false, $this->maintenant), null, 'contenu')['Pour tous'];
        $this->assertNull($organisation->magasin);
    }

    public function test_epinglees_d_abord_puis_les_plus_recentes(): void
    {
        $ancienne = $this->note(1, null, 'a', null, false, '2027-03-01 08:00:00');
        $recente = $this->note(1, null, 'b', null, false, '2027-03-05 08:00:00');
        $epinglee = $this->note(1, null, 'c', null, true, '2027-02-01 08:00:00');

        $this->assertSame([$epinglee, $recente, $ancienne], $this->ids(Carnet::lister(3, false, $this->maintenant)));
    }

    // --- Expiration -------------------------------------------------------------------------------------------

    public function test_une_note_expiree_est_masquee_sauf_demande(): void
    {
        $vivante = $this->note(1, null, 'v', '2027-03-11 00:00:00');
        $sans = $this->note(1, null, 's');
        $expiree = $this->note(1, null, 'e', '2027-03-10 11:59:59');

        $this->assertEqualsCanonicalizing([$vivante, $sans], $this->ids(Carnet::lister(3, false, $this->maintenant)));
        $this->assertEqualsCanonicalizing([$vivante, $sans, $expiree], $this->ids(Carnet::lister(3, true, $this->maintenant)));
        $this->assertEqualsCanonicalizing([$vivante, $sans], $this->ids(Carnet::pourWidget(3, $this->maintenant)));
    }

    public function test_une_note_expiree_est_marquee_dans_la_liste_complete(): void
    {
        $this->note(1, null, 'e', '2027-03-10 11:59:59');
        $this->note(1, null, 'v', '2027-03-12 11:59:59');

        $notes = Carnet::lister(3, true, $this->maintenant);
        $parContenu = array_column($notes, null, 'contenu');
        $this->assertTrue($parContenu['e']->expiree);
        $this->assertFalse($parContenu['v']->expiree);
    }

    public function test_la_date_choisie_court_jusqu_a_la_fin_du_jour_dans_le_fuseau_du_magasin(): void
    {
        $paris = Carnet::creer(2, 10, 'Paris', '2027-03-10', $this->maintenant);
        $tokyo = Carnet::creer(1, 11, 'Tokyo', '2027-03-10', $this->maintenant);
        $org = Carnet::creer(1, null, 'Organisation', '2027-03-10', $this->maintenant);

        // Fin de journée locale convertie en UTC : Paris (UTC+1 en mars), Tokyo (UTC+9), organisation = fuseau de l'application.
        $this->assertSame('2027-03-10 22:59:59', $this->ligne($paris)->expire_le);
        $this->assertSame('2027-03-10 14:59:59', $this->ligne($tokyo)->expire_le);
        $this->assertSame('2027-03-10 22:59:59', $this->ligne($org)->expire_le);

        // « Aujourd'hui » à 22h UTC : la note de Paris est encore là ; à 23h UTC elle ne l'est plus.
        $soir = CarbonImmutable::parse('2027-03-10 22:00:00', 'UTC');
        $this->assertContains($paris, $this->ids(Carnet::lister(1, false, $soir)));
        $this->assertNotContains($tokyo, $this->ids(Carnet::lister(1, false, $soir)));
        $nuit = CarbonImmutable::parse('2027-03-10 23:00:00', 'UTC');
        $this->assertNotContains($paris, $this->ids(Carnet::lister(1, false, $nuit)));
    }

    public function test_la_date_d_expiration_est_rendue_dans_le_fuseau_du_magasin(): void
    {
        Carnet::creer(1, 11, 'Tokyo', '2027-03-10', $this->maintenant);

        $this->assertSame('2027-03-10', Carnet::lister(1, true, $this->maintenant)[0]->date_expiration);
    }

    /** @return array<string, array{string}> */
    public static function datesInvalides(): array
    {
        return ['passée' => ['2027-03-09'], 'illisible' => ['demain'], 'inexistante' => ['2027-02-30'], 'autre format' => ['10/03/2027']];
    }

    #[DataProvider('datesInvalides')]
    public function test_une_date_d_expiration_invalide_est_refusee(string $date): void
    {
        try {
            Carnet::creer(1, null, 'Bonjour', $date, $this->maintenant);
            $this->fail('Date acceptée.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('expire_le', $e->errors());
        }

        $this->assertSame(0, DB::table('notebook_entries')->count());
    }

    // --- Création ---------------------------------------------------------------------------------------------

    public function test_creation_nominale_d_une_note_de_magasin(): void
    {
        $id = Carnet::creer(2, 10, "  Réunion jeudi \n", null, $this->maintenant);
        $ligne = $this->ligne($id);

        $this->assertSame('Réunion jeudi', $ligne->contenu);
        $this->assertSame(2, (int) $ligne->author_id);
        $this->assertSame(10, (int) $ligne->store_id);
        $this->assertFalse((bool) $ligne->epingle);
        $this->assertNull($ligne->expire_le);
        $this->assertSame('2027-03-10 12:00:00', $ligne->created_at);
    }

    #[DataProvider('contenusInvalides')]
    public function test_un_contenu_vide_ou_trop_long_est_refuse(string $contenu): void
    {
        try {
            Carnet::creer(1, null, $contenu, null, $this->maintenant);
            $this->fail('Contenu accepté.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('contenu', $e->errors());
        }
    }

    /** @return array<string, array{string}> */
    public static function contenusInvalides(): array
    {
        return ['vide' => [''], 'espaces' => ["  \n "], 'trop long' => [str_repeat('é', Carnet::LONGUEUR_MAX + 1)]];
    }

    public function test_la_longueur_maximale_est_acceptee_en_caracteres(): void
    {
        $id = Carnet::creer(1, null, str_repeat('é', Carnet::LONGUEUR_MAX), null, $this->maintenant);

        $this->assertTrue($this->existe($id));
    }

    public function test_une_note_d_organisation_exige_le_droit_d_ecriture_global(): void
    {
        $this->expectException(AuthorizationException::class);
        try {
            Carnet::creer(2, null, 'Pour tous', null, $this->maintenant);
        } finally {
            $this->assertSame(0, DB::table('notebook_entries')->count());
        }
    }

    public function test_on_n_ecrit_que_dans_son_perimetre(): void
    {
        $this->expectException(AuthorizationException::class);
        Carnet::creer(2, 11, 'Chez les autres', null, $this->maintenant);
    }

    public function test_sans_droit_d_ecriture_on_ne_publie_pas(): void
    {
        $this->expectException(AuthorizationException::class);
        Carnet::creer(3, 10, 'Je n\'ai pas le droit', null, $this->maintenant);
    }

    public function test_un_magasin_inconnu_ou_supprime_est_refuse(): void
    {
        $this->magasin(12, 'Europe/Paris', '2027-01-01 00:00:00');
        $this->droits(2, ['notebook.create'], 12);

        foreach ([999, 12] as $magasin) {
            try {
                Carnet::creer(1, $magasin, 'x', null, $this->maintenant);
                $this->fail('Magasin accepté.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('store_id', $e->errors());
            }
        }
    }

    public function test_magasins_pour_ecrire(): void
    {
        $this->assertSame(['organisation' => true, 'magasins' => [10 => 'Magasin 10', 11 => 'Magasin 11']], Carnet::magasinsPourEcrire(1));
        $this->assertSame(['organisation' => false, 'magasins' => [10 => 'Magasin 10']], Carnet::magasinsPourEcrire(2));
        $this->assertSame(['organisation' => false, 'magasins' => []], Carnet::magasinsPourEcrire(3));
    }

    // --- Modification et suppression --------------------------------------------------------------------------

    public function test_l_auteur_modifie_et_supprime_sa_note(): void
    {
        $id = $this->note(4, 11, 'avant');

        Carnet::modifier(4, $id, 'après', '2027-03-20', $this->maintenant);
        $this->assertSame('après', $this->ligne($id)->contenu);
        $this->assertSame('2027-03-20 14:59:59', $this->ligne($id)->expire_le);
        $this->assertSame(4, (int) $this->ligne($id)->author_id);
        $this->assertSame(11, (int) $this->ligne($id)->store_id, 'le magasin ne change pas');
        $this->assertSame('2027-03-10 12:00:00', $this->ligne($id)->updated_at);

        Carnet::supprimer(4, $id);
        $this->assertFalse($this->existe($id));
    }

    public function test_modifier_sans_date_retire_l_expiration(): void
    {
        $id = $this->note(4, 11, 'a', '2027-03-20 00:00:00');

        Carnet::modifier(4, $id, 'a', null, $this->maintenant);

        $this->assertNull($this->ligne($id)->expire_le);
    }

    public function test_le_gerant_du_magasin_modifie_la_note_d_un_autre(): void
    {
        $id = $this->note(3, 10);

        Carnet::modifier(2, $id, 'corrigé', null, $this->maintenant);
        $this->assertSame('corrigé', $this->ligne($id)->contenu);

        Carnet::supprimer(2, $id);
        $this->assertFalse($this->existe($id));
    }

    public function test_le_gerant_d_un_magasin_ne_touche_pas_aux_notes_d_ailleurs_ni_a_celles_de_l_organisation(): void
    {
        $organisation = $this->note(1, null);
        $ailleurs = $this->note(4, 11);

        foreach ([$organisation, $ailleurs] as $id) {
            foreach (['modifier', 'supprimer', 'epingler'] as $action) {
                try {
                    match ($action) {
                        'modifier' => Carnet::modifier(2, $id, 'piraté', null, $this->maintenant),
                        'supprimer' => Carnet::supprimer(2, $id),
                        'epingler' => Carnet::epingler(2, $id),
                    };
                    $this->fail("{$action} accepté sur la note {$id}");
                } catch (AuthorizationException|NotFoundHttpException) {
                    $this->addToAssertionCount(1);
                }
            }

            $this->assertTrue($this->existe($id));
            $this->assertNotSame('piraté', $this->ligne($id)->contenu);
            $this->assertFalse((bool) $this->ligne($id)->epingle);
        }
    }

    public function test_un_simple_lecteur_ne_modifie_pas_la_note_d_un_autre(): void
    {
        $id = $this->note(2, 10);

        $this->expectException(AuthorizationException::class);
        Carnet::modifier(3, $id, 'x', null, $this->maintenant);
    }

    public function test_une_note_hors_perimetre_de_lecture_repond_comme_inexistante(): void
    {
        $id = $this->note(4, 11);

        $this->expectException(NotFoundHttpException::class);
        Carnet::supprimer(3, $id);
    }

    public function test_une_note_inconnue_repond_comme_inexistante(): void
    {
        $this->expectException(NotFoundHttpException::class);
        Carnet::supprimer(1, 999);
    }

    public function test_modifier_valide_le_contenu(): void
    {
        $id = $this->note(1, null);

        $this->expectException(ValidationException::class);
        Carnet::modifier(1, $id, ' ', null, $this->maintenant);
    }

    // --- Épinglage --------------------------------------------------------------------------------------------

    public function test_le_gerant_epingle_et_desepingle(): void
    {
        $id = $this->note(3, 10);

        $this->assertTrue(Carnet::epingler(2, $id));
        $this->assertTrue((bool) $this->ligne($id)->epingle);
        $this->assertFalse(Carnet::epingler(2, $id));
        $this->assertFalse((bool) $this->ligne($id)->epingle);
    }

    public function test_l_auteur_sans_droit_de_gestion_n_epingle_pas(): void
    {
        $id = $this->note(4, 11);

        $this->expectException(AuthorizationException::class);
        Carnet::epingler(4, $id);
    }

    public function test_le_proprietaire_epingle_une_note_d_organisation(): void
    {
        $id = $this->note(2, null);

        $this->assertTrue(Carnet::epingler(1, $id));
    }

    // --- Drapeaux de la liste et widget -----------------------------------------------------------------------

    public function test_la_liste_indique_ce_que_l_utilisateur_peut_faire(): void
    {
        $org = $this->note(1, null);
        $m10 = $this->note(3, 10);

        $vueGerant = array_column(Carnet::lister(2, false, $this->maintenant), null, 'id');
        $this->assertFalse($vueGerant[$org]->peut_modifier);
        $this->assertFalse($vueGerant[$org]->peut_epingler);
        $this->assertTrue($vueGerant[$m10]->peut_modifier);
        $this->assertTrue($vueGerant[$m10]->peut_epingler);

        // 3 est l'auteur de sa note mais n'a que le droit de lecture : il ne peut plus la modifier.
        $vueAuteur = array_column(Carnet::lister(3, false, $this->maintenant), null, 'id');
        $this->assertFalse($vueAuteur[$m10]->peut_modifier);
        $this->assertFalse($vueAuteur[$m10]->peut_epingler);

        // 4 écrit dans le magasin 11 : sa note est modifiable, pas épinglable.
        $m11 = $this->note(4, 11);
        $vueEcrivain = array_column(Carnet::lister(4, false, $this->maintenant), null, 'id');
        $this->assertTrue($vueEcrivain[$m11]->peut_modifier);
        $this->assertFalse($vueEcrivain[$m11]->peut_epingler);
        $this->assertFalse($vueEcrivain[$org]->peut_modifier);
    }

    public function test_un_auteur_qui_a_perdu_le_droit_d_ecrire_ne_modifie_plus_sa_note(): void
    {
        $id = $this->note(3, 10, 'ancienne');

        $this->expectException(AuthorizationException::class);
        Carnet::modifier(3, $id, 'nouvelle', null, $this->maintenant);
    }

    public function test_le_widget_est_limite_a_cinq_notes_epinglees_d_abord(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->note(1, null, "n{$i}", null, false, "2027-03-0{$i} 08:00:00");
        }
        $epinglee = $this->note(1, null, 'épinglée', null, true, '2027-01-01 08:00:00');

        $notes = Carnet::pourWidget(3, $this->maintenant);

        $this->assertCount(5, $notes);
        $this->assertSame($epinglee, (int) $notes[0]->id);
        $this->assertSame(['épinglée', 'n7', 'n6', 'n5', 'n4'], array_map(fn (object $n): string => $n->contenu, $notes));
    }
}
