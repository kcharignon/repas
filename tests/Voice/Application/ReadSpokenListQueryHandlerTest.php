<?php

namespace Repas\Tests\Voice\Application;

use PHPUnit\Framework\TestCase;
use Repas\Repas\Domain\Model\ActiveListLine;
use Repas\Repas\Domain\Model\ActiveListSection;
use Repas\Tests\Helper\RepasForVoice;
use Repas\Voice\Application\Query\ReadSpokenList\ReadSpokenListQuery;
use Repas\Voice\Application\Query\ReadSpokenList\ReadSpokenListQueryHandler;
use Repas\Voice\Domain\Model\DialogueStep;
use Repas\Voice\Domain\Model\VoiceReplies;
use Repas\Voice\Domain\Service\SpokenAnswerInterpreter;
use Repas\Voice\Domain\Service\SpokenListReader;

/**
 * « Lis-moi ma liste » (ADR 0029 décision 15) : le handler lit les listes en cours par le port de lecture (le vrai adapter et le vrai Open Host Service de
 * `Repas` sur leurs Loaders en mémoire, aucune base) et rend la réponse parlée, sans rien écrire.
 */
class ReadSpokenListQueryHandlerTest extends TestCase
{
    private RepasForVoice $repas;

    protected function setUp(): void
    {
        $this->repas = new RepasForVoice();
    }

    private function handler(): ReadSpokenListQueryHandler
    {
        return new ReadSpokenListQueryHandler($this->repas->listContentsPort(), new SpokenListReader(new SpokenAnswerInterpreter()));
    }

    private static function line(string $name, float $quantity, ?string $listName = null): ActiveListLine
    {
        return new ActiveListLine(strtolower($name), $name, 'divers', 'Divers', $quantity, 'unite', 'unité', $listName);
    }

    public function testTheOnlyListInProgressIsReadWithTheUserOfTheToken(): void
    {
        // Given
        $this->repas->listSections(new ActiveListSection('main-id', null, [self::line('Pain', 1.0), self::line('Tomate', 3.0)]));

        // When
        $dto = ($this->handler())(new ReadSpokenListQuery('user-1', null, sessionIsOpen: false));

        // Then
        $this->assertSame(['user-1'], $this->repas->listsRead);
        $this->assertSame('Dans ta liste : pain et 3 tomates.', $dto->speech);
        $this->assertFalse($dto->keepSessionOpen);
        $this->assertNull($dto->nextState);
    }

    public function testSeveralListsInProgressAskWhichOneAndCarryTheStateToTheNextTurn(): void
    {
        // Given
        $this->repas->listSections(
            new ActiveListSection('main-id', null, [self::line('Pain', 1.0)]),
            new ActiveListSection('l1', 'boucherie', [self::line('Lardon', 2.0, 'boucherie')]),
        );

        // When
        $dto = ($this->handler())(new ReadSpokenListQuery('user-1', null, sessionIsOpen: false));

        // Then
        $this->assertSame('Quelle liste ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes.', $dto->speech);
        $this->assertTrue($dto->keepSessionOpen);
        $this->assertSame($dto->speech, $dto->reprompt);
        $this->assertSame(DialogueStep::LIST, $dto->nextState?->step);
    }

    public function testTheListNamedInTheRequestIsReadWithoutAsking(): void
    {
        // Given
        $this->repas->listSections(
            new ActiveListSection('main-id', null, [self::line('Pain', 1.0)]),
            new ActiveListSection('l1', 'boucherie', [self::line('Lardon', 2.0, 'boucherie')]),
        );

        // When
        $dto = ($this->handler())(new ReadSpokenListQuery('user-1', 'boucherie', sessionIsOpen: false));

        // Then
        $this->assertSame('Dans la liste boucherie : 2 lardons.', $dto->speech);
        $this->assertNull($dto->nextState);
    }

    public function testWithoutAListInProgressItIsSaidAndNothingIsCreated(): void
    {
        // When
        $dto = ($this->handler())(new ReadSpokenListQuery('user-1', null, sessionIsOpen: false));

        // Then
        $this->assertSame(VoiceReplies::NO_LIST, $dto->speech);
        $this->assertSame([], $this->repas->bus->dispatched(), 'une lecture n\'écrit rien');
    }

    public function testWithTheListSentToTheDriveItIsSaidApart(): void
    {
        // Given
        $this->repas->hasSentList();

        // When
        $dto = ($this->handler())(new ReadSpokenListQuery('user-1', null, sessionIsOpen: false));

        // Then
        $this->assertSame(VoiceReplies::LIST_SENT, $dto->speech);
    }
}
