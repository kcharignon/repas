<?php

namespace Repas\Repas\Application\OpenHostService;

/**
 * Ce qu'il reste à acheter dans UNE liste de courses en cours d'un utilisateur, publié par `Repas` pour un autre contexte (ADR 0029 décision 15) : la liste
 * (identifiant, et nom quand ce n'est pas la liste principale) et ses lignes non cochées, à leur quantité à acheter. Jamais un modèle de domaine.
 */
final readonly class ActiveListSectionDTO
{
    /**
     * @param string                $id    l'identifiant de la liste
     * @param ?string               $name  le nom de la liste quand ce n'est pas la liste principale ; `null` : la liste principale
     * @param list<ActiveListLineDTO> $lines les lignes non cochées, triées par nom
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public array $lines,
    ) {
    }
}
