<?php

namespace Repas\Voice\Application\Query\AnswerSpokenList;

use Repas\Shared\Application\Interface\QueryInterface;
use Repas\Voice\Domain\Model\AlexaRequest;
use Repas\Voice\Domain\Model\SpokenDialogueState;

/**
 * La réponse à « quelle liste ? » (ADR 0029 décision 15) : l'état du dialogue (entrée non fiable, lue par `SpokenDialogueState::fromArray`) et la requête
 * d'Alexa que `SpokenAnswerInterpreter` comprend d'après lui. Une lecture : rien n'est écrit. `userId` vient du jeton d'accès résolu.
 */
final readonly class AnswerSpokenListQuery implements QueryInterface
{
    public function __construct(
        public string $userId,
        public AlexaRequest $request,
        public SpokenDialogueState $state,
    ) {
    }
}
