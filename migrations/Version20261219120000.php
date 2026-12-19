<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove the obsolete attendance flag from national contest invitees.';
    }

    public function up(Schema $schema): void
    {
        $rows = $this->connection->executeQuery('SELECT id, personnes FROM inscriptions_cn WHERE personnes IS NOT NULL');

        while ($row = $rows->fetchAssociative()) {
            $personnes = json_decode($row['personnes'], false, 512, JSON_THROW_ON_ERROR);
            if (!is_array($personnes)) {
                continue;
            }

            $changed = false;
            foreach ($personnes as $personne) {
                if (is_object($personne) && property_exists($personne, 'present')) {
                    unset($personne->present);
                    $changed = true;
                }
            }

            if ($changed) {
                $this->addSql(
                    'UPDATE inscriptions_cn SET personnes = ? WHERE id = ?',
                    [json_encode($personnes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $row['id']]
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les anciennes valeurs de présence ne peuvent pas être reconstituées.');
    }
}
