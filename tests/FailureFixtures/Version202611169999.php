<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineConsole\Tests\FailureFixtures;

use Doctrine\DBAL\Schema\Schema;
use GalacticShrine\Ender\DoctrineMigrations\SchemaMigration;

final class Version202611169999 extends SchemaMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ender_console_failed (id INTEGER NOT NULL PRIMARY KEY)');
        $this->addSql('INSERT INTO ender_missing_table (id) VALUES (1)');
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE ender_console_failed'); }
}
