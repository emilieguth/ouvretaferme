<?php
namespace quotation;

/**
 * Ce que le package `quotation` apporte au centre de notifications, hors affichage : les prix du mois
 * clos, publiés.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`quotation-prices` → `quotation`) : elle ne porte donc pas le
 * suffixe `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans suffixe,
 * commentaires Ai »).
 */
class NotificationLib {

	/**
	 * Les prix du mois clos, `reference` portant ce mois en `AAAAMM`. Une référence et non NULL : le
	 * moteur ne déduplique qu'un objet (`notification\NotificationLib::treat()`), et un cron relancé
	 * le même jour écrirait sinon une seconde fois.
	 */
	const string PRICES = 'quotation-prices';

	/**
	 * Les types que ce package émet, et ce que chacun suppose (le détail des clés est dans
	 * `shop\NotificationLib::getTypes()`).
	 */
	public static function getTypes(): array {

		return [
			self::PRICES => [
				'right' => 'selling',
				'feature' => 'hasQuotation',
				'family' => \notification\NotificationSetting::COMMERCIALISATION,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE
			]
		];

	}

	/**
	 * Annonce les prix du mois clos aux structures entrées dans les relevés de prix, qu'elles aient
	 * demandé l'e-mail mensuel ou non : la notification ne remplace pas l'e-mail, elle dit que les prix
	 * sont là.
	 *
	 * Rien n'est émis si l'arrêté du mois clos n'existe pas : `PdfLib::getClosedDate()` rend alors la
	 * fin du mois telle quelle, et la notification annoncerait des prix que la page n'a pas. Le
	 * contrôle lit une ligne, là où `PdfLib::buildNational()` construirait le document.
	 */
	public static function emitPrices(): void {

		$date = PdfLib::getClosedDate();

		$published = Reference::model()
			->whereDate($date)
			->whereLevel(Reference::COUNTRY)
			->exists();

		if($published === FALSE) {
			return;
		}

		foreach(AlertLib::getWithFeature() as $eStructure) {
			\notification\NotificationLib::emit($eStructure, self::PRICES, (int)date('Ym', strtotime($date)));
		}

	}

	/**
	 * Le mois, relu depuis la référence. Rien n'est à borner par la structure : les prix sont les
	 * mêmes pour tout le parc, et le moteur a déjà vérifié que la structure a la fonctionnalité.
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'month' => substr((string)$reference, 0, 4).'-'.substr((string)$reference, 4, 2)
			]
		]);

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return NULL;

	}

	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	/** Où mène un clic : les résultats des relevés de prix de la structure qui reçoit. */
	public static function getUrl(\notification\Notification $eNotification): string {

		return QuotationUi::url($eNotification['eStructure']).'/resultats';

	}

}
?>
