<?php

namespace Repas\Repas\Application\OpenHostService;

/**
 * Les listes de courses en cours d'un utilisateur et ce qu'il reste à acheter dans chacune, publié par `Repas` pour un autre contexte (ADR 0029
 * décision 15) : aucune liste en cours (envoyée au drive ou non), ou une section par liste en cours, la principale d'abord. Jamais un modèle de domaine.
 */
final readonly class ActiveListSectionsDTO
{
    /**
     * @param bool                       $hasList  l'utilisateur a au moins une liste en cours
     * @param list<ActiveListSectionDTO> $sections une par liste en cours (aucune sans liste en cours)
     * @param bool                       $listSent aucune liste en cours, mais l'utilisateur en a une envoyée au drive
     */
    public function __construct(
        public bool $hasList,
        public array $sections,
        public bool $listSent,
    ) {
    }
}
