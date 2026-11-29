# DRV-772 — Ne plus proposer, dans le choix, un produit « Plus en stock » ou « Bientôt disponible » (Leclerc)

- **Dépôt** : front (agent `drive-agent/` ; puis une version de l'application)
- **Jalon** : M7 Plusieurs enseignes (constat du propriétaire à l'usage, 2026-11-29, sur Leclerc)
- **Taille** : M
- **Statut** : à faire
- **Lire d'abord** : [DRV-635](DRV-635-disponibilite-introuvable-n-est-pas-indisponible.md) (point 7 et « Complément du 2026-10-19 », la règle que ce ticket amende), [DRV-644](DRV-644-enregistrer-le-choix-refuse-et-expliquer.md) (ce que devient un produit choisi mais refusé par le panier), [DRV-754](../spikes/DRV-754-rapport.md) (Leclerc se lit désormais par le site mobile), `docs/drive/principes-produit.md`, skills `repas-agent-dev` et `repas-po`.

## Constat (propriétaire, Leclerc, 2026-11-29)

Une liste vient d'être envoyée au drive. Deux ketchups, deux sirops et des vermicelles ont été **proposés dans l'écran de choix et choisis**, mais n'ont pas pu être mis au panier : ils ne sont pas disponibles (le propriétaire pense qu'ils portent « Bientôt disponible »). Sa question : « comment se fait-il qu'ils étaient dans la liste ? ». Ce qui le gêne le plus : **on lui propose des produits qui ne sont pas disponibles**.

Deuxième constat, secondaire : un produit indisponible s'affiche avec une **image blanche** (sans photo), alors que le même produit se voyait parfois juste en dessous avec son image.

## Cause (relue dans le code, 2026-11-29)

Ce n'est pas un défaut : c'est la règle de DRV-635 point 7 (2026-10-19), « le panier tranche, pas l'étiquette ». `drive-agent/src/flow/phase-b.ts` marque `state: 'out'` un produit dont `saysOutOfStock(candidate)` est vrai (`stock === 0` ou « Bientôt disponible », `leclerc/candidate.ts`), et `drive-agent/src/ui/picker.ts` le laisse **choisissable** avec la ligne « Plus en stock. ». Le panier le refuse ensuite (DRV-644 : le produit est mémorisé comme choisi et la fin du passage dit « enregistré mais pas au panier »).

La raison de la règle était un désaccord mesuré entre le site **ordinateur** de Leclerc (« Bientôt disponible », sans bouton) et le site **mobile** (disponible, avec son « + ») pour un même produit du même magasin. **Depuis DRV-754 (2026-11-01) l'agent lit et remplit le panier par le site mobile** : l'étiquette qu'il lit est celle du site qui décide, et le désaccord d'origine n'a plus lieu d'être. Aujourd'hui la règle ne fait que proposer ce que le panier refusera.

L'image blanche : `photoFrame` (`ui/photo.ts`) ne montre **aucun cadre** quand le produit n'a pas d'adresse de photo affichable (règle de DRV-633 : aucune trace, pas d'icône cassée). Hypothèse **non vérifiée** : le site ne donne pas de vignette (`sUrlVignetteProduit`) à un produit en rupture, ce qui explique la fiche sans photo ; la fiche voisine avec photo serait alors l'autre version du produit, disponible.

## Décision (PO)

Amender DRV-635 point 7 : **un produit que le site dit en rupture (`stock === 0` ou « Bientôt disponible ») n'est plus proposé dans l'écran de choix.** Le produit habituel déjà mémorisé garde son traitement actuel (point 8 de DRV-635 : tenté **une fois** au panier, le panier décide).

## À faire

