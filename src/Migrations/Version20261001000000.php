<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261001000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDBPlatform,
            "Migration can only be executed safely on '\Doctrine\DBAL\Platforms\MariaDBPlatform'.",
        );

        $this->addSql(<<<'SQL'
                CREATE TABLE user (
                  id INT AUTO_INCREMENT NOT NULL,
                  username VARCHAR(30) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_520_ci`,
                  roles JSON NOT NULL,
                  password VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_520_ci`,
                  email VARCHAR(180) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_520_ci`,
                  UNIQUE INDEX UNIQ_IDENTIFIER_USERNAME (username),
                  UNIQUE INDEX UNIQ_USER_EMAIL (email),
                  PRIMARY KEY (id)
                ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci` ENGINE = InnoDB COMMENT = ''
            SQL);

        $this->addSql(<<<'SQL'
                CREATE TABLE user_identity (
                  user_id INT NOT NULL,
                  provider VARCHAR(20) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_520_ci`,
                  provider_user_id VARCHAR(191) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_520_ci`,
                  INDEX IDX_8A180DC4A76ED395 (user_id),
                  UNIQUE INDEX UNIQ_USER_IDENTITY_USER_PROVIDER (user_id, provider),
                  PRIMARY KEY (provider, provider_user_id)
                ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci` ENGINE = InnoDB COMMENT = ''
            SQL);
        $this->addSql(<<<'SQL'
                ALTER TABLE
                  user_identity
                ADD
                  CONSTRAINT `FK_8A180DC4A76ED395` FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
            SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDBPlatform,
            "Migration can only be executed safely on '\Doctrine\DBAL\Platforms\MariaDBPlatform'.",
        );

        $this->addSql('DROP TABLE `user`');
        $this->addSql('DROP TABLE `user_identity`');
    }
}
