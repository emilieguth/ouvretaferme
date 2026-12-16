<?php
namespace quotation;

/**
 * Le suivi automatique d'une cotation par une structure.
 *
 * Le producteur délègue la tenue d'un prix, cotation par cotation. Chaque nuit,
 * la moyenne pondérée de ses produits et de ses catalogues est recalculée ; si
 * elle a bougé d'au moins AUTOMATIC_THRESHOLD, le prix est réécrit et la
 * structure garde son accès complet aux relevés de prix sans avoir à repasser.
 *
 * Le suivi n'a de sens que sur une cotation alimentée par au moins un produit
 * rattaché : sans produit il n'y a rien à recalculer, et proposer l'interrupteur
 * ferait une promesse vide.
 */
class TrackingLib extends TrackingCrud {

	/**
	 * Le suivi n'a qu'une propriété à construire : la cotation qu'il suit.
	 *
	 * `structure` vient de la session. Il n'y a pas d'update : la table dit le
	 * suivi par la présence d'une ligne, on en crée une ou on la retire.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['quotation'];
	}

	/**
	 * Les cotations suivies par une structure, indexées par id de cotation.
	 */
	public static function getByStructure(\structure\Structure $eStructure): array {

		$cTracking = Tracking::model()
			->select(['quotation'])
			->whereStructure($eStructure)
			->getCollection();

		return array_flip($cTracking->getColumnCollection('quotation')->getIds());

	}

	/**
	 * La structure a compris d'où vient un prix suivi : le panneau d'explication ne
	 * s'ouvrira plus avant l'allumage.
	 */
	public static function stopConfirming(\structure\Structure $eStructure): void {

		$eConfiguration = $eStructure->conf(Configuration::class);
		$eConfiguration['quotationConfirmTracking'] = FALSE;

		ConfigurationLib::update($eConfiguration, ['quotationConfirmTracking']);

	}

	/**
	 * Marque chaque cotation comme suivie, et comme suivable.
	 *
	 * Une cotation sans produit rattaché n'est pas suivable : l'interrupteur reste
	 * affiché mais éteint, avec sa raison. Le masquer laisserait croire que le
	 * suivi n'existe pas sur cette ligne, alors qu'il suffit d'y rattacher un
	 * produit.
	 */
	public static function addTracked(\Collection $cQuotation, \structure\Structure $eStructure): void {

		$tracked = self::getByStructure($eStructure);

		foreach($cQuotation as $eQuotation) {
			$eQuotation['tracked'] = isset($tracked[$eQuotation['id']]);
			$eQuotation['trackable'] = ($eQuotation['cQuotationProduct'] ?? new \Collection())->notEmpty();
		}

	}

	/**
	 * Les cotations qu'un seul geste ferait basculer en suivi automatique.
	 *
	 * Un produit rattaché, et pas encore suivies. C'est exactement ce que compte
	 * `getStatus()` sous 'eligible', ce que « Tout passer en automatique » bascule,
	 * et ce que le bouton « Voir » isole dans le formulaire — les trois doivent dire
	 * la même chose, d'où le prédicat écrit une fois.
	 *
	 * Suppose addTracked() déjà passé sur la collection.
	 *
	 * find() et non filter() : filter() viderait la collection de l'appelant.
	 */
	public static function findEligible(\Collection $cQuotation): \Collection {

		return $cQuotation->find(
			fn(Quotation $eQuotation) => (
				($eQuotation['trackable'] ?? FALSE) and
				($eQuotation['tracked'] ?? FALSE) === FALSE and
				($eQuotation['paused'] ?? FALSE) === FALSE
			)
		);

	}

	/**
	 * Active ou coupe le suivi d'une cotation.
	 *
	 * Nommée setTracked() et non update() : le Crud du module porte déjà un
	 * update(Tracking, array), et une signature différente sous le même nom est un
	 * fatal au chargement de la classe.
	 *
	 * L'activation exige un produit rattaché — la vérification est refaite ici et
	 * pas seulement à l'affichage, un POST se rejouant.
	 */
	public static function setTracked(\structure\Structure $eStructure, Quotation $eQuotation, bool $tracked): void {

		$eTracking = Tracking::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereQuotation($eQuotation)
			->get();

		if($tracked === FALSE) {

			if($eTracking->exists()) {
				Tracking::model()->whereId($eTracking)->delete();
			}

			return;

		}

		if($eTracking->exists()) {
			return;
		}

		$fw = new \FailWatch();

		if(self::hasProducts($eStructure, $eQuotation) === FALSE) {
			\Fail::log('quotation\Tracking::productRequired');
		}

		$fw->validate();

		$eTrackingNew = new Tracking(['structure' => $eStructure]);

		$eTrackingNew->build(['quotation'], ['quotation' => $eQuotation['id']]);

		// La lecture du dessus et cette écriture ne sont pas atomiques : deux appuis
		// rapprochés sur l'interrupteur — le geste le plus banal sur mobile — passent
		// tous les deux le test d'existence et insèrent tous les deux. Le second
		// heurtait la contrainte (structure, quotation) et sortait en exception.
		//
		// Rien à rattraper ici, contrairement au rattachement d'un produit : la table
		// dit le suivi par la seule présence d'une ligne, elle ne porte aucun statut à
		// aligner. Le doublon veut donc dire que l'état voulu est déjà atteint.
		try {
			Tracking::model()->insert($eTrackingNew);
		}
		catch(\DuplicateException) {
		}

	}

	private static function hasProducts(\structure\Structure $eStructure, Quotation $eQuotation): bool {

		// Seuls les rattachements acceptés rendent une cotation suivable : une
		// suggestion en attente n'alimente aucun prix, et un refus encore moins.
		return Product::model()
			->whereStructure($eStructure)
			->whereQuotation($eQuotation)
			->whereStatus(Product::ACCEPTED)
			->count() > 0;

	}

}
?>
