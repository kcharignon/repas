<?php

namespace Repas\Voice\Domain\Model;

/**
 * Les deux choix de la question « quelle liste ? » (ADR 0029 décision 15) qui ne sont pas l'identifiant d'une liste : la liste principale et toutes les
 * listes. Ce sont des clés, jamais des identifiants de la base : le dialogue d'une séance les rend telles qu'il les a écrites, comme une entrée non fiable
 * (elles ne servent qu'à trier les listes de l'utilisateur, jamais à en lire une autre).
 */
final class SpokenListChoice
{
    /** « ta liste » : la liste principale, celle qui n'est pas d'un type. */
    public const string MAIN = 'main';

    /** « toutes les listes ». */
    public const string ALL = 'all';

    private function __construct()
    {
    }
}
