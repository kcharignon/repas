<?php

namespace Repas\Voice\Domain\Model;

/**
 * La réponse parlée à une demande de lecture de la liste (ADR 0029 décision 15) : ce qu'Alexa dit, si la séance reste ouverte, et — quand elle pose la
 * question « quelle liste ? » — l'état du dialogue et ce qu'elle répète après un silence.
 */
final readonly class SpokenListRead
{
    public function __construct(
        public string $speech,
        public bool $keepSessionOpen,
        public ?SpokenDialogueState $nextState = null,
        public ?string $reprompt = null,
    ) {
    }

    /** Une affirmation seule : la séance reste ouverte, sans relance, quand elle l'était ; sinon elle se ferme. */
    public static function said(string $speech, bool $keepSessionOpen): self
    {
        return new self($speech, $keepSessionOpen);
    }
}
