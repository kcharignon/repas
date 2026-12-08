<?php

namespace Repas\Tests\Voice\Domain;


use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Repas\Voice\Domain\Model\AddedLine;
use Repas\Voice\Domain\Model\DialogueOption;
use Repas\Voice\Domain\Model\ListLine;
use Repas\Voice\Domain\Model\ParentLine;
use Repas\Voice\Domain\Model\RemovedLine;
use Repas\Voice\Domain\Model\SpokenDialogueState;
use Repas\Voice\Domain\Model\SpokenListSection;
use Repas\Voice\Domain\Exception\SpokenMealFailure;
use Repas\Voice\Domain\Model\VoiceReplies;

/**
 * Le catalogue de ce qu'Alexa dit (VOX-204, VOX-303, skill `repas-po`, `docs/drive/principes-produit.md`) : la voix du produit. Un proche doit
 * pouvoir dire chaque phrase à voix haute : tutoiement, une à deux phrases, 15 mots au plus par phrase, aucun jargon, aucun
 * avertissement, aucun point d'exclamation.
 */
class VoiceRepliesTest extends TestCase
{
    /** Mots qu'un proche ne dit pas (glossaire) ; « ingrédient » n'est permis que dans « tes ingrédients ». */
    private const array JARGON = [
        'slug', 'api', 'json', 'webhook', 'skill', 'token', 'jeton', 'erreur', 'exception', 'serveur', 'requête', 'liaison', 'authentification',
        'identifiant', 'session', 'système', 'base de données', 'code', 'plan', 'agent', 'passage', 'fallback', 'intent', 'intention',
    ];

    /**
     * Les exceptions à « deux phrases » (ADR 0029 décision 11) : la question de l'unité (exemples, puis « Dis lesquelles pour les entendre ») et « je le
     * crée ? ou c'est une recette ? ». Trois phrases, chacune de 15 mots au plus ; pas une de plus. Les questions À CHOIX (« Option 1, A. Option 2, un
     * nouveau produit. ») sont construites par `VoiceReplies::choose()` : une phrase par choix, elles ont leur propre test
     * (`testAQuestionWithSeveralChoicesNumbersEachOfThemInItsOwnShortSentence`). La réponse à « lesquels ? » a le sien aussi
     * (`testTheAnswerToWhichOnesEnumeratesTheWholeCatalogueInTwoSentences`).
     */
    private const array THREE_SENTENCES = ['ASK_UNIT', 'ASK_CREATE_OR_MEAL'];

