<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineConsole\Tests\Fixtures;

use Doctrine\DBAL\Schema\Schema;
use GalacticShrine\Ender\DoctrineMigrations\SchemaMigration;

final class Version202611160001 extends SchemaMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ender_console_items (id INTEGER NOT NULL PRIMARY KEY, label VARCHAR(100) NOT NULL)');
        $this->addSql("INSERT INTO ender_console_items (id, label) VALUES (1, 'Luna')");
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE ender_console_items'); }
}
