<?php

namespace Repas\Voice\Application\Query\ReadSpokenList;

use Repas\Voice\Domain\Model\SpokenDialogueState;

/**
 * La réponse parlée à une demande de lecture de la liste (ADR 0029 décision 15), précalculée (`VoiceReplies`) : ce qu'Alexa dit, si la séance reste
 * ouverte, et — quand elle demande « quelle liste ? » — l'état du dialogue et ce qu'elle répète après un silence.
 */
final readonly class SpokenListReadDTO
{
    public function __construct(
        public string $speech,
        public bool $keepSessionOpen,
        public ?SpokenDialogueState $nextState = null,
        public ?string $reprompt = null,
    ) {
    }
}
