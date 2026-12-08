<?php

namespace Repas\Tests\Voice\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Repas\Tests\Helper\Alexa\AlexaTestRequest;
use Repas\Voice\Domain\Model\AlexaRequest;
use Repas\Voice\Domain\Model\DialogueOption;
use Repas\Voice\Domain\Model\SpokenAnswerKind;
use Repas\Voice\Domain\Model\SpokenDialogueState;
use Repas\Voice\Domain\Model\SpokenListChoice;
use Repas\Voice\Domain\Model\VoiceReplies;
use Repas\Voice\Domain\Service\SpokenAnswerInterpreter;

/**
 * Comprendre la réponse à « quelle liste ? » (ADR 0029 décision 15) : un rang, un nom de liste, « ma liste », « toutes ». Une lecture ne démarre jamais autre
 * chose : « non » abandonne, « oui » demande laquelle, le reste n'est pas compris.
 */
class SpokenListChoiceInterpretationTest extends TestCase
{
    private SpokenAnswerInterpreter $interpreter;

    protected function setUp(): void
    {
        $this->interpreter = new SpokenAnswerInterpreter();
    }

    /**
     * @return list<DialogueOption> la liste principale, boucherie, marché, puis « toutes les listes »
     */
    private static function options(): array
    {
        return [
            new DialogueOption(SpokenListChoice::MAIN, VoiceReplies::MAIN_LIST),
            new DialogueOption('l-boucherie', 'boucherie'),
            new DialogueOption('l-marche', 'marché'),
            new DialogueOption(SpokenListChoice::ALL, VoiceReplies::ALL_LISTS),
        ];
    }

    private static function state(): SpokenDialogueState
    {
        return SpokenDialogueState::chooseList(self::options());
    }

    /**
     * @return array{SpokenAnswerKind, ?string} le genre de réponse et le slug du choix
     */
    private function interpret(AlexaTestRequest $request): array
    {
        $answer = $this->interpreter->interpret(AlexaRequest::fromDecoded($request->toArray()), self::state());

        return [$answer->kind, $answer->option?->slug];
    }

