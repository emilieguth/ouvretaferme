<?php
namespace payment;

/**
 * Les réglages de paiement d'une structure, une ligne au plus. La ligne naît au premier choix fait sur la page de
 * paiement par carte (`getOrCreateByStructure()`), et une structure sans ligne se lit comme une structure qui n'a
 * rien choisi.
 */
class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['cardPartner'];
	}

	/**
	 * La ligne que le formulaire de choix va construire, lue hors du mémo pour qu'une valeur refusée ne se voie
	 * d'aucun autre lecteur. Deux premiers choix concurrents se croisent sur la clé unique : le second relit la
	 * ligne du premier.
	 */
	public static function getOrCreateByStructure(\structure\Structure $eStructure): Configuration {

		$eConfiguration = self::readByStructure($eStructure);

		if($eConfiguration->exists() === FALSE) {

			$eConfiguration = new Configuration([
				'structure' => $eStructure,
				'cardPartner' => NULL,
			]);

			try {
				self::create($eConfiguration);
			} catch(\DuplicateException) {
				$eConfiguration = self::readByStructure($eStructure);
			}

		}

		return $eConfiguration;

	}

	/**
	 * Passer à NONE coupe la carte des boutiques et des points de retrait dans la même transaction que le choix :
	 * une boutique qui proposerait encore la carte la proposerait sans personne pour l'encaisser.
	 */
	public static function update(Configuration $e, array $properties): void {

		$e->expects(['structure']);

		$e['updatedAt'] = new \Sql('NOW()');
		$properties[] = 'updatedAt';

		if(
			in_array('cardPartner', $properties) and
			$e['cardPartner'] === Configuration::NONE
		) {

			Configuration::model()->beginTransaction();

				parent::update($e, $properties);

				self::disableCard($e['structure']);

			Configuration::model()->commit();

		} else {
			parent::update($e, $properties);
		}

		self::forget($e['structure']);

	}

	/**
	 * Le prestataire qui encaisse les paiements en ligne de la structure, ou NULL quand personne ne le peut.
	 *
	 * Un prestataire choisi encaisse seul : s'il ne le peut plus, l'autre ne prend pas sa place, et plus personne ne
	 * paie en ligne jusqu'à ce qu'il le puisse de nouveau ou qu'un autre soit choisi (décidé le 10/10/2026). Sans choix,
	 * c'est le seul prestataire relié, et Stripe quand les deux le sont. Un prestataire relié compte même quand il
	 * ne peut pas encaisser, une connexion perdue se reconnectant : il garde alors sa place, sans encaisser.
	 */
	public static function getCardPartner(\structure\Structure $eStructure): ?string {

		$cardPartner = self::getByStructure($eStructure)['cardPartner'];

		if($cardPartner === Configuration::NONE) {
			return NULL;
		}

		if($cardPartner === NULL) {

			if(PartnerLib::isLinked($eStructure, Link::STRIPE)) {
				$cardPartner = Configuration::STRIPE;
			} else if(PartnerLib::isLinked($eStructure, Link::SUMUP)) {
				$cardPartner = Configuration::SUMUP;
			} else {
				return NULL;
			}

		}

		return self::isPayable($eStructure, $cardPartner) ? $cardPartner : NULL;

	}

	/**
	 * Un choix ne se pose que si les deux prestataires sont reliés : un prestataire seul encaisse, et personne ne peut
	 * le mettre à « Non » (recette du 11/10/2026).
	 */
	public static function hasChoice(\structure\Structure $eStructure): bool {

		return (
			PartnerLib::isLinked($eStructure, Link::STRIPE) and
			PartnerLib::isLinked($eStructure, Link::SUMUP)
		);

	}

	// Personne n'encaisse parce que la structure l'a choisi : ses boutiques ne peuvent pas allumer la carte
	public static function isCardPartnerNone(\structure\Structure $eStructure): bool {
		return (self::getByStructure($eStructure)['cardPartner'] === Configuration::NONE);
	}

	public static function isPayable(\structure\Structure $eStructure, string $partner): bool {

		return match($partner) {
			Configuration::STRIPE => PartnerLib::isPayable($eStructure, Link::STRIPE),
			Configuration::SUMUP => PartnerLib::isPayable($eStructure, Link::SUMUP),
		};

	}

	/**
	 * Un prestataire part : sa connexion est supprimée, ou perdue chez SumUp, celle de Stripe restant reliée. Si
	 * c'était lui qui encaissait, la carte se coupe sur les boutiques, et la structure la réactive quand elle le
	 * veut. Le choix enregistré revient à NULL quand il désigne le prestataire supprimé, ou quand le départ laisse
	 * un seul prestataire relié : la carte réactivée passe alors par celui qui reste.
	 *
	 * ⚠️ S'appelle après l'écriture qui le fait partir, et dans sa seule branche qui a écrit : une écriture perdue
	 * dans une course ne coupe rien, et ce qui se relit des prestataires porte déjà le départ.
	 */
	public static function disableCardOnLeave(\structure\Structure $eStructure, string $partner, bool $removed): void {

		// Lue hors du mémo, comme toute ligne qu'on modifie avant de l'écrire (structure\ConfLib)
		$eConfiguration = self::readByStructure($eStructure);
		$cardPartner = $eConfiguration['cardPartner'];

		// Coupée sans que le choix revienne à NULL, la carte laisserait les boutiques bloquées sur un choix devenu impossible
		Configuration::model()->beginTransaction();

			// Personne n'encaissait déjà avec NONE, et la carte a été coupée quand le choix s'est posé
			if($cardPartner !== Configuration::NONE) {

				if($cardPartner !== NULL) {
					$isLeaving = ($cardPartner === $partner);
				} else {
					// Sans choix, Stripe encaissait toujours, seul ou par défaut, et SumUp seulement sans Stripe
					$isLeaving = ($partner === Configuration::STRIPE or PartnerLib::isLinked($eStructure, Link::STRIPE) === FALSE);
				}

				if($isLeaving) {
					self::disableCard($eStructure);
				}

			}

			// Un choix n'existe qu'entre deux prestataires reliés (hasChoice()). Resté en base après un départ qui laisse
			// l'autre seul, il bloquerait ses boutiques sans qu'aucun écran ne permette plus de le changer
			if(
				$cardPartner !== NULL and
				(
					($removed and $cardPartner === $partner) or
					self::hasChoice($eStructure) === FALSE
				)
			) {
				$eConfiguration['cardPartner'] = NULL;
				$eConfiguration['updatedAt'] = new \Sql('NOW()');
				parent::update($eConfiguration, ['cardPartner', 'updatedAt']);
			}

		Configuration::model()->commit();

		self::forget($eStructure);

	}

	private static function disableCard(\structure\Structure $eStructure): void {

		\shop\ShopLib::disableCard($eStructure);
		\shop\PointLib::disableCard($eStructure);

	}

}
?>
