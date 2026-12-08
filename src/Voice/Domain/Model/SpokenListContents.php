<?php

namespace Repas\Voice\Domain\Model;

/**
 * Les listes de courses en cours de l'utilisateur et ce qu'il reste à acheter dans chacune, telles que la lecture vocale en a besoin (ADR 0029 décision 15) :
 * aucune liste en cours (avec, le cas échéant, le fait qu'une liste est partie au drive : jamais lue), ou une section par liste en cours, la principale
 * d'abord. Un seul cas à la fois.
 */
final readonly class SpokenListContents
{
    /**
     * @param list<SpokenListSection> $sections
     */
    private function __construct(
        public bool $hasList,
        public bool $listSent,
        public array $sections,
    ) {
    }

    /** Aucune liste en cours, ni envoyée au drive. */
    public static function noList(): self
    {
        return new self(false, false, []);
    }

    /** Aucune liste en cours, mais une liste envoyée au drive : elle n'est jamais lue. */
    public static function sentList(): self
    {
        return new self(false, true, []);
    }

    /**
     * @param non-empty-list<SpokenListSection> $sections
     */
    public static function of(array $sections): self
    {
        return new self(true, false, $sections);
    }

    /**
     * Les choix de la question « quelle liste ? » : chaque liste, puis « toutes les listes », dans l'ordre où Alexa les numérote.
     *
     * @return list<DialogueOption>
     */
    public function choices(): array
    {
        return [
            ...array_map(static fn(SpokenListSection $section): DialogueOption => $section->choice(), $this->sections),
            new DialogueOption(SpokenListChoice::ALL, VoiceReplies::ALL_LISTS),
        ];
    }
}
