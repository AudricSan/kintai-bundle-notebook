<?php

declare(strict_types=1);

namespace Kintai\Bundles\Notebook\Tests;

use Kintai\Bundles\Notebook\Droits;

final class DroitsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->droits(1, ['notebook.view', 'notebook.create']);          // global
        $this->droits(2, ['notebook.view'], 10);                         // magasin 10
        $this->droits(2, ['notebook.manage', 'notebook.view'], 11);      // magasin 11 (doublon de view)
    }

    public function test_un_droit_global_vaut_pour_tout_magasin_et_pour_l_organisation(): void
    {
        $this->assertTrue(Droits::global(1, 'notebook.create'));
        $this->assertTrue(Droits::peut(1, 'notebook.create', null));
        $this->assertTrue(Droits::peut(1, 'notebook.create', 99));
        $this->assertFalse(Droits::peut(1, 'notebook.manage', 99));
    }

    public function test_un_droit_de_magasin_ne_vaut_que_pour_ce_magasin(): void
    {
        $this->assertFalse(Droits::global(2, 'notebook.view'));
        $this->assertSame([10, 11], Droits::magasins(2, 'notebook.view'));
        $this->assertTrue(Droits::peut(2, 'notebook.view', 10));
        $this->assertFalse(Droits::peut(2, 'notebook.view', 12));
    }

    public function test_quelque_part_ne_suffit_pas_pour_l_organisation(): void
    {
        $this->assertFalse(Droits::peut(2, 'notebook.manage', null));
        $this->assertTrue(Droits::peut(2, 'notebook.manage', 11));
    }

    public function test_sans_droit_rien_n_est_permis(): void
    {
        $this->assertFalse(Droits::global(3, 'notebook.view'));
        $this->assertSame([], Droits::magasins(3, 'notebook.view'));
        $this->assertFalse(Droits::peut(3, 'notebook.view', 10));
    }
}
