<?php

namespace Repas\Tests\Voice\Domain;

use PHPUnit\Framework\TestCase;
use Repas\Voice\Domain\Model\DialogueOption;
use Repas\Voice\Domain\Model\DialogueStep;
use Repas\Voice\Domain\Model\ListLine;
use Repas\Voice\Domain\Model\SpokenDialogueState;
use Repas\Voice\Domain\Model\SpokenListChoice;
use Repas\Voice\Domain\Model\SpokenListContents;
use Repas\Voice\Domain\Model\SpokenListSection;
use Repas\Voice\Domain\Model\VoiceReplies;
use Repas\Voice\Domain\Service\SpokenAnswerInterpreter;
use Repas\Voice\Domain\Service\SpokenListReader;

/**
 * Lire la liste à voix haute (ADR 0029 décision 15) : une liste en cours, on la lit ; plusieurs, on demande laquelle (ou toutes) ; aucune, on le dit.
 */
class SpokenListReaderTest extends TestCase
{
    private SpokenListReader $reader;

    protected function setUp(): void
    {
        $this->reader = new SpokenListReader(new SpokenAnswerInterpreter());
    }

    private static function line(string $name, float $quantity = 1.0, string $unitSlug = 'unite', string $unitName = 'unité'): ListLine
    {
        return new ListLine($name, 'divers', $quantity, $unitSlug, $unitName);
    }

    /**
     * @param list<ListLine> $lines
     */
    private static function main(array $lines): SpokenListSection
    {
        return new SpokenListSection('main-id', null, $lines);
    }

    /**
     * @param list<ListLine> $lines
     */
    private static function typed(string $id, string $name, array $lines): SpokenListSection
    {
        return new SpokenListSection($id, $name, $lines);
    }

    public function testWithoutAnyListInProgressItIsSaidAndNothingIsAsked(): void
    {
        // When
        $read = $this->reader->start(SpokenListContents::noList(), null, sessionIsOpen: false);

        // Then
        $this->assertSame(VoiceReplies::NO_LIST, $read->speech);
        $this->assertFalse($read->keepSessionOpen);
        $this->assertNull($read->nextState);
    }

    public function testWhenTheOnlyListWasSentToTheDriveItIsSaidApart(): void
    {
        // When
        $read = $this->reader->start(SpokenListContents::sentList(), null, sessionIsOpen: true);

        // Then : la séance déjà ouverte reste ouverte, sans question
        $this->assertSame(VoiceReplies::LIST_SENT, $read->speech);
        $this->assertTrue($read->keepSessionOpen);
        $this->assertNull($read->nextState);
        $this->assertNull($read->reprompt);
    }

    public function testASingleListInProgressIsReadWithoutAskingWhichOne(): void
    {
        // Given : un compte sans type de liste
        $contents = SpokenListContents::of([self::main([self::line('pain'), self::line('tomate', 3.0), self::line('pâtes', 2.0, 'paquet', 'paquet')])]);

        // When
        $read = $this->reader->start($contents, null, sessionIsOpen: false);

        // Then
        $this->assertSame('Dans ta liste : pain, 3 tomates et 2 paquets de pâtes.', $read->speech);
        $this->assertFalse($read->keepSessionOpen);
        $this->assertNull($read->nextState);
    }

    public function testASingleTypedListIsReadUnderItsName(): void
    {
        // Given : la seule liste en cours est celle d'un type (la principale est partie au drive ou n'existe pas)
        $contents = SpokenListContents::of([self::typed('l1', 'boucherie', [self::line('lardon', 2.0, 'paquet', 'paquet')])]);

        // When
        $read = $this->reader->start($contents, null, sessionIsOpen: false);

        // Then
        $this->assertSame('Dans la liste boucherie : 2 paquets de lardon.', $read->speech);
    }

