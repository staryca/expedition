<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Type\FileStatus;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261226090057 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove video table';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE file ADD status SMALLINT NOT NULL DEFAULT ' . FileStatus::PROCESSED);
        $this->addSql('ALTER TABLE file ADD publish_at TIMESTAMP(6) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE file ADD title VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE file ADD updated BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE file ADD active BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE file ADD scheduled BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE file RENAME COLUMN filename TO name');

        $this->addSql('ALTER TABLE file ALTER status DROP DEFAULT');

        $this->addSql('DROP SEQUENCE video_id_seq CASCADE');
        $this->addSql('ALTER TABLE video DROP CONSTRAINT fk_7cc7da2c474460eb');
        $this->addSql('DROP TABLE video');
        $this->addSql('ALTER TABLE file_marker DROP publish');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE file DROP status');
        $this->addSql('ALTER TABLE file DROP publish_at');
        $this->addSql('ALTER TABLE file DROP title');
        $this->addSql('ALTER TABLE file DROP updated');
        $this->addSql('ALTER TABLE file DROP active');
        $this->addSql('ALTER TABLE file DROP scheduled');
        $this->addSql('ALTER TABLE file RENAME COLUMN name TO filename');

        $this->addSql('CREATE SEQUENCE video_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE video (id INT NOT NULL, marker_id INT NOT NULL, code VARCHAR(20) NOT NULL, status SMALLINT NOT NULL, publish_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, title VARCHAR(255) DEFAULT NULL, description TEXT DEFAULT NULL, updated BOOLEAN DEFAULT NULL, active BOOLEAN DEFAULT NULL, scheduled BOOLEAN DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_7cc7da2c474460eb ON video (marker_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_7cc7da2c77153098 ON video (code)');
        $this->addSql('ALTER TABLE video ADD CONSTRAINT fk_7cc7da2c474460eb FOREIGN KEY (marker_id) REFERENCES file_marker (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE "file_marker" ADD publish DATE DEFAULT NULL');
    }
}
