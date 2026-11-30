<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130190517 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE author (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(180) NOT NULL, sort_name VARCHAR(180) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_BDAFD8C85E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE category (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_64C19C1EA750E8 (label), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy (id INT AUTO_INCREMENT NOT NULL, inventory_code VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, `condition` VARCHAR(20) NOT NULL, shelf_location VARCHAR(64) DEFAULT NULL, acquired_at DATE DEFAULT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, edition_id INT NOT NULL, library_id INT NOT NULL, UNIQUE INDEX UNIQ_4DBABB823DB3FFB6 (inventory_code), INDEX IDX_4DBABB8274281A5E (edition_id), INDEX IDX_4DBABB82FE2541D7 (library_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, isbn VARCHAR(20) DEFAULT NULL, title VARCHAR(255) NOT NULL, subtitle VARCHAR(255) DEFAULT NULL, description LONGTEXT DEFAULT NULL, publication_date DATE DEFAULT NULL, number_of_pages INT DEFAULT NULL, cover_url VARCHAR(500) DEFAULT NULL, language VARCHAR(8) DEFAULT NULL, format VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, work_id INT NOT NULL, publisher_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_A891181FCC1CF4E6 (isbn), INDEX IDX_A891181FBB3453DB (work_id), INDEX IDX_A891181F40C86FCE (publisher_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_category (edition_id INT NOT NULL, category_id INT NOT NULL, INDEX IDX_485B159474281A5E (edition_id), INDEX IDX_485B159412469DE2 (category_id), PRIMARY KEY (edition_id, category_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_tag (edition_id INT NOT NULL, tag_id INT NOT NULL, INDEX IDX_E4FA8BF974281A5E (edition_id), INDEX IDX_E4FA8BF9BAD26311 (tag_id), PRIMARY KEY (edition_id, tag_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(30) NOT NULL, position INT NOT NULL, edition_id INT NOT NULL, author_id INT NOT NULL, UNIQUE INDEX uniq_edition_author_role (edition_id, author_id, role), INDEX IDX_8B1BF0E074281A5E (edition_id), INDEX IDX_8B1BF0E0F675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE library (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(32) NOT NULL, name VARCHAR(150) NOT NULL, address VARCHAR(255) DEFAULT NULL, phone VARCHAR(32) DEFAULT NULL, opening_hours LONGTEXT DEFAULT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_A18098BC77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, borrowed_at DATETIME NOT NULL, due_at DATETIME NOT NULL, returned_at DATETIME DEFAULT NULL, status VARCHAR(20) NOT NULL, renewal_count INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, loan_request_id INT DEFAULT NULL, copy_id INT NOT NULL, client_id INT NOT NULL, pickup_library_id INT NOT NULL, return_library_id INT DEFAULT NULL, INDEX idx_loan_client_status (client_id, status), INDEX idx_loan_copy_status (copy_id, status), INDEX idx_loan_due_at (due_at), INDEX IDX_C5D30D0352E591C3 (loan_request_id), INDEX IDX_C5D30D03A8752772 (copy_id), INDEX IDX_C5D30D0319EB6921 (client_id), INDEX IDX_C5D30D03ACBF69E9 (pickup_library_id), INDEX IDX_C5D30D0335B1EBE5 (return_library_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan_renewal (id INT AUTO_INCREMENT NOT NULL, previous_due_at DATETIME NOT NULL, new_due_at DATETIME NOT NULL, created_at DATETIME NOT NULL, loan_id INT NOT NULL, renewed_by_id INT DEFAULT NULL, INDEX IDX_D34BC9BCCE73868F (loan_id), INDEX IDX_D34BC9BCB26CE351 (renewed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan_request (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, requested_at DATETIME NOT NULL, processed_at DATETIME DEFAULT NULL, pickup_expires_at DATETIME DEFAULT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, client_id INT NOT NULL, edition_id INT NOT NULL, requested_library_id INT NOT NULL, processed_by_id INT DEFAULT NULL, INDEX idx_loan_request_client_status (client_id, status), INDEX idx_loan_request_edition_status (edition_id, status), INDEX idx_loan_request_requested_at (requested_at), INDEX IDX_15D801EB19EB6921 (client_id), INDEX IDX_15D801EB74281A5E (edition_id), INDEX IDX_15D801EB8064438A (requested_library_id), INDEX IDX_15D801EB2FFD4FD3 (processed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan_request_status_history (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, comment LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, loan_request_id INT NOT NULL, actor_id INT DEFAULT NULL, INDEX IDX_DB09F37652E591C3 (loan_request_id), INDEX IDX_DB09F37610DAF24A (actor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalty (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, amount_cents INT NOT NULL, status VARCHAR(20) NOT NULL, reason VARCHAR(255) DEFAULT NULL, settled_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, client_id INT NOT NULL, loan_id INT DEFAULT NULL, INDEX idx_penalty_client_status (client_id, status), INDEX IDX_AFE28FD819EB6921 (client_id), INDEX IDX_AFE28FD8CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE publisher (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(180) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_9CE8D5465E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, queue_position INT NOT NULL, reserved_at DATETIME NOT NULL, ready_at DATETIME DEFAULT NULL, ready_until DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, client_id INT NOT NULL, edition_id INT NOT NULL, library_id INT NOT NULL, fulfilled_loan_id INT DEFAULT NULL, INDEX idx_reservation_queue (edition_id, library_id, status, queue_position), INDEX IDX_42C8495519EB6921 (client_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C84955FE2541D7 (library_id), INDEX IDX_42C84955DC7D05EB (fulfilled_loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE setting (id INT AUTO_INCREMENT NOT NULL, loan_duration_max_days INT NOT NULL, max_concurrent_loans INT NOT NULL, reservation_hold_days INT NOT NULL, penalty_per_late_day_cents INT NOT NULL, currency VARCHAR(3) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription (id INT AUTO_INCREMENT NOT NULL, starts_at DATE NOT NULL, ends_at DATE DEFAULT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, client_id INT NOT NULL, plan_id INT NOT NULL, INDEX idx_subscription_client_status (client_id, status), INDEX IDX_A3C664D319EB6921 (client_id), INDEX IDX_A3C664D3E899029B (plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, max_loans INT NOT NULL, loan_days INT NOT NULL, max_reservations INT NOT NULL, hold_days INT NOT NULL, renewal_allowed TINYINT NOT NULL, max_renewals INT NOT NULL, renewal_days INT NOT NULL, fee_cents INT NOT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_EA664B635E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE tag (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(80) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_389B783EA750E8 (label), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfer (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, requested_at DATETIME NOT NULL, shipped_at DATETIME DEFAULT NULL, received_at DATETIME DEFAULT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, copy_id INT NOT NULL, from_library_id INT NOT NULL, to_library_id INT NOT NULL, requested_by_id INT NOT NULL, INDEX IDX_4034A3C0A8752772 (copy_id), INDEX IDX_4034A3C0D58187D0 (from_library_id), INDEX IDX_4034A3C0D916A3AA (to_library_id), INDEX IDX_4034A3C04DA1E751 (requested_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id INT AUTO_INCREMENT NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL, is_active TINYINT NOT NULL, last_login_at DATETIME DEFAULT NULL, email_verified_at DATETIME DEFAULT NULL, avatar VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, original_title VARCHAR(255) DEFAULT NULL, description LONGTEXT DEFAULT NULL, language VARCHAR(8) DEFAULT NULL, first_publication_year INT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB82FE2541D7 FOREIGN KEY (library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181F40C86FCE FOREIGN KEY (publisher_id) REFERENCES publisher (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE edition_category ADD CONSTRAINT FK_485B159474281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_category ADD CONSTRAINT FK_485B159412469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_tag ADD CONSTRAINT FK_E4FA8BF974281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_tag ADD CONSTRAINT FK_E4FA8BF9BAD26311 FOREIGN KEY (tag_id) REFERENCES tag (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E074281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E0F675F31B FOREIGN KEY (author_id) REFERENCES author (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D0352E591C3 FOREIGN KEY (loan_request_id) REFERENCES loan_request (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D0319EB6921 FOREIGN KEY (client_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03ACBF69E9 FOREIGN KEY (pickup_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D0335B1EBE5 FOREIGN KEY (return_library_id) REFERENCES library (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE loan_renewal ADD CONSTRAINT FK_D34BC9BCCE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan_renewal ADD CONSTRAINT FK_D34BC9BCB26CE351 FOREIGN KEY (renewed_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE loan_request ADD CONSTRAINT FK_15D801EB19EB6921 FOREIGN KEY (client_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan_request ADD CONSTRAINT FK_15D801EB74281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan_request ADD CONSTRAINT FK_15D801EB8064438A FOREIGN KEY (requested_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan_request ADD CONSTRAINT FK_15D801EB2FFD4FD3 FOREIGN KEY (processed_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE loan_request_status_history ADD CONSTRAINT FK_DB09F37652E591C3 FOREIGN KEY (loan_request_id) REFERENCES loan_request (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan_request_status_history ADD CONSTRAINT FK_DB09F37610DAF24A FOREIGN KEY (actor_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD819EB6921 FOREIGN KEY (client_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD8CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495519EB6921 FOREIGN KEY (client_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955FE2541D7 FOREIGN KEY (library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955DC7D05EB FOREIGN KEY (fulfilled_loan_id) REFERENCES loan (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D319EB6921 FOREIGN KEY (client_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D3E899029B FOREIGN KEY (plan_id) REFERENCES subscription_plan (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0D58187D0 FOREIGN KEY (from_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0D916A3AA FOREIGN KEY (to_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C04DA1E751 FOREIGN KEY (requested_by_id) REFERENCES user (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB8274281A5E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB82FE2541D7');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181F40C86FCE');
        $this->addSql('ALTER TABLE edition_category DROP FOREIGN KEY FK_485B159474281A5E');
        $this->addSql('ALTER TABLE edition_category DROP FOREIGN KEY FK_485B159412469DE2');
        $this->addSql('ALTER TABLE edition_tag DROP FOREIGN KEY FK_E4FA8BF974281A5E');
        $this->addSql('ALTER TABLE edition_tag DROP FOREIGN KEY FK_E4FA8BF9BAD26311');
        $this->addSql('ALTER TABLE edition_contribution DROP FOREIGN KEY FK_8B1BF0E074281A5E');
        $this->addSql('ALTER TABLE edition_contribution DROP FOREIGN KEY FK_8B1BF0E0F675F31B');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D0352E591C3');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D0319EB6921');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03ACBF69E9');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D0335B1EBE5');
        $this->addSql('ALTER TABLE loan_renewal DROP FOREIGN KEY FK_D34BC9BCCE73868F');
        $this->addSql('ALTER TABLE loan_renewal DROP FOREIGN KEY FK_D34BC9BCB26CE351');
        $this->addSql('ALTER TABLE loan_request DROP FOREIGN KEY FK_15D801EB19EB6921');
        $this->addSql('ALTER TABLE loan_request DROP FOREIGN KEY FK_15D801EB74281A5E');
        $this->addSql('ALTER TABLE loan_request DROP FOREIGN KEY FK_15D801EB8064438A');
        $this->addSql('ALTER TABLE loan_request DROP FOREIGN KEY FK_15D801EB2FFD4FD3');
        $this->addSql('ALTER TABLE loan_request_status_history DROP FOREIGN KEY FK_DB09F37652E591C3');
        $this->addSql('ALTER TABLE loan_request_status_history DROP FOREIGN KEY FK_DB09F37610DAF24A');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD819EB6921');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD8CE73868F');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495519EB6921');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955FE2541D7');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955DC7D05EB');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D319EB6921');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D3E899029B');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0A8752772');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0D58187D0');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0D916A3AA');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C04DA1E751');
        $this->addSql('DROP TABLE author');
        $this->addSql('DROP TABLE category');
        $this->addSql('DROP TABLE copy');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE edition_category');
        $this->addSql('DROP TABLE edition_tag');
        $this->addSql('DROP TABLE edition_contribution');
        $this->addSql('DROP TABLE library');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE loan_renewal');
        $this->addSql('DROP TABLE loan_request');
        $this->addSql('DROP TABLE loan_request_status_history');
        $this->addSql('DROP TABLE penalty');
        $this->addSql('DROP TABLE publisher');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE setting');
        $this->addSql('DROP TABLE subscription');
        $this->addSql('DROP TABLE subscription_plan');
        $this->addSql('DROP TABLE tag');
        $this->addSql('DROP TABLE transfer');
        $this->addSql('DROP TABLE user');
        $this->addSql('DROP TABLE work');
    }
}
