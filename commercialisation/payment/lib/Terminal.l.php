<?php
namespace payment;

/**
 * Le TPE par lequel une carte s'encaisse au comptoir, vu des ventes, des factures et de l'AMAP, et le pointage
 * d'un marché, qui rapproche ses ventes par carte des transactions du compte du prestataire.
 *
 * payment ne nomme pas le prestataire : il se déclare en répondant à l'événement `getTerminal` par un
 * observateur `lib/Payment.o.php` de son package, qui rend sa classe, fille de TerminalProviderLib.
 * Une installation déclare au plus un prestataire.
 *
 * Sans prestataire, aucun envoi n'attend au TPE : les lectures rendent FALSE ou `[]`, et la garde de
 * checkNotSentByElement() laisse passer, après le même verrou.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous
 * les tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `payment/test/Terminal.t.php`.
 */
class TerminalLib {

	use \Notifiable;

	// Où vont les ventes d'un marché une fois la caisse close : ce que la clôture peut promettre
	const INTEGRATION_NONE = 'none';
	const INTEGRATION_REGISTER = 'register';
	const INTEGRATION_ACCOUNTING = 'accounting';

	// La clé de session de la demande de pointage après « Vente payée »
	const POINTING_REQUESTED = 'pointingRequested';

	/**
	 * Les verdicts d'une carte de poste de caisse à la réception, du plus grave au moins grave. Une vente qui porte
	 * plusieurs cartes prend le plus grave, quel que soit l'ordre de ses règlements : une carte étrangère ou impayée
	 * rend la vente fausse quoi que disent les autres, et ne doit pas attendre derrière une carte que le TPE n'a pas
	 * encore rendue.
	 */
	const CARD_VERDICTS = ['foreign', 'unpaid', 'taken', 'unreadable', 'waiting', 'successful'];

	private static ?array $terminal = NULL;

	/**
	 * @return class-string<TerminalProviderLib>|NULL
	 */
	public static function getProvider(): ?string {

		self::$terminal ??= self::check(self::notify('getTerminal'));

		return (self::$terminal === []) ? NULL : self::$terminal[0];

	}

