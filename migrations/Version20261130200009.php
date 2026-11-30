<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130200009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link loan requests to assigned copies and reservations to held copies';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE loan_request ADD assigned_copy_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE loan_request ADD CONSTRAINT FK_15D801EBA2ED9FFD FOREIGN KEY (assigned_copy_id) REFERENCES copy (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_15D801EBA2ED9FFD ON loan_request (assigned_copy_id)');
        $this->addSql('ALTER TABLE reservation ADD held_copy_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955743CBD3 FOREIGN KEY (held_copy_id) REFERENCES copy (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_42C84955743CBD3 ON reservation (held_copy_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE loan_request DROP FOREIGN KEY FK_15D801EBA2ED9FFD');
        $this->addSql('DROP INDEX IDX_15D801EBA2ED9FFD ON loan_request');
        $this->addSql('ALTER TABLE loan_request DROP assigned_copy_id');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955743CBD3');
        $this->addSql('DROP INDEX IDX_42C84955743CBD3 ON reservation');
        $this->addSql('ALTER TABLE reservation DROP held_copy_id');
    }
}
