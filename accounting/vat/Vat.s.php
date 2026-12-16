<?php
namespace vat;

class VatSetting extends \Settings {

	const DELAY_UPDATABLE_AFTER_LIMIT_IN_DAYS = 20;
	const DELAY_REMIND_BEFORE_LIMIT_IN_DAYS = 15;

	// Niveau d'écart entre la TVA calculée et la TVA collectée de l'onglet de contrôle (VatLib::getCheckRows())
	const GAP_NONE = 'none';
	const GAP_SMALL = 'small';
	const GAP_LARGE = 'large';

	/**
	 * Registre des millésimes de formulaire, par type puis par millésime croissant.
	 *
	 * Ajouter un millésime : créer la classe de calcul (qui peut étendre celle du millésime
	 * précédent et ne surcharger que ce qui change), sa classe de rendu, et ajouter la ligne ici.
	 * Les millésimes antérieurs restent en place : une déclaration est toujours relue avec le
	 * formulaire de son millésime.
	 *
	 * Le millésime est l'année de la PÉRIODE DÉCLARÉE, pas celle où la DGFiP publie le formulaire.
	 * Pour les formulaires annuels, les deux diffèrent d'un an : le 3517-S n°11417*27, diffusé en
	 * 2026, porte « clôture au 31/12/2025 » et vaut donc pour le millésime 2025.
	 */
	const CERFA_VERSIONS = [
		Declaration::CA3 => [
			2025 => Ca3_2025Lib::class, // 10963*30
			2026 => Ca3_2026Lib::class, // 10963*31
			2027 => Ca3_2027Lib::class, // numéro non publié au 2026-11-23
		],
		Declaration::CA12 => [
			2024 => Ca12_2024Lib::class, // 11417*26
			2025 => Ca12_2025Lib::class, // 11417*27
		],
		Declaration::CA12A => [
			2025 => Ca12a_2025Lib::class, // 10968*28
			2026 => Ca12a_2026Lib::class, // numéro non publié au 2026-11-23
		],
	];

	/**
	 * Dernier millésime que la DGFiP publiera, par type de formulaire. Un type absent n'a pas de fin.
	 *
	 * La loi n° 2025-127 du 14 février 2025 (art. 38) supprime le régime simplifié pour les
	 * exercices ouverts après celui qui comprend le 31/12/2026 : le dernier exercice servi en CA12
	 * commence en 2026, et c'est l'année où la période commence qui fait le millésime.
	 *
	 * Même loi et même date que SIMPLIFIED_END ci-dessous, sous les deux formes que le code demande :
	 * un millésime ici, une date de fin là-bas. Un report de la loi change les deux.
	 */
	const CERFA_LAST_YEAR = [
		Declaration::CA12 => 2026,
	];

	/**
	 * Dernier jour où un exercice peut s'ouvrir sous le régime simplifié de TVA.
	 *
	 * Loi n° 2025-127 du 14 février 2025, art. 38 : le régime disparaît pour les exercices ouverts
	 * après celui qui comprend le 31/12/2026. Comparer la seule date d'ouverture suffit à couvrir
	 * l'exercice décalé — celui qui comprend le 31/12/2026 commence avant, son successeur après.
	 *
	 * Le décret dit autre chose pour cet exercice décalé : le CIBS D162-2, 2° arrête la dernière période du régime
	 * simplifié au 31 décembre, quand la loi (VI de l'article) le garde jusqu'à la clôture de l'exercice qui comprend le
	 * 31/12/2026. La loi l'emporte sur le décret, et c'est elle que suit la date d'ouverture comparée ici.
	 *
	 * Même loi et même date que CERFA_LAST_YEAR ci-dessus, exprimée là-bas en millésime de
	 * formulaire. Un report de la loi change les deux.
	 */
	const SIMPLIFIED_END = '2026-12-31';

	/**
	 * Montant minimum d'un remboursement de crédit de TVA, que fixe l'article 242-0 C de l'annexe II au CGI :
	 * 150 € pour le crédit constaté en fin d'année civile (article 242-0 A de l'annexe II au CGI), 760 € en
	 * cours d'année.
	 */
	const REFUND_MINIMUM_ANNUAL = 150;
	const REFUND_MINIMUM_PERIODIC = 760;

	/**
	 * Au simplifié agricole annuel, chaque acompte vaut au moins un cinquième de la TVA due l'année
	 * précédente, et la structure en est dispensée quand cette TVA, avant déduction de celle des
	 * immobilisations, reste sous 1 000 € (CGI, art. 1693 bis I ; BOI-TVA-SECT-80-30-60-20 § 10 et
	 * § 20).
	 */
	const DEPOSIT_SHARE = 5;
	const DEPOSIT_EXEMPTION_MAXIMUM = 1000;

	/**
	 * Au-delà de 4 000 € de TVA rectifiée en droits au titre d'un exercice antérieur, des recettes omises ne
	 * s'ajoutent plus à la déclaration en cours et se déclarent par une rectificative de leur période
	 * (BOI-TVA-DECLA-20-20-20-10, § 245).
	 */
	const RECTIFICATION_THRESHOLD = 4000;

}
?>
