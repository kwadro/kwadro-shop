<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add homepage visual template choice (1 = current, 2 = deals)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');
        if (!$table->hasColumn('template')) {
            $this->addSql("ALTER TABLE shop_homepage_setting ADD template VARCHAR(10) DEFAULT '1' NOT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');
        if ($table->hasColumn('template')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP template');
        }
    }
}
