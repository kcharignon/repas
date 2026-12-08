<?php

namespace Repas\Voice\Domain\Service;

use Repas\Voice\Domain\Model\DialogueOption;
use Repas\Voice\Domain\Model\SpokenDialogueState;
use Repas\Voice\Domain\Model\SpokenListChoice;
use Repas\Voice\Domain\Model\SpokenListContents;
use Repas\Voice\Domain\Model\SpokenListRead;
use Repas\Voice\Domain\Model\SpokenListSection;
use Repas\Voice\Domain\Model\VoiceReplies;

/**
 * Lire la liste à voix haute (ADR 0029 décision 15) : « lis-moi ma liste », « qu'est-ce qu'il y a dans la liste boucherie ». Pur : les listes en cours sont
 * données (`ListContentsQueryPort`, lu par l'appelant), rien n'est lu ni écrit.
 *
 * - aucune liste en cours : « Tu n'as pas de liste en cours. » (« Ta liste est déjà partie au drive. » quand c'est la seule) ;
 * - une seule liste en cours : on la lit, sans rien demander ;
 * - plusieurs, et l'utilisateur a nommé l'une d'elles (« la liste boucherie ») ou toutes : on la lit ; sinon on demande laquelle (« Quelle liste ? Option 1,
 *   ta liste. Option 2, boucherie. Option 3, toutes les listes. »), et la réponse est comprise d'après l'ÉTAT par `SpokenAnswerInterpreter`.
 *
 * La lecture ne dit que ce qu'il reste à acheter (les lignes cochées sont déjà dans le panier). La séance reste ouverte sans rien redemander quand elle
 * l'était (comme toute réponse), seule la question « quelle liste ? » la garde ouverte avec son `reprompt`.
 */
final readonly class SpokenListReader
{
    public function __construct(
        private SpokenAnswerInterpreter $interpreter,
    ) {
    }

    /**
     * @param ?string $requested la liste que l'utilisateur a nommée (créneau `list`), `null` s'il n'en a pas nommé
     */
    public function start(SpokenListContents $contents, ?string $requested, bool $sessionIsOpen): SpokenListRead
    {
        if (!$contents->hasList) {
            return SpokenListRead::said(VoiceReplies::noActiveList($contents->listSent), $sessionIsOpen);
        }
        if (count($contents->sections) === 1) {
            return SpokenListRead::said(VoiceReplies::listContents($contents->sections, all: false), $sessionIsOpen);
        }

        $choices = $contents->choices();
        $named = $requested === null ? null : $this->interpreter->listNamed([$requested], $choices);
        if ($named !== null) {
            return $this->read($contents, $named, $sessionIsOpen);
        }

        $state = SpokenDialogueState::chooseList($choices, $requested);
        $question = VoiceReplies::question($state);

        return new SpokenListRead($question, keepSessionOpen: true, nextState: $state, reprompt: $question);
    }

    /**
     * La liste choisie, ou toutes, lue. Les clés de l'état (`main`, `all`, l'identifiant d'une liste) ne servent qu'à trier les listes de l'utilisateur : une
     * liste qui n'est plus en cours (envoyée, terminée) ou qui n'existe pas est « introuvable ».
     */
    public function read(SpokenListContents $contents, DialogueOption $choice, bool $sessionIsOpen): SpokenListRead
    {
        $sections = array_values(array_filter(
            $contents->sections,
            static fn(SpokenListSection $section): bool => match ($choice->slug) {
                SpokenListChoice::ALL => true,
                SpokenListChoice::MAIN => $section->isMain(),
                default => !$section->isMain() && $section->id === $choice->slug,
            },
        ));
        if ($sections === []) {
            return SpokenListRead::said(VoiceReplies::LIST_GONE, $sessionIsOpen);
        }

        return SpokenListRead::said(VoiceReplies::listContents($sections, all: $choice->slug === SpokenListChoice::ALL), $sessionIsOpen);
    }

    /** La question est reposée (« aide », « répète ») : l'état ne change pas et la demande ne compte pas comme une réponse incomprise. */
    public function repeat(SpokenDialogueState $state): SpokenListRead
    {
        $question = VoiceReplies::question($state);

        return new SpokenListRead($question, keepSessionOpen: true, nextState: $state, reprompt: $question);
    }

    /** Une réponse incomprise : on la redemande, et à la deuxième de suite on abandonne (jamais de boucle sans fin). */
    public function missed(SpokenDialogueState $state, string $retry): SpokenListRead
    {
        $missed = $state->missed();
        if ($missed->hasMissedTooMuch()) {
            return SpokenListRead::said(VoiceReplies::GIVE_UP, false);
        }

        return new SpokenListRead($retry, keepSessionOpen: true, nextState: $missed, reprompt: VoiceReplies::question($missed));
    }
}
