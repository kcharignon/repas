<?php

namespace Repas\Voice\Domain\Model;

use Repas\Voice\Domain\Exception\SpokenMealFailure;
use Repas\Voice\Domain\Service\SpokenUnits;


/**
 * Tout ce qu'Alexa dit de la part de Repas (ADR 0029 décision 2, skill `repas-po`) : le catalogue des textes, au même endroit pour
 * qu'on les relise ensemble. La voix est celle du produit : tutoiement, une à deux phrases, 15 mots au plus par phrase, aucun
 * avertissement, aucun mot technique (« ingrédient » n'apparaît que dans « tes ingrédients »). Un proche doit pouvoir dire chaque phrase à voix
 * haute ; `VoiceRepliesTest` impose la longueur et le vocabulaire.
 *
 * Une exception à « deux phrases » : une question À CHOIX (ADR 0029 décision 11, amendée le 2026-11-26 à la demande du propriétaire : « oui » ne disait pas
 * à quelle proposition il répondait). Quand Alexa propose plusieurs choses (les propositions et les issues « un nouveau produit », « une recette », « un
 * produit », « un repas »), chacune est NUMÉROTÉE dans sa propre phrase courte : « Je ne connais pas X. Option 1, A. Option 2, un nouveau produit.
 * Option 3, une recette. » ; on répond « option 2 », « choix 2 » ou « b » (`SpokenDialogueState::exits()` : une seule source pour ce qui est dit et
 * ce qui est compris). Une proposition SEULE, sans issue, reste une question à oui ou non (`ASK_MEAN`). Chaque phrase fait 15 mots au plus ; il y en a
 * une de plus que de choix (`choose()`).
 *
 * La question de l'unité fait aussi trois phrases (`ASK_UNIT`) ; « je le crée ? ou c'est une recette ? » (`ASK_CREATE_OR_MEAL`) aussi.
 *
 * Deux autres écarts, voulus par le propriétaire après le premier essai réel (2026-10-25) : la question de l'unité fait trois phrases (elle dit
 * aussi qu'on peut demander la liste), et la réponse à « lesquels ? » (`choices()`) lit tout le catalogue des rayons ou des unités, jusqu'à
 * 25 noms : deux phrases, dont la première, l'énumération, n'a pas de limite de mots (`VoiceRepliesTest`).
 *
 * Les modèles de phrase (`%s`) reçoivent le nom d'un ingrédient, celui d'un rayon ou la phrase entendue, toujours passés par
 * `speakable()` : bornés en longueur et débarrassés des caractères de contrôle.
 */
final class VoiceReplies
{
    /** La séance s'ouvre (« Alexa, ouvre Jarvis »), ou le nom à ajouter n'a pas été compris. */
    public const string LAUNCH = 'Que veux-tu ajouter ?';
    public const string HELP = 'Dis par exemple : ajoute du pain. Je le mets dans ta liste de courses.';
    public const string FALLBACK = 'Dis par exemple : ajoute du pain.';
    public const string GOODBYE = 'À bientôt.';
    /** Le compte n'est pas lié (jeton absent, inconnu, expiré, liaison retirée ou compte inactif : la requête ne les distingue pas). */
    public const string LINK_ACCOUNT = "Ouvre l'application Alexa pour lier ton compte Repas.";
    /** Plus de 60 requêtes en une minute pour une même liaison. */
    public const string SLOW_DOWN = 'Un instant, réessaie dans une minute.';
    public const string UNSUPPORTED_LANGUAGE = 'Je ne comprends que le français pour le moment.';
    /** Une panne inattendue : jamais le détail, jamais une trace. */
    public const string FAILURE = "Je n'ai pas pu faire ça. Réessaie dans un instant.";

    /** Une quantité que nous ne savons pas écrire (zéro, plus de 99, un décimal) : rien n'est écrit, la demande est à refaire. */
    public const string HOW_MANY = 'Combien ? Redis ta demande avec un nombre de 1 à 99.';

    /** L'article était déjà dans la liste : on l'ajoute et on dit le total (X : « 3 paquets », « 5 »). Remplace « C'est noté » seulement alors. */
    public const string TOTAL_ADDED = "C'est ajouté, tu en as maintenant %s dans ta liste.";
    /** La même, quand l'unité dite n'est pas celle de la ligne (inconnue de l'ingrédient, ou convertie) : on nomme l'unité de la ligne. */
    public const string TOTAL_ADDED_IN_UNIT = "C'est ajouté en %s, tu en as maintenant %s dans ta liste.";
    public const string REMEMBER_PROMISE = "Je m'en souviendrai.";

    // Les listes d'un type (ADR 0036, LST-008) : quand l'article va dans une liste qui n'est pas la liste principale, la réponse nomme la liste
    // (X : « boucherie »). Un compte sans type n'entend jamais ces phrases.

    /** Un article ajouté tout seul (une unité, rien de dit) à la liste d'un type : le nom de la liste suffit. */
    public const string ADDED_TO_LIST = "C'est ajouté à %s.";
    /** Un article ajouté avec une quantité (X : la liste, Y : « 3 croquettes »). */
    public const string ADDED_TO_LIST_ITEM = "C'est ajouté à %s : %s.";
    /** Un choix deviné (X : l'ingrédient, Y : son rayon, Z : la liste). */
    public const string ADDED_TO_LIST_GUESSED = "J'ai mis %s, %s, à %s.";
    /** L'article était déjà dans la liste du type : le total (X : la liste, Y : « 3 paquets »). */
    public const string TOTAL_ADDED_TO_LIST = "C'est ajouté à %s, tu en as maintenant %s.";
    public const string TOTAL_ADDED_IN_UNIT_TO_LIST = "C'est ajouté à %s en %s, tu en as maintenant %s.";
    /** Une proposition choisie, ajoutée à la liste d'un type (X : la liste, Y : l'ingrédient). */
    public const string REMEMBERED_TO_LIST = "C'est noté à %s : %s. Je m'en souviendrai.";
    /** Un départage par le rayon, ajouté à la liste d'un type (X : la liste, Y : l'ingrédient, Z : son rayon). */
    public const string REMEMBERED_IN_TO_LIST = "C'est noté à %s : %s, %s. Je m'en souviendrai.";
    /** Un produit créé puis ajouté à la liste d'un type (X : la liste, Y : l'ingrédient, Z : son rayon). */
    public const string CREATED_TO_LIST = "C'est créé et noté à %s : %s, rayon %s.";
    /** La ligne disparaît de la liste d'un type (X : la liste, Y : ce qui a été retiré). */
    public const string REMOVED_GONE_FROM_LIST = "C'est retiré de %s : %s. Il n'y en a plus dans cette liste.";
    public const string REMOVED_GONE_FROM_LIST_SHORT = "C'est retiré de %s : %s.";
    /** La ligne diminue dans la liste d'un type (X : la liste, Y : ce qui reste). */
    public const string REMOVED_LEFT_FROM_LIST = "C'est retiré de %s, il t'en reste %s.";
    public const string REMOVED_LEFT_IN_UNIT_FROM_LIST = "C'est retiré de %s en %s, il t'en reste %s.";
    /** Consulter : le produit est dans UNE liste d'un type (X : « 2 paquets », Y : la liste). */
    public const string IN_LIST_OF = 'Oui, tu en as %s dans la liste %s.';
    /** Consulter : un même produit est dans plusieurs listes (X : « 1 dans ta liste, 2 dans la liste boucherie »). */
    public const string IN_LISTS = 'Oui : %s.';
    /** La liste principale, dite dans une énumération de listes. */
    public const string MAIN_LIST = 'ta liste';

    /** Lire la liste (ADR 0029 décision 15) : plusieurs listes sont en cours, laquelle lire ? Les choix sont numérotés comme toute question à choix. */
    public const string WHICH_LIST = 'Quelle liste ?';
    /** Le dernier choix de « quelle liste ? » : tout lire. */
    public const string ALL_LISTS = 'toutes les listes';
    /** Lire la liste : « Dans ta liste : pain, 2 paquets de pâtes et 3 tomates. » (X : où, Y : ce qu'il reste à acheter). Une énumération : la seule phrase sans limite de mots. */
    public const string LIST_CONTENTS = 'Dans %s : %s.';
    /** Lire la liste : la lecture s'arrête après `MAX_READ_LINES` produits, le reste se compte seulement. */
    public const string AND_MORE = 'Et %d autres.';
    public const string AND_ONE_MORE = 'Et 1 autre.';
    /** Lire la liste : rien à acheter (X : « ta liste », « la liste boucherie » ou « tes listes »). */
    public const string NOTHING_TO_BUY = "Il n'y a rien à acheter dans %s.";
    /** « Non » à « quelle liste ? ». */
    public const string DECLINED_LIST = "D'accord, je ne lis rien.";
    /** La liste choisie n'est plus en cours (elle a été envoyée ou terminée entre la question et la réponse). */
    public const string LIST_GONE = 'Je ne retrouve plus cette liste.';