    /**
     * @return iterable<string, array{AlexaTestRequest, SpokenAnswerKind, ?string}>
     */
    public static function answers(): iterable
    {
        // Un rang, dans l'ordre où Alexa a lu les choix
        yield 'option 1 : la principale' => [AlexaTestRequest::chooseOption('option 1', '1'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::MAIN];
        yield 'option 2 : boucherie' => [AlexaTestRequest::chooseOption('option 2', '2'), SpokenAnswerKind::PICK_OPTION, 'l-boucherie'];
        yield 'le troisième : marché' => [AlexaTestRequest::chooseOption('le troisième', '3'), SpokenAnswerKind::PICK_OPTION, 'l-marche'];
        yield 'option 4 : toutes' => [AlexaTestRequest::chooseOption('option 4', '4'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::ALL];
        yield 'le dernier : toutes' => [AlexaTestRequest::chooseOption('le dernier', 'last'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::ALL];
        yield 'deux dit nu, rangé dans le produit' => [AlexaTestRequest::addItem('deux'), SpokenAnswerKind::PICK_OPTION, 'l-boucherie'];
        yield 'un rang hors choix' => [AlexaTestRequest::chooseOption('cinq', '5'), SpokenAnswerKind::UNCLEAR, null];

        // Un nom de liste, comme Alexa l'entend : produit, rayon, créneau de la liste
        yield 'boucherie, rangé dans le rayon' => [AlexaTestRequest::answerDepartment('boucherie', 'boucherie'), SpokenAnswerKind::PICK_OPTION, 'l-boucherie'];
        yield 'marché, rangé dans le produit' => [AlexaTestRequest::addItem('marché'), SpokenAnswerKind::PICK_OPTION, 'l-marche'];
        yield 'la liste marché' => [AlexaTestRequest::addItem('la liste marché'), SpokenAnswerKind::PICK_OPTION, 'l-marche'];
        yield 'celle du marché' => [AlexaTestRequest::addItem('marché'), SpokenAnswerKind::PICK_OPTION, 'l-marche'];
        yield 'le créneau de la liste' => [AlexaTestRequest::intent('ReadListIntent')->withSlot('list', 'boucherie'), SpokenAnswerKind::PICK_OPTION, 'l-boucherie'];

        // La liste principale, seulement en réponse
        yield 'ma liste' => [AlexaTestRequest::addItem('ma liste'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::MAIN];
        yield 'la principale' => [AlexaTestRequest::addItem('la principale'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::MAIN];
        yield 'la liste principale' => [AlexaTestRequest::addItem('la liste principale'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::MAIN];

        // Toutes
        yield 'toutes' => [AlexaTestRequest::addItem('toutes'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::ALL];
        yield 'toutes les listes' => [AlexaTestRequest::addItem('toutes les listes'), SpokenAnswerKind::PICK_OPTION, SpokenListChoice::ALL];
        yield 'les deux listes ne sont pas un nom' => [AlexaTestRequest::addItem('les deux listes'), SpokenAnswerKind::UNCLEAR, null];

        // Oui, non, le reste
        yield 'non abandonne' => [AlexaTestRequest::no(), SpokenAnswerKind::ABANDON, null];
        yield 'oui demande laquelle' => [AlexaTestRequest::yes(), SpokenAnswerKind::WHICH_ONE, null];
        yield 'un nom inconnu n\'est pas compris' => [AlexaTestRequest::addItem('poissonnerie'), SpokenAnswerKind::UNCLEAR, null];
        yield 'une demande de repas n\'est pas une réponse' => [AlexaTestRequest::addMeal('hachis parmentier'), SpokenAnswerKind::UNCLEAR, null];
        yield 'un retrait n\'est pas une réponse' => [AlexaTestRequest::removeItem('du pain'), SpokenAnswerKind::UNCLEAR, null];
        yield 'rien dit' => [AlexaTestRequest::addItem(null), SpokenAnswerKind::UNCLEAR, null];
    }

    #[DataProvider('answers')]
    public function testTheAnswerToWhichListIsUnderstoodFromTheState(AlexaTestRequest $request, SpokenAnswerKind $kind, ?string $slug): void
    {
        // When
        [$answerKind, $answerSlug] = $this->interpret($request);

        // Then
        $this->assertSame($kind, $answerKind);
        $this->assertSame($slug, $answerSlug);
    }

    public function testHelpAndListChoicesRepeatTheQuestion(): void
    {
        // Then : ni l'un ni l'autre ne bouge l'état ni ne compte comme une réponse incomprise
        $this->assertSame(SpokenAnswerKind::REPEAT, $this->interpret(AlexaTestRequest::listChoices())[0]);
        $this->assertSame(SpokenAnswerKind::REPEAT, $this->interpret(AlexaTestRequest::intent('AMAZON.HelpIntent'))[0]);
    }

    public function testTwoTextsThatNameTwoDifferentListsAreNotUnderstood(): void
    {
        // Given : le produit dit « boucherie » et le créneau de la liste « marché »
        $request = AlexaTestRequest::addItem('boucherie')->withSlot('list', 'marché');

        // Then : le doute n'est pas tranché au hasard
        $this->assertSame(SpokenAnswerKind::UNCLEAR, $this->interpret($request)[0]);
    }

    public function testAListNamedInARequestNeverTakesTheMainListFromABarePhrase(): void
    {
        // Given
        $options = self::options();

        // Then : « lis ma liste » (une demande) ne désigne pas la principale ; « ma liste » dit en réponse, si
        $this->assertNull($this->interpreter->listNamed(['ma liste'], $options));
        $this->assertSame(SpokenListChoice::MAIN, $this->interpreter->listNamed(['ma liste'], $options, bareMeansMain: true)?->slug);
        $this->assertSame('l-boucherie', $this->interpreter->listNamed(['lis la liste boucherie'], $options)?->slug);
        $this->assertSame('l-boucherie', $this->interpreter->listNamed(['la liste de boucherie'], $options)?->slug);
        $this->assertNull($this->interpreter->listNamed([], $options));
    }
}
