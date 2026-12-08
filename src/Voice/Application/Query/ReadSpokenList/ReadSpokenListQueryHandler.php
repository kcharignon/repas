<?php

namespace Repas\Voice\Application\Query\ReadSpokenList;

use Repas\Voice\Application\Port\ListContentsQueryPort;
use Repas\Voice\Domain\Service\SpokenListReader;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Répond à « lis-moi ma liste » (ADR 0029 décision 15) : une lecture, qui ne modifie rien et ne crée jamais de liste. Les listes en cours sont lues par
 * `ListContentsQueryPort` ; la réponse (la liste lue, ou la question « quelle liste ? » quand plusieurs sont en cours) est décidée par `SpokenListReader`.
 */
#[AsMessageHandler(bus: 'query.bus')]
final readonly class ReadSpokenListQueryHandler
{
    public function __construct(
        private ListContentsQueryPort $contents,
        private SpokenListReader $reader,
    ) {
    }

    public function __invoke(ReadSpokenListQuery $query): SpokenListReadDTO
    {
        $read = $this->reader->start($this->contents->sections($query->userId), $query->listPhrase, $query->sessionIsOpen);

        return new SpokenListReadDTO($read->speech, $read->keepSessionOpen, $read->nextState, $read->reprompt);
    }
}
