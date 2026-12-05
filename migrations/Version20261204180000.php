<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add template-2 featured products and custom homepage images';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');

        if (!$table->hasColumn('featured_product1_id')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD featured_product1_id INT DEFAULT NULL');
            $this->addSql('ALTER TABLE shop_homepage_setting ADD CONSTRAINT FK_HOMEPAGE_FEATURED_PRODUCT1 FOREIGN KEY (featured_product1_id) REFERENCES shop_product (id) ON DELETE SET NULL');
            $this->addSql('CREATE INDEX IDX_HOMEPAGE_FEATURED_PRODUCT1 ON shop_homepage_setting (featured_product1_id)');
        }
        if (!$table->hasColumn('featured_product2_id')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD featured_product2_id INT DEFAULT NULL');
            $this->addSql('ALTER TABLE shop_homepage_setting ADD CONSTRAINT FK_HOMEPAGE_FEATURED_PRODUCT2 FOREIGN KEY (featured_product2_id) REFERENCES shop_product (id) ON DELETE SET NULL');
            $this->addSql('CREATE INDEX IDX_HOMEPAGE_FEATURED_PRODUCT2 ON shop_homepage_setting (featured_product2_id)');
        }
        if (!$table->hasColumn('featured_image1')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD featured_image1 VARCHAR(255) DEFAULT NULL');
        }
        if (!$table->hasColumn('featured_image2')) {
            $this->addSql('ALTER TABLE shop_homepage_setting ADD featured_image2 VARCHAR(255) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('shop_homepage_setting');

        if ($table->hasColumn('featured_product1_id')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP FOREIGN KEY FK_HOMEPAGE_FEATURED_PRODUCT1');
            $this->addSql('DROP INDEX IDX_HOMEPAGE_FEATURED_PRODUCT1 ON shop_homepage_setting');
            $this->addSql('ALTER TABLE shop_homepage_setting DROP featured_product1_id');
        }
        if ($table->hasColumn('featured_product2_id')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP FOREIGN KEY FK_HOMEPAGE_FEATURED_PRODUCT2');
            $this->addSql('DROP INDEX IDX_HOMEPAGE_FEATURED_PRODUCT2 ON shop_homepage_setting');
            $this->addSql('ALTER TABLE shop_homepage_setting DROP featured_product2_id');
        }
        if ($table->hasColumn('featured_image1')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP featured_image1');
        }
        if ($table->hasColumn('featured_image2')) {
            $this->addSql('ALTER TABLE shop_homepage_setting DROP featured_image2');
        }
    }
}
