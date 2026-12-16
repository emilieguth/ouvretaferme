<?php
namespace payment;

/**
 * Les écrans du TPE, vus des ventes et des factures : le pendant de TerminalLib.
 *
 * Le prestataire se déclare en répondant à l'événement `getTerminalUi` par un observateur `ui/Payment.o.php`
 * de son package, qui rend sa classe, fille de TerminalProviderUi. Sans déclaration, rien ne s'affiche.
 *
 * Tests : `payment/test/Terminal.t.php`.
 */
class TerminalUi {

	use \Notifiable;

	private static ?array $terminal = NULL;

	/**
	 * @return class-string<TerminalProviderUi>|NULL
	 */
	public static function getProvider(): ?string {

		self::$terminal ??= self::check(self::notify('getTerminalUi'));

		return (self::$terminal === []) ? NULL : self::$terminal[0];

	}

	/**
	 * Les mêmes refus que `TerminalLib::check()`, sur le contrat de l'écran.
	 *
	 * @return array<class-string<TerminalProviderUi>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one terminal provider can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, TerminalProviderUi::class) === FALSE) {
			throw new \Exception('Terminal provider \''.$class.'\' does not extend TerminalProviderUi');
		}

		return [$class];

	}

	private static function get(): ?TerminalProviderUi {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : new $provider();

	}

	/**
	 * Le nom du prestataire, `''` sans : sans prestataire, aucune carte n'attend, et aucun texte qui le nomme ne se
	 * montre.
	 */
	public static function getName(): string {
		return self::get()?->getName() ?? '';
	}

	/**
	 * Les minutes d'attente d'une carte, 0 sans prestataire.
	 */
	public static function getReaderTimeout(): int {
		return self::get()?->getReaderTimeout() ?? 0;
	}

	public static function getBadge(\selling\Sale|\selling\Invoice $eElement): string {
		return self::get()?->getBadge($eElement) ?? '';
	}

	public static function getReader(\selling\Sale|\selling\Invoice $eElement, string $origin): string {
		return self::get()?->getReader($eElement, $origin) ?? '';
	}

	public static function getSendItems(\selling\Sale $eSale, string $origin): string {
		return self::get()?->getSendItems($eSale, $origin) ?? '';
	}

	public static function getSendDisc(\selling\Invoice $eInvoice, string $origin): string {
		return self::get()?->getSendDisc($eInvoice, $origin) ?? '';
	}

	public static function getPaymentReader(\selling\Sale|\selling\Invoice $eElement, Payment $ePayment, string $origin, bool $isRefundShown): string {
		return self::get()?->getPaymentReader($eElement, $ePayment, $origin, $isRefundShown) ?? '';
	}

	/**
	 * Lit ce que `TerminalLib::applyToPreparation()` a posé.
	 */
	public static function getPreparation(\selling\Sale $eSale): string {
		return self::get()?->getPreparation($eSale) ?? '';
	}

	/**
	 * La marque d'une vente que le pointage a trouvée, `''` sans prestataire.
	 */
	public static function getFound(): string {
		return self::get()?->getFound() ?? '';
	}

	/**
	 * @param array $closing rendu par `TerminalLib::pointForClosing()`
	 * @param bool $canConnect le membre peut reconnecter le compte de la structure chez le prestataire
	 */
	public static function getClosing(\selling\Sale $eSaleMarket, array $closing, bool $canConnect): string {
		return self::get()?->getClosing($eSaleMarket, $closing, $canConnect) ?? '';
	}

	/**
	 * @param array|NULL $promotion rendu par `TerminalLib::getPromotion()`
	 */
	public static function getPromotion(\structure\Structure $eStructure, ?array $promotion, string $origin): string {

		if($promotion === NULL) {
			return '';
		}

		return self::get()?->getPromotion($eStructure, $promotion, $origin) ?? '';

	}

	/**
	 * @param array|NULL $offer rendu par `TerminalLib::getMethodOffer()`
	 */
	public static function getMethodOffer(\structure\Structure $eStructure, ?array $offer): string {

		if($offer === NULL) {
			return '';
		}

		return self::get()?->getMethodOffer($eStructure, $offer) ?? '';

	}

	/**
	 * Les gestes du gérant sur une carte à vérifier, `''` sans prestataire.
	 */
	public static function getCardActions(array $card): string {
		return self::get()?->getCardActions($card) ?? '';
	}

	/**
	 * Le TPE qui a payé le règlement (`Payment::hasTerminalCheckout()`), `''` sans prestataire.
	 */
	public static function getPaid(Payment $ePayment): string {
		return self::get()?->getPaid($ePayment) ?? '';
	}

	/**
	 * L'envoi au TPE du panneau de crédit d'une cagnotte, `''` sans prestataire : le crédit est alors enregistré.
	 */
	public static function getWalletFields(\util\FormUi $form, Wallet $eWallet, bool $isShown): string {
		return self::get()?->getWalletFields($form, $eWallet, $isShown) ?? '';
	}

	/**
	 * L'envoi que suit le panneau de crédit d'une cagnotte, `''` sans prestataire.
	 */
	public static function getWalletCheckout(\util\FormUi $form, Wallet $eWallet): string {
		return self::get()?->getWalletCheckout($form, $eWallet) ?? '';
	}

}
?>