    public function testSeveralListsAskWhichOneWithNumberedChoicesAndAllAtTheEnd(): void
    {
        // Given
        $contents = SpokenListContents::of([self::main([self::line('pain')]), self::typed('l1', 'boucherie', [self::line('lardon')])]);

        // When
        $read = $this->reader->start($contents, null, sessionIsOpen: false);

        // Then : la question garde la séance ouverte et se répète après un silence
        $this->assertSame('Quelle liste ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes.', $read->speech);
        $this->assertTrue($read->keepSessionOpen);
        $this->assertSame($read->speech, $read->reprompt);
        $this->assertNotNull($read->nextState);
        $this->assertSame(DialogueStep::LIST, $read->nextState->step);
        $this->assertSame([SpokenListChoice::MAIN, 'l1', SpokenListChoice::ALL], array_map(static fn(DialogueOption $option): string => $option->slug, $read->nextState->options));
    }

    public function testTheListNamedInTheRequestIsReadWithoutAsking(): void
    {
        // Given
        $contents = SpokenListContents::of([self::main([self::line('pain')]), self::typed('l1', 'boucherie', [self::line('lardon')])]);

        // When : « lis la liste boucherie »
        $read = $this->reader->start($contents, 'boucherie', sessionIsOpen: false);

        // Then
        $this->assertSame('Dans la liste boucherie : lardon.', $read->speech);
        $this->assertFalse($read->keepSessionOpen);
        $this->assertNull($read->nextState);
    }

    public function testAListNamedThatIsNotOneOfTheListsStillAsksWhich(): void
    {
        // Given
        $contents = SpokenListContents::of([self::main([self::line('pain')]), self::typed('l1', 'boucherie', [self::line('lardon')])]);

        // When : « lis la liste poissonnerie »
        $read = $this->reader->start($contents, 'poissonnerie', sessionIsOpen: false);

        // Then
        $this->assertSame(DialogueStep::LIST, $read->nextState?->step);
        $this->assertStringStartsWith('Quelle liste ?', $read->speech);
    }

    public function testASaidListPhraseThatIsBareMeansNothingAndStillAsksWhich(): void
    {
        // Given : « lis-moi ma liste » avec deux listes : Amazon peut remplir le créneau avec « ma liste »
        $contents = SpokenListContents::of([self::main([self::line('pain')]), self::typed('l1', 'boucherie', [self::line('lardon')])]);

        // When
        $read = $this->reader->start($contents, 'ma liste', sessionIsOpen: false);

        // Then : « ma liste » seul ne dit pas laquelle quand on le DEMANDE (ce n'est la principale que comme réponse à la question)
        $this->assertSame(DialogueStep::LIST, $read->nextState?->step);
    }

    public function testAllTheListsReadOneSentenceEachAndSkipTheEmptyOnes(): void
    {
        // Given
        $contents = SpokenListContents::of([
            self::main([self::line('pain')]),
            self::typed('l1', 'boucherie', [self::line('lardon', 2.0)]),
            self::typed('l2', 'marché', []),
        ]);

        // When
        $read = $this->reader->read($contents, new DialogueOption(SpokenListChoice::ALL, VoiceReplies::ALL_LISTS), sessionIsOpen: false);

        // Then
        $this->assertSame('Dans ta liste : pain. Dans la liste boucherie : 2 lardons.', $read->speech);
    }

    public function testReadingTheMainListNeverReadsTheOthers(): void
    {
        // Given
        $contents = SpokenListContents::of([self::main([self::line('pain')]), self::typed('l1', 'boucherie', [self::line('lardon')])]);

        // When
        $read = $this->reader->read($contents, new DialogueOption(SpokenListChoice::MAIN, VoiceReplies::MAIN_LIST), sessionIsOpen: false);

        // Then
        $this->assertSame('Dans ta liste : pain.', $read->speech);
    }

    public function testAListThatIsNoLongerInProgressIsSaidGoneAndNothingElseIsRead(): void
    {
        // Given : la liste choisie a été envoyée entre la question et la réponse ; l'état n'est jamais cru
        $contents = SpokenListContents::of([self::main([self::line('pain')])]);

        // When
        $read = $this->reader->read($contents, new DialogueOption('une-autre-liste', 'boucherie'), sessionIsOpen: false);

        // Then
        $this->assertSame(VoiceReplies::LIST_GONE, $read->speech);
    }

