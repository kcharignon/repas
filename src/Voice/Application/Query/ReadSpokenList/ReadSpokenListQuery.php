<?php

namespace Repas\Voice\Application\Query\ReadSpokenList;

use Repas\Shared\Application\Interface\QueryInterface;

/**
 * « Lis-moi ma liste » (ADR 0029 décision 15) : lire ce qu'il reste à acheter dans la ou les listes de courses en cours de l'utilisateur. Une lecture : rien
 * n'est écrit, aucune liste n'est créée. `userId` vient du jeton d'accès résolu, jamais du corps de la requête.
 */
final readonly class ReadSpokenListQuery implements QueryInterface
{
    public function __construct(
        public string $userId,
        /** La liste que l'utilisateur a nommée (créneau `list`), `null` s'il n'en a pas nommé. */
        public ?string $listPhrase,
        /** La séance était déjà ouverte : elle le reste, sans rien redemander. Sinon (appel direct), elle se ferme. */
        public bool $sessionIsOpen,
    ) {
    }
}
