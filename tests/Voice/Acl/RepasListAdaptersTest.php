<?php

namespace Repas\Tests\Voice\Acl;

use PHPUnit\Framework\TestCase;
use Repas\Repas\Application\Command\AddSpokenIngredient\AddSpokenIngredientCommand;
use Repas\Repas\Application\Command\RemoveSpokenIngredient\RemoveSpokenIngredientCommand;
use Repas\Repas\Domain\Exception\ShoppingListException;
use Repas\Repas\Domain\Model\ActiveListLine;
use Repas\Repas\Domain\Model\ActiveListSection;
use Repas\Repas\Domain\Service\SpokenIngredientRanker;
use Repas\Tests\Helper\RepasForVoice;
use Repas\Voice\Domain\Model\AddedItem;
use Repas\Voice\Domain\Model\ListedLine;
use Repas\Voice\Domain\Model\ParentLine;
use Repas\Voice\Domain\Model\ListedMeal;
use Repas\Voice\Domain\Model\RemovedItem;
use Repas\Voice\Domain\Model\SpokenListLookupResult;
use Repas\Voice\Domain\Model\SpokenMealLookupResult;

/**
 * La transposition des couches anticorruption de la liste de courses (ADR 0035) : ce que `Repas` rend (article ajouté ou retiré, ligne trouvée, lignes
 * qui se valent, repas planifié) devient les types de `Voice`, côté écriture comme côté lecture. La recherche et le classement sont prouvés dans `Repas`,
 * les dialogues par les tests des handlers.
 */
class RepasListAdaptersTest extends TestCase
{
    private RepasForVoice $repas;

    protected function setUp(): void
    {
        $this->repas = new RepasForVoice();
    }

    private static function line(string $slug, string $name, string $departmentName, float $quantity = 3.0): ListedLine
    {
        return new ListedLine($slug, $name, strtolower($departmentName), $departmentName, $quantity, 'paquet', 'paquet');
    }

    public function testAnAddedItemIsGivenWithEverythingTheListDid(): void
    {
        // Given
        $this->repas->willAdd(new AddedItem(true, true, 3.0, 'kilo', 'kilo', true, true, 2.0));

        // When
        $added = $this->repas->itemsPort()->addItem('user-1', 'pomme-de-terre', 2, 'kilo');

        // Then : la commande de `Repas` porte l'utilisateur, le slug, la quantité et l'unité dites
        $this->assertEquals(new AddedItem(true, true, 3.0, 'kilo', 'kilo', true, true, 2.0), $added);
        $command = $this->repas->bus->dispatched()[0];
        $this->assertInstanceOf(AddSpokenIngredientCommand::class, $command);
        $this->assertSame(['user-1', 'pomme-de-terre', 2, 'kilo'], [$command->ownerId, $command->ingredientSlug, $command->quantity, $command->unitSlug]);
    }

    public function testTheNameOfTheListOfATypeIsGivenForAnAddAndARemovalAndTheMainListHasNone(): void
    {
        // Given : le produit est allé dans Boucherie
        $this->repas->willAdd(new AddedItem(false, false, 2.0, 'unite', 'unité', listName: 'Boucherie'));
        $added = $this->repas->itemsPort()->addItem('user-1', 'viande-hachee');
        $this->repas->willRemove(new RemovedItem(true, 1.0, 1.0, 'unite', 'unité', listName: 'Boucherie'));
        $removed = $this->repas->itemsPort()->removeItem('user-1', 'viande-hachee');

        // Then
        $this->assertSame(['Boucherie', 'Boucherie'], [$added->listName, $removed->listName]);

        // And : la liste principale n'a pas de nom
        $this->repas->willAdd(new AddedItem(false, false));
        $this->assertNull($this->repas->itemsPort()->addItem('user-1', 'pain')->listName);
    }

    public function testAPartOfAnIngredientIsGivenWithTheParentLineItCountsInOnBothSides(): void
    {
        // Given : un jaune d'œuf qui compte dans les 5 œufs de la liste (ADR 0038 décision 33)
        $yolk = new ListedLine('jaune-d-oeuf', "Jaune d'œuf", 'divers', 'Divers', 2.0, 'unite', 'unité', foldedInto: new ParentLine('Œuf', 5.0, 'unite', 'unité'));
        $this->repas->listHas($yolk);

        // When
        $written = $this->repas->lineLookupPort()->find('user-1', "un jaune d'œuf");
        $read = $this->repas->lineLookupQueryPort()->find('user-1', "un jaune d'œuf");

        // Then : la ligne de la partie et la ligne du parent, des deux côtés
        $this->assertEquals([$yolk], $written->lines);
        $this->assertEquals($written, $read);
    }

