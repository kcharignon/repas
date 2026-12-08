<?php

namespace Repas\Repas\Domain\Model;

/**
 * Ce qu'il reste à acheter dans UNE des listes de courses en cours d'un utilisateur, tel que la commande vocale le lit à voix haute (ADR 0029 décision 15) :
 * la liste (son identifiant, et son nom quand ce n'est pas la liste principale) et ses lignes non cochées. Une valeur lue, jamais un agrégat.
 *
 * Les lignes sont celles que l'application montre : une ligne cochée est déjà dans le panier, elle ne se lit pas ; une PARTIE d'ingrédient n'est jamais une
 * ligne (la ligne de son parent porte le total) ; la quantité est celle À ACHETER (arrondie au supérieur, `PurchaseQuantity`), pas la quantité exacte que
 * la base garde. Triées par nom, sans tenir compte des accents ni de la casse.
 */
final readonly class ActiveListSection
{
    /**
     * @param string                $id    l'identifiant de la liste
     * @param ?string               $name  le nom qu'on lui donne à voix haute quand ce n'est PAS la liste principale (celui de sa liste, à défaut de son type) ;
     *                                     `null` : la liste principale
     * @param list<ActiveListLine>  $lines les lignes non cochées
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public array $lines,
    ) {
    }
}
