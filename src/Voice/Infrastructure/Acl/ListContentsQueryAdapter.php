<?php

namespace Repas\Voice\Infrastructure\Acl;

use Repas\Repas\Application\OpenHostService\ActiveListLineDTO;
use Repas\Repas\Application\OpenHostService\ActiveListSectionDTO;
use Repas\Repas\Application\OpenHostService\ActiveListSectionsQueryOHS;
use Repas\Voice\Application\Port\ListContentsQueryPort;
use Repas\Voice\Domain\Model\ListLine;
use Repas\Voice\Domain\Model\SpokenListContents;
use Repas\Voice\Domain\Model\SpokenListSection;

/**
 * Couche anticorruption (ADR 0035) : ce que les listes en cours de `Repas` publient (une section par liste, ses lignes à acheter) devient ce que la lecture
 * vocale attend. Rien n'est décidé ici.
 */
final readonly class ListContentsQueryAdapter implements ListContentsQueryPort
{
    public function __construct(
        private ActiveListSectionsQueryOHS $sections,
    ) {
    }

    public function sections(string $userId): SpokenListContents
    {
        $published = $this->sections->sections($userId);
        if (!$published->hasList || $published->sections === []) {
            return $published->listSent ? SpokenListContents::sentList() : SpokenListContents::noList();
        }

        return SpokenListContents::of(array_map(self::section(...), $published->sections));
    }

    private static function section(ActiveListSectionDTO $section): SpokenListSection
    {
        return new SpokenListSection($section->id, $section->name, array_map(self::line(...), $section->lines));
    }

    private static function line(ActiveListLineDTO $line): ListLine
    {
        return new ListLine($line->name, $line->departmentName, $line->quantity, $line->unitSlug, $line->unitName, $line->listName);
    }
}
