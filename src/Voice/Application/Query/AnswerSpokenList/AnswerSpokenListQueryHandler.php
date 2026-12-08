<?php

namespace Repas\Voice\Application\Query\AnswerSpokenList;

use Repas\Voice\Application\Port\ListContentsQueryPort;
use Repas\Voice\Application\Query\ReadSpokenList\SpokenListReadDTO;
use Repas\Voice\Domain\Model\SpokenAnswerKind;
use Repas\Voice\Domain\Model\SpokenListRead;
use Repas\Voice\Domain\Model\VoiceReplies;
use Repas\Voice\Domain\Service\SpokenAnswerInterpreter;
use Repas\Voice\Domain\Service\SpokenListReader;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Fait avancer le dialogue « quelle liste ? » d'un pas (ADR 0029 décision 15) : la réponse est comprise d'après l'état par `SpokenAnswerInterpreter` (pur),
 * puis la liste choisie (ou toutes) est lue, ou la question est reposée, ou on abandonne. Une lecture, de bout en bout : rien n'est écrit, aucune liste
 * n'est créée, et une nouvelle demande dite au milieu de la question n'est pas traitée (elle n'est pas comprise : on redemande, puis on abandonne). La
 * séance se ferme dès que la liste est lue.
 *
 * Les listes ne sont lues qu'une fois la réponse comprise (une réponse incomprise ou un « non » ne lit rien). Le choix de l'état n'est jamais cru : il ne
 * sert qu'à trier les listes en cours de l'utilisateur (`SpokenListReader::read`).
 */
#[AsMessageHandler(bus: 'query.bus')]
final readonly class AnswerSpokenListQueryHandler
{
    public function __construct(
        private ListContentsQueryPort $contents,
        private SpokenAnswerInterpreter $interpreter,
        private SpokenListReader $reader,
    ) {
    }

    public function __invoke(AnswerSpokenListQuery $query): SpokenListReadDTO
    {
        $answer = $this->interpreter->interpret($query->request, $query->state);

        $read = match ($answer->kind) {
            SpokenAnswerKind::PICK_OPTION => $this->reader->read($this->contents->sections($query->userId), $answer->option ?? throw new \LogicException('PICK_OPTION sans proposition.'), sessionIsOpen: false),
            SpokenAnswerKind::ABANDON => SpokenListRead::said(VoiceReplies::DECLINED_LIST, false),
            SpokenAnswerKind::REPEAT => $this->reader->repeat($query->state),
            SpokenAnswerKind::WHICH_ONE => $this->reader->missed($query->state, VoiceReplies::whichAgain($query->state)),
            default => $this->reader->missed($query->state, VoiceReplies::notUnderstood($query->state)),
        };

        return new SpokenListReadDTO($read->speech, $read->keepSessionOpen, $read->nextState, $read->reprompt);
    }
}
