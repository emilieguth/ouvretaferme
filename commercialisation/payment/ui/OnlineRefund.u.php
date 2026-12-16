<?php
namespace payment;

/**
 * Les écrans du remboursement en ligne, que seul un prestataire propose : le pendant de OnlineRefundLib.
 *
 * Le prestataire se déclare en répondant à l'événement `getOnlineRefundUi` par un observateur `ui/Payment.o.php` de
 * son package, qui rend sa classe, fille de OnlineRefundProviderUi. Une installation en déclare au plus un. Sans
 * déclaration, rien ne s'affiche : ni bouton, ni badge, ni carte.
 *
 * Tests : `payment/test/Partner.t.php`, `payment/test/PartnerEmpty.t.php`.
 */
class OnlineRefundUi {

	use \Notifiable;

	private static ?array $onlineRefund = NULL;

	/**
	 * @return class-string<OnlineRefundProviderUi>|NULL
	 */
	public static function getProvider(): ?string {

		self::$onlineRefund ??= self::check(self::notify('getOnlineRefundUi'));

		return (self::$onlineRefund === []) ? NULL : self::$onlineRefund[0];

	}

	/**
	 * Les mêmes refus que `OnlineRefundLib::check()`, sur le contrat de l'écran.
	 *
	 * @return array<class-string<OnlineRefundProviderUi>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one online refund screen can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, OnlineRefundProviderUi::class) === FALSE) {
			throw new \Exception('Online refund screen \''.$class.'\' does not extend OnlineRefundProviderUi');
		}

		return [$class];

	}

	public static function getButton(\selling\Sale $eSale, Payment $ePayment): string {

		$provider = self::getProvider();

		return ($provider === NULL or $ePayment->empty()) ? '' : $provider::getButton($eSale, $ePayment);

	}

	public static function getReconnect(Payment $ePayment): string {

		$provider = self::getProvider();

		return ($provider === NULL or $ePayment->empty()) ? '' : $provider::getReconnect($ePayment);

	}

	public static function getMenuItem(\selling\Sale $eSale): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getMenuItem($eSale);

	}

	public static function getBadge(\selling\Sale|\selling\Invoice $e, bool $alert = TRUE): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getBadge($e, $alert);

	}

	public static function getCardsBySale(\selling\Sale $eSale): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getCardsBySale($eSale);

	}

	public static function getCardsByInvoice(\selling\Invoice $eInvoice): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getCardsByInvoice($eInvoice);

	}

	public static function getCreditNoteCards(\selling\Sale|\selling\Invoice $eElement): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getCreditNoteCards($eElement);

	}

	public static function getCreditNoteInformation(Payment $ePayment): string {

		$provider = self::getProvider();

		return ($provider === NULL or $ePayment->empty()) ? '' : $provider::getCreditNoteInformation($ePayment);

	}

}
?>