    /** Lire la liste : au-delà de ce nombre de produits, Alexa dit combien il en reste sans les lire (une lecture se suit, pas une liste de deux cents lignes). */
    private const int MAX_READ_LINES = 30;

    /** « Enlève » dit sans produit : on ne pose pas de question ouverte (la réponse brève « du pain » serait comprise comme un ajout), on donne l'exemple. */
    public const string REMOVE_EXAMPLE = 'Dis par exemple : enlève du pain.';
    /** « Est-ce qu'il y a » dit sans produit : même règle. */
    public const string CHECK_EXAMPLE = "Dis par exemple : est-ce qu'il y a du pain dans ma liste ?";
    /** Retirer ou consulter ne crée jamais de liste : sans liste active, il n'y a rien à lire ni à retirer. */
    public const string NO_LIST = "Tu n'as pas de liste en cours.";
    /** La seule liste de l'utilisateur est partie au drive : elle n'est ni lue ni modifiée, et la phrase dit pourquoi (plutôt que « pas de liste »). */
    public const string LIST_SENT = 'Ta liste est déjà partie au drive.';
    /** Retirer un produit qui n'est pas dans la liste (X : « de croquette », « d'ail »). */
    public const string NOT_IN_LIST = "Il n'y a pas %s dans ta liste.";
    /** Consulter un produit qui n'est pas dans la liste. */
    public const string NOT_IN_LIST_NO = "Non, il n'y a pas %s dans ta liste.";
    /** La ligne disparaît : tout ce qu'elle contenait est retiré (X : ce qui a été retiré, comme « C'est noté : X »). */
    public const string REMOVED_GONE = "C'est retiré : %s. Il n'y en a plus dans ta liste.";
    /** La même, sans la seconde phrase : quand ce qui a été retiré est long à dire (« 2 cuillères à soupe de crème fraîche épaisse »), la réponse entière reste courte. */
    public const string REMOVED_GONE_SHORT = "C'est retiré : %s.";
    /** La ligne diminue : on dit ce qui reste (X : « 2 paquets », « 3 »). */
    public const string REMOVED_LEFT = "C'est retiré, il t'en reste %s dans ta liste.";
    /** La même, quand l'unité dite n'est pas celle de la ligne (inconnue de l'ingrédient, ou convertie) : on nomme l'unité de la ligne. */
    public const string REMOVED_LEFT_IN_UNIT = "C'est retiré en %s, il t'en reste %s dans ta liste.";
    /** Il refuse de départager des lignes qui se valent : rien n'est retiré. */
    public const string DECLINED_REMOVAL = "D'accord, je ne retire rien.";
    /** Consulter : le produit est dans la liste (X : « 2 paquets », « 3 »). */
    public const string IN_LIST = 'Oui, tu en as %s.';
    /** Consulter : plusieurs lignes portent le produit (X : « 2 tomates en fruit et légume, 1 en surgelé »). */
    public const string IN_LIST_MANY = 'Oui : %s.';

    // Une PARTIE d'ingrédient (« jaune d'œuf », ADR 0038 décision 33) n'est jamais une ligne de la liste : elle se plie dans la ligne de son parent, et les
    // réponses disent le total de cette ligne (X : « 3 œufs »). Un compte qui n'a découpé aucun ingrédient n'entend jamais ces phrases.

    /** Une partie ajoutée : le total de la ligne du parent (X : « 3 œufs »). */
    public const string PART_ADDED = "C'est ajouté. Ça fait %s dans ta liste.";
    /** La même, dans la liste d'un type (X : la liste, Y : « 3 œufs »). */
    public const string PART_ADDED_TO_LIST = "C'est ajouté à %s. Ça fait %s.";
    /** Un choix deviné (X : la partie, Y : son rayon, Z : « 3 œufs »). */
    public const string PART_ADDED_GUESSED = "J'ai mis %s, %s. Ça fait %s dans ta liste.";
    /** Un choix deviné, dans la liste d'un type (X : la partie, Y : son rayon, Z : la liste, T : « 3 œufs »). */
    public const string PART_ADDED_GUESSED_TO_LIST = "J'ai mis %s, %s, à %s. Ça fait %s.";
    /** Une proposition choisie, une partie ajoutée (X : « 3 œufs »). */
    public const string PART_REMEMBERED = "C'est noté, ça fait %s dans ta liste. Je m'en souviendrai.";
    /** La même, dans la liste d'un type (X : la liste, Y : « 3 œufs »). */
    public const string PART_REMEMBERED_TO_LIST = "C'est noté à %s, ça fait %s. Je m'en souviendrai.";
    /** Une partie retirée, la ligne du parent reste (X : « 4 œufs »). */
    public const string PART_REMOVED_LEFT = "C'est retiré. Il te reste %s.";
    /** La même, dans la liste d'un type (X : la liste, Y : « 4 œufs »). */
    public const string PART_REMOVED_LEFT_FROM_LIST = "C'est retiré de %s. Il te reste %s.";
    /** Une partie retirée, la ligne du parent a disparu (X : « d'œuf »). */
    public const string PART_REMOVED_GONE = "C'est retiré. Il n'y a plus %s dans ta liste.";
    /** La même, dans la liste d'un type (X : la liste, Y : « d'œuf »). */
    public const string PART_REMOVED_GONE_FROM_LIST = "C'est retiré de %s. Il n'y a plus %s dans cette liste.";
    /** Une partie retirée de la liste d'un type, trop long à dire en entier (X : la liste). */
    public const string PART_REMOVED_FROM_LIST = "C'est retiré de %s.";
    /** Une partie retirée, trop long à dire en entier. */
    public const string PART_REMOVED = "C'est retiré.";
    /** Consulter : la partie est dans la liste, elle compte dans la ligne du parent (X : « 2 jaunes d'œuf », Y : « 5 œufs »). Sans accord : « ça ». */
    public const string PART_IN_LIST = 'Oui : %s. Ça compte dans tes %s.';
    /** La même, quand la ligne du parent est trop petite pour un « tes » (X : « 1 jaune d'œuf », Y : « 1 œuf »). */
    public const string PART_IN_LIST_SINGLE = 'Oui : %s. Ça fait %s dans ta liste.';

    /** Le nom entendu est celui de l'ingrédient. */
    public const string ADDED_SURE = "C'est noté : %s.";
    /** Le choix est probable ou incertain : Alexa dit ce qu'elle a mis et dans quel rayon, pour que l'erreur se voie. */
    public const string ADDED_GUESSED = "J'ai mis %s, %s.";
    public const string LIST_STARTED = "J'ai commencé une nouvelle liste avec %s.";
    public const string LIST_STARTED_GUESSED = "J'ai commencé une nouvelle liste avec %s, %s.";
    public const string PREVIOUS_LIST_SENT = 'Ta liste précédente est partie au drive.';

