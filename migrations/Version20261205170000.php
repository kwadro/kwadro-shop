<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add mobile custom images for template-2 featured homepage deals';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');

        if (!$table->hasColumn('featured_image1_mobile')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD featured_image1_mobile VARCHAR(255) DEFAULT NULL');
        }
        if (!$table->hasColumn('featured_image2_mobile')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD featured_image2_mobile VARCHAR(255) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');

        if ($table->hasColumn('featured_image1_mobile')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP featured_image1_mobile');
        }
        if ($table->hasColumn('featured_image2_mobile')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP featured_image2_mobile');
        }
    }
}
