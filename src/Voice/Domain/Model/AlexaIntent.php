<?php

namespace Repas\Voice\Domain\Model;


/**
 * Les intentions du skill (ADR 0029, `docs/voice/skill/interaction-model.fr-FR.json`) que le webhook sait traiter, avec le nom que le
 * modèle d'interaction leur donne. `DocsVoiceSkillTest` impose l'égalité des deux listes : une intention ajoutée au modèle sans être
 * gérée ici (ou l'inverse) fait échouer le test.
 *
 * Les suivantes (de `ChooseOptionIntent` à `AMAZON.NoIntent`) servent au dialogue d'un produit inconnu (décision 11) et d'un repas (décision 13) : Alexa choisit l'intention SANS connaître notre état, donc
 * `SpokenAnswerInterpreter` interprète toujours la réponse d'après l'état de la séance, pas d'après l'intention seule.
 */
enum AlexaIntent: string
{
    /** « ajoute du pain » : le créneau `item` porte la phrase. */
    case ADD_ITEM = 'AddItemIntent';
    /** « enlève du pain », « retire deux paquets de croquettes » : le créneau `item` porte la phrase, `quantity` et `unit` ce qui est retiré (décision 12). */
    case REMOVE_ITEM = 'RemoveItemIntent';
    /** « est-ce qu'il y a des croquettes dans la liste ? » : le créneau `item` porte la phrase, la réponse est une lecture (décision 12). */
    case CHECK_ITEM = 'CheckItemIntent';
    /** « lis-moi ma liste », « qu'est-ce qu'il y a dans ma liste » : tout ce qu'il reste à acheter ; le créneau facultatif `list` nomme la liste (décision 15). */
    case READ_LIST = 'ReadListIntent';
    /** « planifie le repas hachis parmentier » : le créneau `recipe` porte la recette, `servings` le nombre de personnes dit (décision 13). */
    case ADD_MEAL = 'AddMealIntent';
    /** « enlève le repas hachis parmentier », « retire la recette … pour 2 personnes » : le créneau `recipe` porte la recette, `servings` le nombre de personnes enlevé (décision 12, VOX-306). */
    case REMOVE_MEAL = 'RemoveMealIntent';
    /** « le deuxième », « la première » : le créneau `rank` porte le rang (1 à 3) parmi les propositions. */
    case CHOOSE_OPTION = 'ChooseOptionIntent';
    /** « un nouveau produit », « un nouvel ingrédient », « aucun des trois » : aucune proposition ne convient. */
    case CREATE_ITEM = 'CreateItemIntent';
    /** « oui ajoute le produit », « c'est celui là » : la proposition faite est la bonne, sans en répéter le nom (se lit comme « oui », dans tout dialogue). */
    case ACCEPT_OPTION = 'AcceptOptionIntent';
    /** « fruits et légumes » : le créneau `department` porte le rayon. */
    case ANSWER_DEPARTMENT = 'AnswerDepartmentIntent';
    /** « pièces », « kilos » : le créneau `unit` porte l'unité. */
    case ANSWER_UNIT = 'AnswerUnitIntent';
    /** « lesquels ? », « la liste », « je ne sais pas » : pendant le dialogue, lire les rayons ou les unités possibles (sans créneau). */
    case LIST_CHOICES = 'ListChoicesIntent';
    /** « une recette », « un produit » : le créneau `kind` aiguille un produit non compris vers les recettes, ou l'inverse (décision 13). */
    case CHOOSE_KIND = 'ChooseKindIntent';
    /** « six », « pour six personnes » : le créneau `servings` porte le nouveau total d'un repas déjà planifié (décision 13). */
    case ANSWER_SERVINGS = 'AnswerServingsIntent';
    /** « rien », « ne change rien » : le repas déjà planifié reste tel quel (décision 13). */
    case KEEP_MEAL = 'KeepMealIntent';
    case YES = 'AMAZON.YesIntent';
    case NO = 'AMAZON.NoIntent';
    case HELP = 'AMAZON.HelpIntent';
    case STOP = 'AMAZON.StopIntent';
    case CANCEL = 'AMAZON.CancelIntent';
    case FALLBACK = 'AMAZON.FallbackIntent';
}