    /** Le produit dit est inconnu et des ingrédients de l'utilisateur lui ressemblent : « de quoi tu parles ? », puis chaque choix numéroté. */
    public const string UNKNOWN_ITEM = 'Je ne connais pas %s.';
    /** Un choix numéroté : « option 2 », « choix 2 » ou « b » le choisit. Les propositions d'abord, puis les issues (`SpokenDialogueState::exits()`). */
    public const string OPTION = 'Option %d, %s.';
    /** Une seule proposition et aucune issue : une question à « oui » ou « non ». */
    public const string ASK_MEAN = 'Tu veux dire %s ?';
    /** « Oui » alors qu'il y a plusieurs propositions : laquelle ? (puis les choix numérotés) */
    public const string WHICH_ONE = 'Lequel ?';
    public const string WHICH_ONE_FEMININE = 'Laquelle ?';
    /** Les issues, dites comme des choix de plus. */
    public const string EXIT_NEW_ITEM = 'un nouveau produit';
    public const string EXIT_MEAL = 'une recette';
    public const string EXIT_ITEM = 'un produit';
    public const string EXIT_MEAL_IN_LIST = 'un repas';
    /** Plusieurs ingrédients de l'utilisateur ont le même nom, dans des rayons différents : on demande le rayon (jamais « un nouveau produit »). */
    public const string ASK_TIE_SAME_NAME = '%s : %s ?';
    /** Plusieurs ingrédients se valent par des noms voisins : on cite le nom ET le rayon. */
    public const string ASK_TIE_NAMES = 'Tu veux dire %s ?';
    /** Le produit dit est inconnu et rien ne lui ressemble. */
    public const string ASK_CREATE = 'Je ne connais pas %s. Je le crée ?';
    /** Quand les recettes n'ont pas encore été cherchées, l'issue « ou une recette ? » aiguille l'utilisateur (décision 13). */
    public const string ASK_CREATE_OR_MEAL = "Je ne connais pas %s. Je le crée ? Ou c'est une recette ?";
    public const string ASK_DEPARTMENT = 'Dans quel rayon ? Dis lesquels pour les entendre.';
    public const string ASK_UNIT = 'Quelle unité ? Par exemple pièce, kilo ou litre. Dis lesquelles pour les entendre.';
    /** « Lesquels ? » au rayon : tous les rayons du catalogue (`%s`), puis la question. */
    public const string LIST_DEPARTMENTS = 'Les rayons : %s. Lequel ?';
    /** « Lesquelles ? » à l'unité : toutes les unités du catalogue (`%s`), puis la question. */
    public const string LIST_UNITS = 'Les unités : %s. Laquelle ?';
    public const string ASK_CONFIRM = "Je crée %s, %s, %s. C'est bon ?";
    public const string NOT_UNDERSTOOD = "Je n'ai pas compris.";
    /** Deux réponses incomprises de suite dans la même étape. */
    public const string GIVE_UP = "Je n'ai pas compris. On laisse tomber.";
    /** L'utilisateur refuse de créer le produit. */
    public const string DECLINED = "D'accord, je ne crée rien.";
    /** Il refuse de départager des ingrédients qui se valent : rien n'est ajouté. */
    public const string DECLINED_TIE = "D'accord, je n'ajoute rien.";
    /** Il a choisi une proposition : l'article est ajouté et la phrase retenue. */
    public const string REMEMBERED = "C'est noté : %s. Je m'en souviendrai.";
    public const string LIST_STARTED_REMEMBERED = "J'ai commencé une nouvelle liste avec %s. Je m'en souviendrai.";
    /** Il a départagé des ingrédients de même nom par leur rayon : on répète le rayon, et la phrase est retenue. */
    public const string REMEMBERED_IN = "C'est noté : %s, %s. Je m'en souviendrai.";
    public const string LIST_STARTED_REMEMBERED_IN = "J'ai commencé une nouvelle liste avec %s, %s. Je m'en souviendrai.";
    /** Le produit est créé et ajouté. */
    public const string CREATED = "C'est créé et noté : %s, rayon %s.";
    public const string CREATED_LIST_STARTED = "J'ai créé %s, rayon %s, et commencé une nouvelle liste.";

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // Planifier un repas (ADR 0029 décision 13, VOX-305)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    /** « Planifie » dit sans recette : on ne pose pas de question ouverte (la réponse brève serait comprise comme un produit), on donne l'exemple. */
    public const string MEAL_EXAMPLE = 'Dis par exemple : planifie le repas hachis parmentier.';
    /** Le repas est planifié (X : « hachis parmentier » ; Y : « 4 personnes »). */
    public const string MEAL_PLANNED = "C'est noté : %s, pour %s.";
    public const string MEAL_LIST_STARTED = "J'ai commencé une nouvelle liste avec %s, pour %s.";
    /** Il a choisi une proposition : le repas est planifié et la phrase retenue. */
    public const string MEAL_PLANNED_REMEMBERED = "C'est noté : %s, pour %s. Je m'en souviendrai.";
    public const string MEAL_LIST_STARTED_REMEMBERED = "J'ai commencé une nouvelle liste avec %s, pour %s. Je m'en souviendrai.";
    /** Le repas est planifié dans des listes d'un type (ADR 0036, LST-008 ; X : le repas, Y : « 4 personnes », Z : « dans ta liste, boucherie et marché »). */
    public const string MEAL_PLANNED_IN = "C'est noté : %s, pour %s, %s.";
    public const string MEAL_PLANNED_IN_REMEMBERED = "C'est noté : %s, pour %s, %s. Je m'en souviendrai.";
    /** Au-delà de ce nombre de listes, Alexa ne les nomme plus : elle dit combien. */
    private const int MAX_NAMED_LISTS = 3;
    /** La recette est déjà dans la liste : elle n'y sera pas deux fois ; on demande le nouveau total, ou de ne rien changer (X : le repas, Y : « 4 personnes »). */
    public const string MEAL_ALREADY_PLANNED = 'Le repas %s est déjà prévu pour %s. Tu le veux pour combien, ou on ne change rien ?';
    /** Le nouveau total de personnes est posé. */
    public const string MEAL_SERVINGS_CHANGED = "C'est changé : %s, pour %s.";
    /** Il ne veut rien changer, ou dit le même nombre : rien n'est écrit. */
    public const string MEAL_UNCHANGED = "D'accord, je ne change rien.";
    /** Le repas a disparu de la liste entre la question et la réponse. */
    public const string MEAL_NO_LONGER_PLANNED = "Ce repas n'est plus dans ta liste.";
    /** Il refuse de choisir une recette : rien n'est planifié. */
    public const string DECLINED_MEAL = "D'accord, je ne planifie rien.";
    /** La recette dite est inconnue : jamais de création de recette à la voix. Les propositions, puis l'issue « ou un produit ? » tant que les produits n'ont pas été cherchés. */
    public const string UNKNOWN_RECIPE = 'Je ne trouve pas la recette %s.';
    /** Aucune recette ne ressemble à la phrase : on demande si c'est un produit. */
    public const string ASK_MEAL_ITEM = "Je ne trouve pas la recette %s. C'est un produit ?";
    /** L'utilisateur n'a AUCUNE recette : on le lui dit, au lieu d'un « je ne trouve pas » qui ne l'aide pas (2026-10-26). */
    public const string ASK_MEAL_NO_RECIPES_ITEM = "Tu n'as encore aucune recette dans Repas. C'est un produit ?";
    /** Un ingrédient de la recette n'a pas de conversion vers son unité d'achat : les quantités de la liste ne se calculent pas (X : le nom de la recette). */
    public const string MEAL_MISSING_CONVERSION = 'Je ne peux pas calculer les quantités de %s. Ouvre la recette dans Repas.';
    /** Un ingrédient précis de la recette n'a pas de conversion vers son unité d'achat (comme l'application, qui le montre) : on le nomme. */
    public const string MEAL_MISSING_CONVERSION_OF = "Il manque une conversion pour %s. Ouvre la recette dans Repas.";
    /** La ligne en cause est celle d'une recette UTILISÉE par la recette dite (ADR 0040 décision 16) : on nomme l'ingrédient ET cette recette, c'est elle qu'il faut ouvrir. */
    public const string MEAL_MISSING_CONVERSION_OF_IN = "Il manque une conversion pour %s, dans %s. Ouvre-la dans Repas.";
    /** La recette n'existe plus dans Repas, ou n'est pas à l'utilisateur. */
    public const string MEAL_GONE = 'Je ne retrouve plus cette recette dans Repas.';
    /** Ni produit ni recette ne portent ce nom : plus d'issue. */
    public const string NOTHING_FOUND = "Je ne trouve rien qui s'appelle %s.";

    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————
    // Retirer un repas, et proposer ce que la liste contient quand on ne comprend pas (ADR 0029 décision 12 amendée, VOX-306)
    // ———————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————————

    /** « Enlève » dit avec « le repas » mais sans recette : un exemple, jamais une question ouverte. */
    public const string REMOVE_MEAL_EXAMPLE = 'Dis par exemple : enlève le repas hachis parmentier.';
    /** Le repas quitte la liste (X : « hachis parmentier »). Si seul un nombre de personnes baisse : `MEAL_SERVINGS_CHANGED`. */
    public const string MEAL_REMOVED = "C'est retiré : le repas %s.";
    /** Le repas à retirer n'est pas dans la liste : les repas planifiés qui lui ressemblent, puis l'issue « ou un produit ? » tant que les produits n'ont pas été cherchés. */
    public const string UNKNOWN_MEAL_IN_LIST = 'Je ne trouve pas le repas %s dans ta liste.';
    /** Aucun repas de la liste ne ressemble à la phrase : on demande si c'est un produit. */
    public const string ASK_REMOVE_MEAL_ITEM = "Je ne trouve pas le repas %s dans ta liste. C'est un produit ?";
    /** Le produit à retirer n'est pas dans la liste et la phrase ne désigne aucun de tes produits : les lignes qui lui ressemblent, puis l'issue « ou un repas ? ». */
    public const string UNKNOWN_ITEM_IN_LIST = "Il n'y a pas %s dans ta liste.";
    /** Aucune ligne de la liste ne ressemble à la phrase : on demande si c'est un repas. */
    public const string ASK_REMOVE_ITEM_MEAL = "Il n'y a pas %s dans ta liste. C'est un repas ?";
    /** Ni produit ni repas de la liste ne portent ce nom : plus d'issue. */
    public const string NOTHING_FOUND_IN_LIST = "Je ne trouve rien qui s'appelle %s dans ta liste.";

    /** Au-delà de ce nombre de mots, la réponse « C'est retiré : X. Il n'y en a plus dans ta liste. » perd sa seconde phrase. */
    private const int MAX_REMOVED_WORDS = 15;

    /** Longueur au-delà de laquelle un nom cité est coupé : une réponse parlée reste courte. */
    private const int MAX_SPOKEN_NAME_LENGTH = 60;

    private function __construct()
    {
    }

    /**
     * « a », « a ou b », « a, b ou c » pour des morceaux de phrase déjà prêts à être dits.
     *
     * @param list<string> $parts
     */
    private static function joinSpoken(array $parts): string
    {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : implode(', ', $parts) . ' ou ' . $last;
    }

