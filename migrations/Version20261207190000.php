<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add is_bot flag on shop_request_list for fast non-bot traffic reports';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('shop_request_list');

        if (!$table->hasColumn('is_bot')) {
            $this->addSql('ALTER TABLE shop_request_list ADD is_bot TINYINT(1) DEFAULT 0 NOT NULL');
        }
        if (!$table->hasIndex('idx_request_list_is_bot_created')) {
            $this->addSql('CREATE INDEX idx_request_list_is_bot_created ON shop_request_list (is_bot, created_at)');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('shop_request_list');

        if ($table->hasIndex('idx_request_list_is_bot_created')) {
            $this->addSql('DROP INDEX idx_request_list_is_bot_created ON shop_request_list');
        }
        if ($table->hasColumn('is_bot')) {
            $this->addSql('ALTER TABLE shop_request_list DROP is_bot');
        }
    }
}
