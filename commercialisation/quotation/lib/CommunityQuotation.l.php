<?php
namespace quotation;

/**
 * Ce qu'un réseau règle pour lui seul sur une cotation : il l'éteint, ou il donne à une cotation de la
 * mercuriale générale sa propre saison. Les deux tiennent sur une seule ligne par réseau et par
 * cotation, retirée dès qu'elle n'éteint rien et ne porte aucune saison.
 */
class CommunityQuotationLib extends CommunityQuotationCrud {

	/**
	 * `community` vient de la page (c'est le réseau dont on gère les cotations), jamais de l'entrée.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['quotation'];
	}

	/**
	 * Pose sur chaque cotation la saison qu'elle a pour le réseau : la sienne quand il en a donné une à une
	 * cotation générale, sinon `Quotation.seasonMonths`. `seasonOwn` dit laquelle, et
	 * `seasonMonthsGeneral` garde la saison de la mercuriale générale.
	 *
	 * C'est la seule lecture de la saison d'un réseau : tout ce qui lui présente ses cotations (son
	 * onglet, ses relevés, la grille de ses réponses) passe par elle, en une requête pour la collection.
	 * Une cotation du réseau n'a pas de ligne de saison, la sienne se règle sur elle.
	 */
	public static function applySeasons(\structure\Structure $eStructureCommunity, \Collection $cQuotation): void {

		$quotations = $cQuotation->getIds();

		$cCommunityQuotation = ($quotations === []) ? new \Collection() : CommunityQuotation::model()
			->select(['quotation', 'seasonMonths'])
			->whereCommunity($eStructureCommunity)
			->whereQuotation('IN', $quotations)
			->whereSeasonMonths('!=', NULL)
			->getCollection(index: 'quotation');

		foreach($cQuotation as $eQuotation) {

			$eQuotation['seasonMonthsGeneral'] = $eQuotation['seasonMonths'];
			$eQuotation['seasonOwn'] = (
				$eQuotation['community']->empty() and
				$cCommunityQuotation->offsetExists($eQuotation['id'])
			);

			if($eQuotation['seasonOwn']) {
				$eQuotation['seasonMonths'] = $cCommunityQuotation[$eQuotation['id']]['seasonMonths'];
			}

		}

	}

	/**
	 * La saison que chaque réseau a donnée à une cotation générale, `[réseau][cotation] => mois`, pour l'arrêté de
	 * nuit qui publie les prix de tous les réseaux à la fois : la même règle qu'`applySeasons()`, en une requête
	 * pour tous.
	 */
	public static function getSeasonsByCommunity(): array {

		// Un parcours de la table, sans index sur la saison : elle tient quelques lignes par réseau, et
		// l'arrêté la lit une fois par passe de nuit.
		$cCommunityQuotation = CommunityQuotation::model()
			->select(['community', 'quotation', 'seasonMonths'])
			->whereSeasonMonths('!=', NULL)
			->getCollection();

		$seasons = [];

		foreach($cCommunityQuotation as $eCommunityQuotation) {
			$seasons[$eCommunityQuotation['community']['id']][$eCommunityQuotation['quotation']['id']] = $eCommunityQuotation['seasonMonths'];
		}

		return $seasons;

	}

	/**
	 * Éteint la cotation pour le réseau, en gardant la saison qu'il lui a donnée.
	 */
	public static function exclude(CommunityQuotation $e): void {

		$e->expects(['community', 'quotation']);

		$e['excluded'] = TRUE;

		// La saison d'une ligne absente, que `write()` crée : sur une ligne existante, seul `excluded` est écrit.
		$e['seasonMonths'] = NULL;

		self::write($e, ['excluded']);

	}

	/**
	 * Rallume la cotation pour le réseau. La ligne qui ne porte aucune saison est retirée.
	 */
	public static function activate(CommunityQuotation $e): void {

		$e->expects(['community', 'quotation']);

		$e['excluded'] = FALSE;

		// La saison d'une ligne absente, que `write()` crée : sur une ligne existante, seul `excluded` est écrit.
		$e['seasonMonths'] = NULL;

		self::write($e, ['excluded']);

	}

	/**
	 * Donne au réseau sa saison d'une cotation générale. Remettre les mois de la mercuriale générale
	 * retire la saison du réseau, et la ligne avec elle si elle n'éteint pas la cotation : le réseau suit
	 * alors de nouveau la saison générale quand elle change.
	 */
	public static function setSeason(CommunityQuotation $e): void {

		$e->expects(['community', 'quotation' => ['seasonMonths'], 'seasonMonths']);

		if($e['seasonMonths'] === $e['quotation']['seasonMonths']) {
			$e['seasonMonths'] = NULL;
		}

		$e['excluded'] = FALSE;

		self::write($e, ['seasonMonths']);

	}

	/**
	 * Écrit `$properties` sur la ligne du réseau et de la cotation, la crée avec les valeurs de `$e` quand
	 * elle manque, et la retire quand elle n'éteint plus rien et ne porte plus de saison.
	 *
	 * La ligne se relit sous verrou : la retirer ou la garder dépend de l'autre colonne, qu'un geste voisin
	 * peut changer. Une ligne absente se crée hors de la transaction, sans garder le verrou de l'intervalle
	 * que la lecture a posé, et deux créations du même geste se rencontrent sur la clé unique : la seconde
	 * repart de la ligne que la première a écrite.
	 */
	private static function write(CommunityQuotation $e, array $properties, bool $retry = TRUE): void {

		CommunityQuotation::model()->beginTransaction();

		$eCommunityQuotationCurrent = CommunityQuotation::model()
			->select(['id', 'excluded', 'seasonMonths'])
			->whereCommunity($e['community'])
			->whereQuotation($e['quotation'])
			->option('for-update')
			->get();

		if($eCommunityQuotationCurrent->notEmpty()) {

			foreach($properties as $property) {
				$eCommunityQuotationCurrent[$property] = $e[$property];
			}

			if($eCommunityQuotationCurrent['excluded'] === FALSE and $eCommunityQuotationCurrent['seasonMonths'] === NULL) {
				self::delete($eCommunityQuotationCurrent);
			} else {
				self::update($eCommunityQuotationCurrent, $properties);
			}

			CommunityQuotation::model()->commit();

			return;

		}

		CommunityQuotation::model()->commit();

		if($e['excluded'] === FALSE and $e['seasonMonths'] === NULL) {
			return;
		}

		try {
			self::create($e);
		}
		catch(\DuplicateException $exception) {

			if($retry === FALSE) {
				throw $exception;
			}

			self::write($e, $properties, FALSE);

		}

	}

}
?>