1. **Ne plus proposer** : dans la construction de la liste du choix (phase B, `phase-b.ts`, la fonction qui calcule `state` de chaque fiche), écarter les produits pour lesquels `saysOutOfStock` est vrai, **avant** le tri, les filtres et les comptes de la rangée de rayons (DRV-647) : un rayon ne compte et ne montre que ce qui se choisit. Même règle pour la recherche que la personne relance dans l'écran (« Cherche-le »).
2. **Rien de disponible** : si tous les produits trouvés pour un article sont en rupture, la personne n'arrive pas sur une liste vide sans explication. Réutiliser l'écran et le texte existants d'une recherche sans résultat quand ils conviennent ; sinon **un seul** texte nouveau (tutoiement, 15 mots au plus, nom de l'enseigne en paramètre, glossaire de `repas-po`), du genre « Rien n'est disponible pour l'instant. Cherche autre chose. », avec la recherche préremplie comme aujourd'hui. Aucun compteur « N produits indisponibles ».
3. **Défense en profondeur** (`phase-b.ts`, le contrôle `!candidate || refused.has(id)`) : un message qui imposerait un produit en rupture est refusé comme un produit écarté (même phrase, rien n'est écrit). Retirer le commentaire « Un produit « Plus en stock » se choisit » et l'état `out` de `PickerItem` s'ils n'ont plus de cas : pas de code mort.
4. **Inchangé, à prouver par les tests existants** : phase A (produit habituel : une tentative au panier avant de le dire indisponible, `OUT_OF_STOCK` / `NOT_FOUND` / `CART_REFUSED`), fin de passage de DRV-644 pour un produit refusé par le panier (le panier peut refuser un produit que le site disait disponible), protocole (aucune clé nouvelle), Auchan, **qui ne change pas du tout** : son adaptateur met `stock: 0` à tout produit « pas clairement disponible » (offre d'un autre vendeur, promotion, mention « Dans mon drive » absente), une **devinette prudente** que le panier tranche (DRV-714 n'a jamais vu de valeur « indisponible » chez Auchan). Le filtre ne vaut donc que pour une enseigne dont l'étiquette de stock est une **mesure** (Leclerc : `iQteDisponible`, « Bientôt disponible »), dite par une capacité de l'adaptateur dans le registre d'enseignes, jamais par un test sur le nom de l'enseigne. Les tests d'Auchan passent tels quels.
5. **Image blanche** : **ne rien changer à `photoFrame`** (DRV-633). Après le point 1, les fiches en rupture n'apparaissent plus. Dans le rapport, dire d'après le code et les fixtures si l'hypothèse tient (un produit en rupture n'a-t-il pas d'adresse de photo dans les exemples réels déjà versionnés ?) ; si un produit **disponible** dont la photo est valide s'affichait sans cadre, c'est un autre défaut : le décrire dans le rapport, ne pas le corriger ici. Aucun dédoublonnage de produits.
6. Nouvelle version de l'agent, empreinte recalculée (`repas-agent-dev`), puis une version de l'application (patch) : l'agent est embarqué, le protocole ne change pas, aucun ordre site / application à tenir.

## Critères d'acceptation

- Étant donné des résultats de recherche où trois produits sont « Bientôt disponible » (`comingSoon`) ou à stock nul : quand l'écran de choix s'affiche, alors ces produits n'y sont pas, ni dans le tri, ni dans les filtres, ni dans les comptes des rayons.
- Étant donné qu'aucun résultat n'est disponible : alors le texte « rien de disponible » s'affiche avec la recherche préremplie, l'article peut être passé ou cherché autrement.
- Étant donné un produit habituel mémorisé que le site dit en rupture : alors l'agent le tente encore une fois au panier, comme avant.
- Étant donné un produit disponible que le panier refuse : alors la fin de passage le dit comme avant (DRV-644).
- Le résultat renvoyé à Repas ne contient aucune clé nouvelle (test).

## Tests exigés

Vitest : construction de la liste (stock nul, `comingSoon`, mélange, tous en rupture), comptes de rayons, défense en profondeur ; jsdom : écran « rien de disponible » ; faux Leclerc : un scénario où la recherche renvoie un produit en rupture et un disponible. **Suite e2e : rien de plus que le flux critique, budget total de 5 minutes à ne pas dépasser** (mémoire du propriétaire : DRV-767). `make check`, `make agent-verify`, captures lues avant fusion.

## Definition of Done

Celle du dépôt front ; agent incrémenté, empreinte recalculée ; version de l'application publiée par l'assistant principal (étiquette `android-vX.Y.Z`, approbation du propriétaire) ; **recette réelle du propriétaire sur Leclerc** avec ketchup, sirop et vermicelles : ces produits ne sont plus proposés quand ils sont en rupture, et une liste qui n'en contient plus se remplit sans produit refusé par le panier.

## Pièges connus

- Ne pas confondre l'**étiquette** (`saysOutOfStock`) et la **réponse du panier** : le panier peut encore refuser un produit que le site disait disponible (DRV-644), ce chemin reste.
- Ne contacter aucun site d'enseigne (consignes) : tout se teste sur le faux Leclerc.
