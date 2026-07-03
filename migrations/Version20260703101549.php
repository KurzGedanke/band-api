<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add autograph hours: a festival-scoped `signing_point` (where bands sign) and
 * an `autograph_session` (band + signing point + time window). Mirrors the
 * stage/time_slot model on the performance side.
 */
final class Version20260703101549 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add signing_point and autograph_session tables';
    }

    public function up(Schema $schema): void
    {
        if ($this->platform instanceof SqlitePlatform) {
            $this->addSql('CREATE TABLE signing_point (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, festival_id INTEGER DEFAULT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(255) DEFAULT NULL, location VARCHAR(255) DEFAULT NULL, CONSTRAINT FK_FC9FFE2F8AEBAF57 FOREIGN KEY (festival_id) REFERENCES festival (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
            $this->addSql('CREATE INDEX IDX_FC9FFE2F8AEBAF57 ON signing_point (festival_id)');
            $this->addSql('CREATE TABLE autograph_session (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, band_id INTEGER DEFAULT NULL, signing_point_id INTEGER DEFAULT NULL, start_time DATETIME NOT NULL, end_time DATETIME DEFAULT NULL, CONSTRAINT FK_348D409E49ABEB17 FOREIGN KEY (band_id) REFERENCES band (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_348D409EBFDF86F7 FOREIGN KEY (signing_point_id) REFERENCES signing_point (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
            $this->addSql('CREATE INDEX IDX_348D409E49ABEB17 ON autograph_session (band_id)');
            $this->addSql('CREATE INDEX IDX_348D409EBFDF86F7 ON autograph_session (signing_point_id)');

            return;
        }

        $this->addSql('CREATE TABLE signing_point (id INT AUTO_INCREMENT NOT NULL, festival_id INT DEFAULT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(255) DEFAULT NULL, location VARCHAR(255) DEFAULT NULL, INDEX IDX_FC9FFE2F8AEBAF57 (festival_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE autograph_session (id INT AUTO_INCREMENT NOT NULL, band_id INT DEFAULT NULL, signing_point_id INT DEFAULT NULL, start_time DATETIME NOT NULL, end_time DATETIME DEFAULT NULL, INDEX IDX_348D409E49ABEB17 (band_id), INDEX IDX_348D409EBFDF86F7 (signing_point_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE signing_point ADD CONSTRAINT FK_FC9FFE2F8AEBAF57 FOREIGN KEY (festival_id) REFERENCES festival (id)');
        $this->addSql('ALTER TABLE autograph_session ADD CONSTRAINT FK_348D409E49ABEB17 FOREIGN KEY (band_id) REFERENCES band (id)');
        $this->addSql('ALTER TABLE autograph_session ADD CONSTRAINT FK_348D409EBFDF86F7 FOREIGN KEY (signing_point_id) REFERENCES signing_point (id)');
    }

    public function down(Schema $schema): void
    {
        if ($this->platform instanceof SqlitePlatform) {
            $this->addSql('DROP TABLE autograph_session');
            $this->addSql('DROP TABLE signing_point');

            return;
        }

        $this->addSql('ALTER TABLE autograph_session DROP FOREIGN KEY FK_348D409EBFDF86F7');
        $this->addSql('ALTER TABLE autograph_session DROP FOREIGN KEY FK_348D409E49ABEB17');
        $this->addSql('ALTER TABLE signing_point DROP FOREIGN KEY FK_FC9FFE2F8AEBAF57');
        $this->addSql('DROP TABLE autograph_session');
        $this->addSql('DROP TABLE signing_point');
    }
}
