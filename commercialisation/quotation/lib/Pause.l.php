<?php
namespace quotation;

/**
 * Les cotations qu'une structure a temporairement cessé de transmettre.
 *
 * Une pause n'efface rien : le prix reste en base, son échéance continue de courir,
 * le suivi automatique garde sa ligne. Seule la transmission s'arrête — la cotation
 * sort des arrêtés, donc des prix du moment, du PDF et de la comparaison entre
 * régions, qui lisent tous `Reference`.
 *
 * La table dit la pause par la seule présence d'une ligne, comme
 * `CommunitySectorExclusion` pour la filière d'un réseau. Reprendre, c'est la supprimer.
 */
class PauseLib extends PauseCrud {

	/**
	 * Le contrat du module pour une éventuelle page ou API.
	 *
	 * `setPaused()` ne s'en sert pas : il ne construit rien depuis un POST, la cotation
	 * lui arrive en élément typé et la date, il la calcule.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['quotation', 'startsAt'];
	}

	/**
	 * Le jour à partir duquel une pause posée maintenant doit valoir.
	 *
	 * ⚠️ Pas aujourd'hui, mais aujourd'hui moins le retard des arrêtés. Un arrêté se
	 * calcule REFERENCE_DELAY jours après le jour qu'il porte : borner la pause sur
	 * le jour du geste laisserait le prix partir dans les deux arrêtés déjà en
	 * chantier, et l'écran annoncerait « non transmise » pendant que le prix continue
	 * de paraître. Décision du 2026-08-28, la contrepartie étant que la
	 * pause vaut aussi pour deux jours déjà écoulés.
	 *
	 * Une `date` et non un `datetime` : le garde de l'arrêté compare à un `Y-m-d`, et
	 * un `datetime` du jour même perdrait la comparaison des deux côtés — PHP comme
	 * MySQL rendent faux sur `"2026-08-28 14:32:00" <= "2026-08-28"`.
	 */
	public static function getStartsAt(): string {

		return \Clock::now()
			->modify('-'.QuotationSetting::REFERENCE_DELAY.' day')
			->format('Y-m-d');

	}

	/**
	 * Les cotations en pause d'une structure : id de cotation => jour de prise d'effet.
	 *
	 * La date et non un simple booléen, parce que la ligne l'affiche : « Ne sera plus
	 * transmise à partir de l'arrêté du … ». Une seconde requête pour l'obtenir la
	 * ferait payer par ligne.
	 */
	public static function getByStructure(\structure\Structure $eStructure): array {

		$cPause = Pause::model()
			->select(['quotation', 'startsAt'])
			->whereStructure($eStructure)
			->getCollection();

		$pauses = [];

		foreach($cPause as $ePause) {
			$pauses[$ePause['quotation']['id']] = $ePause['startsAt'];
		}

		return $pauses;

	}

	/**
	 * Marque chaque cotation comme en pause ou non, et depuis quand.
	 *
	 * Appelée depuis `SuggestionLib::getByStructure()` et non à côté de
	 * `addTracked()` : tous les appelants — le cron, `applyTracking()`, la saisie, le
	 * rafraîchissement, « tout passer en automatique » — l'ont alors sans oubli
	 * possible, et `updateTrackedQuotation()` lit le drapeau sans requête.
	 */
	public static function addPaused(\Collection $cQuotation, \structure\Structure $eStructure): void {

		$paused = self::getByStructure($eStructure);

		foreach($cQuotation as $eQuotation) {
			$eQuotation['paused'] = array_key_exists($eQuotation['id'], $paused);
			$eQuotation['pausedSince'] = $paused[$eQuotation['id']] ?? NULL;
		}

	}

	/**
	 * Les couples structure|cotation en pause à une date donnée, pour l'arrêté.
	 *
	 * ⚠️ Bornée sur `startsAt` : sans cette borne, `quotationBackfill` — seule source
	 * d'arrêtés en production — appliquerait la pause d'aujourd'hui à des dates
	 * passées et effacerait la structure d'arrêtés qu'elle a légitimement alimentés.
	 * Une pause vaut à partir de sa date de prise d'effet, jamais avant.
	 */
	public static function getPairs(string $date): array {

		$cPause = Pause::model()
			->select(['structure', 'quotation'])
			->whereStartsAt('<=', $date)
			->getCollection();

		$pairs = [];

		foreach($cPause as $ePause) {
			$pairs[$ePause['structure']['id'].'|'.$ePause['quotation']['id']] = TRUE;
		}

		return $pairs;

	}

	/**
	 * Écarte les prix en pause à une date, sur la borne de `getPairs()`. Cette table ne garde que
	 * l'état actuel et ne dit donc pas ce qu'un relevé figé a retenu : une pause posée le jour où
	 * le cron arrête une date, après son passage, porte cette date.
	 */
	public static function applyNotPaused(SuggestionModel $mSuggestion, string $date): SuggestionModel {

		$mPause = new PauseModel()
			->where('s1.structure', new \Sql('m1.structure'))
			->where('s1.quotation', new \Sql('m1.quotation'))
			->whereStartsAt('<=', $date);

		return $mSuggestion->where('NOT '.$mPause->existsSql());

	}

	/**
	 * Met une cotation en pause, ou la reprend.
	 *
	 * Nommée setPaused() et non update() : le Crud du module porte déjà un
	 * update(Pause, array), et une signature différente sous le même nom est un fatal
	 * au chargement de la classe.
	 */
	public static function setPaused(\structure\Structure $eStructure, Quotation $eQuotation, bool $paused): void {

		$ePause = Pause::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereQuotation($eQuotation)
			->get();

		if($paused === FALSE) {

			if($ePause->exists()) {
				self::delete($ePause);
			}

			return;

		}

		if($ePause->exists()) {
			return;
		}

		// Pas de build() ni de FailWatch : build() valide des données d'utilisateur, et
		// il n'y en a aucune ici. La cotation arrive en élément typé, la structure vient
		// de la session, la date est calculée. Rien à valider qu'on ne maîtrise pas.
		$ePauseNew = new Pause([
			'structure' => $eStructure,
			'quotation' => $eQuotation,
			'startsAt' => self::getStartsAt(),
		]);

		// La lecture du dessus et cette écriture ne sont pas atomiques : deux appuis
		// rapprochés passent tous les deux le test d'existence et insèrent tous les
		// deux, le second heurtant l'UNIQUE (structure, quotation). Le doublon veut
		// dire que l'état voulu est déjà atteint — la table ne porte aucun statut à
		// aligner, il n'y a rien à rattraper. Mécanisme identique à
		// `TrackingLib::setTracked()`, où il a été mesuré.
		try {
			self::create($ePauseNew);
		}
		catch(\DuplicateException) {
		}

	}

}
?>