    public function testEveryReplyOfTheCatalogueIsAtMostTwoShortSentences(): void
    {
        foreach ($this->catalogue() as $name => $text) {
            // When
            $sentences = $this->sentences($text);

            // Then
            $limit = in_array($name, self::THREE_SENTENCES, true) ? 3 : 2;
            $this->assertLessThanOrEqual($limit, count($sentences), "$name : « $text » fait plus de $limit phrases");
            foreach ($sentences as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), "$name : « $sentence » fait plus de 15 mots");
            }
        }
    }

    public function testNoReplyEverAsksForMoreAfterAnAnswer(): void
    {
        foreach ($this->catalogue() as $name => $text) {
            $this->assertStringNotContainsStringIgnoringCase('autre chose', $text, "$name : pas de relance, jamais");
        }
    }

    public function testNoReplyUsesJargonOrAWarningTone(): void
    {
        foreach ($this->catalogue() as $name => $text) {
            $lower = mb_strtolower($text);

            // « ingrédient » : seulement dans « tes ingrédients »
            $withoutAllowedWord = str_replace('tes ingrédients', '', $lower);
            $this->assertStringNotContainsString('ingrédient', $withoutAllowedWord, "$name : « $text »");

            foreach (self::JARGON as $word) {
                $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])' . preg_quote($word, '/') . '(?![\p{L}])/u', $lower, "$name : « $text » dit « $word »");
            }
            $this->assertStringNotContainsString('!', $text, "$name : pas de point d'exclamation");
            $this->assertDoesNotMatchRegularExpression('/\p{Lu}{2,}/u', $text, "$name : pas de majuscules criées");
        }
    }

    public function testEveryReplyAddressesTheUserAsATutoyedFriend(): void
    {
        foreach ($this->catalogue() as $name => $text) {
            $lower = mb_strtolower($text);

            // Ni « vous », « votre », « vos », ni impératif en « -ez »
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(vous|votre|vos)(?![\p{L}])/u', $lower, "$name : « $text »");
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])\p{L}+ez(?![\p{L}])/u', $lower, "$name : « $text » a un impératif en -ez");
        }
    }

    public function testTheSpokenAnswersAreTheOnesTheTicketGives(): void
    {
        $this->assertSame("C'est noté : tomate.", VoiceReplies::added('tomate', 'fruits et légumes', true, false, false));
        $this->assertSame("J'ai mis tomate, fruits et légumes.", VoiceReplies::added('tomate', 'fruits et légumes', false, false, false));
        $this->assertSame("J'ai commencé une nouvelle liste avec pain.", VoiceReplies::added('pain', 'boulangerie', true, true, false));
        $this->assertSame("J'ai commencé une nouvelle liste avec pain. Ta liste précédente est partie au drive.", VoiceReplies::added('pain', 'boulangerie', true, true, true));
        $this->assertSame("J'ai commencé une nouvelle liste avec tomate, fruits et légumes.", VoiceReplies::added('tomate', 'fruits et légumes', false, true, false));
        $this->assertSame('Que veux-tu ajouter ?', $this->said('LAUNCH'));
        $this->assertSame('À bientôt.', $this->said('GOODBYE'));
        $this->assertSame('Dis par exemple : ajoute du pain.', $this->said('FALLBACK'));
        $this->assertSame("Ouvre l'application Alexa pour lier ton compte Repas.", $this->said('LINK_ACCOUNT'));
        $this->assertSame('Un instant, réessaie dans une minute.', $this->said('SLOW_DOWN'));
    }

    public function testTheSpokenAnswersOfTheDialogueOfAnUnknownProductAreTheOnesTheOwnerGives(): void
    {
        $this->assertSame('Dans quel rayon ? Dis lesquels pour les entendre.', $this->said('ASK_DEPARTMENT'));
        $this->assertSame('Quelle unité ? Par exemple pièce, kilo ou litre. Dis lesquelles pour les entendre.', $this->said('ASK_UNIT'));
        $this->assertSame("D'accord, je ne crée rien.", $this->said('DECLINED'));
        $this->assertSame("C'est noté : persil. Je m'en souviendrai.", VoiceReplies::remembered('persil', false, false));
        // Chaque choix est numéroté, de sorte qu'on répond « option 2 » sans répéter un nom qu'Amazon comprend mal (essai réel du 2026-11-26)
        $this->assertSame('Je ne connais pas ciboulette. Option 1, persil. Option 2, basilic. Option 3, coriandre. Option 4, un nouveau produit.', VoiceReplies::unknown('ciboulette', ['persil', 'basilic', 'coriandre']));
        $this->assertSame('Je ne connais pas ciboulette. Option 1, persil. Option 2, basilic. Option 3, un nouveau produit.', VoiceReplies::unknown('ciboulette', ['persil', 'basilic']));
        $this->assertSame('Je ne connais pas ciboulette. Option 1, persil. Option 2, un nouveau produit.', VoiceReplies::unknown('ciboulette', ['persil']));
        $this->assertSame('Je ne connais pas head and shoulders. Option 1, head et shoulders. Option 2, un nouveau produit. Option 3, une recette.', VoiceReplies::unknown('head and shoulders', ['Head & Shoulders'], true));
        $this->assertSame('Je ne connais pas ciboulette. Je le crée ?', VoiceReplies::unknown('ciboulette', []));
    }

    public function testAQuestionWithSeveralChoicesNumbersEachOfThemInItsOwnShortSentence(): void
    {
        // Given : le pire cas, trois propositions de trois mots, puis les deux issues
        $names = ['tomates cerises pelées', 'crème fraîche épaisse', 'pâte feuilletée maison'];

        // When
        $question = VoiceReplies::unknown('ciboulette fraîche', $names, true);

        // Then : une phrase pour dire ce qui n'est pas connu, une par choix, dans l'ordre où l'interpréteur les lit
        $this->assertSame(
            'Je ne connais pas ciboulette fraîche. Option 1, tomates cerises pelées. Option 2, crème fraîche épaisse. Option 3, pâte feuilletée maison. Option 4, un nouveau produit. Option 5, une recette.',
            $question,
        );
        $this->assertCount(6, $this->sentences($question));
        foreach ($this->sentences($question) as $sentence) {
            $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
        }
    }

    public function testTheNumberedIssuesAreTheOnesTheInterpreterReads(): void
    {
        // Given : chaque état de choix, avec et sans l'autre recherche déjà essayée
        $options = [new DialogueOption('a', 'persil'), new DialogueOption('b', 'basilic')];
        $states = [
            'produit' => SpokenDialogueState::choose('gratin', $options, 'gratin'),
            'produit, recette déjà cherchée' => SpokenDialogueState::choose('gratin', $options, 'gratin', otherSideTried: true),
            'recette' => SpokenDialogueState::chooseRecipe('gratin', $options, 'gratin'),
            'recette, produit déjà cherché' => SpokenDialogueState::chooseRecipe('gratin', $options, 'gratin', null, true),
            'repas à retirer' => SpokenDialogueState::chooseMealToRemove('gratin', $options),
            'produit à retirer' => SpokenDialogueState::proposeToRemove('du gratin', $options, 'gratin'),
        ];

        foreach ($states as $label => $state) {
            // When
            $question = VoiceReplies::question($state);

            // Then : autant de « Option N » que de propositions et d'issues, ni plus ni moins
            $this->assertSame(count($state->options) + count($state->exits()), substr_count($question, 'Option '), "$label : « $question »");
        }
    }

    public function testTheAnswerToWhichOnesEnumeratesTheWholeCatalogueInTwoSentences(): void
    {
        // Given : les 21 rayons et 25 unités du catalogue (noms réels, avec un « & »), plus longs que 15 mots
        $departments = array_map(static fn(int $i): string => 'Rayon ' . $i . ' & cie', range(1, 21));
        $units = array_map(static fn(int $i): string => 'unité ' . $i, range(1, 25));
        $base = SpokenDialogueState::choose('de la ciboulette', [], 'ciboulette')->askingDepartment();
        $unitState = $base->withDepartment(new DialogueOption('d', 'boucherie'));

        // When
        $rayons = VoiceReplies::choices($base, $departments);
        $unites = VoiceReplies::choices($unitState, $units);

        // Then : deux phrases ; l'énumération, seule exemptée de « 15 mots au plus » (on écoute la liste pour choisir), puis « Lequel ? » / « Laquelle ? »
        foreach ([[$rayons, 'Les rayons : ', 'Lequel ?', 21], [$unites, 'Les unités : ', 'Laquelle ?', 25]] as [$reply, $start, $end, $count]) {
            $this->assertNotNull($reply);
            $sentences = $this->sentences($reply);
            $this->assertCount(2, $sentences, $reply);
            $this->assertStringStartsWith($start, $sentences[0]);
            $this->assertSame($end, $sentences[1]);
            $this->assertCount($count, explode(', ', substr($sentences[0], strlen($start), -1)), 'tous les noms, séparés par des virgules');
            $this->assertStringNotContainsString('&', $reply);
            $this->assertStringNotContainsString('%', $reply);
        }
        $this->assertStringContainsString('rayon 1 et cie', $rayons);
        $this->assertSame('Les rayons : fruit et légume, fromage. Lequel ?', VoiceReplies::choices($base, ['Fruit & légume', 'fromage']));
        $this->assertSame('Les unités : pièce, kilo. Laquelle ?', VoiceReplies::choices($unitState, ['pièce', 'kilo']));
    }

    public function testThereIsNothingToEnumerateForTheOtherStepsOrAnEmptyCatalogue(): void
    {
        $choose = SpokenDialogueState::choose('de la ciboulette', [new DialogueOption('p', 'persil')], 'ciboulette');
        $department = $choose->askingDepartment();

        $this->assertNull(VoiceReplies::choices($choose, ['persil']));
        $this->assertNull(VoiceReplies::choices($department->withDepartment(new DialogueOption('d', 'boucherie'))->withUnit(new DialogueOption('u', 'kilo')), ['kilo']));
        $this->assertNull(VoiceReplies::choices($department, []));
        $this->assertNull(VoiceReplies::choices($department, [' ', "\n"]));
    }

    public function testTheQuestionToTellIngredientsApartCitesTheDepartmentAndTheNameWhenTheyDiffer(): void
    {
        $same = [new DialogueOption('a', 'Tomate', 'fruit-et-legume', 'Fruit & légume'), new DialogueOption('b', 'Tomate', 'surgele', 'Surgelé')];
        $three = [...$same, new DialogueOption('c', 'tomate', 'conserve', 'Conserve')];
        $names = [new DialogueOption('a', 'Tomate', 'surgele', 'Surgelé'), new DialogueOption('b', 'Tomates pelées', 'conserve', 'Conserve')];

        $this->assertSame('Tomate : en fruit et légume ou en surgelé ?', VoiceReplies::tieQuestion($same));
        $this->assertSame('Tomate : en fruit et légume, en surgelé ou en conserve ?', VoiceReplies::tieQuestion($three));
        $this->assertSame('Tu veux dire tomate en surgelé ou tomates pelées en conserve ?', VoiceReplies::tieQuestion($names));
        $state = SpokenDialogueState::choose('des tomates', $same, 'tomate');
        $this->assertSame('Tomate : en fruit et légume ou en surgelé ?', VoiceReplies::question($state));
        $this->assertSame("Je n'ai pas compris. Tomate : en fruit et légume ou en surgelé ?", VoiceReplies::notUnderstood($state));
        $this->assertSame(VoiceReplies::question($state), VoiceReplies::whichAgain($state));
        foreach ([VoiceReplies::tieQuestion($same), VoiceReplies::tieQuestion($three), VoiceReplies::tieQuestion($names), VoiceReplies::notUnderstood($state)] as $reply) {
            $this->assertLessThanOrEqual(2, count($this->sentences($reply)), $reply);
            $this->assertStringNotContainsString('nouveau produit', $reply);
            foreach ($this->sentences($reply) as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
        }
    }

    public function testChoosingByDepartmentRepeatsTheDepartmentAndPromisesToRemember(): void
    {
        $this->assertSame("C'est noté : tomate, fruit et légume. Je m'en souviendrai.", VoiceReplies::rememberedIn('Tomate', 'Fruit & légume', false, false));
        $this->assertSame("J'ai commencé une nouvelle liste avec tomate, fruit et légume. Je m'en souviendrai.", VoiceReplies::rememberedIn('Tomate', 'Fruit & légume', true, false));
        $this->assertSame("J'ai commencé une nouvelle liste avec tomate, fruit et légume. Ta liste précédente est partie au drive.", VoiceReplies::rememberedIn('Tomate', 'Fruit & légume', true, true));
        $this->assertStringNotContainsString('drive', VoiceReplies::rememberedIn('Tomate', 'Fruit & légume', false, true));
    }

    public function testTheQuestionsOfTheDepartmentAndTheUnitTellThatTheyCanBeListed(): void
    {
        $this->assertStringContainsString('Dis lesquels pour les entendre.', VoiceReplies::ASK_DEPARTMENT);
        $this->assertStringContainsString('Dis lesquelles pour les entendre.', VoiceReplies::ASK_UNIT);

        // Une unité incomprise : « Je n'ai pas compris. » puis les trois phrases de la question, soit quatre phrases courtes au plus
        $unit = SpokenDialogueState::choose('de la ciboulette', [], 'ciboulette')->askingDepartment()->withDepartment(new DialogueOption('d', 'boucherie'));
        $sentences = $this->sentences(VoiceReplies::notUnderstood($unit));
        $this->assertCount(4, $sentences);
        foreach ($sentences as $sentence) {
            $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
        }
    }

    public function testACreatedProductRepeatsItsDepartmentAndStaysShortWithRealisticNames(): void
    {
        foreach ([false, true] as $listCreated) {
            foreach ([false, true] as $previousListSent) {
                $reply = VoiceReplies::created('tomates cerises pelées', 'Fruit & légume', $listCreated, $previousListSent);

                $this->assertStringContainsString('rayon fruit et légume', $reply);
                $this->assertLessThanOrEqual(3, count($this->sentences($reply)), $reply);
                foreach ($this->sentences($reply) as $sentence) {
                    $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
                }
            }
        }
    }

    public function testTheQuestionOfEachStepIsRepeatedInFewWords(): void
    {
        // Given
        $choose = SpokenDialogueState::choose('de la ciboulette', [new DialogueOption('p', 'persil'), new DialogueOption('b', 'basilic')], 'ciboulette');
        $none = SpokenDialogueState::choose('de la ciboulette', [], 'ciboulette');
        $department = $none->askingDepartment();
        $unit = $department->withDepartment(new DialogueOption('fruit-et-legume', 'Fruit & légume'));
        $confirm = $unit->withUnit(new DialogueOption('unite', 'unité'));

        // Then
        $this->assertSame('Option 1, persil. Option 2, basilic. Option 3, un nouveau produit. Option 4, une recette.', VoiceReplies::question($choose));
        $this->assertSame('Je ne connais pas ciboulette. Je le crée ? Ou c\'est une recette ?', VoiceReplies::question($none));
        $this->assertSame('Dans quel rayon ? Dis lesquels pour les entendre.', VoiceReplies::question($department));
        $this->assertSame('Quelle unité ? Par exemple pièce, kilo ou litre. Dis lesquelles pour les entendre.', VoiceReplies::question($unit));
        $this->assertSame("Je crée ciboulette, fruit et légume, unité. C'est bon ?", VoiceReplies::question($confirm), '« & » se dit « et », les majuscules du catalogue tombent');
        $this->assertSame("Je n'ai pas compris. Dans quel rayon ? Dis lesquels pour les entendre.", VoiceReplies::notUnderstood($department));
        $this->assertSame('Lequel ? Option 1, persil. Option 2, basilic. Option 3, un nouveau produit. Option 4, une recette.', VoiceReplies::whichAgain($choose));
    }

    public function testEveryAssembledReplyOfTheDialogueStaysShortWithRealisticNames(): void
    {
        // Given : des noms d'un à trois mots, comme ceux du catalogue
        $options = array_map(
            static fn(string $name): DialogueOption => new DialogueOption('s', $name),
            ['pâte feuilletée', 'tomates cerises pelées', 'crème fraîche épaisse'],
        );
        $state = SpokenDialogueState::choose('de la ciboulette fraîche', $options, 'ciboulette fraîche');
        $confirm = $state->askingDepartment()
            ->withDepartment(new DialogueOption('d', 'fruit & légume'))
            ->withUnit(new DialogueOption('u', 'cuillère à soupe'));

        $replies = [
            'unknown' => VoiceReplies::unknown('ciboulette fraîche', array_map(static fn(DialogueOption $option): string => $option->name, $options)),
            'unknown sans proposition' => VoiceReplies::unknown('ciboulette fraîche', []),
            'question choisir' => VoiceReplies::question($state),
            'question confirmer' => VoiceReplies::question($confirm),
            'pas compris choisir' => VoiceReplies::notUnderstood($state),
            'pas compris confirmer' => VoiceReplies::notUnderstood($confirm),
            'lequel' => VoiceReplies::whichAgain($state),
            'abandon' => VoiceReplies::DECLINED,
            'renoncement' => VoiceReplies::GIVE_UP,
        ];
        foreach ([false, true] as $listCreated) {
            foreach ([false, true] as $previousListSent) {
                $replies["retenu $listCreated $previousListSent"] = VoiceReplies::remembered('tomates cerises pelées', $listCreated, $previousListSent);
                $replies["créé $listCreated $previousListSent"] = VoiceReplies::created('tomates cerises pelées', 'fruit & légume', $listCreated, $previousListSent);
            }
        }

        foreach ($replies as $label => $reply) {
            // Then : phrases de 15 mots au plus, trois phrases au plus (une de plus que de choix quand ils sont numérotés), tutoiement
            $sentences = $this->sentences($reply);
            $this->assertLessThanOrEqual(str_contains($reply, 'Option 1,') ? 6 : 3, count($sentences), "$label : « $reply »");
            foreach ($sentences as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), "$label : « $sentence »");
            }
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(vous|votre|vos)(?![\p{L}])/u', mb_strtolower($reply), $label);
            $this->assertStringNotContainsString('!', $reply, $label);
            $this->assertStringNotContainsString('&', $reply, "$label : « & » se dit « et »");
            $this->assertStringNotContainsString('%', $reply, "$label : un modèle n'est pas rempli");
        }
    }

    public function testASentListIsOnlyMentionedWhenAListWasStartedAndTheMemoryPromiseGivesWayToIt(): void
    {
        $this->assertStringNotContainsString('drive', VoiceReplies::remembered('persil', false, true));
        $this->assertStringNotContainsString('drive', VoiceReplies::created('persil', 'fruit & légume', false, true));
        $this->assertSame("J'ai commencé une nouvelle liste avec persil. Je m'en souviendrai.", VoiceReplies::remembered('persil', true, false));
        $this->assertSame("J'ai commencé une nouvelle liste avec persil. Ta liste précédente est partie au drive.", VoiceReplies::remembered('persil', true, true));
        $this->assertSame("C'est créé et noté : persil, rayon fruit et légume.", VoiceReplies::created('persil', 'Fruit & légume', false, false));
        $this->assertSame("J'ai créé persil, rayon fruit et légume, et commencé une nouvelle liste.", VoiceReplies::created('persil', 'Fruit & légume', true, false));
        $this->assertSame("J'ai créé persil, rayon fruit et légume, et commencé une nouvelle liste. Ta liste précédente est partie au drive.", VoiceReplies::created('persil', 'Fruit & légume', true, true));
    }

    public function testAPreviousSentListIsOnlyMentionedWhenAListWasCreated(): void
    {
        $this->assertStringNotContainsString('drive', VoiceReplies::added('pain', 'boulangerie', true, false, true));
    }

    public function testEachKnownMealFailureHasItsClearSentenceAndAnyOtherReasonHasNone(): void
    {
        // Then : une seule table ; le nom de la recette est dit en minuscules, la phrase reste courte avec un nom réaliste de trois mots
        $missing = VoiceReplies::mealFailure(SpokenMealFailure::MISSING_CONVERSION, 'Blanquette de Veau');
        $this->assertSame('Je ne peux pas calculer les quantités de blanquette de veau. Ouvre la recette dans Repas.', $missing);
        $this->assertSame(VoiceReplies::MEAL_GONE, VoiceReplies::mealFailure(SpokenMealFailure::RECIPE_GONE, null));
        // Quand l'ingrédient fautif est connu, c'est lui qu'Alexa nomme (comme l'application), et plus la recette
        $named = VoiceReplies::mealFailure(SpokenMealFailure::MISSING_CONVERSION, 'Blanquette de Veau', 'Pommes de Terre');
        $this->assertSame("Il manque une conversion pour pommes de terre. Ouvre la recette dans Repas.", $named);
        $this->assertSame($missing, VoiceReplies::mealFailure(SpokenMealFailure::MISSING_CONVERSION, 'Blanquette de Veau', '  '), 'un nom vide retombe sur la recette');
        $this->assertNull(VoiceReplies::mealFailure('UNE_RAISON_INCONNUE', 'Hachis'));
        // Une ligne d'une recette UTILISÉE (ADR 0040 décision 16) : l'ingrédient ET la recette à ouvrir, qui n'est pas celle qu'on a dite
        $inComponent = VoiceReplies::mealFailure(SpokenMealFailure::MISSING_CONVERSION, 'Tarte au citron', 'Farine', 'Pâte sablée');
        $this->assertSame('Il manque une conversion pour farine, dans pâte sablée. Ouvre-la dans Repas.', $inComponent);
        $this->assertSame(
            'Je ne peux pas calculer les quantités de pâte sablée. Ouvre la recette dans Repas.',
            VoiceReplies::mealFailure(SpokenMealFailure::MISSING_CONVERSION, 'Tarte au citron', null, 'Pâte sablée'),
            'sans ingrédient connu, la recette utilisée est celle qu\'on nomme',
        );
        $this->assertSame($named, VoiceReplies::mealFailure(SpokenMealFailure::MISSING_CONVERSION, 'Blanquette de Veau', 'Pommes de Terre', '  '), 'un nom de recette utilisée vide est ignoré');
        foreach ([$missing, $named, $inComponent, VoiceReplies::MEAL_GONE] as $answer) {
            $this->assertLessThanOrEqual(2, count($this->sentences($answer)), $answer);
            foreach ($this->sentences($answer) as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
            $this->assertStringNotContainsString('Je n\'ai pas pu faire ça', $answer, 'une phrase qui dit quoi faire, pas la phrase générique');
        }
    }

    public function testAnUnknownMealAsksWhatToDoWhateverTheUserHas(): void
    {
        // Then : des propositions lointaines (jamais un silence), puis « ou un produit ? » ; aucune recette du tout : on le dit
        $this->assertSame('Je ne trouve pas la recette blanquette de veaux. Option 1, lasagnes. Option 2, hachis parmentier. Option 3, quiche. Option 4, un produit.', VoiceReplies::unknownMeal('blanquette de veaux', ['lasagnes', 'hachis parmentier', 'quiche'], offerItem: true));
        $this->assertSame("Tu n'as encore aucune recette dans Repas. C'est un produit ?", VoiceReplies::unknownMeal('xyz', [], offerItem: true, hasRecipes: false));
        $this->assertSame("Je ne trouve rien qui s'appelle xyz.", VoiceReplies::unknownMeal('xyz', [], offerItem: false, hasRecipes: false));
    }

    public function testEveryAssembledAnswerStaysShort(): void
    {
        foreach ([true, false] as $isSure) {
            foreach ([true, false] as $listCreated) {
                foreach ([true, false] as $previousListSent) {
                    // When
                    $answer = VoiceReplies::added('farine de blé', 'épicerie', $isSure, $listCreated, $previousListSent);

                    // Then : deux phrases au plus, jamais de relance (la réponse est une affirmation)
                    $this->assertLessThanOrEqual(2, count($this->sentences($answer)), $answer);
                    $this->assertStringNotContainsString('Autre chose', $answer);
                    foreach ($this->sentences($answer) as $sentence) {
                        $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
                    }
                }
            }
        }
    }

    public function testANameIsLowercasedCleanedAndCutBeforeItIsSpoken(): void
    {
        $this->assertSame('crème fraîche', VoiceReplies::speakable("  Crème\t FRAÎCHE\n"));
        $this->assertSame('du pain', VoiceReplies::speakable("du\u{0000}pain"));
        $this->assertSame('', VoiceReplies::speakable(" \n "));
        $cut = VoiceReplies::speakable(str_repeat('a', 59) . ' ' . str_repeat('b', 40));
        $this->assertSame(str_repeat('a', 59), $cut);
        $this->assertSame(60, mb_strlen(VoiceReplies::speakable(str_repeat('é', 200))));
    }

    public function testTheSignAmpersandIsSpokenAsAnd(): void
    {
        $this->assertSame('fruit et légume', VoiceReplies::speakable('Fruit & légume'));
        $this->assertSame('fruit et légume', VoiceReplies::speakable('fruit&légume'));
    }

    public function testAPhraseTheUserSaidIsSpokenBackSafely(): void
    {
        $answer = VoiceReplies::unknown("<speak>XYZ</speak>\u{0007}" . str_repeat('z', 200), []);

        $this->assertLessThanOrEqual(60 + mb_strlen(VoiceReplies::ASK_CREATE), mb_strlen($answer));
        $this->assertStringNotContainsString("\u{0007}", $answer);
        $this->assertStringStartsWith('Je ne connais pas <speak>xyz</speak>', $answer, "texte brut : la balise n'est que du texte pour PlainText, jamais du SSML");
    }

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // La quantité dite et le total de la ligne (ADR 0029 décision 5, amendée le 2026-10-25)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    /**
     * @return AddedLine une première ligne, `$added` dans l'unité `$unit`
     */
    private static function line(float $added, string $unitSlug = 'unite', string $unitName = 'unité', bool $cited = false, bool $substituted = false): AddedLine
    {
        return new AddedLine($added, $added, $unitSlug, $unitName, existed: false, unitCited: $cited, unitSubstituted: $substituted);
    }

    /**
     * @return AddedLine une ligne qui existait déjà et vaut maintenant `$total`
     */
    private static function existing(float $added, float $total, string $unitSlug = 'unite', string $unitName = 'unité', bool $cited = false, bool $substituted = false): AddedLine
    {
        return new AddedLine($added, $total, $unitSlug, $unitName, existed: true, unitCited: $cited, unitSubstituted: $substituted);
    }

    #[DataProvider('items')]
    public function testWhatWasAddedIsSaidWithItsQuantityAndItsUnitOnlyWhenItHelps(string $expected, string $name, AddedLine $line): void
    {
        $this->assertSame($expected, VoiceReplies::item($name, $line));
    }

    /**
     * @return iterable<string, array{string, string, AddedLine}>
     */
    public static function items(): iterable
    {
        yield 'une unité, rien dit' => ['pain', 'pain', AddedLine::single()];
        yield 'plusieurs, rien dit' => ['3 croquettes', 'croquette', self::line(3)];
        yield 'plusieurs, nom déjà au pluriel' => ['3 croquettes', 'croquettes', self::line(3)];
        yield 'plusieurs, nom en plusieurs mots' => ['2 pommes de terre', 'pomme de terre', self::line(2)];
        yield 'plusieurs, nom en s' => ['2 pois', 'pois', self::line(2)];
        yield 'deux kilos' => ['2 kilos de tomate', 'tomate', self::line(2, 'kilo', 'kilo', cited: true)];
        yield 'un kilo' => ['1 kilo de tomate', 'tomate', self::line(1, 'kilo', 'kilo', cited: true)];
        yield 'un kilo et demi' => ['1,5 kilo de farine', 'farine', self::line(1.5, 'kilo', 'kilo', cited: true)];
        yield 'trois paquets' => ['3 paquets de croquettes', 'croquettes', self::line(3, 'paquet', 'paquet', cited: true)];
        yield 'une unité à plusieurs mots' => ['2 cuillères à soupe de sucre', 'sucre', self::line(2, 'cuillere-a-soupe', 'cuillère à soupe', cited: true)];
        yield 'voyelle' => ["2 kilos d'ail", 'ail', self::line(2, 'kilo', 'kilo', cited: true)];
        yield 'h muet' => ["2 kilos d'huile", 'huile', self::line(2, 'kilo', 'kilo', cited: true)];
        yield 'h aspiré' => ['2 kilos de haricots', 'haricots', self::line(2, 'kilo', 'kilo', cited: true)];
        yield 'l\'unité « unité » citée ne se dit pas' => ['2 pains', 'pain', self::line(2, 'unite', 'unité', cited: true)];
        yield 'l\'unité dite n\'a pas servi' => ['2 paquets de croquettes', 'croquettes', self::line(2, 'paquet', 'paquet', cited: true, substituted: true)];
        yield 'l\'unité dite n\'a pas servi, la ligne compte des unités' => ['2 croquettes', 'croquettes', self::line(2, 'unite', 'unité', cited: true, substituted: true)];
        yield 'une unité non citée ne se dit pas' => ['3 croquettes', 'croquettes', self::line(3, 'paquet', 'paquet')];
        yield 'un seul, unité non citée' => ['croquettes', 'croquettes', self::line(1, 'paquet', 'paquet')];
    }

    public function testAFirstAdditionKeepsTheExistingVariantsWithTheQuantity(): void
    {
        $three = self::line(3);
        $kilos = self::line(2, 'kilo', 'kilo', cited: true);

        $this->assertSame("C'est noté : 3 croquettes.", VoiceReplies::added('croquettes', 'animal', true, false, false, $three));
        $this->assertSame("C'est noté : 2 kilos de tomate.", VoiceReplies::added('tomate', 'fruit et légume', true, false, false, $kilos));
        $this->assertSame("J'ai mis 3 croquettes, animal.", VoiceReplies::added('croquettes', 'animal', false, false, false, $three));
        $this->assertSame("J'ai commencé une nouvelle liste avec 3 croquettes.", VoiceReplies::added('croquettes', 'animal', true, true, false, $three));
        $this->assertSame("J'ai commencé une nouvelle liste avec 2 kilos de tomate. Ta liste précédente est partie au drive.", VoiceReplies::added('tomate', 'fruit et légume', true, true, true, $kilos));
        $this->assertSame("C'est noté : 3 croquettes. Je m'en souviendrai.", VoiceReplies::remembered('croquettes', false, false, $three));
        $this->assertSame("C'est noté : 3 croquettes, animal. Je m'en souviendrai.", VoiceReplies::rememberedIn('croquettes', 'animal', false, false, $three));
        $this->assertSame("C'est créé et noté : 3 croquettes, rayon animal.", VoiceReplies::created('croquettes', 'animal', false, false, $three));
        $this->assertSame("J'ai créé 3 croquettes, rayon animal, et commencé une nouvelle liste.", VoiceReplies::created('croquettes', 'animal', true, false, $three));
        // Sans ligne passée, le texte d'avant la quantité
        $this->assertSame("C'est noté : pain.", VoiceReplies::added('pain', 'boulangerie', true, false, false));
    }

    #[DataProvider('totals')]
    public function testAnIngredientAlreadyInTheListSaysTheTotal(string $expected, AddedLine $line): void
    {
        $this->assertSame($expected, VoiceReplies::added('pain', 'boulangerie', true, false, false, $line));
    }

    /**
     * @return iterable<string, array{string, AddedLine}>
     */
    public static function totals(): iterable
    {
        yield 'deux unités' => ["C'est ajouté, tu en as maintenant 2 dans ta liste.", self::existing(1, 2)];
        yield 'cinq unités' => ["C'est ajouté, tu en as maintenant 5 dans ta liste.", self::existing(2, 5)];
        yield 'trois paquets' => ["C'est ajouté, tu en as maintenant 3 paquets dans ta liste.", self::existing(1, 3, 'paquet', 'paquet')];
        yield 'deux kilos' => ["C'est ajouté, tu en as maintenant 2 kilos dans ta liste.", self::existing(1, 2, 'kilo', 'kilo', cited: true)];
        yield 'un kilo et demi' => ["C'est ajouté, tu en as maintenant 1,5 kilo dans ta liste.", self::existing(0.5, 1.5, 'kilo', 'kilo')];
        yield 'deux cuillères à soupe' => ["C'est ajouté, tu en as maintenant 2 cuillères à soupe dans ta liste.", self::existing(1, 2, 'cuillere-a-soupe', 'cuillère à soupe')];
        yield 'un quart' => ["C'est ajouté, tu en as maintenant 0,25 kilo dans ta liste.", self::existing(0.25, 0.25, 'kilo', 'kilo')];
        yield 'poussière de virgule flottante' => ["C'est ajouté, tu en as maintenant 2001 grammes dans ta liste.", self::existing(2000.0000001, 2001.0000001, 'gramme', 'gramme')];
        yield 'l\'unité dite n\'est pas celle de la ligne' => ["C'est ajouté en paquets, tu en as maintenant 5 dans ta liste.", self::existing(2, 5, 'paquet', 'paquet', cited: true, substituted: true)];
        yield 'la ligne compte des unités' => ["C'est ajouté en unités, tu en as maintenant 5 dans ta liste.", self::existing(2, 5, 'unite', 'unité', cited: true, substituted: true)];
    }

    public function testTheTotalReplacesCestNoteOnlyWhenTheLineExistedAndKeepsThePromiseOfTheMemory(): void
    {
        $line = self::existing(1, 2);

        // La phrase du total remplace « C'est noté » seulement quand la ligne existait déjà
        $this->assertSame("C'est ajouté, tu en as maintenant 2 dans ta liste. Je m'en souviendrai.", VoiceReplies::remembered('pain', false, false, $line));
        $this->assertSame("C'est ajouté, tu en as maintenant 2 dans ta liste. Je m'en souviendrai.", VoiceReplies::rememberedIn('tomate', 'surgelé', false, false, $line));
        // Un choix deviné dit d'abord ce qui a été mis et où
        $this->assertSame("J'ai mis pain, boulangerie.", VoiceReplies::added('pain', 'boulangerie', false, false, false, $line));
        // Une liste neuve n'a pas de ligne existante : jamais de total
        $this->assertSame("J'ai commencé une nouvelle liste avec pain.", VoiceReplies::added('pain', 'boulangerie', true, true, false, $line));
    }

    public function testEveryAssembledReplyWithAQuantityStaysShortWithRealisticNames(): void
    {
        $lines = [
            'plusieurs' => self::line(12),
            'au kilo' => self::line(2, 'kilo', 'kilo', cited: true),
            'boîtes' => self::line(3, 'boite', 'boîte', cited: true),
            'écartée' => self::line(2, 'unite', 'unité', cited: true, substituted: true),
            'total' => self::existing(1, 12, 'cuillere-a-cafe', 'cuillère à café'),
            'total converti' => self::existing(2000, 2001, 'cuillere-a-soupe', 'cuillère à soupe', cited: true, substituted: true),
        ];

        foreach ($lines as $label => $line) {
            foreach ([true, false] as $isSure) {
                foreach ([true, false] as $listCreated) {
                    foreach ([true, false] as $previousListSent) {
                        $answers = [
                            VoiceReplies::added('farine de blé', 'épicerie', $isSure, $listCreated, $previousListSent, $line),
                            VoiceReplies::remembered('farine de blé', $listCreated, $previousListSent, $line),
                            VoiceReplies::rememberedIn('farine de blé', 'épicerie', $listCreated, $previousListSent, $line),
                        ];
                        // Un produit tout juste créé n'avait pas de ligne : jamais de total
                        if (!$line->existed) {
                            $answers[] = VoiceReplies::created('farine de blé', 'épicerie', $listCreated, $previousListSent, $line);
                        }
                        foreach ($answers as $answer) {
                            // Then : deux phrases au plus (trois pour la création d'une liste suivie du drive), 15 mots par phrase, jamais de relance
                            $this->assertLessThanOrEqual(3, count($this->sentences($answer)), "$label : $answer");
                            $this->assertStringNotContainsString('Autre chose', $answer);
                            $this->assertStringNotContainsString('%', $answer);
                            foreach ($this->sentences($answer) as $sentence) {
                                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), "$label : « $sentence »");
                            }
                        }
                    }
                }
            }
        }
    }

    public function testTheTotalAnswerIsTwoShortSentencesAtMost(): void
    {
        foreach ([self::existing(1, 2), self::existing(2, 12, 'cuillere-a-soupe', 'cuillère à soupe', cited: true, substituted: true)] as $line) {
            $answer = VoiceReplies::added('pain', 'boulangerie', true, false, false, $line);

            $this->assertLessThanOrEqual(2, count($this->sentences($answer)), $answer);
            foreach ($this->sentences($answer) as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
        }
    }

    public function testAnUnusableQuantityIsAskedAgainPolitely(): void
    {
        $this->assertSame(['Combien ?', 'Redis ta demande avec un nombre de 1 à 99.'], $this->sentences($this->said('HOW_MANY')));
    }

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // Retirer et consulter (ADR 0029 décision 12, VOX-304)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    public function testTheAnswersToARemovalAreTheOnesTheOwnerGives(): void
    {
        // La ligne disparaît, ou diminue, avec ou sans unité
        $this->assertSame("C'est retiré : croquette. Il n'y en a plus dans ta liste.", VoiceReplies::removed('croquette', new RemovedLine(1.0, 0.0, 'unite', 'unité')));
        $this->assertSame("C'est retiré, il t'en reste 2 paquets dans ta liste.", VoiceReplies::removed('croquette', new RemovedLine(1.0, 2.0, 'paquet', 'paquet')));
        $this->assertSame("C'est retiré, il t'en reste 3 dans ta liste.", VoiceReplies::removed('pain', new RemovedLine(1.0, 3.0, 'unite', 'unité')));
        $this->assertSame("C'est retiré, il t'en reste 1,5 litre dans ta liste.", VoiceReplies::removed('lait', new RemovedLine(0.5, 1.5, 'litre', 'litre')));
        // Ce qui disparaît est dit avec sa quantité et son unité
        $this->assertSame("C'est retiré : 2 croquettes. Il n'y en a plus dans ta liste.", VoiceReplies::removed('croquette', new RemovedLine(2.0, 0.0, 'unite', 'unité')));
        $this->assertSame("C'est retiré : 2 kilos de tomate. Il n'y en a plus dans ta liste.", VoiceReplies::removed('tomate', new RemovedLine(2.0, 0.0, 'kilo', 'kilo', unitCited: true)));
        // L'unité dite n'est pas celle de la ligne : on nomme celle de la ligne
        $this->assertSame("C'est retiré en grammes, il t'en reste 1500 grammes dans ta liste.", VoiceReplies::removed('pâtes', new RemovedLine(1000.0, 1500.0, 'gramme', 'gramme', unitCited: true, unitSubstituted: true)));
        // Pas dans la liste, avec « de » ou « d' »
        $this->assertSame("Il n'y a pas de croquette dans ta liste.", VoiceReplies::notInList('croquette'));
        $this->assertSame("Il n'y a pas d'ail dans ta liste.", VoiceReplies::notInList('ail'));
        $this->assertSame("Tu n'as pas de liste en cours.", $this->said('NO_LIST'));
        $this->assertSame("D'accord, je ne retire rien.", $this->said('DECLINED_REMOVAL'));
        $this->assertSame('Dis par exemple : enlève du pain.', $this->said('REMOVE_EXAMPLE'));
    }

    public function testAWholeLineRemovedWithALongNameSkipsTheSecondSentenceToStayShort(): void
    {
        // Given : « 2 cuillères à soupe de crème fraîche épaisse entière » : la réponse entière ferait 19 mots
        $long = new RemovedLine(2.0, 0.0, 'cuillere-a-soupe', 'cuillère à soupe', unitCited: true);
        $short = new RemovedLine(1.0, 0.0, 'unite', 'unité');

        // When
        $longAnswer = VoiceReplies::removed('crème fraîche épaisse entière', $long);
        $shortAnswer = VoiceReplies::removed('croquette', $short);

        // Then : la seconde phrase saute quand la première est longue, et reste sinon ; jamais plus de 15 mots en tout
        $this->assertSame("C'est retiré : 2 cuillères à soupe de crème fraîche épaisse entière.", $longAnswer);
        $this->assertSame("C'est retiré : croquette. Il n'y en a plus dans ta liste.", $shortAnswer);
        $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $longAnswer)));
        $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $shortAnswer)));
        // Un nom d'unité long et un nom d'ingrédient long, toutes les combinaisons : la réponse entière reste dans la limite
        foreach (['cuillère à soupe', 'cuillère à café', 'tasse à café', 'boîte'] as $unit) {
            foreach (['crème fraîche', 'crème fraîche épaisse entière', 'sauce tomate cuisinée aux petits légumes'] as $name) {
                $answer = VoiceReplies::removed($name, new RemovedLine(2.0, 0.0, 'autre', $unit, unitCited: true));
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $answer)), $answer);
            }
        }
    }

    public function testALineWithAnInsignificantLeftoverIsGoneAndNeverSaysItHasZeroLeft(): void
    {
        // Given : le domaine supprime la ligne sous 0,005 (`ShoppingList::NEGLIGIBLE_QUANTITY`), jamais « il t'en reste 0 litre »
        $almost = new RemovedLine(0.996, 0.004, 'litre', 'litre');
        $left = new RemovedLine(0.994, 0.006, 'litre', 'litre');

        // Then
        $this->assertTrue($almost->isGone());
        $this->assertFalse($left->isGone());
        $this->assertStringStartsWith("C'est retiré : ", VoiceReplies::removed('lait', $almost));
        $this->assertStringNotContainsString('reste 0 ', VoiceReplies::removed('lait', $almost));
        $this->assertSame("C'est retiré, il t'en reste 0,01 litre dans ta liste.", VoiceReplies::removed('lait', $left));
    }

    public function testASentListIsSaidApartFromNoList(): void
    {
        $this->assertSame('Ta liste est déjà partie au drive.', VoiceReplies::noActiveList(true));
        $this->assertSame("Tu n'as pas de liste en cours.", VoiceReplies::noActiveList(false));
        $this->assertSame('Ta liste est déjà partie au drive.', $this->said('LIST_SENT'));
        $this->assertSame("C'est retiré : %s.", $this->said('REMOVED_GONE_SHORT'));
    }

    public function testTheAnswersToAQuestionAboutTheListAreTheOnesTheOwnerGives(): void
    {
        $this->assertSame('Oui, tu en as 2 paquets.', VoiceReplies::inList(new ListLine('croquette', 'animal', 2.0, 'paquet', 'paquet')));
        $this->assertSame('Oui, tu en as 3.', VoiceReplies::inList(new ListLine('pain', 'boulangerie', 3.0, 'unite', 'unité')));
        $this->assertSame('Oui, tu en as 1 litre.', VoiceReplies::inList(new ListLine('lait', 'crèmerie', 1.0, 'litre', 'litre')));
        $this->assertSame("Non, il n'y a pas de croquette dans ta liste.", VoiceReplies::notInListAnswer('croquette'));
        $this->assertSame("Non, il n'y a pas d'ail dans ta liste.", VoiceReplies::notInListAnswer('ail'));
        $this->assertSame("Dis par exemple : est-ce qu'il y a du pain dans ma liste ?", $this->said('CHECK_EXAMPLE'));
    }

    public function testSeveralLinesAreEnumeratedOnePerDepartmentInTwoShortSentencesAtMost(): void
    {
        // Given : « tomate » en fruit et légume, en surgelé et en conserve
        $answer = VoiceReplies::inListMany([
            new ListLine('tomate', 'fruit & légume', 2.0, 'unite', 'unité'),
            new ListLine('tomate', 'surgelé', 1.0, 'unite', 'unité'),
            new ListLine('tomate', 'conserve', 3.0, 'unite', 'unité'),
        ]);

        // Then : la première dit le produit, les suivantes seulement leur rayon
        $this->assertSame('Oui : 2 tomates en fruit et légume, 1 en surgelé, 3 en conserve.', $answer);
        $this->assertLessThanOrEqual(2, count($this->sentences($answer)));
        $this->assertStringNotContainsString('&', $answer);
    }

    public function testALineWithAUnitIsEnumeratedWithItsUnit(): void
    {
        $this->assertSame(
            'Oui : 2 litres de lait en crèmerie, 1 litre en bébé.',
            VoiceReplies::inListMany([new ListLine('lait', 'crèmerie', 2.0, 'litre', 'litre'), new ListLine('lait', 'bébé', 1.0, 'litre', 'litre')]),
        );
        $this->assertSame(
            "Oui : 2 kilos d'ail en épicerie, 3 en fruit et légume.",
            VoiceReplies::inListMany([new ListLine('ail', 'épicerie', 2.0, 'kilo', 'kilo'), new ListLine('ail', 'fruit et légume', 3.0, 'unite', 'unité')]),
        );
    }

    public function testTheNewAnswersObeyTheVoiceOfTheProduct(): void
    {
        // Given : tout ce que retirer et consulter peuvent dire, avec un nom long et des quantités variées
        $answers = [
            VoiceReplies::removed('croquette pour chat adulte stérilisé', new RemovedLine(2.0, 0.0, 'paquet', 'paquet', unitCited: true)),
            VoiceReplies::removed('croquette', new RemovedLine(1.0, 12.0, 'paquet', 'paquet', unitSubstituted: true)),
            VoiceReplies::notInList('croquette pour chat adulte stérilisé'),
            VoiceReplies::notInListAnswer('croquette pour chat adulte stérilisé'),
            VoiceReplies::inList(new ListLine('croquette', 'animal', 12.5, 'paquet', 'paquet')),
            VoiceReplies::inListMany([new ListLine('tomate', 'fruit & légume', 2.0, 'unite', 'unité'), new ListLine('tomate', 'surgelé', 1.0, 'unite', 'unité')]),
        ];

        foreach ($answers as $answer) {
            // Then : une à deux phrases, 15 mots au plus chacune, tutoiement, jamais de relance ni de jargon
            $this->assertLessThanOrEqual(2, count($this->sentences($answer)), $answer);
            foreach ($this->sentences($answer) as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
            $this->assertStringNotContainsStringIgnoringCase('autre chose', $answer);
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(vous|votre|vos)(?![\p{L}])/u', mb_strtolower($answer), $answer);
        }
    }

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // Planifier un repas (ADR 0029 décision 13, VOX-305)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    public function testTheAnswersToAPlannedMealAreTheOnesTheOwnerGives(): void
    {
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes.", VoiceReplies::mealPlanned('Hachis Parmentier', 4, false, false));
        $this->assertSame("C'est noté : hachis parmentier, pour 1 personne.", VoiceReplies::mealPlanned('hachis parmentier', 1, false, false));
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes. Je m'en souviendrai.", VoiceReplies::mealPlanned('hachis parmentier', 4, false, false, remembered: true));
        $this->assertSame("J'ai commencé une nouvelle liste avec hachis parmentier, pour 6 personnes.", VoiceReplies::mealPlanned('hachis parmentier', 6, true, false));
        $this->assertSame("J'ai commencé une nouvelle liste avec hachis parmentier, pour 6 personnes. Je m'en souviendrai.", VoiceReplies::mealPlanned('hachis parmentier', 6, true, false, remembered: true));
        $this->assertSame("J'ai commencé une nouvelle liste avec hachis parmentier, pour 6 personnes. Ta liste précédente est partie au drive.", VoiceReplies::mealPlanned('hachis parmentier', 6, true, true));
        // La liste envoyée ne se dit que si une liste a été commencée
        $this->assertStringNotContainsString('drive', VoiceReplies::mealPlanned('hachis parmentier', 4, false, true));
    }

    public function testTheQuestionOfAMealAlreadyInTheListSaysItsServingsAndOffersToChangeNothing(): void
    {
        $this->assertSame('Le repas hachis parmentier est déjà prévu pour 4 personnes. Tu le veux pour combien, ou on ne change rien ?', VoiceReplies::mealAlreadyPlanned('Hachis parmentier', 4));
        $this->assertSame('Le repas gratin est déjà prévu pour 1 personne. Tu le veux pour combien, ou on ne change rien ?', VoiceReplies::mealAlreadyPlanned('gratin', 1));
        $this->assertSame("C'est changé : hachis parmentier, pour 6 personnes.", VoiceReplies::mealServingsChanged('hachis parmentier', 6));
        $this->assertSame("D'accord, je ne change rien.", $this->said('MEAL_UNCHANGED'));
        $this->assertSame("Ce repas n'est plus dans ta liste.", $this->said('MEAL_NO_LONGER_PLANNED'));
        $this->assertSame("D'accord, je ne planifie rien.", $this->said('DECLINED_MEAL'));
        $this->assertSame('Dis par exemple : planifie le repas hachis parmentier.', $this->said('MEAL_EXAMPLE'));

        $state = SpokenDialogueState::askingServings(new DialogueOption('recipe-1', 'hachis parmentier'), 4);
        $this->assertSame(VoiceReplies::mealAlreadyPlanned('hachis parmentier', 4), VoiceReplies::question($state));
        $this->assertSame("Je n'ai pas compris. Le repas hachis parmentier est déjà prévu pour 4 personnes. Tu le veux pour combien, ou on ne change rien ?", VoiceReplies::notUnderstood($state));
    }

    public function testTheQuestionsOfAnUnknownRecipeOfferTheProductOnlyUntilItWasTried(): void
    {
        // Les produits n'ont pas encore été cherchés
        $this->assertSame('Je ne trouve pas la recette gratin. Option 1, gratin dauphinois. Option 2, gratin de pâtes. Option 3, gratin de courgettes. Option 4, un produit.', VoiceReplies::unknownMeal('gratin', ['gratin dauphinois', 'gratin de pâtes', 'gratin de courgettes'], true));
        // Une seule proposition et une issue : toujours numérotées ; une seule proposition et rien d'autre : oui ou non suffit
        $this->assertSame('Je ne trouve pas la recette gratin. Option 1, gratin dauphinois. Option 2, un produit.', VoiceReplies::unknownMeal('gratin', ['gratin dauphinois'], true));
        $this->assertSame('Je ne trouve pas la recette gratin. Tu veux dire gratin dauphinois ?', VoiceReplies::unknownMeal('gratin', ['gratin dauphinois'], false));
        $this->assertSame("Je ne trouve pas la recette gratin. C'est un produit ?", VoiceReplies::unknownMeal('gratin', [], true));
        // Les produits ont déjà été cherchés : plus d'issue
        $this->assertSame('Je ne trouve pas la recette gratin. Option 1, gratin dauphinois. Option 2, gratin de pâtes.', VoiceReplies::unknownMeal('gratin', ['gratin dauphinois', 'gratin de pâtes'], false));
        $this->assertSame("Je ne trouve rien qui s'appelle gratin.", VoiceReplies::unknownMeal('gratin', [], false));
        $this->assertSame("Je ne trouve rien qui s'appelle gratin.", VoiceReplies::nothingFound('Gratin'));

        $options = [new DialogueOption('r1', 'gratin dauphinois'), new DialogueOption('r2', 'gratin de pâtes')];
        $open = SpokenDialogueState::chooseRecipe('gratin', $options, 'gratin');
        $closed = SpokenDialogueState::chooseRecipe('gratin', $options, 'gratin', null, true);
        $this->assertSame('Option 1, gratin dauphinois. Option 2, gratin de pâtes. Option 3, un produit.', VoiceReplies::question($open));
        $this->assertSame('Option 1, gratin dauphinois. Option 2, gratin de pâtes.', VoiceReplies::question($closed));
        $this->assertSame("Je ne trouve pas la recette gratin. C'est un produit ?", VoiceReplies::question(SpokenDialogueState::chooseRecipe('gratin', [], 'gratin')));
        $this->assertSame('Laquelle ? Option 1, gratin dauphinois. Option 2, gratin de pâtes. Option 3, un produit.', VoiceReplies::whichAgain($open));
        $this->assertSame('Laquelle ? Option 1, gratin dauphinois. Option 2, gratin de pâtes.', VoiceReplies::whichAgain($closed));
    }

    public function testTheQuestionsOfAnUnknownProductOfferARecipeOnlyUntilItWasTried(): void
    {
        $options = [new DialogueOption('p1', 'persil'), new DialogueOption('p2', 'basilic')];

        $this->assertSame('Je ne connais pas gratin. Je le crée ? Ou c\'est une recette ?', VoiceReplies::unknown('gratin', [], true));
        $this->assertSame('Je ne connais pas gratin. Je le crée ?', VoiceReplies::unknown('gratin', []));
        $this->assertSame('Option 1, persil. Option 2, basilic. Option 3, un nouveau produit.', VoiceReplies::question(SpokenDialogueState::choose('gratin', $options, 'gratin', otherSideTried: true)));
        $this->assertSame('Option 1, persil. Option 2, basilic. Option 3, un nouveau produit. Option 4, une recette.', VoiceReplies::question(SpokenDialogueState::choose('gratin', $options, 'gratin')));
        $this->assertSame('Lequel ? Option 1, persil. Option 2, basilic. Option 3, un nouveau produit.', VoiceReplies::whichAgain(SpokenDialogueState::choose('gratin', $options, 'gratin', otherSideTried: true)));
    }

    public function testNoMealReplyIsLongOrDoesTheJargonEvenWithRealisticNames(): void
    {
        // Given : des noms de recettes de trois mots, des nombres de personnes variés
        $name = 'hachis parmentier maison';
        $options = array_map(static fn(string $recipe): DialogueOption => new DialogueOption('r', $recipe), ['gratin de pâtes', 'gratin de courgettes', 'gratin dauphinois']);
        $replies = [
            VoiceReplies::mealAlreadyPlanned($name, 12),
            VoiceReplies::mealServingsChanged($name, 12),
            VoiceReplies::unknownMeal($name, array_map(static fn(DialogueOption $option): string => $option->name, $options), true),
            VoiceReplies::unknownMeal($name, [], true),
            VoiceReplies::unknownMeal($name, [], false),
            VoiceReplies::question(SpokenDialogueState::chooseRecipe($name, $options, $name)),
            VoiceReplies::whichAgain(SpokenDialogueState::chooseRecipe($name, $options, $name)),
            VoiceReplies::notUnderstood(SpokenDialogueState::chooseRecipe($name, $options, $name)),
            VoiceReplies::notUnderstood(SpokenDialogueState::askingServings(new DialogueOption('r', $name), 12)),
        ];
        foreach ([false, true] as $listCreated) {
            foreach ([false, true] as $previousListSent) {
                foreach ([false, true] as $remembered) {
                    $replies[] = VoiceReplies::mealPlanned($name, 12, $listCreated, $previousListSent, $remembered);
                }
            }
        }

        foreach ($replies as $reply) {
            // Then : cinq phrases au plus (« Je n'ai pas compris. » puis une question de trois), 15 mots chacune, tutoiement, jamais de relance
            $sentences = $this->sentences($reply);
            $this->assertLessThanOrEqual(5, count($sentences), $reply);
            foreach ($sentences as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
            $this->assertStringNotContainsString('%', $reply);
            $this->assertStringNotContainsString('!', $reply);
            $this->assertStringNotContainsStringIgnoringCase('autre chose', $reply);
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(vous|votre|vos)(?![\p{L}])/u', mb_strtolower($reply), $reply);
        }
    }

    public function testThePeopleAreSaidInTheSingularForOneAndInThePluralOtherwise(): void
    {
        $this->assertSame('1 personne', VoiceReplies::people(1));
        $this->assertSame('2 personnes', VoiceReplies::people(2));
        $this->assertSame('99 personnes', VoiceReplies::people(99));
    }

    private function said(string $constant): string
    {
        return constant(VoiceReplies::class . '::' . $constant);
    }

    /**
     * Les phrases fixes et les modèles de phrase (leurs trous remplis par un nom de deux mots), nommés par leur constante.
     *
     * @return array<string, string>
     */
    private function catalogue(): array
    {
        $catalogue = [];
        foreach (new ReflectionClass(VoiceReplies::class)->getReflectionConstants() as $constant) {
            $value = $constant->getValue();
            if (is_string($value) && $constant->isPublic()) {
                $catalogue[$constant->getName()] = str_replace('%s', 'farine complète', $value);
            }
        }
        $this->assertGreaterThanOrEqual(25, count($catalogue), 'le catalogue n\'est plus lu');

        return $catalogue;
    }

    /**
     * @return list<string>
     */
    private function sentences(string $text): array
    {
        return preg_split('/(?<=[.!?])\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    }

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // Retirer un repas, et proposer ce que la liste contient (ADR 0029 décision 12, VOX-306)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    public function testTheAnswersToARemovedMealAreTheOnesTheOwnerGives(): void
    {
        $this->assertSame("C'est retiré : le repas hachis parmentier.", VoiceReplies::mealRemoved('Hachis parmentier'));
        // Le nombre de personnes qui baisse se dit comme un changement de total
        $this->assertSame("C'est changé : hachis parmentier, pour 2 personnes.", VoiceReplies::mealServingsChanged('Hachis parmentier', 2));
    }

    public function testTheQuestionsOfAMealToRemoveOfferTheProductOnlyUntilItWasTried(): void
    {
        // Les produits n'ont pas encore été cherchés
        $this->assertSame('Je ne trouve pas le repas gratin dans ta liste. Option 1, gratin dauphinois. Option 2, gratin de pâtes. Option 3, gratin de courgettes. Option 4, un produit.', VoiceReplies::unknownMealToRemove('gratin', ['gratin dauphinois', 'gratin de pâtes', 'gratin de courgettes'], true));
        $this->assertSame("Je ne trouve pas le repas gratin dans ta liste. C'est un produit ?", VoiceReplies::unknownMealToRemove('gratin', [], true));
        // Les produits ont déjà été cherchés : plus d'issue
        $this->assertSame('Je ne trouve pas le repas gratin dans ta liste. Option 1, gratin dauphinois. Option 2, gratin de pâtes.', VoiceReplies::unknownMealToRemove('gratin', ['gratin dauphinois', 'gratin de pâtes'], false));
        $this->assertSame('Je ne trouve pas le repas gratin dans ta liste. Tu veux dire gratin dauphinois ?', VoiceReplies::unknownMealToRemove('gratin', ['gratin dauphinois'], false));
        $this->assertSame("Je ne trouve rien qui s'appelle gratin dans ta liste.", VoiceReplies::unknownMealToRemove('gratin', [], false));
        $this->assertSame("Je ne trouve rien qui s'appelle gratin dans ta liste.", VoiceReplies::nothingFoundInList('Gratin'));

        $options = [new DialogueOption('r1', 'gratin dauphinois'), new DialogueOption('r2', 'gratin de pâtes')];
        $open = SpokenDialogueState::chooseMealToRemove('gratin', $options);
        $closed = SpokenDialogueState::chooseMealToRemove('gratin', $options, otherSideTried: true);
        $this->assertSame('Option 1, gratin dauphinois. Option 2, gratin de pâtes. Option 3, un produit.', VoiceReplies::question($open));
        $this->assertSame('Option 1, gratin dauphinois. Option 2, gratin de pâtes.', VoiceReplies::question($closed));
        $this->assertSame("Je ne trouve pas le repas gratin dans ta liste. C'est un produit ?", VoiceReplies::question(SpokenDialogueState::chooseMealToRemove('gratin', [])));
        $this->assertSame("Je ne trouve rien qui s'appelle gratin dans ta liste.", VoiceReplies::question(SpokenDialogueState::chooseMealToRemove('gratin', [], otherSideTried: true)));
        $this->assertSame('Laquelle ? Option 1, gratin dauphinois. Option 2, gratin de pâtes. Option 3, un produit.', VoiceReplies::whichAgain($open));
        $this->assertSame('Laquelle ? Option 1, gratin dauphinois. Option 2, gratin de pâtes.', VoiceReplies::whichAgain($closed));
    }

    public function testTheQuestionsOfAProductToRemoveOfferAMealOnlyUntilItWasTried(): void
    {
        // Les repas n'ont pas encore été cherchés
        $this->assertSame("Il n'y a pas de pâtes à pizza dans ta liste. Option 1, pâte brisée. Option 2, pâte sablée. Option 3, un repas.", VoiceReplies::unknownItemToRemove('pâtes à pizza', ['pâte brisée', 'pâte sablée'], true));
        $this->assertSame("Il n'y a pas de ciboulette dans ta liste. C'est un repas ?", VoiceReplies::unknownItemToRemove('ciboulette', [], true));
        $this->assertSame("Il n'y a pas d'ail dans ta liste. C'est un repas ?", VoiceReplies::unknownItemToRemove('ail', [], true));
        // Les repas ont déjà été cherchés : plus d'issue
        $this->assertSame("Il n'y a pas de pâtes à pizza dans ta liste. Tu veux dire pâte brisée ?", VoiceReplies::unknownItemToRemove('pâtes à pizza', ['pâte brisée'], false));
        $this->assertSame("Je ne trouve rien qui s'appelle ciboulette dans ta liste.", VoiceReplies::unknownItemToRemove('ciboulette', [], false));

        $options = [new DialogueOption('p1', 'pâte brisée'), new DialogueOption('p2', 'pâte sablée')];
        $open = SpokenDialogueState::proposeToRemove('des pâtes', $options, 'pâtes');
        $closed = SpokenDialogueState::proposeToRemove('des pâtes', $options, 'pâtes', otherSideTried: true);
        $this->assertSame('Option 1, pâte brisée. Option 2, pâte sablée. Option 3, un repas.', VoiceReplies::question($open));
        $this->assertSame('Option 1, pâte brisée. Option 2, pâte sablée.', VoiceReplies::question($closed));
        $this->assertSame("Il n'y a pas de pâtes dans ta liste. C'est un repas ?", VoiceReplies::question(SpokenDialogueState::proposeToRemove('des pâtes', [], 'pâtes')));
        $this->assertSame('Lequel ? Option 1, pâte brisée. Option 2, pâte sablée. Option 3, un repas.', VoiceReplies::whichAgain($open));
        $this->assertSame('Lequel ? Option 1, pâte brisée. Option 2, pâte sablée.', VoiceReplies::whichAgain($closed));
    }

    public function testNoRemovalReplyIsLongOrDoesTheJargonEvenWithRealisticNames(): void
    {
        // Given : des noms de trois mots
        $name = 'hachis parmentier maison';
        $names = ['gratin de pâtes', 'gratin de courgettes', 'gratin dauphinois'];
        $options = array_map(static fn(string $recipe): DialogueOption => new DialogueOption('r', $recipe), $names);
        $replies = [
            VoiceReplies::mealRemoved($name),
            VoiceReplies::unknownMealToRemove($name, $names, true),
            VoiceReplies::unknownMealToRemove($name, [], true),
            VoiceReplies::unknownMealToRemove($name, [], false),
            VoiceReplies::unknownItemToRemove($name, $names, true),
            VoiceReplies::unknownItemToRemove($name, [], true),
            VoiceReplies::nothingFoundInList($name),
            VoiceReplies::question(SpokenDialogueState::chooseMealToRemove($name, $options)),
            VoiceReplies::whichAgain(SpokenDialogueState::chooseMealToRemove($name, $options)),
            VoiceReplies::notUnderstood(SpokenDialogueState::chooseMealToRemove($name, $options)),
            VoiceReplies::question(SpokenDialogueState::proposeToRemove($name, $options, $name)),
            // Deux repas de même nom, distingués par leur nombre de personnes (VOX-306)
            VoiceReplies::question(SpokenDialogueState::chooseMealToRemove($name, [new DialogueOption('a', $name . ' pour 4'), new DialogueOption('b', $name . ' pour 12')])),
            VoiceReplies::whichAgain(SpokenDialogueState::chooseMealToRemove($name, [new DialogueOption('a', $name . ' pour 4'), new DialogueOption('b', $name . ' pour 12')])),
            VoiceReplies::whichAgain(SpokenDialogueState::proposeToRemove($name, $options, $name)),
            VoiceReplies::notUnderstood(SpokenDialogueState::proposeToRemove($name, $options, $name)),
        ];

        foreach ($replies as $reply) {
            // Then : cinq phrases au plus (« Je n'ai pas compris. » puis une question de trois), 15 mots chacune, tutoiement, jamais de relance
            $sentences = $this->sentences($reply);
            $this->assertLessThanOrEqual(5, count($sentences), $reply);
            foreach ($sentences as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
            $this->assertStringNotContainsString('%', $reply);
            $this->assertStringNotContainsString('!', $reply);
            $this->assertStringNotContainsStringIgnoringCase('autre chose', $reply);
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(vous|votre|vos)(?![\p{L}])/u', mb_strtolower($reply), $reply);
        }
    }

    public function testTheAnswersToAnItemAddedToTheListOfATypeNameTheList(): void
    {
        // Given : la viande hachée va dans « Boucherie » (ADR 0036, LST-008)
        $single = new AddedLine(1.0, 1.0, 'unite', 'unité', listName: 'Boucherie');

        // Then : le critère du ticket, et les variantes (quantité, total, choix deviné, proposition choisie, produit créé)
        $this->assertSame("C'est ajouté à boucherie.", VoiceReplies::added('viande hachée', 'viande', true, false, false, $single));
        $this->assertSame("C'est ajouté à boucherie : 3 croquettes.", VoiceReplies::added('croquette', 'animal', true, false, false, new AddedLine(3.0, 3.0, 'unite', 'unité', listName: 'Boucherie')));
        $this->assertSame("C'est ajouté à boucherie : 2 kilos de viande hachée.", VoiceReplies::added('viande hachée', 'viande', true, false, false, new AddedLine(2.0, 2.0, 'kilo', 'kilo', unitCited: true, listName: 'Boucherie')));
        $this->assertSame("C'est ajouté à boucherie, tu en as maintenant 5.", VoiceReplies::added('viande hachée', 'viande', true, false, false, new AddedLine(1.0, 5.0, 'unite', 'unité', existed: true, listName: 'Boucherie')));
        $this->assertSame("C'est ajouté à boucherie, tu en as maintenant 3 kilos.", VoiceReplies::added('viande hachée', 'viande', true, false, false, new AddedLine(1.0, 3.0, 'kilo', 'kilo', existed: true, listName: 'Boucherie')));
        $this->assertSame("C'est ajouté à boucherie en kilos, tu en as maintenant 5.", VoiceReplies::added('viande hachée', 'viande', true, false, false, new AddedLine(1.0, 5.0, 'kilo', 'kilo', existed: true, unitSubstituted: true, listName: 'Boucherie')));
        $this->assertSame("J'ai mis viande hachée, viande, à boucherie.", VoiceReplies::added('viande hachée', 'viande', false, false, false, $single));
        $this->assertSame("C'est noté à boucherie : viande hachée. Je m'en souviendrai.", VoiceReplies::remembered('viande hachée', false, false, $single));
        $this->assertSame("C'est noté à boucherie : viande hachée, viande. Je m'en souviendrai.", VoiceReplies::rememberedIn('viande hachée', 'viande', false, false, $single));
        $this->assertSame("C'est créé et noté à boucherie : ciboulette, rayon fruit et légume.", VoiceReplies::created('ciboulette', 'fruit & légume', false, false, new AddedLine(1.0, 1.0, 'unite', 'unité', listName: 'Boucherie')));
        // Un nom trop long à dire avec sa quantité : la liste suffit
        $this->assertSame("C'est ajouté à boucherie charcuterie du marché couvert.", VoiceReplies::added('saucisse de Toulouse fumée au feu de bois', 'viande', true, false, false, new AddedLine(2.0, 2.0, 'kilo', 'kilo', unitCited: true, listName: 'Boucherie charcuterie du marché couvert')));
        // Un compte sans type entend exactement ce qu'il entendait
        $this->assertSame("C'est noté : viande hachée.", VoiceReplies::added('viande hachée', 'viande', true, false, false));
    }

    public function testTheAnswersToARemovalFromTheListOfATypeNameTheList(): void
    {
        $this->assertSame("C'est retiré de boucherie, il t'en reste 2 paquets.", VoiceReplies::removed('lardon', new RemovedLine(1.0, 2.0, 'paquet', 'paquet', listName: 'Boucherie')));
        $this->assertSame("C'est retiré de boucherie : lardon. Il n'y en a plus dans cette liste.", VoiceReplies::removed('lardon', new RemovedLine(1.0, 0.0, 'unite', 'unité', listName: 'Boucherie')));
        $this->assertSame("C'est retiré de boucherie en grammes, il t'en reste 1500 grammes.", VoiceReplies::removed('lardon', new RemovedLine(1000.0, 1500.0, 'gramme', 'gramme', unitCited: true, unitSubstituted: true, listName: 'Boucherie')));
        $this->assertSame("C'est retiré : lardon. Il n'y en a plus dans ta liste.", VoiceReplies::removed('lardon', new RemovedLine(1.0, 0.0, 'unite', 'unité')));
    }

    public function testTheAnswersToAQuestionAboutAProductInSeveralListsGiveOneQuantityPerList(): void
    {
        $this->assertSame('Oui, tu en as 2 paquets dans la liste boucherie.', VoiceReplies::inList(new ListLine('viande hachée', 'viande', 2.0, 'paquet', 'paquet', 'Boucherie')));
        $this->assertSame(
            'Oui : 1 dans ta liste, 2 paquets dans la liste boucherie.',
            VoiceReplies::inLists([new ListLine('viande hachée', 'viande', 1.0, 'unite', 'unité'), new ListLine('viande hachée', 'viande', 2.0, 'paquet', 'paquet', 'Boucherie')]),
        );
        // Trois listes au plus sont dites
        $answer = VoiceReplies::inLists([
            new ListLine('œuf', 'divers', 1.0, 'unite', 'unité'),
            new ListLine('œuf', 'divers', 2.0, 'unite', 'unité', 'Boucherie'),
            new ListLine('œuf', 'divers', 3.0, 'unite', 'unité', 'Marché'),
            new ListLine('œuf', 'divers', 4.0, 'unite', 'unité', 'Épicerie'),
        ]);
        $this->assertSame('Oui : 1 dans ta liste, 2 dans la liste boucherie, 3 dans la liste marché.', $answer);
    }

    public function testThePlannedMealNamesTheListsItWentTo(): void
    {
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes.", VoiceReplies::mealPlanned('Hachis parmentier', 4, false, false));
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes, dans la liste boucherie.", VoiceReplies::mealPlanned('Hachis parmentier', 4, false, false, typedListNames: ['Boucherie'], inMainList: false));
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes, dans ta liste, boucherie et marché.", VoiceReplies::mealPlanned('Hachis parmentier', 4, false, false, typedListNames: ['Boucherie', 'Marché']));
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes, dans boucherie et marché. Je m'en souviendrai.", VoiceReplies::mealPlanned('Hachis parmentier', 4, false, false, remembered: true, typedListNames: ['Boucherie', 'Marché'], inMainList: false));
        $this->assertSame("C'est noté : hachis parmentier, pour 4 personnes, dans 4 listes.", VoiceReplies::mealPlanned('Hachis parmentier', 4, false, false, typedListNames: ['A', 'B', 'C']));
        $this->assertSame(
            "C'est noté : hachis parmentier, pour 4 personnes, dans ta liste et boucherie. Ta liste précédente est partie au drive.",
            VoiceReplies::mealPlanned('Hachis parmentier', 4, true, true, typedListNames: ['Boucherie']),
        );
    }

    public function testEveryAnswerNamingAListStaysShortWithRealisticNames(): void
    {
        // Given : un nom de liste et de produit longs
        $list = 'Boucherie du marché';
        $name = 'Saucisse de Toulouse fumée';
        $answers = [
            VoiceReplies::added($name, 'viande', true, false, false, new AddedLine(1.0, 1.0, 'unite', 'unité', listName: $list)),
            VoiceReplies::added($name, 'viande', true, false, false, new AddedLine(2.0, 2.0, 'kilo', 'kilo', unitCited: true, listName: $list)),
            VoiceReplies::added($name, 'viande', true, false, false, new AddedLine(1.0, 5.0, 'kilo', 'kilo', existed: true, unitSubstituted: true, listName: $list)),
            VoiceReplies::remembered($name, false, false, new AddedLine(1.0, 5.0, 'unite', 'unité', existed: true, listName: $list)),
            VoiceReplies::removed($name, new RemovedLine(2.0, 0.0, 'kilo', 'kilo', unitCited: true, listName: $list)),
            VoiceReplies::removed($name, new RemovedLine(2.0, 3.0, 'kilo', 'kilo', unitCited: true, unitSubstituted: true, listName: $list)),
            VoiceReplies::inList(new ListLine($name, 'viande', 2.0, 'kilo', 'kilo', $list)),
            VoiceReplies::mealPlanned($name, 4, false, false, remembered: true, typedListNames: [$list], inMainList: true),
        ];

        foreach ($answers as $answer) {
            // Then : deux phrases au plus, 15 mots chacune, tutoiement, jamais de relance
            $sentences = $this->sentences($answer);
            $this->assertLessThanOrEqual(2, count($sentences), $answer);
            foreach ($sentences as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
            $this->assertStringNotContainsString('%', $answer);
            $this->assertStringNotContainsStringIgnoringCase('autre chose', $answer);
        }
    }

    public function testTheAnswersToAPartOfAnIngredientSayTheTotalOfTheParentLine(): void
    {
        // Given : « jaune d'œuf » se plie dans la ligne des œufs (ADR 0038 décision 33, SUB-005) ; `total`, l'unité décrivent la ligne du PARENT
        $one = new AddedLine(1.0, 3.0, 'unite', 'unité', existed: true, foldedInto: 'Œuf');
        $many = new AddedLine(3.0, 7.0, 'unite', 'unité', existed: true, foldedInto: 'Œuf');
        $first = new AddedLine(1.0, 1.0, 'unite', 'unité', foldedInto: 'Œuf');

        // Then : « C'est ajouté. Ça fait 3 œufs dans ta liste. »
        $this->assertSame("C'est ajouté. Ça fait 3 œufs dans ta liste.", VoiceReplies::added("jaune d'œuf", 'divers', true, false, false, $one));
        $this->assertSame("C'est ajouté. Ça fait 7 œufs dans ta liste.", VoiceReplies::added("jaune d'œuf", 'divers', true, false, false, $many));
        $this->assertSame("C'est ajouté. Ça fait 1 œuf dans ta liste.", VoiceReplies::added("jaune d'œuf", 'divers', true, false, false, $first));
        $this->assertSame("J'ai mis jaune d'œuf, divers. Ça fait 3 œufs dans ta liste.", VoiceReplies::added("jaune d'œuf", 'divers', false, false, false, $one));
        $this->assertSame("J'ai commencé une nouvelle liste avec 3 jaunes d'œuf.", VoiceReplies::added("jaune d'œuf", 'divers', true, true, false, new AddedLine(3.0, 3.0, 'unite', 'unité', foldedInto: 'Œuf')));
        $this->assertSame(
            "J'ai commencé une nouvelle liste avec jaune d'œuf. Ta liste précédente est partie au drive.",
            VoiceReplies::added("jaune d'œuf", 'divers', true, true, true, $first),
        );
        $this->assertSame("C'est noté, ça fait 3 œufs dans ta liste. Je m'en souviendrai.", VoiceReplies::remembered("jaune d'œuf", false, false, $one));
        $this->assertSame("C'est noté, ça fait 3 œufs dans ta liste. Je m'en souviendrai.", VoiceReplies::rememberedIn("jaune d'œuf", 'divers', false, false, $one));
        // Une quantité qui n'est pas à l'unité se dit avec son unité
        $this->assertSame(
            "C'est ajouté. Ça fait 2 kilos de farine dans ta liste.",
            VoiceReplies::added('semoule', 'épicerie', true, false, false, new AddedLine(1.0, 2.0, 'kilo', 'kilo', existed: true, foldedInto: 'Farine')),
        );
        // Dans la liste d'un type
        $this->assertSame(
            "C'est ajouté à marché. Ça fait 3 œufs.",
            VoiceReplies::added("jaune d'œuf", 'divers', true, false, false, new AddedLine(1.0, 3.0, 'unite', 'unité', existed: true, listName: 'Marché', foldedInto: 'Œuf')),
        );
        $this->assertSame(
            "C'est noté à marché, ça fait 3 œufs. Je m'en souviendrai.",
            VoiceReplies::remembered("jaune d'œuf", false, false, new AddedLine(1.0, 3.0, 'unite', 'unité', existed: true, listName: 'Marché', foldedInto: 'Œuf')),
        );
    }

    public function testRemovingAPartOfAnIngredientSaysWhatIsLeftOfTheParentLine(): void
    {
        // Then : « C'est retiré. Il te reste 2 œufs. » ; la ligne du parent a disparu : « Il n'y a plus d'œuf dans ta liste. »
        $this->assertSame("C'est retiré. Il te reste 2 œufs.", VoiceReplies::removed("jaune d'œuf", new RemovedLine(1.0, 2.0, 'unite', 'unité', foldedInto: 'Œuf')));
        $this->assertSame("C'est retiré. Il te reste 1 œuf.", VoiceReplies::removed("jaune d'œuf", new RemovedLine(1.0, 1.0, 'unite', 'unité', foldedInto: 'Œuf')));
        $this->assertSame("C'est retiré. Il n'y a plus d'œuf dans ta liste.", VoiceReplies::removed("jaune d'œuf", new RemovedLine(2.0, 0.0, 'unite', 'unité', foldedInto: 'Œuf')));
        $this->assertSame(
            "C'est retiré de marché. Il te reste 4 œufs.",
            VoiceReplies::removed("jaune d'œuf", new RemovedLine(1.0, 4.0, 'unite', 'unité', listName: 'Marché', foldedInto: 'Œuf')),
        );
        $this->assertSame(
            "C'est retiré de marché. Il n'y a plus d'œuf dans cette liste.",
            VoiceReplies::removed("jaune d'œuf", new RemovedLine(1.0, 0.0, 'unite', 'unité', listName: 'Marché', foldedInto: 'Œuf')),
        );
        // Un reste négligeable est une ligne disparue
        $this->assertStringStartsWith("C'est retiré. Il n'y a plus", VoiceReplies::removed("jaune d'œuf", new RemovedLine(1.0, 0.004, 'unite', 'unité', foldedInto: 'Œuf')));
    }

    public function testAskingAboutAPartOfAnIngredientSaysWhereItCounts(): void
    {
        $egg = static fn(float $total): ParentLine => new ParentLine('Œuf', $total, 'unite', 'unité');

        // Then : « Oui : 2 jaunes d'œuf, ils comptent dans tes 5 œufs. »
        $this->assertSame("Oui : 2 jaunes d'œuf. Ça compte dans tes 5 œufs.", VoiceReplies::inList(new ListLine("jaune d'œuf", 'divers', 2.0, 'unite', 'unité', foldedInto: $egg(5.0))));
        $this->assertSame("Oui : 1 jaune d'œuf. Ça compte dans tes 5 œufs.", VoiceReplies::inList(new ListLine("jaune d'œuf", 'divers', 1.0, 'unite', 'unité', foldedInto: $egg(5.0))));
        $this->assertSame("Oui : 1 jaune d'œuf. Ça fait 1 œuf dans ta liste.", VoiceReplies::inList(new ListLine("jaune d'œuf", 'divers', 1.0, 'unite', 'unité', foldedInto: $egg(1.0))));
        $this->assertSame(
            "Oui : 2 jaunes d'œuf dans la liste marché. Ça compte dans tes 5 œufs.",
            VoiceReplies::inList(new ListLine("jaune d'œuf", 'divers', 2.0, 'unite', 'unité', 'Marché', $egg(5.0))),
        );
        $this->assertSame(
            'Oui : 2 cuillères de semoule. Ça compte dans tes 3 kilos de farine.',
            VoiceReplies::inList(new ListLine('cuillère de semoule', 'épicerie', 2.0, 'unite', 'unité', foldedInto: new ParentLine('Farine', 3.0, 'kilo', 'kilo'))),
        );
    }

    public function testEveryAnswerAboutAPartOfAnIngredientStaysShortWithRealisticNames(): void
    {
        // Given : des noms et des listes longs
        $parent = 'Gousse de vanille de Madagascar';
        $part = 'Graines de gousse de vanille de Madagascar';
        $list = 'Épicerie fine du marché couvert';
        $answers = [
            VoiceReplies::added($part, 'épicerie', true, false, false, new AddedLine(3.0, 7.0, 'gousse', 'gousse', existed: true, foldedInto: $parent)),
            VoiceReplies::added($part, 'épicerie', false, false, false, new AddedLine(3.0, 7.0, 'gousse', 'gousse', existed: true, foldedInto: $parent)),
            VoiceReplies::added($part, 'épicerie', true, false, false, new AddedLine(3.0, 7.0, 'gousse', 'gousse', existed: true, listName: $list, foldedInto: $parent)),
            VoiceReplies::added($part, 'épicerie', false, false, false, new AddedLine(3.0, 7.0, 'gousse', 'gousse', existed: true, listName: $list, foldedInto: $parent)),
            VoiceReplies::added($part, 'épicerie', true, true, true, new AddedLine(3.0, 3.0, 'gousse', 'gousse', foldedInto: $parent)),
            VoiceReplies::remembered($part, false, false, new AddedLine(3.0, 7.0, 'gousse', 'gousse', existed: true, foldedInto: $parent)),
            VoiceReplies::remembered($part, false, false, new AddedLine(3.0, 7.0, 'gousse', 'gousse', existed: true, listName: $list, foldedInto: $parent)),
            VoiceReplies::remembered($part, true, true, new AddedLine(3.0, 3.0, 'gousse', 'gousse', foldedInto: $parent)),
            VoiceReplies::removed($part, new RemovedLine(3.0, 4.0, 'gousse', 'gousse', foldedInto: $parent)),
            VoiceReplies::removed($part, new RemovedLine(3.0, 0.0, 'gousse', 'gousse', foldedInto: $parent)),
            VoiceReplies::removed($part, new RemovedLine(3.0, 4.0, 'gousse', 'gousse', listName: $list, foldedInto: $parent)),
            VoiceReplies::removed($part, new RemovedLine(3.0, 0.0, 'gousse', 'gousse', listName: $list, foldedInto: $parent)),
            VoiceReplies::inList(new ListLine($part, 'épicerie', 2.0, 'unite', 'unité', foldedInto: new ParentLine($parent, 5.0, 'gousse', 'gousse'))),
            VoiceReplies::inList(new ListLine($part, 'épicerie', 2.0, 'unite', 'unité', $list, new ParentLine($parent, 5.0, 'gousse', 'gousse'))),
        ];

        foreach ($answers as $answer) {
            // Then : deux phrases au plus, 15 mots chacune, tutoiement, jamais de relance
            $sentences = $this->sentences($answer);
            $this->assertLessThanOrEqual(2, count($sentences), $answer);
            foreach ($sentences as $sentence) {
                $this->assertLessThanOrEqual(15, count(preg_split('/\s+/u', $sentence)), $sentence);
            }
            $this->assertStringNotContainsString('%', $answer);
            $this->assertStringNotContainsStringIgnoringCase('autre chose', $answer);
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(vous|votre|vos)(?![\p{L}])/u', mb_strtolower($answer), $answer);
        }
    }

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // Lire la liste à voix haute (ADR 0029 décision 15)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    public function testTheListQuestionNumbersEveryChoiceInItsOwnSentence(): void
    {
        // Given
        $state = SpokenDialogueState::chooseList([new DialogueOption('main', 'ta liste'), new DialogueOption('l-1', 'boucherie'), new DialogueOption('all', 'toutes les listes')]);

        // Then : la question, puis une phrase courte par choix, « toutes » en dernier
        $this->assertSame('Quelle liste ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes.', VoiceReplies::question($state));
        $this->assertSame("Je n'ai pas compris. Quelle liste ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes.", VoiceReplies::notUnderstood($state));
        $this->assertSame('Laquelle ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes.', VoiceReplies::whichAgain($state));
        foreach ($this->sentences(VoiceReplies::question($state)) as $sentence) {
            $this->assertLessThanOrEqual(15, str_word_count($sentence), $sentence);
        }
    }

    public function testTheContentsOfAListAreReadWithTheirQuantitiesAndUnits(): void
    {
        // Given : un produit seul, des unités, une autre unité
        $section = new SpokenListSection('main-id', null, [
            new ListLine('Pain', 'Boulangerie', 1.0, 'unite', 'unité'),
            new ListLine('Tomate', 'Fruit & légume', 3.0, 'unite', 'unité'),
            new ListLine('Pâtes', 'Épicerie', 2.0, 'paquet', 'paquet'),
            new ListLine('Huile', 'Épicerie', 1.0, 'litre', 'litre'),
            new ListLine('Ail', 'Fruit & légume', 1.5, 'kilo', 'kilo'),
        ]);

        // Then : « pain » (une seule unité ne se dit pas), « 3 tomates », « 2 paquets de pâtes », « 1 litre d'huile », « 1,5 kilo d'ail »
        $this->assertSame("Dans ta liste : pain, 3 tomates, 2 paquets de pâtes, 1 litre d'huile et 1,5 kilo d'ail.", VoiceReplies::listContents([$section], all: false));
    }

    public function testEachListWithSomethingToBuyHasItsSentenceAndTheEmptyOnesAreSkipped(): void
    {
        // Given
        $main = new SpokenListSection('main-id', null, [new ListLine('Pain', 'Boulangerie', 1.0, 'unite', 'unité')]);
        $empty = new SpokenListSection('l-1', 'marché', []);
        $butcher = new SpokenListSection('l-2', 'boucherie', [new ListLine('Lardon', 'Viande', 2.0, 'unite', 'unité')]);

        // Then
        $this->assertSame('Dans ta liste : pain. Dans la liste boucherie : 2 lardons.', VoiceReplies::listContents([$main, $empty, $butcher], all: true));
        $this->assertSame("Il n'y a rien à acheter dans la liste marché.", VoiceReplies::listContents([$empty], all: false));
        $this->assertSame("Il n'y a rien à acheter dans tes listes.", VoiceReplies::listContents([new SpokenListSection('a', null, []), $empty], all: true));
    }

    public function testALongListStopsAfterThirtyProductsAndCountsTheRest(): void
    {
        // Given : 31 produits, puis 40
        $make = static fn(int $count): SpokenListSection => new SpokenListSection('a', null, array_map(static fn(int $i): ListLine => new ListLine("produit $i", 'Divers', 1.0, 'unite', 'unité'), range(1, $count)));

        // Then : un seul reste se dit « Et 1 autre. », plusieurs « Et N autres. »
        $this->assertStringEndsWith('produit 30. Et 1 autre.', VoiceReplies::listContents([$make(31)], all: false));
        $this->assertStringEndsWith('Et 10 autres.', VoiceReplies::listContents([$make(40)], all: false));
        $this->assertStringEndsNotWith('autre.', VoiceReplies::listContents([$make(30)], all: false));
    }

    public function testANameReadAloudIsCleanedLikeEveryOtherSpokenName(): void
    {
        // Given : un nom de liste et un produit avec des caractères de contrôle et un « & »
        $section = new SpokenListSection('l-1', "bou\u{0007}cherie", [new ListLine("fruit & légume\u{0007}", 'Divers', 1.0, 'unite', 'unité')]);

        // Then
        $this->assertSame('Dans la liste bou cherie : fruit et légume.', VoiceReplies::listContents([$section], all: false));
    }
}
