<?php

namespace Repas\Tests\Repas\OutputAdapter;


use PHPUnit\Framework\Attributes\DataProvider;
use Repas\Repas\Application\Loader\ActiveShoppingListLines;
use Repas\Repas\Domain\Interface\ShoppingListRepository;
use Repas\Repas\Domain\Model\Ingredient;
use Repas\Repas\Domain\Model\ShoppingListStatus;
use Repas\Repas\Domain\Model\ShoppingListType;
use Repas\Repas\Domain\Model\ActiveListLine;
use Repas\Repas\Domain\Model\ActiveListParent;
use Repas\Repas\Domain\Model\ActiveListSection;
use Repas\Tests\Helper\Builder\DepartmentBuilder;
use Repas\Tests\Helper\Builder\IngredientBuilder;
use Repas\Tests\Helper\Builder\ShoppingListBuilder;
use Repas\Tests\Helper\Builder\UserBuilder;
use Repas\Tests\Helper\DatabaseTestCase;
use Repas\Tests\Helper\DataPersister;
use Repas\Tests\Helper\SqlBudget\QueryCounter;
use Repas\User\Domain\Model\User;

/**
 * Les lignes de la liste ACTIVE de l'utilisateur sur la vraie base (ADR 0029 décision 12, VOX-304) : le nom de l'ingrédient, son rayon, la quantité
 * et le nom de l'unité de la ligne ; jamais une liste envoyée, en pause ou terminée, ni celle d'un autre ; deux requêtes quel que soit le nombre de lignes.
 */
