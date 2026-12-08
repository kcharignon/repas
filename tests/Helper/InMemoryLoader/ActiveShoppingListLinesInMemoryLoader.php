<?php

namespace Repas\Tests\Helper\InMemoryLoader;


use Repas\Repas\Application\Loader\ActiveShoppingListLines;
use Repas\Repas\Domain\Model\ActiveListLine;
use Repas\Repas\Domain\Model\ActiveListSection;

/**
 * Double idiot : renvoie les lignes programmées telles quelles (`null` : pas de liste active) et enregistre ses appels.
 */
class ActiveShoppingListLinesInMemoryLoader implements ActiveShoppingListLines
{
    /** @var list<string> */
    public array $calls = [];

    /** @var list<string> les appels à `hasSentList` */
    public array $sentCalls = [];

    /** @var list<string> les appels à `sections` */
    public array $sectionCalls = [];

    /**
     * @param ?list<ActiveListLine> $lines
     * @param ?list<ActiveListSection> $sections
     */
    public function __construct(
        private readonly ?array $lines = null,
        private readonly bool $hasSentList = false,
        private readonly ?array $sections = null,
    ) {
    }

    public function sections(string $userId): ?array
    {
        $this->sectionCalls[] = $userId;

        return $this->sections;
    }

    public function forUser(string $userId): ?array
    {
        $this->calls[] = $userId;

        return $this->lines;
    }

    public function hasSentList(string $userId): bool
    {
        $this->sentCalls[] = $userId;

        return $this->hasSentList;
    }
}
