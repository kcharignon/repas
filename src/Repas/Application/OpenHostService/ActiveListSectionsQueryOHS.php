<?php

namespace Repas\Repas\Application\OpenHostService;

use Repas\Repas\Application\Loader\ActiveShoppingListLines;

/**
 * Open Host Service de lecture du contexte `Repas` (ADR 0035) : ce qu'il reste à acheter dans chacune des listes de courses EN COURS de l'utilisateur,
 * pour un appelant qui les lit à voix haute (« lis-moi ma liste », ADR 0029 décision 15). Rien n'est écrit et aucune liste n'est créée. Seules les listes
 * en cours sont lues (la principale et celles des types, ADR 0036) : une liste envoyée au drive, en pause ou terminée n'en est pas une ; sa seule
 * présence se dit (`listSent`, seulement quand aucune liste n'est en cours).
 */
final readonly class ActiveListSectionsQueryOHS
{
    public function __construct(
        private ActiveShoppingListLines $lines,
    ) {
    }

    public function sections(string $userId): ActiveListSectionsDTO
    {
        $sections = $this->lines->sections($userId);
        if ($sections === null) {
            return new ActiveListSectionsDTO(false, [], $this->lines->hasSentList($userId));
        }

        return new ActiveListSectionsDTO(
            true,
            array_map(
                static fn($section): ActiveListSectionDTO => new ActiveListSectionDTO(
                    $section->id,
                    $section->name,
                    array_map(
                        static fn($line): ActiveListLineDTO => new ActiveListLineDTO($line->slug, $line->name, $line->departmentSlug, $line->departmentName, $line->quantity, $line->unitSlug, $line->unitName, $line->listName),
                        $section->lines,
                    ),
                ),
                $sections,
            ),
            false,
        );
    }
}