    public function testAListWithNothingToBuySaysSo(): void
    {
        // Given : tout est coché
        $contents = SpokenListContents::of([self::main([])]);

        // When
        $read = $this->reader->start($contents, null, sessionIsOpen: false);

        // Then
        $this->assertSame("Il n'y a rien à acheter dans ta liste.", $read->speech);
    }

    public function testAllTheListsWithNothingToBuySaysSoOnceForAllOfThem(): void
    {
        // Given
        $contents = SpokenListContents::of([self::main([]), self::typed('l1', 'boucherie', [])]);

        // When
        $read = $this->reader->read($contents, new DialogueOption(SpokenListChoice::ALL, VoiceReplies::ALL_LISTS), sessionIsOpen: false);

        // Then
        $this->assertSame("Il n'y a rien à acheter dans tes listes.", $read->speech);
    }

    public function testASessionAlreadyOpenStaysOpenAfterTheReading(): void
    {
        // Given
        $contents = SpokenListContents::of([self::main([self::line('pain')])]);

        // When
        $read = $this->reader->start($contents, null, sessionIsOpen: true);

        // Then : jamais de relance, mais la séance reste ouverte
        $this->assertTrue($read->keepSessionOpen);
        $this->assertNull($read->reprompt);
    }

    public function testAMissedAnswerAsksAgainThenGivesUpAtTheSecond(): void
    {
        // Given
        $state = SpokenDialogueState::chooseList([new DialogueOption(SpokenListChoice::MAIN, VoiceReplies::MAIN_LIST), new DialogueOption('l1', 'boucherie')]);

        // When
        $first = $this->reader->missed($state, VoiceReplies::notUnderstood($state));
        $second = $this->reader->missed($first->nextState ?? $state, VoiceReplies::notUnderstood($state));

        // Then
        $this->assertTrue($first->keepSessionOpen);
        $this->assertSame(1, $first->nextState?->misses);
        $this->assertSame(VoiceReplies::GIVE_UP, $second->speech);
        $this->assertFalse($second->keepSessionOpen);
        $this->assertNull($second->nextState);
    }

    public function testRepeatingTheQuestionKeepsTheStateAndDoesNotCountAsAMiss(): void
    {
        // Given
        $state = SpokenDialogueState::chooseList([new DialogueOption(SpokenListChoice::MAIN, VoiceReplies::MAIN_LIST), new DialogueOption('l1', 'boucherie')]);

        // When
        $read = $this->reader->repeat($state);

        // Then
        $this->assertSame(VoiceReplies::question($state), $read->speech);
        $this->assertSame(0, $read->nextState?->misses);
    }

    public function testALongListIsReadUpToThirtyProductsThenCounted(): void
    {
        // Given : 33 produits
        $lines = [];
        for ($i = 1; $i <= 33; ++$i) {
            $lines[] = self::line('produit ' . $i);
        }

        // When
        $read = $this->reader->start(SpokenListContents::of([self::main($lines)]), null, sessionIsOpen: false);

        // Then
        $this->assertStringContainsString('produit 30.', $read->speech);
        $this->assertStringNotContainsString('produit 31', $read->speech);
        $this->assertStringEndsWith('Et 3 autres.', $read->speech);
    }

    public function testTheCapIsSharedBetweenTheListsRead(): void
    {
        // Given : 20 produits dans chacune de deux listes
        $make = static function (string $prefix): array {
            $lines = [];
            for ($i = 1; $i <= 20; ++$i) {
                $lines[] = self::line($prefix . $i);
            }

            return $lines;
        };
        $contents = SpokenListContents::of([self::main($make('a')), self::typed('l1', 'boucherie', $make('b'))]);

        // When
        $read = $this->reader->read($contents, new DialogueOption(SpokenListChoice::ALL, VoiceReplies::ALL_LISTS), sessionIsOpen: false);

        // Then : 20 de la principale, 10 de la boucherie, et « Et 10 autres. »
        $this->assertStringContainsString('b10.', $read->speech);
        $this->assertStringNotContainsString('b11', $read->speech);
        $this->assertStringEndsWith('Et 10 autres.', $read->speech);
    }
}