class ActiveShoppingListLinesPostgreSQLLoaderTest extends DatabaseTestCase
{
    private ActiveShoppingListLines $loader;
    private ShoppingListRepository $shoppingLists;
    private DataPersister $persister;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loader = static::getContainer()->get(ActiveShoppingListLines::class);
        $this->shoppingLists = static::getContainer()->get(ShoppingListRepository::class);
        $this->persister = new DataPersister(static::getContainer());
    }

    public function testItReturnsNullWhenTheUserHasNoActiveList(): void
    {
        // Given
        $user = $this->savedUser();

        // When / Then
        $this->assertNull($this->loader->forUser($user->getId()));
    }

    public function testItReturnsTheLinesOfTheActiveListWithNamesDepartmentQuantityAndUnit(): void
    {
        // Given : deux lignes, dont les œufs montés à 3
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->addIngredient($milk)->build();
        $list->addRow($egg->getSlug(), 'unite', 2);
        $this->shoppingLists->save($list);
        $this->entityManager->clear();

        // When
        $lines = $this->bySlug($this->loader->forUser($user->getId()) ?? []);

        // Then
        $this->assertCount(2, $lines);
        $this->assertEquals(
            new ActiveListLine($egg->getSlug(), $egg->getName(), $egg->getDepartment()->getSlug(), $egg->getDepartment()->getName(), 3.0, 'unite', 'unité'),
            $lines[$egg->getSlug()],
        );
        $this->assertSame([1.0, 'litre', 'litre'], [$lines[$milk->getSlug()]->quantity, $lines[$milk->getSlug()]->unitSlug, $lines[$milk->getSlug()]->unitName]);
    }

    public function testAnActiveListWithoutLinesIsAnEmptyListNotNull(): void
    {
        // Given
        $user = $this->savedUser();
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->build());
        $this->entityManager->clear();

        // When / Then : une liste existe, vide : « tu n'as pas de liste en cours » ne serait pas vrai
        $this->assertSame([], $this->loader->forUser($user->getId()));
    }

    /**
     * @return iterable<string, array{ShoppingListStatus}>
     */
    public static function notActiveStatuses(): iterable
    {
        yield 'envoyée au drive' => [ShoppingListStatus::SENT];
        yield 'en pause' => [ShoppingListStatus::PAUSED];
        yield 'terminée' => [ShoppingListStatus::COMPLETED];
    }

    /**
     * @param ShoppingListStatus $status
     */
    #[DataProvider('notActiveStatuses')]
    public function testOnlyAnActiveListIsRead(ShoppingListStatus $status): void
    {
        // Given : la seule liste n'est pas active
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->withStatus($status)->build());
        $this->entityManager->clear();

        // When / Then
        $this->assertNull($this->loader->forUser($user->getId()));
    }

    public function testTheListOfAnotherUserIsNeverRead(): void
    {
        // Given
        $user = $this->savedUser();
        $other = $this->savedUser();
        $egg = $this->savedIngredient($other, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($other)->addIngredient($egg)->build());
        $this->entityManager->clear();

        // When / Then
        $this->assertNull($this->loader->forUser($user->getId()));
        $this->assertCount(1, $this->loader->forUser($other->getId()) ?? []);
    }

    public function testTheNumberOfQueriesDoesNotDependOnTheNumberOfLines(): void
    {
        // Given : une liste d'un ingrédient
        $user = $this->savedUser();
        $counter = static::getContainer()->get(QueryCounter::class);
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->build();
        $this->shoppingLists->save($list);
        $this->entityManager->clear();
        $counter->reset();

        // When
        $this->assertCount(1, $this->loader->forUser($user->getId()) ?? []);
        $withOne = $counter->count();

        // Given : un autre utilisateur, une liste de vingt lignes
        $second = $this->savedUser();
        $twenty = new ShoppingListBuilder()->withOwner($second)->withId('liste-vingt');
        for ($index = 1; $index <= 20; ++$index) {
            $twenty->addIngredient($this->savedIngredient($second, new IngredientBuilder()->withName("ingredient numero $index")));
        }
        $this->shoppingLists->save($twenty->build());
        $this->entityManager->clear();
        $counter->reset();

        // When
        $this->assertCount(20, $this->loader->forUser($second->getId()) ?? []);
        $withTwenty = $counter->count();

        // Then : deux requêtes dans les deux cas
        $this->assertSame($withOne, $withTwenty);
        $this->assertSame(2, $withTwenty);
    }

    public function testEveryActiveListIsReadTheMainListFirstAndALineNamesItsList(): void
    {
        // Given : un œuf dans la liste principale ET dans la liste « Boucherie » (un type), du lait dans la Boucherie seulement ; une liste en pause d'un autre type
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        $this->persister->saveShoppingListType(ShoppingListType::create('butcher-type', $user->getId(), 'Boucherie', new \DateTimeImmutable('2026-10-31 10:00:00')));
        $main = new ShoppingListBuilder()->withOwner($user)->withId('list-main')->addIngredient($egg)->build();
        $butcher = new ShoppingListBuilder()->withOwner($user)->withId('list-butcher')->withListTypeId('butcher-type')->withName('Boucherie du coin')->addIngredient($egg)->addIngredient($milk)->build();
        $butcher->addRow($egg->getSlug(), 'unite', 2);
        $this->shoppingLists->save($main);
        $this->shoppingLists->save($butcher);
        $this->entityManager->clear();

        // When
        $lines = $this->loader->forUser($user->getId()) ?? [];

        // Then : par ingrédient, la liste principale (sans nom de liste) avant la Boucherie, qui porte le nom que l'utilisateur lui a donné
        $this->assertSame(
            [[$milk->getSlug(), 'Boucherie du coin'], [$egg->getSlug(), null], [$egg->getSlug(), 'Boucherie du coin']],
            array_map(static fn(ActiveListLine $line): array => [$line->slug, $line->listName], $lines),
        );
    }

    public function testATypedListWithoutANameIsNamedAfterItsType(): void
    {
        // Given
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $this->persister->saveShoppingListType(ShoppingListType::create('market-type', $user->getId(), 'Marché', new \DateTimeImmutable('2026-10-31 10:00:00')));
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->withListTypeId('market-type')->withName(null)->addIngredient($egg)->build());
        $this->entityManager->clear();

        // When / Then : sans liste principale, la seule liste en cours est celle du type
        $this->assertSame(['Marché'], array_map(static fn(ActiveListLine $line): ?string => $line->listName, $this->loader->forUser($user->getId()) ?? []));
    }

    public function testTheNumberOfQueriesDoesNotDependOnTheNumberOfActiveLists(): void
    {
        // Given : trois listes en cours
        $user = $this->savedUser();
        $counter = static::getContainer()->get(QueryCounter::class);
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        foreach (['a', 'b'] as $letter) {
            $this->persister->saveShoppingListType(ShoppingListType::create("type-$letter", $user->getId(), "Type $letter", new \DateTimeImmutable('2026-10-31 10:00:00')));
            $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->withId("list-$letter")->withListTypeId("type-$letter")->addIngredient($egg)->build());
        }
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->withId('list-main')->addIngredient($egg)->build());
        $this->entityManager->clear();
        $counter->reset();

        // When
        $this->assertCount(3, $this->loader->forUser($user->getId()) ?? []);

        // Then : toujours deux requêtes
        $this->assertSame(2, $counter->count());
    }

    public function testAPartOfAnIngredientIsALineOfTheRegistryThatSaysWhereItCounts(): void
    {
        // Given : 3 œufs et 2 jaunes d'œuf (une partie, ADR 0038) : la liste dit 5 œufs, le registre garde les 2 jaunes
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $yolk = $this->savedIngredient($user, new IngredientBuilder()->isEgg()->withName("Jaune d'œuf")->withSlug('jaune')->withParent($egg->getSlug(), 1.0));
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->build();
        $list->addRow($egg->getSlug(), 'unite', 2);
        $list->addPart($yolk->getSlug(), $egg->getSlug(), 'unite', 2.0, 2.0);
        $this->shoppingLists->save($list);
        $this->entityManager->clear();

        // When
        $lines = $this->bySlug($this->loader->forUser($user->getId()) ?? []);

        // Then : la ligne des œufs, et la partie comme une ligne qui dit le parent où elle compte (nom, total, unité)
        $this->assertSame([5.0, null], [$lines[$egg->getSlug()]->quantity, $lines[$egg->getSlug()]->foldedInto]);
        $this->assertEquals(
            new ActiveListLine($yolk->getSlug(), $yolk->getName(), $yolk->getDepartment()->getSlug(), $yolk->getDepartment()->getName(), 2.0, 'unite', 'unité', null, new ActiveListParent($egg->getName(), 5.0, 'unite', 'unité')),
            $lines[$yolk->getSlug()],
        );
    }

    public function testAnEntryOfTheRegistryWhoseParentHasNoLineOrWhoseIngredientIsGoneIsNotRead(): void
    {
        // Given : un registre abîmé (jamais par l'API) : une entrée pour un parent sans ligne, une autre pour un ingrédient qui n'existe plus
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $yolk = $this->savedIngredient($user, new IngredientBuilder()->isEgg()->withName("Jaune d'œuf")->withSlug('jaune')->withParent($egg->getSlug(), 1.0));
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($milk)->build();
        $this->shoppingLists->save($list);
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE shopping_list SET part_shares = ?::jsonb WHERE id = ?',
            [json_encode([$yolk->getSlug() => ['parent' => $egg->getSlug(), 'quantity' => 2, 'equivalent' => 2], 'fantome' => ['parent' => $milk->getSlug(), 'quantity' => 1, 'equivalent' => 1]]), $list->getId()],
        );
        $this->entityManager->clear();

        // When / Then : seule la ligne du lait est lue
        $this->assertSame([$milk->getSlug()], array_keys($this->bySlug($this->loader->forUser($user->getId()) ?? [])));
    }

    public function testTheNumberOfQueriesIsOneMoreOnlyWhenTheRegistryHasEntriesWhateverTheirNumber(): void
    {
        // Given : un compte sans partie (deux requêtes), puis des listes qui gardent une, puis six parties
        $user = $this->savedUser();
        $counter = static::getContainer()->get(QueryCounter::class);
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->build();
        $this->shoppingLists->save($list);
        $this->entityManager->clear();
        $counter->reset();
        $this->loader->forUser($user->getId());
        $without = $counter->count();

        $withParts = function (int $parts) use ($user, $egg, $list, $counter): int {
            $reloaded = $this->shoppingLists->findOneById($list->getId());
            for ($i = 0; $i < $parts; $i++) {
                $part = $this->savedIngredient($user, new IngredientBuilder()->isEgg()->withName("Partie $parts-$i")->withSlug("partie-$parts-$i")->withParent($egg->getSlug(), 1.0));
                $reloaded->addPart($part->getSlug(), $egg->getSlug(), 'unite', 1.0, 1.0);
            }
            $this->shoppingLists->save($reloaded);
            $this->entityManager->clear();
            $counter->reset();
            $this->loader->forUser($user->getId());

            return $counter->count();
        };

        // When / Then : une requête de plus pour les parties, jamais davantage avec le nombre de parties
        $this->assertSame(2, $without);
        $one = $withParts(1);
        $this->assertSame(3, $one);
        $this->assertSame($one, $withParts(5));
    }

    public function testItHasNoSectionWhenTheUserHasNoActiveList(): void
    {
        // Given : une liste envoyée au drive seulement
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->withStatus(ShoppingListStatus::SENT)->build());
        $this->entityManager->clear();

        // When / Then
        $this->assertNull($this->loader->sections($user->getId()));
    }

    public function testTheSectionsAreTheActiveListsTheMainOneFirstWithOnlyTheLinesStillToBuy(): void
    {
        // Given : le lait est coché (déjà dans le panier) dans la liste principale ; la Boucherie a un œuf à acheter
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        $this->persister->saveShoppingListType(ShoppingListType::create('butcher-type', $user->getId(), 'Boucherie', new \DateTimeImmutable('2026-10-31 10:00:00')));
        $main = new ShoppingListBuilder()->withOwner($user)->withId('list-main')->addIngredient($egg)->addIngredient($milk)->build();
        $main->findRow($milk->getSlug())?->tick(new \DateTimeImmutable('2026-12-08 10:00:00'));
        $butcher = new ShoppingListBuilder()->withOwner($user)->withId('list-butcher')->withListTypeId('butcher-type')->withName('Boucherie du coin')->addIngredient($egg)->build();
        $this->shoppingLists->save($butcher);
        $this->shoppingLists->save($main);
        $this->entityManager->clear();

        // When
        $sections = $this->loader->sections($user->getId()) ?? [];

        // Then : la principale (sans nom) puis la Boucherie, qui porte le nom donné par l'utilisateur
        $this->assertSame([['list-main', null], ['list-butcher', 'Boucherie du coin']], array_map(static fn(ActiveListSection $section): array => [$section->id, $section->name], $sections));
        $this->assertSame([$egg->getSlug()], array_map(static fn(ActiveListLine $line): string => $line->slug, $sections[0]->lines), 'le lait coché n\'est plus à acheter');
        $this->assertSame([null], array_map(static fn(ActiveListLine $line): ?string => $line->listName, $sections[0]->lines));
        $this->assertSame(['Boucherie du coin'], array_map(static fn(ActiveListLine $line): ?string => $line->listName, $sections[1]->lines));
    }

    public function testASectionWhoseEveryLineIsCheckedIsStillReturnedEmpty(): void
    {
        // Given : tout est coché : « il n'y a rien à acheter » n'est pas « tu n'as pas de liste »
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $list = new ShoppingListBuilder()->withOwner($user)->withId('list-main')->addIngredient($egg)->build();
        $list->findRow($egg->getSlug())?->tick(new \DateTimeImmutable('2026-12-08 10:00:00'));
        $this->shoppingLists->save($list);
        $this->entityManager->clear();

        // When
        $sections = $this->loader->sections($user->getId());

        // Then
        $this->assertCount(1, $sections ?? []);
        $this->assertSame([], $sections[0]->lines);
    }

    public function testTheQuantityIsReadRoundedUpLikeTheApplicationShowsIt(): void
    {
        // Given : 0,4 plaquette de beurre : une unité d'achat ne se coupe pas
        $user = $this->savedUser();
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($milk)->build();
        $this->shoppingLists->save($list);
        $this->entityManager->getConnection()->executeStatement('UPDATE shopping_list_row SET quantity = 0.4 WHERE shopping_list = ?', [$list->getId()]);
        $this->entityManager->clear();

        // When / Then
        $this->assertSame([1.0], array_map(static fn(ActiveListLine $line): float => $line->quantity, ($this->loader->sections($user->getId()) ?? [])[0]->lines));
    }

    public function testAPartOfAnIngredientIsNeverALineOfASection(): void
    {
        // Given : 5 œufs dont 2 jaunes : la ligne des œufs porte le total, le jaune n'est pas une ligne
        $user = $this->savedUser();
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $yolk = $this->savedIngredient($user, new IngredientBuilder()->isEgg()->withName("Jaune d'œuf")->withSlug('jaune')->withParent($egg->getSlug(), 1.0));
        $list = new ShoppingListBuilder()->withOwner($user)->addIngredient($egg)->build();
        $list->addRow($egg->getSlug(), 'unite', 2);
        $list->addPart($yolk->getSlug(), $egg->getSlug(), 'unite', 2.0, 2.0);
        $this->shoppingLists->save($list);
        $this->entityManager->clear();

        // When
        $lines = ($this->loader->sections($user->getId()) ?? [])[0]->lines;

        // Then
        $this->assertSame([$egg->getSlug()], array_map(static fn(ActiveListLine $line): string => $line->slug, $lines));
        $this->assertSame(5.0, $lines[0]->quantity);
    }

    public function testTheLinesOfASectionAreSortedByName(): void
    {
        // Given : lait et œuf
        $user = $this->savedUser();
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->addIngredient($milk)->addIngredient($egg)->build());
        $this->entityManager->clear();

        // When
        $names = array_map(static fn(ActiveListLine $line): string => $line->name, ($this->loader->sections($user->getId()) ?? [])[0]->lines);

        // Then
        $sorted = $names;
        sort($sorted);
        $this->assertSame($sorted, $names);
    }

    public function testOnlyTheListsOfTheUserAreInTheSections(): void
    {
        // Given
        $user = $this->savedUser();
        $other = $this->savedUser();
        $egg = $this->savedIngredient($other, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($other)->addIngredient($egg)->build());
        $this->entityManager->clear();

        // When / Then
        $this->assertNull($this->loader->sections($user->getId()));
        $this->assertCount(1, $this->loader->sections($other->getId()) ?? []);
    }

    public function testTheNumberOfQueriesOfTheSectionsDoesNotDependOnTheNumberOfListsNorLines(): void
    {
        // Given : trois listes en cours
        $user = $this->savedUser();
        $counter = static::getContainer()->get(QueryCounter::class);
        $egg = $this->savedIngredient($user, new IngredientBuilder()->isEgg());
        $milk = $this->savedIngredient($user, new IngredientBuilder()->isMilk());
        foreach (['a', 'b'] as $letter) {
            $this->persister->saveShoppingListType(ShoppingListType::create("type-$letter", $user->getId(), "Type $letter", new \DateTimeImmutable('2026-10-31 10:00:00')));
            $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->withId("list-$letter")->withListTypeId("type-$letter")->addIngredient($egg)->addIngredient($milk)->build());
        }
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->withId('list-main')->addIngredient($egg)->build());
        $this->entityManager->clear();
        $counter->reset();

        // When
        $this->assertCount(3, $this->loader->sections($user->getId()) ?? []);

        // Then : les listes puis les lignes de toutes, deux requêtes
        $this->assertSame(2, $counter->count());
    }

    public function testItSaysWhetherTheUserHasAListSentToTheDriveInOneQuery(): void
    {
        // Given : un utilisateur avec une liste envoyée, un autre sans rien, un troisième avec une liste active seulement
        $sender = $this->savedUser();
        $nobody = $this->savedUser();
        $active = $this->savedUser();
        $counter = static::getContainer()->get(QueryCounter::class);
        $egg = $this->savedIngredient($sender, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($sender)->addIngredient($egg)->withStatus(ShoppingListStatus::SENT)->build());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($active)->build());
        $this->entityManager->clear();
        $counter->reset();

        // When
        $hasSent = $this->loader->hasSentList($sender->getId());
        $queries = $counter->count();

        // Then : une seule requête, la liste envoyée n'est pas lue ; ni l'utilisateur sans liste ni celui qui n'a qu'une liste active n'en ont une
        $this->assertTrue($hasSent);
        $this->assertSame(1, $queries);
        $this->assertFalse($this->loader->hasSentList($nobody->getId()));
        $this->assertFalse($this->loader->hasSentList($active->getId()));
    }

    /**
     * @return iterable<string, array{ShoppingListStatus}>
     */
    public static function notSentStatuses(): iterable
    {
        yield 'active' => [ShoppingListStatus::ACTIVE];
        yield 'en pause' => [ShoppingListStatus::PAUSED];
        yield 'terminée' => [ShoppingListStatus::COMPLETED];
    }

    #[DataProvider('notSentStatuses')]
    public function testOnlyASentListCountsAsSent(ShoppingListStatus $status): void
    {
        // Given
        $user = $this->savedUser();
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($user)->withStatus($status)->build());
        $this->entityManager->clear();

        // When / Then
        $this->assertFalse($this->loader->hasSentList($user->getId()));
    }

    public function testTheSentListOfAnotherUserIsNotMine(): void
    {
        // Given
        $user = $this->savedUser();
        $other = $this->savedUser();
        $egg = $this->savedIngredient($other, new IngredientBuilder()->isEgg());
        $this->shoppingLists->save(new ShoppingListBuilder()->withOwner($other)->addIngredient($egg)->withStatus(ShoppingListStatus::SENT)->build());
        $this->entityManager->clear();

        // When / Then
        $this->assertFalse($this->loader->hasSentList($user->getId()));
        $this->assertTrue($this->loader->hasSentList($other->getId()));
    }

    /**
     * @param list<ActiveListLine> $lines
     *
     * @return array<string, ActiveListLine>
     */
    private function bySlug(array $lines): array
    {
        $bySlug = [];
        foreach ($lines as $line) {
            $bySlug[$line->slug] = $line;
        }

        return $bySlug;
    }

    private function savedUser(): User
    {
        $user = new UserBuilder()->build();
        $this->persister->saveUser($user);

        return $user;
    }

    private function savedIngredient(User $creator, IngredientBuilder $builder): Ingredient
    {
        $ingredient = $builder->withCreator($creator, true)->build();
        $this->persister->saveIngredient($ingredient);

        return $ingredient;
    }
}