    public function testAnAddedOrRemovedPartIsGivenWithTheNameOfItsParent(): void
    {
        // Given
        $this->repas->willAdd(new AddedItem(false, false, 3.0, foldedInto: 'Œuf'));
        $this->repas->willRemove(new RemovedItem(true, 4.0, 1.0, foldedInto: 'Œuf'));

        // Then
        $this->assertSame('Œuf', $this->repas->itemsPort()->addItem('user-1', 'jaune-d-oeuf')->foldedInto);
        $this->assertSame('Œuf', $this->repas->itemsPort()->removeItem('user-1', 'jaune-d-oeuf')->foldedInto);
        $this->repas->willAdd(new AddedItem(false, false));
        $this->assertNull($this->repas->itemsPort()->addItem('user-1', 'pain')->foldedInto);
    }

    public function testAProductInTwoListsIsOneFoundProductWithALinePerListOnBothSides(): void
    {
        // Given : de la viande hachée dans la liste principale et dans Boucherie
        $inMain = self::line('viande-hachee', 'Viande hachée', 'Viande', 1.0);
        $inButcher = new ListedLine('viande-hachee', 'Viande hachée', 'viande', 'Viande', 2.0, 'paquet', 'paquet', 'Boucherie');
        $this->repas->listHas($inMain)->listHas($inButcher);

        // When
        $written = $this->repas->lineLookupPort()->find('user-1', 'de la viande hachée');
        $read = $this->repas->lineLookupQueryPort()->find('user-1', 'de la viande hachée');

        // Then : un seul produit (pas de départage), les deux lignes avec leur liste
        $this->assertFalse($written->isTied());
        $this->assertEquals($written, $read);
        $this->assertEquals([$inMain, $inButcher], $read->lines);
    }

    public function testARemovedItemIsGivenWithEverythingTheListDid(): void
    {
        // Given
        $this->repas->willRemove(new RemovedItem(true, 1.0, 2.0, 'paquet', 'paquet', true));

        // When
        $removed = $this->repas->itemsPort()->removeItem('user-1', 'croquette', 2, 'paquet');

        // Then
        $this->assertEquals(new RemovedItem(true, 1.0, 2.0, 'paquet', 'paquet', true), $removed);
        $command = $this->repas->bus->dispatched()[0];
        $this->assertInstanceOf(RemoveSpokenIngredientCommand::class, $command);
        $this->assertSame(['user-1', 'croquette', 2, 'paquet'], [$command->ownerId, $command->ingredientSlug, $command->quantity, $command->unitSlug]);
    }

    public function testTheErrorsOfRepasAreNotCaught(): void
    {
        // Given
        $this->repas->willFailToWriteTheList(ShoppingListException::invalidSpokenQuantity(100));

        // Then : la commande entière échoue, rien n'est écrit
        $this->expectExceptionObject(ShoppingListException::invalidSpokenQuantity(100));
        $this->repas->itemsPort()->addItem('user-1', 'pain', 100);
    }

    public function testNoActiveListAndASentListAreToldApartOnBothSides(): void
    {
        // When / Then : ni liste active ni liste envoyée
        $this->assertEquals(SpokenListLookupResult::noList(), $this->repas->lineLookupPort()->find('user-1', 'du pain'));
        $this->assertEquals(SpokenListLookupResult::noList(), $this->repas->lineLookupQueryPort()->find('user-1', 'du pain'));
        $this->assertEquals(SpokenMealLookupResult::noList(), $this->repas->mealLookupPort()->find('user-1', 'hachis'));

        // Given : une liste envoyée au drive seulement
        $this->repas->hasSentList();

        // Then : elle se dit à part, elle n'est jamais lue
        $this->assertEquals(SpokenListLookupResult::sentList(), $this->repas->lineLookupPort()->find('user-1', 'du pain'));
        $this->assertEquals(SpokenListLookupResult::sentList(), $this->repas->lineLookupQueryPort()->find('user-1', 'du pain'));
        $this->assertEquals(SpokenMealLookupResult::sentList(), $this->repas->mealLookupPort()->find('user-1', 'hachis'));
    }

    public function testAFoundLineIsGivenToTheDialogueOnBothSides(): void
    {
        // Given
        $croquette = self::line('croquette', 'Croquette', 'Animal');
        $this->repas->listHas($croquette);

        // When / Then : la même ligne, que l'on écrive ou que l'on lise
        $this->assertEquals(SpokenListLookupResult::found($croquette), $this->repas->lineLookupPort()->find('user-1', 'des croquettes'));
        $this->assertEquals(SpokenListLookupResult::found($croquette), $this->repas->lineLookupQueryPort()->find('user-1', 'des croquettes'));
    }

