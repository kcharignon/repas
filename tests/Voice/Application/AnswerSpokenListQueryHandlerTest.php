<?php

namespace Repas\Tests\Voice\Application;

use PHPUnit\Framework\TestCase;
use Repas\Repas\Domain\Model\ActiveListLine;
use Repas\Repas\Domain\Model\ActiveListSection;
use Repas\Tests\Helper\Alexa\AlexaTestRequest;
use Repas\Tests\Helper\RepasForVoice;
use Repas\Voice\Application\Query\AnswerSpokenList\AnswerSpokenListQuery;
use Repas\Voice\Application\Query\AnswerSpokenList\AnswerSpokenListQueryHandler;
use Repas\Voice\Domain\Model\AlexaRequest;
use Repas\Voice\Domain\Model\DialogueOption;
use Repas\Voice\Domain\Model\SpokenDialogueState;
use Repas\Voice\Domain\Model\SpokenListChoice;
use Repas\Voice\Domain\Model\VoiceReplies;
use Repas\Voice\Domain\Service\SpokenAnswerInterpreter;
use Repas\Voice\Domain\Service\SpokenListReader;

/**
 * La réponse à « quelle liste ? » (ADR 0029 décision 15) : le handler comprend la réponse d'après l'état, lit la liste choisie (ou toutes) et ferme la
 * séance ; « non » abandonne, une réponse incomprise redemande puis abandonne. Rien n'est écrit, et les listes ne sont lues qu'une fois la réponse comprise.
 */
class AnswerSpokenListQueryHandlerTest extends TestCase
{
    private RepasForVoice $repas;

    protected function setUp(): void
    {
        $this->repas = new RepasForVoice();
        $this->repas->listSections(
            new ActiveListSection('main-id', null, [self::line('Pain', 1.0)]),
            new ActiveListSection('l1', 'boucherie', [self::line('Lardon', 2.0, 'boucherie')]),
        );
    }

    private function handler(): AnswerSpokenListQueryHandler
    {
        $interpreter = new SpokenAnswerInterpreter();

        return new AnswerSpokenListQueryHandler($this->repas->listContentsPort(), $interpreter, new SpokenListReader($interpreter));
    }

    private static function line(string $name, float $quantity, ?string $listName = null): ActiveListLine
    {
        return new ActiveListLine(strtolower($name), $name, 'divers', 'Divers', $quantity, 'unite', 'unité', $listName);
    }

    private static function state(): SpokenDialogueState
    {
        return SpokenDialogueState::chooseList([
            new DialogueOption(SpokenListChoice::MAIN, VoiceReplies::MAIN_LIST),
            new DialogueOption('l1', 'boucherie'),
            new DialogueOption(SpokenListChoice::ALL, VoiceReplies::ALL_LISTS),
        ]);
    }

    private function answer(AlexaTestRequest $request, ?SpokenDialogueState $state = null): \Repas\Voice\Application\Query\ReadSpokenList\SpokenListReadDTO
    {
        return ($this->handler())(new AnswerSpokenListQuery('user-1', AlexaRequest::fromDecoded($request->toArray()), $state ?? self::state()));
    }

    public function testTheListChosenByItsRankIsReadAndTheSessionCloses(): void
    {
        // When : « option 2 »
        $dto = $this->answer(AlexaTestRequest::chooseOption('option 2', '2'));

        // Then
        $this->assertSame('Dans la liste boucherie : 2 lardons.', $dto->speech);
        $this->assertFalse($dto->keepSessionOpen);
        $this->assertNull($dto->nextState);
        $this->assertSame(['user-1'], $this->repas->listsRead);
    }

    public function testTheListChosenByItsNameIsRead(): void
    {
        // When : « la liste boucherie »
        $dto = $this->answer(AlexaTestRequest::addItem('la liste boucherie'));

        // Then
        $this->assertSame('Dans la liste boucherie : 2 lardons.', $dto->speech);
    }

    public function testAllTheListsAreReadOneAfterTheOther(): void
    {
        // When : « toutes »
        $dto = $this->answer(AlexaTestRequest::addItem('toutes les listes'));

        // Then
        $this->assertSame('Dans ta liste : pain. Dans la liste boucherie : 2 lardons.', $dto->speech);
        $this->assertFalse($dto->keepSessionOpen);
    }

    public function testNoAbandonsWithoutReadingAnything(): void
    {
        // When
        $dto = $this->answer(AlexaTestRequest::no());

        // Then
        $this->assertSame(VoiceReplies::DECLINED_LIST, $dto->speech);
        $this->assertFalse($dto->keepSessionOpen);
        $this->assertSame([], $this->repas->listsRead, 'rien n\'est lu pour un « non »');
    }

    public function testYesAsksWhichOneAndCountsAsAMiss(): void
    {
        // When
        $dto = $this->answer(AlexaTestRequest::yes());

        // Then
        $this->assertSame('Laquelle ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes.', $dto->speech);
        $this->assertTrue($dto->keepSessionOpen);
        $this->assertSame(1, $dto->nextState?->misses);
        $this->assertSame([], $this->repas->listsRead);
    }

    public function testAnUnknownNameAsksAgainThenGivesUpAtTheSecondMiss(): void
    {
        // When : « poissonnerie », deux fois de suite
        $first = $this->answer(AlexaTestRequest::addItem('poissonnerie'));
        $second = $this->answer(AlexaTestRequest::addItem('poissonnerie'), $first->nextState);

        // Then
        $this->assertStringStartsWith(VoiceReplies::NOT_UNDERSTOOD, $first->speech);
        $this->assertTrue($first->keepSessionOpen);
        $this->assertSame(VoiceReplies::GIVE_UP, $second->speech);
        $this->assertFalse($second->keepSessionOpen);
        $this->assertNull($second->nextState);
    }

    public function testTheHelpRepeatsTheQuestionWithoutCountingAMiss(): void
    {
        // When
        $dto = $this->answer(AlexaTestRequest::listChoices());

        // Then
        $this->assertSame(VoiceReplies::question(self::state()), $dto->speech);
        $this->assertSame(0, $dto->nextState?->misses);
        $this->assertSame([], $this->repas->listsRead);
    }

    public function testAListThatWasSentBetweenTheQuestionAndTheAnswerIsSaidGone(): void
    {
        // Given : seule la liste principale est encore en cours
        $this->repas->listSections(new ActiveListSection('main-id', null, [self::line('Pain', 1.0)]));

        // When : « option 2 » (boucherie)
        $dto = $this->answer(AlexaTestRequest::chooseOption('option 2', '2'));

        // Then
        $this->assertSame(VoiceReplies::LIST_GONE, $dto->speech);
        $this->assertSame([], $this->repas->bus->dispatched());
    }

    public function testANewRequestSaidInTheMiddleIsNotDoneNorWritten(): void
    {
        // When : « ajoute un repas hachis parmentier » au milieu de la question
        $dto = $this->answer(AlexaTestRequest::addMeal('hachis parmentier'));

        // Then : pas comprise, on redemande, rien n'est écrit
        $this->assertStringStartsWith(VoiceReplies::NOT_UNDERSTOOD, $dto->speech);
        $this->assertSame([], $this->repas->bus->dispatched());
    }
}
