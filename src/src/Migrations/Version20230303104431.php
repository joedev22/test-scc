<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20230303104431 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE dedi_sylius_seo_content (id INT AUTO_INCREMENT NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE dedi_sylius_seo_content_translation (id INT AUTO_INCREMENT NOT NULL, translatable_id INT NOT NULL, seo_not_indexable TINYINT(1) DEFAULT \'0\' NOT NULL, seo_metadata_title VARCHAR(255) DEFAULT NULL, seo_metadata_description VARCHAR(255) DEFAULT NULL, seo_og_metadata_title VARCHAR(255) DEFAULT NULL, seo_og_metadata_description VARCHAR(255) DEFAULT NULL, seo_og_metadata_url VARCHAR(255) DEFAULT NULL, seo_og_metadata_image VARCHAR(255) DEFAULT NULL, seo_og_metadata_type VARCHAR(255) DEFAULT NULL, locale VARCHAR(255) NOT NULL, INDEX IDX_E67669382C2AC5D3 (translatable_id), UNIQUE INDEX dedi_sylius_seo_content_translation_uniq_trans (translatable_id, locale), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE dedi_sylius_seo_content_translation ADD CONSTRAINT FK_E67669382C2AC5D3 FOREIGN KEY (translatable_id) REFERENCES dedi_sylius_seo_content (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE dedi_sylius_seo_content_translation DROP FOREIGN KEY FK_E67669382C2AC5D3');
        $this->addSql('DROP TABLE dedi_sylius_seo_content');
        $this->addSql('DROP TABLE dedi_sylius_seo_content_translation');
    }
}
