<?php

declare(strict_types=1);

namespace Kintai\Bundles\Notebook\Tests;

use Illuminate\Support\Facades\Schema;

final class MigrationTest extends TestCase
{
    public function test_la_table_a_les_colonnes_attendues(): void
    {
        $this->assertTrue(Schema::hasTable('notebook_entries'));
        $this->assertEqualsCanonicalizing(
            ['id', 'author_id', 'store_id', 'contenu', 'epingle', 'expire_le', 'created_at', 'updated_at'],
            Schema::getColumnListing('notebook_entries'),
        );
    }

    public function test_les_migrations_sont_prefixees_par_le_slug(): void
    {
        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $fichier) {
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_notebook_.+\.php$/', basename($fichier));
        }
    }

    public function test_la_migration_se_defait(): void
    {
        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $fichier) {
            (require $fichier)->down();
        }

        $this->assertFalse(Schema::hasTable('notebook_entries'));
    }
}