    public function testLinesThatTieAreGivenTogetherOnBothSides(): void
    {
        // Given : la tomate en fruit et légume et la tomate surgelée sont toutes deux dans la liste
        $fresh = self::line('tomate-fl', 'Tomate', 'Fruit-et-legume', 2.0);
        $frozen = self::line('tomate-sg', 'Tomate', 'Surgele', 1.0);
        $this->repas->listHas($fresh)->listHas($frozen);

        // When
        $written = $this->repas->lineLookupPort()->find('user-1', 'des tomates');
        $read = $this->repas->lineLookupQueryPort()->find('user-1', 'des tomates');

        // Then
        $this->assertTrue($written->isTied());
        $this->assertEquals($written, $read);
        $this->assertEqualsCanonicalizing([$fresh, $frozen], $read->lines);
    }

    public function testAKnownIngredientOutsideTheListIsGivenWithItsNameAndALostPhraseWithTheNearLines(): void
    {
        // Given : la liste porte une pâte brisée, l'utilisateur connaît aussi la tomate
        $pate = self::line('pate-brisee', 'Pâte brisée', 'Frais');
        $this->repas->listHas($pate)->owns('tomate', 'Tomate', 'Fruit-et-legume');

        // When
        $absent = $this->repas->lineLookupPort()->find('user-1', 'des tomates');
        $near = $this->repas->lineLookupQueryPort()->find('user-1', 'des pâtes à pizza');

        // Then
        $this->assertEquals(SpokenListLookupResult::notInList('Tomate'), $absent);
        $this->assertEquals(SpokenListLookupResult::notInList(null, [$pate]), $near);
    }

    public function testAPlannedMealIsGivenWithItsServingsAndTheCloseMealsAreProposed(): void
    {
        // Given
        $hachis = new ListedMeal('recipe-1', 'Hachis parmentier', 4);
        $this->repas->listPlans($hachis)->listPlans(new ListedMeal('recipe-2', 'Gratin dauphinois', 2));

        // When
        $found = $this->repas->mealLookupPort()->find('user-1', 'hachis parmentier');
        $none = $this->repas->mealLookupPort()->find('user-1', 'lasagnes');

        // Then
        $this->assertEquals(SpokenMealLookupResult::found($hachis), $found);
        $this->assertNull($none->meal);
        $this->assertTrue($none->hasList);
    }

    public function testThePhraseTheUserRememberedForARecipeIsBelieved(): void
    {
        // Given : « hachis » désigne la recette 1 pour cet utilisateur
        $hachis = new ListedMeal('recipe-1', 'Hachis parmentier', 4);
        $this->repas->listPlans($hachis)->listPlans(new ListedMeal('recipe-2', 'Hachis de boeuf', 2))->remembersRecipe('user-1', SpokenIngredientRanker::phraseKey('hachis'), 'recipe-1');

        // When / Then
        $this->assertEquals(SpokenMealLookupResult::found($hachis), $this->repas->mealLookupPort()->find('user-1', 'hachis'));
    }

    public function testTheListsInProgressAreGivenAsSectionsWithTheirLinesToBuy(): void
    {
        // Given : la liste principale et celle d'un type
        $this->repas->listSections(
            new ActiveListSection('main-id', null, [new ActiveListLine('pain', 'Pain', 'boulangerie', 'Boulangerie', 2.0, 'paquet', 'paquet')]),
            new ActiveListSection('l1', 'boucherie', [new ActiveListLine('lardon', 'Lardon', 'viande', 'Viande', 1.0, 'unite', 'unité', 'boucherie')]),
        );

        // When
        $contents = $this->repas->listContentsPort()->sections('user-1');

        // Then : Voice ne reçoit que ses types, jamais ceux de Repas
        $this->assertTrue($contents->hasList);
        $this->assertFalse($contents->listSent);
        $this->assertSame(['main-id', 'l1'], array_map(static fn($section): string => $section->id, $contents->sections));
        $this->assertSame([true, false], array_map(static fn($section): bool => $section->isMain(), $contents->sections));
        $this->assertSame('Pain', $contents->sections[0]->lines[0]->name);
        $this->assertSame(2.0, $contents->sections[0]->lines[0]->quantity);
        $this->assertSame('boucherie', $contents->sections[1]->lines[0]->listName);
        $this->assertSame(['user-1'], $this->repas->listsRead);
    }

    public function testWithoutAListInProgressTheContentsSaySoOrThatTheListWasSent(): void
    {
        // When / Then : aucune liste
        $none = $this->repas->listContentsPort()->sections('user-1');
        $this->assertFalse($none->hasList);
        $this->assertFalse($none->listSent);

        // When / Then : la seule liste est partie au drive
        $this->repas->hasSentList();
        $sent = $this->repas->listContentsPort()->sections('user-1');
        $this->assertFalse($sent->hasList);
        $this->assertTrue($sent->listSent);
    }
}
