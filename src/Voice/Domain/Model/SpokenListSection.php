<?php

namespace Repas\Voice\Domain\Model;

/**
 * Ce qu'il reste à acheter dans UNE liste de courses en cours de l'utilisateur, telle qu'Alexa la lit à voix haute (ADR 0029 décision 15) : la liste, et
 * ses lignes non cochées à leur quantité à acheter, déjà triées par nom.
 */
final readonly class SpokenListSection
{
    /**
     * @param string         $id    l'identifiant de la liste
     * @param ?string        $name  le nom de la liste quand ce n'est PAS la liste principale (celui qu'on lui donne à voix haute) ; `null` : la liste principale
     * @param list<ListLine> $lines les lignes à acheter
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public array $lines,
    ) {
    }

    public function isMain(): bool
    {
        return $this->name === null;
    }

    /** Le choix que la question « quelle liste ? » offre pour cette liste : `main` pour la liste principale, sinon l'identifiant de la liste. */
    public function choice(): DialogueOption
    {
        return $this->isMain()
            ? new DialogueOption(SpokenListChoice::MAIN, VoiceReplies::MAIN_LIST)
            : new DialogueOption($this->id, $this->name ?? '');
    }
}
