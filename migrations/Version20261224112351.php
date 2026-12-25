<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Type\VideoStatus;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261224112351 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add video table';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SEQUENCE video_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE video (id INT NOT NULL, marker_id INT NOT NULL, code VARCHAR(20) NOT NULL, status SMALLINT NOT NULL, publish_at TIMESTAMP(6) WITHOUT TIME ZONE DEFAULT NULL, title VARCHAR(255) DEFAULT NULL, description TEXT DEFAULT NULL, updated BOOLEAN DEFAULT NULL, active BOOLEAN DEFAULT NULL, scheduled BOOLEAN DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7CC7DA2C474460EB ON video (marker_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7CC7DA2C77153098 ON video (code)');
        $this->addSql('ALTER TABLE video ADD CONSTRAINT FK_7CC7DA2C474460EB FOREIGN KEY (marker_id) REFERENCES "file_marker" (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // Migrate old data
        $status = VideoStatus::PUBLISHED;
        $this->addSql('INSERT INTO public.video (id,marker_id,code,status,publish_at,updated,active,scheduled) SELECT nextval(\'video_id_seq\'),fm.id, additional->>\'youtube\', ' . $status . ', fm.publish, true, true, true FROM public.file_marker AS fm WHERE (additional->>\'youtube\') IS NOT null ');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP SEQUENCE video_id_seq CASCADE');
        $this->addSql('ALTER TABLE video DROP CONSTRAINT FK_7CC7DA2C474460EB');
        $this->addSql('DROP TABLE video');
    }
}
