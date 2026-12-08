<?php

namespace Repas\Voice\Application\Port;

use Repas\Voice\Domain\Model\SpokenListContents;

/**
 * Ce que la lecture vocale de la liste demande aux listes de courses en cours de l'utilisateur (ADR 0029 décision 15) : « lis-moi ma liste ». Adapté
 * depuis le contexte `Repas` (ADR 0035). Une lecture : rien n'est écrit et aucune liste n'est créée.
 */
interface ListContentsQueryPort
{
    /**
     * Ce qu'il reste à acheter dans chacune des listes en cours (la principale d'abord, puis celles des types), ou le fait qu'il n'y en a pas.
     */
    public function sections(string $userId): SpokenListContents;
}
