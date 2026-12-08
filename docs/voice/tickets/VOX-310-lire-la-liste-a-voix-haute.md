# VOX-310 — Lire la liste de courses à voix haute

- **Dépôt** : back (`Voice`, `Repas`, `docs/voice/skill/`)
- **Jalon** : M3
- **Taille** : L
- **Dépend de** : VOX-304 (consulter la liste), ADR 0036 (plusieurs listes en cours)
- **Statut** : fait (2026-12-08, demande du propriétaire : « je n'arrive pas à demander à Alexa qu'elle me donne tout ce qui est sur la liste en cours ; comme il peut y avoir plusieurs listes en cours, elle doit pouvoir me demander laquelle »)
- **Lire d'abord** : [ADR 0029](../../adr/0029-commande-vocale-alexa.md) décision 15 ; [`../alexa.md`](../alexa.md) § 2 « Lire la liste »

## Contexte

Alexa savait ajouter, retirer, planifier et dire si UN produit est dans la liste (« est-ce qu'il y a des croquettes ? »), pas lire la liste entière. Avec des types de liste (ADR 0036), un compte peut avoir plusieurs listes en cours (la principale et une par type) : « lis-moi ma liste » doit alors demander laquelle.

## Décisions

Voir l'ADR 0029, décision 15. En bref :

1. Une intention, `ReadListIntent` (créneau facultatif `list`, `AMAZON.SearchQuery`) : « lis-moi ma liste », « donne-moi tout ce qui est sur la liste en cours », « qu'est-ce qu'il y a dans la liste », « lis la liste boucherie ».
2. Une lecture de bout en bout (queries `ReadSpokenList` et `AnswerSpokenList`, jamais une commande) : rien n'est écrit, aucune liste n'est créée. Ce que `Repas` publie est `ActiveListSectionsQueryOHS` (une section par liste en cours, ses lignes non cochées, quantités arrondies au supérieur comme l'application, jamais une partie d'ingrédient) ; `Voice` le lit par `ListContentsQueryPort` et son adapter `ListContentsQueryAdapter`.
3. Une seule liste en cours : lue sans question. Plusieurs : « Quelle liste ? Option 1, ta liste. Option 2, boucherie. Option 3, toutes les listes. » (état `DialogueStep::LIST` dans les attributs de séance, entrée non fiable) ; on répond par un rang, un nom de liste, « ma liste », « la principale » ou « toutes ». Une liste nommée dans la demande est lue sans question.
4. La lecture dit ce qu'il reste à acheter (lignes cochées exclues) et s'arrête après trente produits (« Et 12 autres. »). Rien à acheter : « Il n'y a rien à acheter dans ta liste. ». Aucune liste : « Tu n'as pas de liste en cours. » ; liste envoyée au drive seule : « Ta liste est déjà partie au drive. ».

## Critères d'acceptation

- Étant donné un compte sans type de liste, quand il dit « lis-moi ma liste », alors Alexa lit la liste sans rien demander et la séance se ferme (ou reste ouverte, sans relance, si elle l'était).
- Étant donné la liste principale et celle d'un type en cours, quand il dit « lis-moi ma liste », alors Alexa demande laquelle, numérote les choix (« toutes les listes » en dernier) et lit la réponse.
- Étant donné « lis la liste boucherie », alors seule cette liste est lue.
- Aucune écriture, aucune liste créée ; une nouvelle demande dite au milieu de la question n'est pas exécutée ; deux réponses incomprises de suite abandonnent.
- Le modèle d'interaction (`make voice-model`) porte l'intention ; `make voice-nlu-check` rejoue les cas `read-*` après l'envoi du modèle (par le propriétaire ou avec son accord).
