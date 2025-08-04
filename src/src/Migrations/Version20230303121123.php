<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20230303121123 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE black_banner_banner (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, code VARCHAR(255) NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE black_banner_channels (banner_id INT NOT NULL, channel_id INT NOT NULL, INDEX IDX_2DDAAD47684EC833 (banner_id), INDEX IDX_2DDAAD4772F5A1AA (channel_id), PRIMARY KEY(banner_id, channel_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE black_banner_slide (id INT AUTO_INCREMENT NOT NULL, banner_id INT DEFAULT NULL, path VARCHAR(255) NOT NULL, INDEX IDX_EED92FD7684EC833 (banner_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE black_banner_slide_translation (id INT AUTO_INCREMENT NOT NULL, translatable_id INT NOT NULL, content LONGTEXT DEFAULT NULL, locale VARCHAR(255) NOT NULL, INDEX IDX_8664AE192C2AC5D3 (translatable_id), UNIQUE INDEX black_banner_slide_translation_uniq_trans (translatable_id, locale), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE black_banner_channels ADD CONSTRAINT FK_2DDAAD47684EC833 FOREIGN KEY (banner_id) REFERENCES black_banner_banner (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE black_banner_channels ADD CONSTRAINT FK_2DDAAD4772F5A1AA FOREIGN KEY (channel_id) REFERENCES sylius_channel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE black_banner_slide ADD CONSTRAINT FK_EED92FD7684EC833 FOREIGN KEY (banner_id) REFERENCES black_banner_banner (id)');
        $this->addSql('ALTER TABLE black_banner_slide_translation ADD CONSTRAINT FK_8664AE192C2AC5D3 FOREIGN KEY (translatable_id) REFERENCES black_banner_slide (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE black_banner_channels DROP FOREIGN KEY FK_2DDAAD47684EC833');
        $this->addSql('ALTER TABLE black_banner_slide DROP FOREIGN KEY FK_EED92FD7684EC833');
        $this->addSql('ALTER TABLE black_banner_slide_translation DROP FOREIGN KEY FK_8664AE192C2AC5D3');
        $this->addSql('DROP TABLE black_banner_banner');
        $this->addSql('DROP TABLE black_banner_channels');
        $this->addSql('DROP TABLE black_banner_slide');
        $this->addSql('DROP TABLE black_banner_slide_translation');
    }
}
