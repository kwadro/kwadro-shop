<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add template-2 logo and favicon overrides on homepage settings';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');
        if (!$table->hasColumn('logo_template2')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD logo_template2 VARCHAR(255) DEFAULT NULL');
        }
        if (!$table->hasColumn('favicon_template2')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD favicon_template2 VARCHAR(255) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');
        if ($table->hasColumn('logo_template2')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP logo_template2');
        }
        if ($table->hasColumn('favicon_template2')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP favicon_template2');
        }
    }
}
