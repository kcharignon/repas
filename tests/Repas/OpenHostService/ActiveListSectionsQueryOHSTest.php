<?php

namespace Repas\Tests\Repas\OpenHostService;

use PHPUnit\Framework\TestCase;
use Repas\Repas\Application\OpenHostService\ActiveListSectionsQueryOHS;
use Repas\Repas\Domain\Model\ActiveListLine;
use Repas\Repas\Domain\Model\ActiveListSection;
use Repas\Tests\Helper\InMemoryLoader\ActiveShoppingListLinesInMemoryLoader;

/**
 * L'Open Host Service de lecture des listes en cours (ADR 0029 décision 15, Loader en mémoire) : il publie une section par liste en cours avec ses
 * lignes à acheter, jamais les modèles de `Repas`, et ne dit « envoyée au drive » que sans aucune liste en cours.
 */
class ActiveListSectionsQueryOHSTest extends TestCase
{
    private static function line(string $slug, float $quantity, ?string $listName = null): ActiveListLine
    {
        return new ActiveListLine($slug, ucfirst($slug), 'divers', 'Divers', $quantity, 'paquet', 'paquet', $listName);
    }

    public function testEachListInProgressIsPublishedWithItsLines(): void
    {
        // Given : la liste principale puis la liste boucherie
        $loader = new ActiveShoppingListLinesInMemoryLoader(null, false, [
            new ActiveListSection('main-id', null, [self::line('pain', 2.0)]),
            new ActiveListSection('l1', 'boucherie', [self::line('lardon', 1.0, 'boucherie')]),
        ]);

        // When
        $published = new ActiveListSectionsQueryOHS($loader)->sections('user-id');

        // Then
        $this->assertTrue($published->hasList);
        $this->assertFalse($published->listSent);
        $this->assertSame(['main-id', 'l1'], array_map(static fn($section): string => $section->id, $published->sections));
        $this->assertSame([null, 'boucherie'], array_map(static fn($section): ?string => $section->name, $published->sections));
        $this->assertSame('Pain', $published->sections[0]->lines[0]->name);
        $this->assertSame(2.0, $published->sections[0]->lines[0]->quantity);
        $this->assertSame('boucherie', $published->sections[1]->lines[0]->listName);
        $this->assertSame(['user-id'], $loader->sectionCalls);
        $this->assertSame([], $loader->sentCalls, 'la liste envoyée ne se demande que sans liste en cours');
    }

    public function testWithoutAnyListInProgressTheListSentToTheDriveIsSaid(): void
    {
        // Given
        $loader = new ActiveShoppingListLinesInMemoryLoader(null, true);

        // When
        $published = new ActiveListSectionsQueryOHS($loader)->sections('user-id');

        // Then
        $this->assertFalse($published->hasList);
        $this->assertSame([], $published->sections);
        $this->assertTrue($published->listSent);
        $this->assertSame(['user-id'], $loader->sentCalls);
    }

    public function testWithoutAnyListAtAllNothingIsSent(): void
    {
        // When
        $published = new ActiveListSectionsQueryOHS(new ActiveShoppingListLinesInMemoryLoader())->sections('user-id');

        // Then
        $this->assertFalse($published->hasList);
        $this->assertFalse($published->listSent);
    }
}