    /**
     * @param list<DialogueOption> $options
     *
     * @return list<string>
     */
    private static function namesOf(array $options): array
    {
        return array_map(static fn(DialogueOption $option): string => $option->name, $options);
    }

    /**
     * La réponse à un article ajouté. `$isSure` : le nom entendu est exactement celui de l'ingrédient ; sinon Alexa cite aussi le
     * rayon. `$previousListSent` ne compte que si une liste a été créée.
     */
    public static function added(string $ingredientName, string $departmentName, bool $isSure, bool $listCreated, bool $previousListSent, ?AddedLine $line = null): string
    {
        $line ??= AddedLine::single();
        if ($line->foldedInto !== null) {
            return self::addedToParent($ingredientName, $departmentName, $isSure, $listCreated, $previousListSent, $line);
        }
        $ingredient = self::item($ingredientName, $line);
        $department = self::speakable($departmentName);

        // La liste d'un type : Alexa la nomme (ADR 0036, LST-008) ; elle n'est jamais « nouvelle », et ne remplace jamais une liste envoyée au drive
        if ($line->listName !== null) {
            $list = self::speakable($line->listName);
            if ($line->existed && $isSure) {
                return self::alreadyInList($line);
            }
            if (!$isSure) {
                return sprintf(self::ADDED_TO_LIST_GUESSED, $ingredient, $department, $list);
            }

            // Un article tout seul : la liste suffit ; avec une quantité, on la dit aussi, sauf si la phrase devient trop longue à dire
            $plain = sprintf(self::ADDED_TO_LIST, $list);
            if (self::isSingle($line)) {
                return $plain;
            }
            $withItem = sprintf(self::ADDED_TO_LIST_ITEM, $list, $ingredient);

            return count(preg_split('/\s+/u', $withItem)) > self::MAX_REMOVED_WORDS ? $plain : $withItem;
        }

        if (!$listCreated) {
            // Un choix sûr sur une ligne déjà dans la liste : on dit le total ; un choix deviné dit d'abord ce qui a été mis et où
            if ($line->existed && $isSure) {
                return self::alreadyInList($line);
            }

            return $isSure
                ? sprintf(self::ADDED_SURE, $ingredient)
                : sprintf(self::ADDED_GUESSED, $ingredient, $department);
        }

        $started = $isSure
            ? sprintf(self::LIST_STARTED, $ingredient)
            : sprintf(self::LIST_STARTED_GUESSED, $ingredient, $department);

        return $previousListSent ? $started . ' ' . self::PREVIOUS_LIST_SENT : $started;
    }

    /**
     * « De quoi tu parles ? » : le produit `$name` est inconnu ; `$optionNames` sont les ingrédients de l'utilisateur qui lui ressemblent
     * (aucun : on propose de le créer). `$offerMeal` : les recettes n'ont pas encore été cherchées, l'issue « ou une recette ? » est proposée.
     *
     * @param list<string> $optionNames
     */
    public static function unknown(string $name, array $optionNames, bool $offerMeal = false): string
    {
        if ($optionNames === []) {
            return sprintf($offerMeal ? self::ASK_CREATE_OR_MEAL : self::ASK_CREATE, self::speakable($name));
        }

        return self::choose(
            sprintf(self::UNKNOWN_ITEM, self::speakable($name)),
            $optionNames,
            $offerMeal ? [self::EXIT_NEW_ITEM, self::EXIT_MEAL] : [self::EXIT_NEW_ITEM],
        );
    }

    /**
     * Une question à choix : `$lead` (« Je ne connais pas X. », ou rien), puis chaque proposition et chaque issue dans sa phrase numérotée,
     * « Option 1, A. Option 2, un nouveau produit. » (de quoi répondre « option 2 » sans répéter un nom qu'Amazon comprend mal). Une proposition seule,
     * sans issue, reste « Tu veux dire A ? » (`$yesNoWhenAlone`) : oui ou non suffit, et « oui » est alors sans ambiguïté.
     *
     * @param list<string> $optionNames les propositions, dans l'ordre où l'état les garde (le rang qu'on dit est leur place)
     * @param list<string> $exitLabels  les issues, dans l'ordre de `SpokenDialogueState::exits()`
     */
    private static function choose(string $lead, array $optionNames, array $exitLabels, bool $yesNoWhenAlone = true): string
    {
        $labels = [...array_map(self::speakable(...), $optionNames), ...$exitLabels];
        if ($yesNoWhenAlone && count($optionNames) === 1 && $exitLabels === []) {
            return trim($lead . ' ' . sprintf(self::ASK_MEAN, $labels[0]));
        }

        $options = [];
        foreach ($labels as $index => $label) {
            $options[] = sprintf(self::OPTION, $index + 1, $label);
        }

        return trim($lead . ' ' . implode(' ', $options));
    }

    /**
     * Les issues de l'état, dites : la même liste que `SpokenDialogueState::exits()`, que l'interpréteur lit dans le même ordre.
     *
     * @return list<string>
     */
    private static function exitLabels(SpokenDialogueState $state): array
    {
        return array_map(static fn(SpokenAnswerKind $exit): string => match ($exit) {
            SpokenAnswerKind::START_CREATION => self::EXIT_NEW_ITEM,
            SpokenAnswerKind::SWITCH_TO_MEAL => $state->isRemovalProposal() ? self::EXIT_MEAL_IN_LIST : self::EXIT_MEAL,
            default => self::EXIT_ITEM,
        }, $state->exits());
    }

    /**
     * La question de l'étape où en est le dialogue (réponse à « aide », texte à répéter après un silence).
     */
    public static function question(SpokenDialogueState $state): string
    {
        return match ($state->step) {
            DialogueStep::CHOOSE => match (true) {
                $state->isRemovalProposal() => $state->isMeal() ? self::removeMealQuestion($state) : self::removeItemQuestion($state),
                $state->isMeal() => self::mealQuestion($state),
                $state->isTieBreak() => self::tieQuestion($state->options),
                $state->options === [] => sprintf($state->otherSideTried ? self::ASK_CREATE : self::ASK_CREATE_OR_MEAL, self::speakable($state->name)),
                default => self::choose('', self::namesOf($state->options), self::exitLabels($state)),
            },
            DialogueStep::SERVINGS => self::mealAlreadyPlanned($state->name, $state->plannedServings ?? 1),
            DialogueStep::LIST => self::choose(self::WHICH_LIST, self::namesOf($state->options), [], yesNoWhenAlone: false),
            DialogueStep::DEPARTMENT => self::ASK_DEPARTMENT,
            DialogueStep::UNIT => self::ASK_UNIT,
            DialogueStep::CONFIRM => sprintf(
                self::ASK_CONFIRM,
                self::speakable($state->name),
                self::speakable($state->department->name ?? ''),
                self::speakable($state->unit->name ?? ''),
            ),
        };
    }

    /**
     * « Lesquels ? » : tous les choix de l'étape (les rayons ou les unités du catalogue), séparés par des virgules, puis la question « Lequel ? » /
     * « Laquelle ? ». Deux phrases ; la première est une énumération, la seule qui échappe à « 15 mots au plus » (elle ne s'écrit pas en
     * phrase : l'utilisateur écoute la liste pour choisir). `null` aux autres étapes ou quand le catalogue est vide (rien à énumérer).
     *
     * @param list<string> $names
     */
    public static function choices(SpokenDialogueState $state, array $names): ?string
    {
        $template = match ($state->step) {
            DialogueStep::DEPARTMENT => self::LIST_DEPARTMENTS,
            DialogueStep::UNIT => self::LIST_UNITS,
            default => null,
        };
        $spoken = array_values(array_filter(array_map(self::speakable(...), $names), static fn(string $name): bool => $name !== ''));
        if ($template === null || $spoken === []) {
            return null;
        }

        return sprintf($template, implode(', ', $spoken));
    }

    /** Une réponse qui n'a pas été comprise : on le dit, puis on repose la question de l'étape. */
    public static function notUnderstood(SpokenDialogueState $state): string
    {
        return self::NOT_UNDERSTOOD . ' ' . self::question($state);
    }

    /** « Oui », mais plusieurs propositions : laquelle ? */
    public static function whichAgain(SpokenDialogueState $state): string
    {
        if ($state->isTieBreak()) {
            return self::tieQuestion($state->options);
        }
        if ($state->isListChoice()) {
            return self::choose(self::WHICH_ONE_FEMININE, self::namesOf($state->options), [], yesNoWhenAlone: false);
        }

        // Une recette ou un repas : « laquelle ? » ; un produit : « lequel ? »
        return self::choose(
            $state->isMeal() ? self::WHICH_ONE_FEMININE : self::WHICH_ONE,
            self::namesOf($state->options),
            self::exitLabels($state),
            yesNoWhenAlone: false,
        );
    }

