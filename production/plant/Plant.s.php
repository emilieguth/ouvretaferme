<?php
namespace plant;

class PlantSetting extends \Settings {

	const VARIETY_UNKNOWN = 2;
	const VARIETY_MIX = 1;

	/**
	 * Nombre de variétés de référence proposées par l'autocomplétion, et nombre de
	 * graphies à lire par variété espérée — la recherche porte sur les graphies, dont
	 * une variété peut en aligner une dizaine.
	 */
	const VARIETY_QUERY = 100;
	const VARIETY_QUERY_GRAPHIES = 12;

	/**
	 * Nombre de saisons prises en compte dans la synthèse d'usage affichée à la
	 * notation : au-delà, les pratiques ont changé et la donnée éclaire mal.
	 */
	const RATING_SEASONS = 5;

	/**
	 * Nombre de variétés montrées d'emblée pour une espèce, les plus employées
	 * d'abord. Les suivantes restent à un clic : la médiane est de quatre variétés
	 * par espèce, et seule une poignée d'espèces dépasse ce seuil.
	 */
	const RATING_VARIETIES = 10;

	/**
	 * L'âge, en années, à partir duquel la clôture d'une série propose d'actualiser une note (décidé le
	 * 2026-12-05, chantier bibliotheque).
	 */
	const RATING_REFRESH_YEARS = 2;

	/**
	 * Les espèces plantées à partir d'un bulbe ou d'un tubercule. On ne leur demande
	 * pas le poids de mille graines, qui n'a pas de sens pour elles : le produit leur
	 * réserve déjà « Nombre de plants pour 1 kg » (Variety.numberPlantKilogram).
	 */
	const RATING_NO_SEED_WEIGHT = ['ail', 'pomme-de-terre'];

	/**
	 * Nombre maximum de critères qu'une structure peut retenir pour une espèce :
	 * au-delà, noter chaque variété devient un questionnaire et plus personne ne
	 * le remplit.
	 */
	const PLANT_CRITERIA_MAX = 5;

	/**
	 * Les critères que la communauté retient le plus souvent pour une espèce, portés
	 * par l'espèce de référence (`reference\Plant`) et écrits par `plant/configure/plantCriteria`.
	 *
	 * Ils sont rangés là par popularité décroissante, et non recalculés à l'affichage :
	 * l'espèce mère est le seul endroit que toutes les structures partagent, et un
	 * classement figé donne la même carte à deux personnes qui notent le même jour.
	 *
	 * L'effectif minimal est une garde ajoutée au cadrage : sans elle, une espèce que
	 * deux structures cultivent verrait leurs choix présentés comme « les critères
	 * préférés des producteurs et productrices ».
	 */
	const PLANT_CRITERIA_REFERENCE = 5;
	const PLANT_CRITERIA_REFERENCE_STRUCTURES_MIN = 5;

	/**
	 * Le nombre de critères notés sur une carte de variété : les siens, complétés par
	 * les plus populaires de l'espèce mère.
	 *
	 * Un de plus que ce qu'une structure peut retenir pour elle-même. Celle qui a
	 * rempli ses cinq critères en note donc toujours un sixième, venu de la
	 * communauté : c'est le socle sans lequel deux structures n'ont aucun axe commun,
	 * et la page de résultats rien à moyenner.
	 */
	const PLANT_CRITERIA_RATING_MAX = 6;

	/**
	 * Le mot du vocabulaire qui dit qu'une variété est hybride.
	 *
	 * Il se précoche d'après le nom, qui est la seule source : rien d'autre dans le
	 * référentiel ne porte l'information.
	 */
	const TAG_F1 = 'f1';

	/**
	 * Le nombre de votes que vise la campagne, toutes structures réunies : l'ardoise de
	 * l'affiche des variétés préférées le montre sous les votes reçus.
	 */
	const CAMPAIGN_VOTES_GOAL = 2000;

	/**
	 * Les espèces montrées pour un mois de l'année de la communauté. Les autres passent par la bibliothèque.
	 */
	const COMMUNITY_MONTH_PLANTS = 8;

	/**
	 * Les deux vues du bloc des créneaux, et celle qui est servie par défaut.
	 *
	 * La vue simplifiée répond à la question qu'on se pose en posant un plan de
	 * culture — quand est-ce que ça se passe, et à quel point les fermes s'accordent
	 * — avec un point et un intervalle par étape. La vue experte montre le relief
	 * hebdomadaire complet, qui dit la même chose en plus fin mais demande à être lu.
	 */
	const COMMUNITY_VIEW_SIMPLE = 'simple';
	const COMMUNITY_VIEW_EXPERT = 'expert';

	// Dans l'adresse seulement : « tous » face à un climat retenu, le temps d'une visite.
	const COMMUNITY_CLIMATE_ALL = 'all';

	// Les onglets de la page d'une espèce que l'adresse peut rouvrir.
	const COMMUNITY_TABS = ['slots', 'conducts', 'varieties'];

	/**
	 * Les espèces que les fermes saisissent tantôt en plantation, tantôt en semis direct, pour un
	 * même geste : mettre en terre un caïeu, un bulbe ou un tubercule. Les deux saisies tombent aux
	 * mêmes semaines (pomme de terre : semaine moyenne 13,2 en semis direct, 14,0 en plantation), et
	 * la bibliothèque les lit ensemble, sous le mot plantation (décidé le 2026-11-05).
	 */
	const COMMUNITY_MERGED_PLANTS = ['ail', 'echalote', 'pomme-de-terre', 'topinambour'];

	/**
	 * Nombre de structures sous lequel une note globale ou un critère d'une variété ne se dit
	 * pas dans la bibliothèque : une moyenne de quelques structures redonne leurs notes.
	 */
	const COMMUNITY_RATING_STRUCTURES_MIN = 5;

	/**
	 * Les notes de la communauté se lisent dans la bibliothèque, liste des variétés et fiche. Cachées
	 * en attendant d'être réactivées (décidé le 2026-11-05) ; la saisie de ses propres notes n'en
	 * dépend pas.
	 */
	const COMMUNITY_RATINGS_SHOWN = FALSE;

}

?>
