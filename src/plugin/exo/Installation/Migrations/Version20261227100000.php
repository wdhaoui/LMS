<?php

namespace UJM\ExoBundle\Installation\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227100000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('
            ALTER TABLE ujm_interaction_open
            ADD ai_mode VARCHAR(16) DEFAULT "none" NOT NULL,
            ADD ai_criteria LONGTEXT DEFAULT NULL,
            ADD ai_model_answer LONGTEXT DEFAULT NULL
        ');

        $this->addSql('
            CREATE TABLE ujm_ai_correction (
                id INT AUTO_INCREMENT NOT NULL,
                answer_id INT NOT NULL,
                uuid VARCHAR(36) NOT NULL,
                mode VARCHAR(16) NOT NULL,
                status VARCHAR(16) NOT NULL,
                tries INT NOT NULL,
                score DOUBLE PRECISION DEFAULT NULL,
                feedback LONGTEXT DEFAULT NULL,
                justification LONGTEXT DEFAULT NULL,
                needs_review TINYINT(1) NOT NULL,
                model VARCHAR(255) DEFAULT NULL,
                input_tokens INT DEFAULT NULL,
                output_tokens INT DEFAULT NULL,
                error LONGTEXT DEFAULT NULL,
                requested_at DATETIME NOT NULL,
                corrected_at DATETIME DEFAULT NULL,
                UNIQUE INDEX UNIQ_97671903D17F50A6 (uuid),
                UNIQUE INDEX UNIQ_97671903AA334807 (answer_id),
                INDEX ujm_ai_correction_status (status),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        ');

        $this->addSql('
            ALTER TABLE ujm_ai_correction
            ADD CONSTRAINT FK_97671903AA334807 FOREIGN KEY (answer_id)
            REFERENCES ujm_response (id) ON DELETE CASCADE
        ');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ujm_ai_correction');
        $this->addSql('
            ALTER TABLE ujm_interaction_open
            DROP ai_mode,
            DROP ai_criteria,
            DROP ai_model_answer
        ');
    }
}