    /**
     * « Tomate : en fruit et légume ou en surgelé ? » quand les noms sont les mêmes ; « Tu veux dire tomate en surgelé ou tomates pelées en
     * conserve ? » quand ils diffèrent. Les noms de rayons sont dits par `speakable()`.
     *
     * @param list<DialogueOption> $options
     */
    public static function tieQuestion(array $options): string
    {
        $names = array_unique(array_map(static fn(DialogueOption $option): string => self::speakable($option->name), $options));

        if (count($names) === 1) {
            $departments = array_map(static fn(DialogueOption $option): string => 'en ' . self::speakable($option->departmentName ?? ''), $options);
            $name = (string) reset($names);

            return sprintf(self::ASK_TIE_SAME_NAME, mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1), self::joinSpoken($departments));
        }

        $labels = array_map(static fn(DialogueOption $option): string => self::speakable($option->name) . ' en ' . self::speakable($option->departmentName ?? ''), $options);

        return sprintf(self::ASK_TIE_NAMES, self::joinSpoken($labels));
    }

    /**
     * Il a départagé par le rayon : l'article est ajouté, la phrase retenue, et Alexa répète le rayon qu'il a choisi. Une liste envoyée au drive
     * remplacée se dit à la place de la promesse, comme pour `remembered()`.
     */
    public static function rememberedIn(string $ingredientName, string $departmentName, bool $listCreated, bool $previousListSent, ?AddedLine $line = null): string
    {
        $line ??= AddedLine::single();
        if ($line->foldedInto !== null) {
            return self::rememberedInParent($ingredientName, $listCreated, $previousListSent, $line);
        }
        $ingredient = self::item($ingredientName, $line);
        $department = self::speakable($departmentName);

        if ($line->listName !== null) {
            return $line->existed
                ? self::alreadyInList($line) . ' ' . self::REMEMBER_PROMISE
                : sprintf(self::REMEMBERED_IN_TO_LIST, self::speakable($line->listName), $ingredient, $department);
        }

        if (!$listCreated) {
            return $line->existed
                ? self::alreadyInList($line) . ' ' . self::REMEMBER_PROMISE
                : sprintf(self::REMEMBERED_IN, $ingredient, $department);
        }

        return $previousListSent
            ? sprintf(self::LIST_STARTED_GUESSED, $ingredient, $department) . ' ' . self::PREVIOUS_LIST_SENT
            : sprintf(self::LIST_STARTED_REMEMBERED_IN, $ingredient, $department);
    }

    /**
     * La proposition choisie est ajoutée, et Alexa promet de s'en souvenir. Quand une liste envoyée au drive est remplacée, on le dit à la
     * place de la promesse : la phrase est retenue quand même.
     */
    public static function remembered(string $ingredientName, bool $listCreated, bool $previousListSent, ?AddedLine $line = null): string
    {
        $line ??= AddedLine::single();
        if ($line->foldedInto !== null) {
            return self::rememberedInParent($ingredientName, $listCreated, $previousListSent, $line);
        }
        $ingredient = self::item($ingredientName, $line);

        if ($line->listName !== null) {
            return $line->existed
                ? self::alreadyInList($line) . ' ' . self::REMEMBER_PROMISE
                : sprintf(self::REMEMBERED_TO_LIST, self::speakable($line->listName), $ingredient);
        }

        if (!$listCreated) {
            return $line->existed
                ? self::alreadyInList($line) . ' ' . self::REMEMBER_PROMISE
                : sprintf(self::REMEMBERED, $ingredient);
        }

        return $previousListSent
            ? sprintf(self::LIST_STARTED, $ingredient) . ' ' . self::PREVIOUS_LIST_SENT
            : sprintf(self::LIST_STARTED_REMEMBERED, $ingredient);
    }

    /**
     * Le produit est créé puis ajouté à la liste. Alexa répète le rayon où il vient d'être rangé (l'utilisateur l'a choisi à voix haute : il
     * entend ce qu'il a produit).
     */
    public static function created(string $ingredientName, string $departmentName, bool $listCreated, bool $previousListSent, ?AddedLine $line = null): string
    {
        $line ??= AddedLine::single();
        $ingredient = self::item($ingredientName, $line);
        $department = self::speakable($departmentName);

        if ($line->listName !== null) {
            return sprintf(self::CREATED_TO_LIST, self::speakable($line->listName), $ingredient, $department);
        }

        if (!$listCreated) {
            return sprintf(self::CREATED, $ingredient, $department);
        }

        $started = sprintf(self::CREATED_LIST_STARTED, $ingredient, $department);

        return $previousListSent ? $started . ' ' . self::PREVIOUS_LIST_SENT : $started;
    }

    /**
     * Le repas est planifié : « C'est noté : hachis parmentier, pour 4 personnes. » ; sans liste active, « J'ai commencé une nouvelle liste avec … » (et la
     * liste précédente envoyée au drive, dite à la place de la promesse de s'en souvenir, comme `remembered()`).
     *
     * Quand le repas est allé dans des listes d'un type (ADR 0036, LST-008), elles sont nommées : « C'est noté : hachis parmentier, pour 4 personnes, dans ta
     * liste, boucherie et marché. ».
     *
     * @param list<string> $typedListNames les noms des listes d'un type qui ont reçu le repas
     * @param bool         $inMainList     la liste principale en a reçu un aussi
     */
    public static function mealPlanned(string $recipeName, int $servings, bool $listCreated, bool $previousListSent, bool $remembered = false, array $typedListNames = [], bool $inMainList = true): string
    {
        $name = self::speakable($recipeName);
        $people = self::people($servings);

        // Le repas est allé dans une ou plusieurs listes d'un type (ADR 0036, LST-008) : Alexa les nomme
        if ($typedListNames !== []) {
            $format = $remembered ? self::MEAL_PLANNED_IN_REMEMBERED : self::MEAL_PLANNED_IN;
            $planned = sprintf($format, $name, $people, self::placesOf($typedListNames, $inMainList));
            // Des noms trop longs à dire : seulement combien de listes
            if (count(preg_split('/\s+/u', explode('. ', $planned)[0])) > self::MAX_REMOVED_WORDS) {
                $planned = sprintf($format, $name, $people, self::placesOf($typedListNames, $inMainList, namesAllowed: false));
            }

            return $listCreated && $previousListSent ? $planned . ' ' . self::PREVIOUS_LIST_SENT : $planned;
        }

        if (!$listCreated) {
            return sprintf($remembered ? self::MEAL_PLANNED_REMEMBERED : self::MEAL_PLANNED, $name, $people);
        }
        if ($previousListSent) {
            return sprintf(self::MEAL_LIST_STARTED, $name, $people) . ' ' . self::PREVIOUS_LIST_SENT;
        }

        return sprintf($remembered ? self::MEAL_LIST_STARTED_REMEMBERED : self::MEAL_LIST_STARTED, $name, $people);
    }

    /** La recette est déjà dans la liste : le repas, pour combien, et la question du nouveau total. */
    public static function mealAlreadyPlanned(string $recipeName, int $servings): string
    {
        return sprintf(self::MEAL_ALREADY_PLANNED, self::speakable($recipeName), self::people($servings));
    }

    /** Le nouveau total de personnes est posé. */
    public static function mealServingsChanged(string $recipeName, int $servings): string
    {
        return sprintf(self::MEAL_SERVINGS_CHANGED, self::speakable($recipeName), self::people($servings));
    }

    /**
     * « Je ne trouve pas la recette X. Tu veux dire A, B ou C ? Ou un produit ? » : la recette est inconnue ; `$optionNames` sont les recettes de
     * l'utilisateur qui lui ressemblent (aucune : on demande si c'est un produit). `$offerItem` : les produits n'ont pas encore été cherchés, l'issue
     * « ou un produit ? » est proposée. Sans proposition ni issue, il n'y a plus rien à dire que « Je ne trouve rien qui s'appelle X. ».
     *
     * @param list<string> $optionNames
     * @param bool         $hasRecipes   l'utilisateur a au moins une recette (sinon il n'a aucune proposition à entendre : Alexa le lui dit)
     */
    public static function unknownMeal(string $name, array $optionNames, bool $offerItem, bool $hasRecipes = true): string
    {
        if (!$hasRecipes) {
            return $offerItem ? self::ASK_MEAL_NO_RECIPES_ITEM : sprintf(self::NOTHING_FOUND, self::speakable($name));
        }
        if ($optionNames === []) {
            return sprintf($offerItem ? self::ASK_MEAL_ITEM : self::NOTHING_FOUND, self::speakable($name));
        }

        return self::choose(sprintf(self::UNKNOWN_RECIPE, self::speakable($name)), $optionNames, $offerItem ? [self::EXIT_ITEM] : []);
    }

    /**
     * La phrase claire d'un échec CONNU de la commande d'un repas (`SpokenMealFailure`, une seule table) ; `null` pour toute autre panne, qui garde
     * `FAILURE`.
     */
    public static function mealFailure(string $reason, ?string $recipeName, ?string $ingredientName = null, ?string $componentName = null): ?string
    {
        $ingredient = self::speakable($ingredientName ?? '');
        $component = self::speakable($componentName ?? '');

        return match ($reason) {
            // Une ligne d'une recette utilisée : c'est cette recette-là qu'il faut ouvrir, pas celle qu'on a dite (ADR 0040 décision 16)
            SpokenMealFailure::MISSING_CONVERSION => match (true) {
                $ingredient !== '' && $component !== '' => sprintf(self::MEAL_MISSING_CONVERSION_OF_IN, $ingredient, $component),
                $ingredient !== '' => sprintf(self::MEAL_MISSING_CONVERSION_OF, $ingredient),
                $component !== '' => sprintf(self::MEAL_MISSING_CONVERSION, $component),
                default => sprintf(self::MEAL_MISSING_CONVERSION, self::speakable($recipeName ?? '')),
            },
            SpokenMealFailure::RECIPE_GONE => self::MEAL_GONE,
            default => null,
        };
    }

    /** Ni produit ni recette ne portent ce nom. */
    public static function nothingFound(string $name): string
    {
        return sprintf(self::NOTHING_FOUND, self::speakable($name));
    }

    /** La question de l'étape « choisir une recette » (à répéter après un silence ou une réponse incomprise). */
    private static function mealQuestion(SpokenDialogueState $state): string
    {
        if ($state->options === []) {
            return sprintf($state->otherSideTried ? self::NOTHING_FOUND : self::ASK_MEAL_ITEM, self::speakable($state->name));
        }

        return self::choose('', self::namesOf($state->options), self::exitLabels($state));
    }

    /** Le repas quitte la liste. */
    public static function mealRemoved(string $recipeName): string
    {
        return sprintf(self::MEAL_REMOVED, self::speakable($recipeName));
    }

    /**
     * « Je ne trouve pas le repas X dans ta liste. Tu veux dire A, B ou C ? Ou un produit ? » : aucun repas planifié ne se laisse choisir ; `$optionNames` sont
     * les repas de la liste qui lui ressemblent (aucun : on demande si c'est un produit). `$offerItem` : les produits n'ont pas encore été cherchés. Sans
     * proposition ni issue : « Je ne trouve rien qui s'appelle X dans ta liste. ».
     *
     * @param list<string> $optionNames
     */
    public static function unknownMealToRemove(string $name, array $optionNames, bool $offerItem): string
    {
        if ($optionNames === []) {
            return sprintf($offerItem ? self::ASK_REMOVE_MEAL_ITEM : self::NOTHING_FOUND_IN_LIST, self::speakable($name));
        }

        return self::choose(sprintf(self::UNKNOWN_MEAL_IN_LIST, self::speakable($name)), $optionNames, $offerItem ? [self::EXIT_ITEM] : []);
    }

    /**
     * « Il n'y a pas de X dans ta liste. Tu veux dire A, B ou C ? Ou un repas ? » : la phrase ne désigne aucun de tes produits et aucune ligne de la liste ne
     * la porte ; `$optionNames` sont les lignes qui lui ressemblent (aucune : on demande si c'est un repas). `$offerMeal` : les repas n'ont pas encore été
     * cherchés. Sans proposition ni issue : « Je ne trouve rien qui s'appelle X dans ta liste. ».
     *
     * @param list<string> $optionNames
     */
    public static function unknownItemToRemove(string $name, array $optionNames, bool $offerMeal): string
    {
        if ($optionNames === []) {
            return $offerMeal ? sprintf(self::ASK_REMOVE_ITEM_MEAL, self::of(self::speakable($name))) : self::nothingFoundInList($name);
        }

        return self::choose(sprintf(self::UNKNOWN_ITEM_IN_LIST, self::of(self::speakable($name))), $optionNames, $offerMeal ? [self::EXIT_MEAL_IN_LIST] : []);
    }

    /** Ni produit ni repas de la liste ne portent ce nom. */
    public static function nothingFoundInList(string $name): string
    {
        return sprintf(self::NOTHING_FOUND_IN_LIST, self::speakable($name));
    }

    /** La question de l'étape « quel repas retirer ? » (à répéter après un silence ou une réponse incomprise). */
    private static function removeMealQuestion(SpokenDialogueState $state): string
    {
        if ($state->options === []) {
            return sprintf($state->otherSideTried ? self::NOTHING_FOUND_IN_LIST : self::ASK_REMOVE_MEAL_ITEM, self::speakable($state->name));
        }

        return self::choose('', self::namesOf($state->options), self::exitLabels($state));
    }

    /** La question de l'étape « quel produit retirer ? » (à répéter après un silence ou une réponse incomprise). */
    private static function removeItemQuestion(SpokenDialogueState $state): string
    {
        if ($state->options === []) {
            return $state->otherSideTried ? self::nothingFoundInList($state->name) : sprintf(self::ASK_REMOVE_ITEM_MEAL, self::of(self::speakable($state->name)));
        }

        return self::choose('', self::namesOf($state->options), self::exitLabels($state));
    }

    /** « 1 personne », « 4 personnes ». */
    public static function people(int $servings): string
    {
        return $servings . ($servings >= 2 ? ' personnes' : ' personne');
    }

    /**
     * La réponse à un article retiré (ADR 0029 décision 12) : « C'est retiré : croquette. Il n'y en a plus dans ta liste. » quand la ligne disparaît,
     * « C'est retiré, il t'en reste 2 paquets dans ta liste. » quand elle diminue, et, quand l'unité dite n'est pas celle de la ligne, « C'est retiré
     * en paquets, il t'en reste 2 dans ta liste. ».
     */
    public static function removed(string $ingredientName, RemovedLine $line): string
    {
        if ($line->foldedInto !== null) {
            return self::removedFromParent($line);
        }
        $list = $line->listName === null ? null : self::speakable($line->listName);

        if ($line->isGone()) {
            $gone = new AddedLine($line->removed, 0.0, $line->unitSlug, $line->unitName, existed: true, unitCited: $line->unitCited, unitSubstituted: $line->unitSubstituted);
            $item = self::item($ingredientName, $gone);

            // Une réponse parlée reste courte : quand ce qui a été retiré est long à dire, la seconde phrase (« Il n'y en a plus… ») saute
            $full = $list === null ? sprintf(self::REMOVED_GONE, $item) : sprintf(self::REMOVED_GONE_FROM_LIST, $list, $item);
            $short = $list === null ? sprintf(self::REMOVED_GONE_SHORT, $item) : sprintf(self::REMOVED_GONE_FROM_LIST_SHORT, $list, $item);

            return count(preg_split('/\s+/u', $full)) > self::MAX_REMOVED_WORDS ? $short : $full;
        }

        $left = self::amount($line->remaining, $line->unitName, $line->isCount());
        if ($list !== null) {
            return $line->unitSubstituted
                ? sprintf(self::REMOVED_LEFT_IN_UNIT_FROM_LIST, $list, self::pluralize(self::speakable($line->unitName)), $left)
                : sprintf(self::REMOVED_LEFT_FROM_LIST, $list, $left);
        }

        return $line->unitSubstituted
            ? sprintf(self::REMOVED_LEFT_IN_UNIT, self::pluralize(self::speakable($line->unitName)), $left)
            : sprintf(self::REMOVED_LEFT, $left);
    }

    /**
     * Lire la liste (ADR 0029 décision 15) : ce qu'il reste à acheter, une phrase par liste qui a quelque chose, « Dans ta liste : pain, 2 paquets de pâtes et
     * 3 tomates. Dans la liste boucherie : lardon. ». Une énumération, comme `choices()` : elle n'a pas de limite de mots, on l'écoute pour s'en servir ; elle
     * s'arrête pourtant après trente produits (`Et 12 autres.`). Sans rien à acheter : « Il n'y a rien à acheter dans ta liste. ».
     *
     * @param non-empty-list<SpokenListSection> $sections les listes lues
     * @param bool $all toutes les listes en cours sont lues (« toutes les listes ») : le rien à acheter se dit pour elles toutes
     */
    public static function listContents(array $sections, bool $all): string
    {
        $withLines = array_values(array_filter($sections, static fn(SpokenListSection $section): bool => $section->lines !== []));
        if ($withLines === []) {
            return sprintf(self::NOTHING_TO_BUY, $all && count($sections) > 1 ? 'tes listes' : self::listLabel($sections[0]));
        }

        $room = self::MAX_READ_LINES;
        $left = 0;
        $sentences = [];
        foreach ($withLines as $section) {
            $shown = array_slice($section->lines, 0, $room);
            $room -= count($shown);
            $left += count($section->lines) - count($shown);
            if ($shown !== []) {
                $sentences[] = sprintf(self::LIST_CONTENTS, self::listLabel($section), self::joinAnd(array_map(self::readLine(...), $shown)));
            }
        }
        if ($left > 0) {
            $sentences[] = $left === 1 ? self::AND_ONE_MORE : sprintf(self::AND_MORE, $left);
        }

        return implode(' ', $sentences);
    }

    /** La liste, dite : « ta liste » pour la principale, « la liste boucherie » pour celle d'un type. */
    private static function listLabel(SpokenListSection $section): string
    {
        return $section->name === null ? self::MAIN_LIST : 'la liste ' . self::speakable($section->name);
    }

    /** Une ligne à lire : « pain » (une unité), « 3 tomates » (des unités), « 2 paquets de pâtes » (une autre unité, toujours dite). */
    private static function readLine(ListLine $line): string
    {
        $name = self::speakable($line->name);
        $count = self::number($line->quantity);
        if ($line->isCount()) {
            return abs($line->quantity - 1.0) < 0.0001 ? $name : $count . ' ' . ($line->quantity >= 2 ? self::pluralize($name) : $name);
        }

        return $count . ' ' . self::unitWord($line->unitName, $line->quantity) . ' ' . self::of($name);
    }

    /**
     * « a », « a et b », « a, b et c ».
     *
     * @param list<string> $parts
     */
    private static function joinAnd(array $parts): string
    {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : implode(', ', $parts) . ' et ' . $last;
    }

    /** Sans liste active : celle qui est partie au drive se dit à part (« Ta liste est déjà partie au drive. »), sinon « Tu n'as pas de liste en cours. ». */
    public static function noActiveList(bool $listSent): string
    {
        return $listSent ? self::LIST_SENT : self::NO_LIST;
    }

    /** Retirer un produit qui n'est pas dans la liste (le nom de l'ingrédient reconnu, à défaut celui qui a été entendu). */
    public static function notInList(string $name): string
    {
        return sprintf(self::NOT_IN_LIST, self::of(self::speakable($name)));
    }

    /** Consulter un produit qui n'est pas dans la liste. */
    public static function notInListAnswer(string $name): string
    {
        return sprintf(self::NOT_IN_LIST_NO, self::of(self::speakable($name)));
    }

    /** Consulter un produit qui est dans la liste : « Oui, tu en as 2 paquets. », « Oui, tu en as 3. » (unité « unité »). */
    public static function inList(ListLine $line): string
    {
        if ($line->foldedInto !== null) {
            return self::partInList($line);
        }
        $amount = self::amount($line->quantity, $line->unitName, $line->isCount());

        return $line->listName === null ? sprintf(self::IN_LIST, $amount) : sprintf(self::IN_LIST_OF, $amount, self::speakable($line->listName));
    }

    /**
     * Consulter un produit porté par plusieurs listes en cours (ADR 0036, LST-008) : une quantité par liste, la liste principale d'abord, « Oui : 1 dans
     * ta liste, 2 paquets dans la liste boucherie. ». Comme `inListMany`, une courte énumération : trois listes au plus sont dites, la quantité des autres
     * ne s'y ajoute pas (une liste en cours par type, dix types au plus : le cas reste rare).
     *
     * @param list<ListLine> $lines les lignes d'UN produit, une par liste
     */
    public static function inLists(array $lines): string
    {
        $labels = [];
        foreach (array_slice(array_values($lines), 0, self::MAX_NAMED_LISTS) as $line) {
            $amount = self::amount($line->quantity, $line->unitName, $line->isCount());
            $labels[] = $line->listName === null ? $amount . ' dans ta liste' : $amount . ' dans la liste ' . self::speakable($line->listName);
        }

        return sprintf(self::IN_LISTS, implode(', ', $labels));
    }

    /**
     * Consulter un produit porté par plusieurs lignes (même nom dans deux rayons) : une courte énumération, une quantité par rayon, « Oui : 2
     * tomates en fruit et légume, 1 en surgelé. ». La seule réponse de consultation qui énumère, comme `choices()` : deux ou trois lignes au plus.
     *
     * @param list<ListLine> $lines
     */
    public static function inListMany(array $lines): string
    {
        $labels = [];
        foreach (array_values($lines) as $index => $line) {
            $labels[] = self::lineLabel($line, $index === 0);
        }

        return sprintf(self::IN_LIST_MANY, implode(', ', $labels));
    }

    /**
     * Une ligne dans l'énumération : « 2 tomates en fruit et légume » pour la première (elle dit le produit), « 1 en surgelé » pour les suivantes ;
     * avec une unité, « 2 paquets de croquette en … » / « 1 paquet en … ».
     */
    private static function lineLabel(ListLine $line, bool $withName): string
    {
        $name = self::speakable($line->name);
        $count = self::number($line->quantity);
        $department = 'en ' . self::speakable($line->departmentName);

        if ($line->isCount()) {
            return $withName ? $count . ' ' . ($line->quantity >= 2 ? self::pluralize($name) : $name) . ' ' . $department : $count . ' ' . $department;
        }

        $quantity = $count . ' ' . self::unitWord($line->unitName, $line->quantity);

        return $withName ? $quantity . ' ' . self::of($name) . ' ' . $department : $quantity . ' ' . $department;
    }

    /** Une quantité dite : « 3 » (unité « unité »), « 2 paquets » (sinon, l'unité au pluriel dès deux). */
    private static function amount(float $quantity, string $unitName, bool $isCount): string
    {
        $count = self::number($quantity);

        return $isCount ? $count : $count . ' ' . self::unitWord($unitName, $quantity);
    }

    /**
     * Ce qui a été ajouté, dit en peu de mots : « pain » (une unité, rien de cité), « 3 croquettes » (une quantité), « 2 kilos de tomate »
     * (une unité citée, jamais l'unité « unité »). Quand l'unité dite n'a pas servi, c'est l'unité de la ligne qui se dit (« 2 paquets de
     * croquette ») ; si la ligne compte des unités, « 2 tomates » ne laisse pas croire à des kilos.
     */
    public static function item(string $ingredientName, AddedLine $line): string
    {
        $name = self::speakable($ingredientName);
        $count = self::number($line->added);

        if ($line->unitCited && !$line->isCount()) {
            return $count . ' ' . self::unitWord($line->unitName, $line->added) . ' ' . self::of($name);
        }
        if (abs($line->added - 1.0) < 0.0001) {
            return $name;
        }

        return $count . ' ' . ($line->added >= 2 ? self::pluralize($name) : $name);
    }

    /**
     * Le total de la ligne quand l'article y était déjà : « C'est ajouté, tu en as maintenant 3 paquets dans ta liste. », « … maintenant 5 dans
     * ta liste. » (unité « unité »), ou, quand l'unité dite n'est pas celle de la ligne, « C'est ajouté en paquets, tu en as maintenant 5 dans ta liste. ».
     */
    private static function alreadyInList(AddedLine $line): string
    {
        $total = self::number($line->total);
        if ($line->listName !== null) {
            $list = self::speakable($line->listName);

            return $line->unitSubstituted
                ? sprintf(self::TOTAL_ADDED_IN_UNIT_TO_LIST, $list, self::pluralize(self::speakable($line->unitName)), $total)
                : sprintf(self::TOTAL_ADDED_TO_LIST, $list, $line->isCount() ? $total : $total . ' ' . self::unitWord($line->unitName, $line->total));
        }
        if ($line->unitSubstituted) {
            return sprintf(self::TOTAL_ADDED_IN_UNIT, self::pluralize(self::speakable($line->unitName)), $total);
        }

        return sprintf(self::TOTAL_ADDED, $line->isCount() ? $total : $total . ' ' . self::unitWord($line->unitName, $line->total));
    }

    /**
     * Une partie d'ingrédient ajoutée (ADR 0038 décision 33) : Alexa dit le TOTAL de la ligne du parent qui l'a reçue, jamais la partie seule (« Ça fait 3 œufs
     * dans ta liste. »). Une liste neuve dit ce qu'elle commence, comme pour un article ordinaire ; la liste d'un type est nommée.
     */
    private static function addedToParent(string $ingredientName, string $departmentName, bool $isSure, bool $listCreated, bool $previousListSent, AddedLine $line): string
    {
        $ingredient = self::partItem($ingredientName, $line);
        $department = self::speakable($departmentName);
        $total = self::counted(self::speakable((string) $line->foldedInto), $line->total, $line->unitName, $line->isCount());

        if ($line->listName !== null) {
            $list = self::speakable($line->listName);
            $full = $isSure
                ? sprintf(self::PART_ADDED_TO_LIST, $list, $total)
                : sprintf(self::PART_ADDED_GUESSED_TO_LIST, self::speakable($ingredientName), $department, $list, $total);

            return self::withinWords($full, sprintf(self::ADDED_TO_LIST, $list));
        }

        if (!$listCreated) {
            return $isSure
                ? self::withinWords(sprintf(self::PART_ADDED, $total), sprintf(self::ADDED_SURE, $ingredient))
                : self::withinWords(sprintf(self::PART_ADDED_GUESSED, self::speakable($ingredientName), $department, $total), sprintf(self::ADDED_GUESSED, $ingredient, $department));
        }

        $started = $isSure
            ? sprintf(self::LIST_STARTED, $ingredient)
            : sprintf(self::LIST_STARTED_GUESSED, $ingredient, $department);

        return $previousListSent ? $started . ' ' . self::PREVIOUS_LIST_SENT : $started;
    }

    /**
     * Une proposition choisie qui est une partie d'ingrédient : le total de la ligne du parent, puis la promesse de s'en souvenir (ou, pour une liste envoyée
     * au drive remplacée, ce qui a été fait à la place de la promesse, comme `remembered()`).
     */
    private static function rememberedInParent(string $ingredientName, bool $listCreated, bool $previousListSent, AddedLine $line): string
    {
        $total = self::counted(self::speakable((string) $line->foldedInto), $line->total, $line->unitName, $line->isCount());

        if ($line->listName !== null) {
            return self::withinWords(sprintf(self::PART_REMEMBERED_TO_LIST, self::speakable($line->listName), $total), sprintf(self::ADDED_TO_LIST, self::speakable($line->listName)));
        }
        if (!$listCreated) {
            return self::withinWords(sprintf(self::PART_REMEMBERED, $total), sprintf(self::REMEMBERED, self::partItem($ingredientName, $line)));
        }

        $ingredient = self::partItem($ingredientName, $line);

        return $previousListSent
            ? sprintf(self::LIST_STARTED, $ingredient) . ' ' . self::PREVIOUS_LIST_SENT
            : sprintf(self::LIST_STARTED_REMEMBERED, $ingredient);
    }

    /** Ce qui a été ajouté à la partie, dit en peu de mots : « jaune d'œuf », « 3 jaunes d'œuf » (jamais l'unité du parent, qui n'est pas la sienne). */
    private static function partItem(string $ingredientName, AddedLine $line): string
    {
        return self::item($ingredientName, new AddedLine($line->added, $line->added, SpokenUnits::COUNT, 'unité'));
    }

    /**
     * Une partie d'ingrédient retirée (ADR 0038 décision 33) : Alexa dit ce qui reste de la ligne du PARENT (« Il te reste 4 œufs. »), ou que la ligne a
     * disparu (« Il n'y a plus d'œuf dans ta liste. »).
     */
    private static function removedFromParent(RemovedLine $line): string
    {
        $parent = self::speakable((string) $line->foldedInto);
        $list = $line->listName === null ? null : self::speakable($line->listName);

        if ($line->isGone()) {
            $of = self::of($parent);

            return $list === null
                ? self::withinWords(sprintf(self::PART_REMOVED_GONE, $of), self::PART_REMOVED)
                : self::withinWords(sprintf(self::PART_REMOVED_GONE_FROM_LIST, $list, $of), sprintf(self::PART_REMOVED_FROM_LIST, $list));
        }

        $left = self::counted($parent, $line->remaining, $line->unitName, $line->isCount());

        return $list === null
            ? self::withinWords(sprintf(self::PART_REMOVED_LEFT, $left), self::PART_REMOVED)
            : self::withinWords(sprintf(self::PART_REMOVED_LEFT_FROM_LIST, $list, $left), sprintf(self::PART_REMOVED_FROM_LIST, $list));
    }

    /**
     * Consulter une partie d'ingrédient qui est dans la liste (ADR 0038 décision 33) : « Oui : 2 jaunes d'œuf. Ça compte dans tes 5 œufs. » (« ça » : aucun accord de genre ni de nombre à faire). Quand la ligne
     * du parent est trop petite pour un « tes » (moins de deux), le total se dit seul : « Oui : 1 jaune d'œuf. Ça fait 1 œuf dans ta liste. ».
     */
    private static function partInList(ListLine $line): string
    {
        $parent = $line->foldedInto;
        $list = $line->listName === null ? null : self::speakable($line->listName);
        $part = self::counted(self::speakable($line->name), $line->quantity, $line->unitName, $line->isCount());
        if ($list !== null) {
            $part .= ' dans la liste ' . $list;
        }
        // Trop long à dire (noms et liste longs), ou le parent a disparu : la réponse d'un ingrédient ordinaire, sans le nom
        $amount = self::amount($line->quantity, $line->unitName, $line->isCount());
        $short = $list === null ? sprintf(self::IN_LIST, $amount) : sprintf(self::IN_LIST_OF, $amount, $list);
        if ($parent === null) {
            return $short;
        }

        $total = self::counted(self::speakable($parent->name), $parent->quantity, $parent->unitName, $parent->isCount());
        $full = $parent->quantity < 2
            ? sprintf(self::PART_IN_LIST_SINGLE, $part, $total)
            : sprintf(self::PART_IN_LIST, $part, $total);

        return self::withinWords($full, $short);
    }

    /** Une quantité avec son nom, toujours dite : « 3 œufs », « 1 œuf », « 2 kilos de farine ». */
    private static function counted(string $name, float $quantity, string $unitName, bool $isCount): string
    {
        $count = self::number($quantity);

        return $isCount
            ? $count . ' ' . ($quantity >= 2 ? self::pluralize($name) : $name)
            : $count . ' ' . self::unitWord($unitName, $quantity) . ' ' . self::of($name);
    }

    /** Une réponse parlée reste courte : quand une de ses phrases dépasse la limite de mots, la version courte la remplace. */
    private static function withinWords(string $full, string $short): string
    {
        foreach (preg_split('/(?<=[.?])\s+/u', $full) ?: [] as $sentence) {
            if (count(preg_split('/\s+/u', $sentence)) > self::MAX_REMOVED_WORDS) {
                return $short;
            }
        }

        return $full;
    }

    /** Un article ajouté tout seul : une unité, rien de cité. */
    private static function isSingle(AddedLine $line): bool
    {
        return !$line->unitCited && abs($line->added - 1.0) < 0.0001;
    }

    /**
     * Où le repas est allé, dit en peu de mots : « dans la liste boucherie », « dans ta liste, boucherie et marché » ; au-delà de trois listes, seulement
     * leur nombre (« dans 4 listes »).
     *
     * @param list<string> $typedListNames les noms des listes d'un type qui ont reçu le repas
     */
    private static function placesOf(array $typedListNames, bool $inMainList, bool $namesAllowed = true): string
    {
        $names = array_map(self::speakable(...), $typedListNames);
        $places = $inMainList ? array_merge([self::MAIN_LIST], $names) : $names;

        return match (true) {
            count($places) > self::MAX_NAMED_LISTS || (!$namesAllowed && count($places) > 1) => 'dans ' . count($places) . ' listes',
            count($places) === 1 => 'dans la liste ' . $places[0],
            default => 'dans ' . implode(', ', array_slice($places, 0, -1)) . ' et ' . $places[array_key_last($places)],
        };
    }

    /** Le nom d'une unité, au pluriel dès deux : « 1,5 kilo », « 2 kilos », « 3 cuillères à soupe ». */
    private static function unitWord(string $unitName, float $quantity): string
    {
        $unit = self::speakable($unitName);

        return $quantity >= 2 ? self::pluralize($unit) : $unit;
    }

    /** Un entier se dit sans virgule (« 3 »), un décimal avec une virgule et deux chiffres au plus (« 1,5 »). */
    private static function number(float $quantity): string
    {
        $rounded = round($quantity, 2);
        if (abs($rounded - round($rounded)) < 0.0001) {
            return (string) (int) round($rounded);
        }

        return str_replace('.', ',', rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.'));
    }

    /** Le pluriel du premier mot : « paquet » donne « paquets », « cuillère à soupe » donne « cuillères à soupe ». Sans règle fine : c'est dit, pas écrit. */
    private static function pluralize(string $text): string
    {
        $words = explode(' ', $text, 2);
        if ($words[0] !== '' && preg_match('/[sxz]$/u', $words[0]) !== 1) {
            $words[0] .= 's';
        }

        return implode(' ', $words);
    }

    /** « de tomate », « d'ail » (voyelle ou h muet). */
    private static function of(string $name): string
    {
        $aspirated = preg_match('/^h(?:aricot|achis|amburger|omard|areng|oumous|arissa|alva)/u', $name) === 1;

        return preg_match('/^[aeiouyàâäéèêëîïôöùûüœæ]/u', $name) === 1 || (!$aspirated && str_starts_with($name, 'h')) ? "d'" . $name : 'de ' . $name;
    }

    /**
     * Un nom prêt à être dit : en minuscules (le texte se lit mieux), espaces réduits, caractères de contrôle retirés, coupé s'il est
     * trop long.
     */
    public static function speakable(string $text): string
    {
        // « fruit & légume » : Alexa lit mieux « et » que le signe
        $clean = preg_replace(['/\p{C}+/u', '/\s*&\s*/u', '/\s+/u'], [' ', ' et ', ' '], $text);
        $clean = mb_strtolower(trim($clean ?? ''));

        return mb_strlen($clean) > self::MAX_SPOKEN_NAME_LENGTH ? rtrim(mb_substr($clean, 0, self::MAX_SPOKEN_NAME_LENGTH)) : $clean;
    }
}
