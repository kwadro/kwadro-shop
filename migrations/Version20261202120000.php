<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mailbox finance status and send rules for PrivatBank → Finance API';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE shop_mailbox_message ADD finance_status VARCHAR(32) DEFAULT 'received' NOT NULL");
        $this->addSql('CREATE INDEX idx_mailbox_message_finance_status ON shop_mailbox_message (finance_status)');

        $this->addSql('CREATE TABLE shop_mailbox_finance_send_rule (
            id INT AUTO_INCREMENT NOT NULL,
            mailbox_id INT NOT NULL,
            name VARCHAR(255) NOT NULL,
            message_group VARCHAR(255) NOT NULL,
            finance_client_id INT NOT NULL,
            finance_participant_id INT NOT NULL,
            finance_account_id INT DEFAULT 0 NOT NULL,
            finance_category_id INT DEFAULT 0 NOT NULL,
            operation_type VARCHAR(16) DEFAULT \'expense\' NOT NULL,
            currency VARCHAR(8) DEFAULT \'UAH\' NOT NULL,
            is_active TINYINT(1) DEFAULT 1 NOT NULL,
            created_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            INDEX idx_mailbox_finance_rule_match (mailbox_id, message_group, is_active),
            INDEX IDX_MAILBOX_FINANCE_RULE_MAILBOX (mailbox_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE shop_mailbox_finance_send_rule ADD CONSTRAINT FK_MAILBOX_FINANCE_RULE_MAILBOX FOREIGN KEY (mailbox_id) REFERENCES shop_mailbox_account (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_mailbox_finance_send_rule DROP FOREIGN KEY FK_MAILBOX_FINANCE_RULE_MAILBOX');
        $this->addSql('DROP TABLE shop_mailbox_finance_send_rule');
        $this->addSql('DROP INDEX idx_mailbox_message_finance_status ON shop_mailbox_message');
        $this->addSql('ALTER TABLE shop_mailbox_message DROP finance_status');
    }
}
