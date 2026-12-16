<?php
/**
 * Reconstruit les tables de la bibliothèque de cultures, celles des compositions de panier, celles
 * des prix au détail et des saisons de vente, puis l'année en cours de celles du tableau de bord
 * maraîchage des groupes, et le 1er janvier aussi l'année écoulée : le reste du passé du tableau de
 * bord ne se refait que par la reprise `aggregate/configure/vegetable`. Puis, en dernier, les deux
 * tables des cartes de la communauté, les plantations et les récoltes de la semaine.
 *
 * De nuit, parce que le calcul porte sur toutes les structures et qu'aucun de ses
 * résultats ne dépend de l'instant : une contribution du jour paraît le lendemain,
 * ce qui ne se voit pas sur un agrégat de plusieurs centaines de fermes.
 */
new Page()
	->cron('index', function($data) {

		\aggregate\CultivationProjectionLib::project();

		// Juste après la projection qu'il lit, avant les autres : le tableau du mois ne doit pas dépendre d'une
		// projection qui peut tomber, ni laisser l'accueil sur des tableaux plus vieux que les pages d'espèce.
		\aggregate\CultivationMonthLib::refresh();

		\plant\PlantLib::projectCommunity();
		\aggregate\VegetableProjectionLib::projectNight();

		\aggregate\PlantingProjectionLib::project();
		\aggregate\HarvestingProjectionLib::project();

	}, interval: '0 4 * * *');
?>