	/**
	 * Refuse deux prestataires et une classe qui n'implémente pas le contrat. Pure, pour être éprouvée
	 * sur des déclarations construites par un test sans toucher au registre chargé.
	 *
	 * @return array<class-string<TerminalProviderLib>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one terminal provider can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, TerminalProviderLib::class) === FALSE) {
			throw new \Exception('Terminal provider \''.$class.'\' does not extend TerminalProviderLib');
		}

		return [$class];

	}

	public static function isSentBySale(\selling\Sale $eSale): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isSentBySale($eSale);

	}

	/**
	 * Les ventes d'une même structure, celles qu'une facture réunit.
	 */
	public static function isSentBySales(\Collection $cSale): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isSentBySales($cSale);

	}

	public static function isSentByElement(\selling\Sale|\selling\Invoice $eElement): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isSentByElement($eElement);

	}

	public static function isSentByPayment(Payment $ePayment): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isSentByPayment($ePayment);

	}

	/**
	 * Parmi ces ventes, celles qu'un envoi au TPE attend, de quelque structure qu'elles soient.
	 *
	 * @return int[]
	 */
	public static function getSalesSent(\Collection $cSale): array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::getSalesSent($cSale);

	}

	/**
	 * Ce que les écrans ouverts lisent d'une pièce, posé avant le prestataire, qui le remplace s'il est déclaré :
	 * sans lui, aucune pièce n'attend ni ne part au TPE. Le reste est posé par le prestataire sous ses propres
	 * clés, que seuls ses écrans lisent.
	 */
	private static function applyDefault(\selling\Sale|\selling\Invoice $eElement): void {

		$eElement['isReaderSent'] = FALSE;
		$eElement['isReaderSendable'] = FALSE;

	}

	/**
	 * Des ventes et des factures d'une même structure, dont le prestataire lit lui-même le compte.
	 */
	public static function applyToElements(\Collection $cElement): void {

		foreach($cElement as $eElement) {
			self::applyDefault($eElement);
		}

		$provider = self::getProvider();

		if(
			$provider !== NULL and
			$cElement->notEmpty()
		) {
			$provider::applyToElements($cElement);
		}

	}

	public static function applyToSale(\selling\Sale $eSale): void {

		self::applyDefault($eSale);

		$provider = self::getProvider();

		if($provider !== NULL) {
			$provider::applyToSale($eSale);
		}

	}

	/**
	 * Ce que la préparation d'une vente montre du TPE de la structure.
	 */
	public static function applyToPreparation(\selling\Sale $eSale): void {

		$provider = self::getProvider();

		if($provider !== NULL) {
			$provider::applyToPreparation($eSale);
		}

	}

	/**
	 * L'invitation à encaisser au TPE, à rendre par `TerminalUi::getPromotion()` ; NULL sans invitation.
	 */
	public static function getPromotion(\structure\Structure $eStructure): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getPromotion($eStructure);

	}

	/**
	 * Sans prestataire, aucun TPE ne tient la carte : elle se remplace comme un autre moyen.
	 */
	public static function isMethodReplaceable(\structure\Structure $eStructure): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? TRUE : $provider::isMethodReplaceable($eStructure);

	}

	/**
	 * La bascule du panneau de clôture, que seul le pointage du prestataire propose : lève sans prestataire.
	 */
	public static function switchMethod(\selling\Sale $eSaleMarket, array $payments): bool {
		return self::getProviderOrFail()::switchMethod($eSaleMarket, $payments);
	}

	/**
	 * Le rapprochement malgré l'écart du panneau de clôture, que seul le pointage du prestataire propose : lève sans
	 * prestataire.
	 */
	public static function attachGap(\selling\Sale $eSaleMarket, int $payment): bool {
		return self::getProviderOrFail()::attachGap($eSaleMarket, $payment);
	}

	/**
	 * L'offre du TPE, à rendre par `TerminalUi::getMethodOffer()` ; NULL sans prestataire.
	 */
	public static function getMethodOffer(\structure\Structure $eStructure): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getMethodOffer($eStructure);

	}

	/**
	 * Les TPE de la structure que la caisse sur appareil propose (`TerminalProviderLib::getReaders()`), aucun sans
	 * prestataire.
	 *
	 * @return array<array{id: int, name: string}>
	 */
	public static function getReaders(\structure\Structure $eStructure): array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::getReaders($eStructure);

	}

	/**
	 * Les gestes de la carte d'un poste de caisse, dans la forme que décrit `TerminalProviderLib::getCharge()` ;
	 * `NULL` sans prestataire, où aucune carte ne part au TPE.
	 *
	 * @return ?array{route: string, unreached: string[]}
	 */
	public static function getCharge(): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getCharge();

	}

	/**
	 * Le prestataire est-il joignable depuis cette installation : hier, coupée du réseau, ne l'appelle pas
	 * (`PaymentSetting::$providerOpen`). Les synchronisations et le pointage le lisent, parce qu'un appel au
	 * prestataire depuis hier peut y renouveler le jeton de la production ; les lectures de la base et
	 * `getProvider()` restent celles de la production, sans quoi les gardes s'ouvriraient sur hier.
	 *
	 * @return class-string<TerminalProviderLib>|NULL
	 */
	private static function getProviderReachable(): ?string {

		return PaymentSetting::$providerOpen ? self::getProvider() : NULL;

	}

	/**
	 * Relit auprès du prestataire les envois de la vente. Sans prestataire, ou sur hier, aucun envoi n'est relu.
	 */
	public static function synchronizeBySale(\selling\Sale $eSale): void {

		$provider = self::getProviderReachable();

		if($provider !== NULL) {
			$provider::synchronizeBySale($eSale);
		}

	}

	/**
	 * Relit les envois de toutes les ventes du marché et de ses postes, aux mêmes conditions.
	 */
	public static function synchronizeByMarket(\selling\Sale $eSale): void {

		$provider = self::getProviderReachable();

		if($provider !== NULL) {
			$provider::synchronizeByMarket($eSale);
		}

	}

	/**
	 * Relit auprès du prestataire l'envoi qui attend sur le poste, avant qu'il ne se rende : un envoi échu y est
	 * tranché. Sans prestataire, ou sur hier, rien n'est relu, et un envoi échu retient le poste tant que personne
	 * ne l'a tranché ailleurs (`MarketDevice::returnCharging`).
	 */
	public static function synchronizeByMarketDevice(\selling\MarketDevice $eMarketDevice): void {

		$provider = self::getProviderReachable();

		if($provider !== NULL) {
			$provider::synchronizeByMarketDevice($eMarketDevice);
		}

	}

	/**
	 * L'heure de l'envoi qui attend sur le poste, NULL s'il n'y en a pas, ou sans prestataire. Ce qui écrit selon
	 * elle la lit sous verrou (`$forUpdate`), après avoir pris le poste dans l'ouvert : l'envoi d'un poste n'a pas de
	 * vente dont le verrou le garderait.
	 */
	public static function getSentAtByMarketDevice(\selling\MarketDevice $eMarketDevice, bool $forUpdate = FALSE): ?string {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getSentAtByMarketDevice($eMarketDevice, $forUpdate);

	}

	/**
	 * Un montant attend-il au TPE sur le marché, pour une de ses ventes ou un de ses postes ; FALSE sans prestataire.
	 * La clôture lit sous verrou (`$forUpdate`), après avoir pris le marché et ses postes.
	 */
	public static function isSentByMarket(\selling\Sale $eSaleMarket, bool $forUpdate = FALSE): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isSentByMarket($eSaleMarket, $forUpdate);

	}

	/**
	 * Pose sur chaque poste du marché `charging`, l'envoi qui l'attend (`TerminalProviderLib::applyToMarket()`), ou
	 * NULL : sans prestataire, aucun poste n'attend de carte. Un poste d'un autre marché est refusé, le prestataire
	 * ne lisant que les envois des postes de `$eSaleMarket`.
	 */
	public static function applyToMarket(\selling\Sale $eSaleMarket, \Collection $cMarketDevice): void {

		foreach($cMarketDevice as $eMarketDevice) {

			$eMarketDevice->expects(['market']);

			if($eMarketDevice['market']->is($eSaleMarket) === FALSE) {
				throw new \Exception('Market device #'.$eMarketDevice['id'].' does not belong to market #'.$eSaleMarket['id']);
			}

			$eMarketDevice['charging'] = NULL;

		}

		$provider = self::getProvider();

		if(
			$provider !== NULL and
			$cMarketDevice->notEmpty()
		) {
			$provider::applyToMarket($eSaleMarket, $cMarketDevice);
		}

	}

	/**
	 * La carte `$checkout` du poste (`TerminalProviderLib::getCard()`), NULL sans prestataire.
	 */
	public static function getCard(\selling\MarketDevice $eMarketDevice, int $checkout): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getCard($eMarketDevice, $checkout);

	}

	/**
	 * Les cartes que rien ne compte sur les postes `$cMarketDevice` du marché, aucune sans prestataire.
	 */
	public static function getCardsFree(\selling\Sale $eSaleMarket, \Collection $cMarketDevice): array {

		$provider = self::getProvider();

		return ($provider === NULL or $cMarketDevice->empty()) ? [] : $provider::getCardsFree($eSaleMarket, $cMarketDevice);

	}

	/**
	 * Les cartes libres du poste, aucune sans prestataire.
	 */
	public static function getCardsFreeByMarketDevice(\selling\MarketDevice $eMarketDevice): array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::getCardsFreeByMarketDevice($eMarketDevice);

	}

	/**
	 * Le montant de chacune des cartes `$checkouts` du poste que rien ne compte, aucune sans prestataire.
	 */
	public static function getCardsUnsettled(\selling\MarketDevice $eMarketDevice, array $checkouts): array {

		$provider = self::getProvider();

		return ($provider === NULL or $checkouts === []) ? [] : $provider::getCardsUnsettled($eMarketDevice, $checkouts);

	}

	/**
	 * Les cartes à vérifier du marché, aucune sans prestataire.
	 */
	public static function getCardsUnpaid(\selling\Sale $eSaleMarket): array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::getCardsUnpaid($eSaleMarket);

	}

	/**
	 * Pose `eSaleTaken` sur chaque vente mise de côté, vide d'abord : sans prestataire, aucune carte n'est comptée.
	 */
	public static function applySaleTaken(\Collection $cMarketDeviceSetAside): void {

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {
			$eMarketDeviceSetAside['eSaleTaken'] = new \selling\Sale();
		}

		$provider = self::getProvider();

		if(
			$provider !== NULL and
			$cMarketDeviceSetAside->notEmpty()
		) {
			$provider::applySaleTaken($cMarketDeviceSetAside);
		}

	}

	/**
	 * Juge les cartes `$cards` d'une vente du poste avant la transaction (`TerminalProviderLib::settleCards()`). Sans
	 * prestataire, une vente sans carte passe, et une carte n'est celle d'aucun envoi : la vente se met de côté avant
	 * toute écriture, et aucun règlement ne naît payé par elle.
	 */
	public static function settleCards(\selling\MarketDevice $eMarketDevice, array $cards, bool $returning): array {

		$provider = self::getProvider();

		if($provider === NULL) {
			return ($cards === []) ? ['successful', []] : ['foreign', []];
		}

		return $provider::settleCards($eMarketDevice, $cards, $returning);

	}

	/**
	 * Rejuge sous verrou les cartes `$cards` rendues par `settleCards()`, et prépare sur `successful` le règlement de
	 * chacune, payé par sa transaction, figé comme un règlement payé au TPE. La transaction se lit sur l'envoi
	 * verrouillé, jamais dans ce que l'appareil a envoyé. Rend le verdict.
	 *
	 * @param array<int, Payment> $payments le règlement de chaque carte, indexé par id
	 */
	public static function lockCards(\selling\MarketDevice $eMarketDevice, array $cards, array $payments, string $paidAt): string {

		[$verdict, $transactions] = self::getProviderOrFail()::lockCards($eMarketDevice, $cards);

		if($verdict === 'successful') {

			foreach($payments as $checkout => $ePayment) {
				$ePayment['status'] = Payment::PAID;
				$ePayment['paidAt'] = $paidAt;
				$ePayment['externalId'] = $transactions[$checkout];
				$ePayment['updatable'] = FALSE;
			}

		}

		return $verdict;

	}

	/**
	 * Rattache les cartes verrouillées par `lockCards()` à la vente et à leur règlement, dans la même transaction.
	 *
	 * @param array<int, Payment> $payments le règlement de chaque carte, indexé par id
	 */
	public static function attachCards(\selling\MarketDevice $eMarketDevice, \selling\Sale $eSale, array $payments, array $cards): void {

		self::getProviderOrFail()::attachCards($eMarketDevice, $eSale, $payments, $cards);

	}

	/**
	 * La carte jugée par `settleCards()` n'a été ni remboursée ni contestée depuis ; FALSE sans prestataire.
	 */
	public static function acceptCardUnrefunded(array $card): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::acceptCardUnrefunded($card);

	}

	/**
	 * Ce que le prestataire dit d'une carte scellée qu'une reprise veut remplacer ; `unreadable` sans prestataire, qui
	 * ne prouve rien.
	 */
	public static function readSealed(\selling\MarketDevice $eMarketDevice, int $checkout, string $setAsideAt): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? 'unreadable' : $provider::readSealed($eMarketDevice, $checkout, $setAsideAt);

	}

	/**
	 * Rejuge sous verrou les cartes de remplacement d'une reprise ; FALSE sans prestataire.
	 */
	public static function lockSubstitutes(\selling\MarketDevice $eMarketDevice, array $checkouts, string $createdAfter, string $createdBefore): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::lockSubstitutes($eMarketDevice, $checkouts, $createdAfter, $createdBefore);

	}

	/**
	 * Une écriture qui suit le jugement des cartes n'a pas de sens sans prestataire, qui les rend toutes étrangères
	 * (`settleCards()`), ni la réponse à un envoi au TPE, qui ne part pas sans lui : y arriver est un défaut de
	 * l'appelant, pas un état de l'installation.
	 *
	 * @return class-string<TerminalProviderLib>
	 */
	private static function getProviderOrFail(): string {

		return self::getProvider() ?? throw new TerminalMissingException('No terminal provider');

	}

	/**
	 * Les ventes du marché que le compte du prestataire porte, parmi celles de `\selling\SaleLib::getByParent()` ;
	 * aucune sans prestataire. Une lecture de la base, ouverte sur hier.
	 *
	 * @return int[]
	 */
	public static function getSalesFound(\selling\Sale $eSaleMarket, \Collection $ccSale): array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::getSalesFound($eSaleMarket, $ccSale);

	}

	/**
	 * La structure a-t-elle un compte à pointer, lu avant tout ce qui coûte plus cher que lui.
	 */
	public static function acceptPointing(\structure\Structure $eStructure): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::acceptPointing($eStructure);

	}

	public static function isPointableAfterPaid(\selling\Sale $eSale): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isPointableAfterPaid($eSale);

	}

	/**
	 * Le pointage en arrière-plan après « Vente payée ». Sans prestataire, ou sur hier, rien n'est lu ni mémorisé.
	 *
	 * @return \Collection les règlements mémorisés, chacun avec sa vente
	 */
	public static function pointAfterPaid(\selling\Sale $eSaleMarket): \Collection {

		$provider = self::getProviderReachable();

		return ($provider === NULL) ? new \Collection() : $provider::pointAfterPaid($eSaleMarket);

	}

	/**
	 * Le pointage du marché pour son panneau de clôture, à rendre par `TerminalUi::getClosing()` ; NULL sans
	 * prestataire ou sans compte à pointer. Sur hier, le panneau s'ouvre sans que le prestataire soit lu, ses ventes
	 * non vérifiées.
	 */
	public static function pointForClosing(\selling\Sale $eSaleMarket): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::pointForClosing($eSaleMarket, PaymentSetting::$providerOpen);

	}

	/**
	 * Ce que la clôture d'un marché alimente, une des constantes `INTEGRATION_*` ; rien sans prestataire.
	 */
	public static function getClosingIntegration(\structure\Structure $eStructure): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? self::INTEGRATION_NONE : $provider::getClosingIntegration($eStructure);

	}

	/**
	 * La demande de pointage voyage en session entre « Vente payée » et la page rechargée qui la porte : la page
	 * la lit une fois puis la remet à zéro, pour qu'un rechargement complet n'appelle jamais le prestataire.
	 */
	public static function setPointingRequested(\selling\Sale $eSaleMarket): void {

		\session\SessionLib::set(self::POINTING_REQUESTED, $eSaleMarket['id']);

	}

	public static function isPointingRequested(\selling\Sale $eSaleMarket): bool {

		return (
			\session\SessionLib::exists(self::POINTING_REQUESTED) and
			\session\SessionLib::get(self::POINTING_REQUESTED) === $eSaleMarket['id']
		);

	}

	public static function resetPointingRequested(): void {

		\session\SessionLib::delete(self::POINTING_REQUESTED);

	}

	/**
	 * Une carte déclarée payée cherche-t-elle sa transaction dans le compte de la structure ; FALSE sans prestataire,
	 * comme pour un compte qui ne lit pas son historique.
	 */
	public static function acceptTransactions(\structure\Structure $eStructure): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::acceptTransactions($eStructure);

	}

	/**
	 * Les transactions libres du compte de la structure (`TerminalProviderLib::getFreeTransactions()`), NULL quand le
	 * compte ne répond pas. Sans prestataire, aucune : `acceptTransactions()` rend FALSE avant qu'on les cherche.
	 *
	 * @return array<int, array{paymentExternalId: string, date: string, amount: float}>|null
	 */
	public static function getFreeTransactions(\structure\Structure $eStructure, float $amount, string $date): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::getFreeTransactions($eStructure, $amount, $date);

	}

	/**
	 * Le verrou du compte de la structure se prend dans la transaction de l'appelant, avant de lire les transactions
	 * déjà prises. Sans prestataire, aucune transaction n'a été cherchée, et rien n'est à verrouiller.
	 */
	public static function lockAccount(\structure\Structure $eStructure): void {

		$provider = self::getProvider();

		if($provider !== NULL) {
			$provider::lockAccount($eStructure);
		}

	}

	/**
	 * Le montant de la carte que le paiement au TPE écrit en rejouant les règlements gardés par son envoi
	 * (`PaymentTransactionLib::prepare()`). Sans prestataire, aucun envoi n'existe à rejouer.
	 */
	public static function checkAmount(float $amount, int $position): bool {

		$provider = self::getProvider();

		if($provider === NULL) {
			Payment::fail('unexpected');
			return FALSE;
		}

		return $provider::checkAmount($amount, $position);

	}

	/**
	 * Ce que le panneau de crédit d'une cagnotte lit pour proposer l'envoi au TPE, posé avant le prestataire, qui le
	 * remplace s'il est déclaré : sans lui, le crédit ne part pas au TPE (`isReaderSendable`), aucun envoi n'attend la
	 * carte (`isReaderSent`) ni ne vient de la payer (`isReaderPaid`), et aucun moyen n'y part (`eMethodReader`). Le
	 * reste est posé par le prestataire sous ses propres clés, que seuls ses écrans lisent.
	 */
	public static function applyToWallet(Wallet $eWallet, \Element $eElementCheckout = new \AnonymousElement()): void {

		$eWallet['isReaderSendable'] = FALSE;
		$eWallet['isReaderSent'] = FALSE;
		$eWallet['isReaderPaid'] = FALSE;
		$eWallet['eMethodReader'] = new Method();

		$provider = self::getProvider();

		if($provider !== NULL) {
			$provider::applyToWallet($eWallet, $eElementCheckout);
		}

	}

	/**
	 * Le crédit d'une cagnotte envoyé au TPE posté (`reader`), que la réussite écrira. Sans prestataire, le panneau ne
	 * propose aucun envoi (`applyToWallet()`) : un TPE posté est alors un envoi forgé. Hier et la démo refusent l'envoi
	 * comme le panneau d'encaissement d'une vente ou d'une facture.
	 */
	public static function createByCustomer(\selling\Customer $eCustomer, float $amount, ?string $description): \Element {

		$provider = self::getProvider();

		if($provider === NULL) {
			throw new \NotExpectedAction('No terminal provider');
		}

		if(OTF_DEMO) {
			throw new \FailAction('payment\Configuration::demo.write');
		}

		if(PaymentSetting::$providerOpen === FALSE) {
			throw new \FailAction('payment\Configuration::yesterday.write');
		}

		return $provider::createByCustomer($eCustomer, $amount, $description);

	}

	/**
	 * L'envoi rendu par `createByCustomer()`, qui n'existe qu'avec un prestataire.
	 */
	public static function respondByCustomer(\stdClass $data, \Element $eElementCheckout): never {
		self::getProviderOrFail()::respondByCustomer($data, $eElementCheckout);
	}

	/**
	 * La sélection d'un règlement payé au TPE, à ajouter à celle des règlements d'une vente ou d'une facture ; aucune
	 * sans prestataire.
	 */
	public static function selectCheckout(): array {

		$provider = self::getProvider();

		return ($provider === NULL) ? [] : $provider::selectCheckout();

	}

	/**
	 * Avec un prestataire, le règlement se lit par `selectCheckout()`.
	 */
	public static function hasCheckout(Payment $ePayment): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::hasCheckout($ePayment);

	}

	/**
	 * Ce que le TPE a rendu du règlement, NULL sans prestataire.
	 *
	 * @return array{refunded: float, refundedAt: string, fully: bool}|null
	 */
	public static function getRefunded(Payment $ePayment): ?array {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getRefunded($ePayment);

	}

	/**
	 * Tant qu'un règlement attend au TPE, les règlements de la vente ou de la facture ne changent pas et elle ne
	 * s'annule pas : la carte paierait ce que le règlement était au moment de l'envoi. L'élément se verrouille avant
	 * la lecture, dans l'ordre de l'envoi, pour qu'aucun envoi ne naisse entre la question et l'écriture qui suit.
	 */
	public static function checkNotSentByElement(\selling\Sale|\selling\Invoice $eElement): bool {

		$eElement->expects(['structure']);

		// Le numéro se lit sous le verrou : le refus nomme l'élément, que le vendeur décoche dans un lot, et aucun des
		// appelants des règlements n'a à le charger pour lui
		$eElement->merge(
			$eElement::model()
				->select(($eElement instanceof \selling\Sale) ? 'document' : 'number')
				->whereId($eElement['id'])
				->getForUpdate()
		);

		if(self::isSentByElement($eElement)) {
			$eElement::fail('readerCheckoutSent', [$eElement]);
			return FALSE;
		}

		return TRUE;

	}

}

/**
 * Une écriture de carte sans prestataire. Elle n'hérite d'aucune exception d'un prestataire : aucun appelant ne la
 * rattrape en la prenant pour un refus de celui-ci.
 */
class TerminalMissingException extends \Exception {
}
?>
