<?php
namespace amap;

/**
 * Le mode de règlement d'un contrat et sa dérogation par souscription : ce que le contrat pose, ce
 * qu'une souscription en reprend, et qui peut l'y changer.
 *
 * Lancement : dev/test package=amap file=PaymentMode
 */
class PaymentModeTest extends SubscriptionFixtureTest {

	/**
	 * Une souscription sans mode suit son contrat pour le mode et le rythme ; le rythme ne se rend
	 * qu'en mode facture, même quand la colonne du contrat en garde un.
	 */
	public function testASubscriptionWithoutModeFollowsItsContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([Contract::SALE, NULL], SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscription['id'])), 'un contrat neuf ne se règle pas à la distribution');

		$this->contractMode($eContract, Contract::INVOICE, Contract::BY_DELIVERY);

		$this->assertEquals([Contract::INVOICE, Contract::BY_DELIVERY], SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscription['id'])), 'la souscription ne suit pas le contrat passé en facture');

		$this->contractMode($eContract, Contract::WALLET, Contract::BY_DELIVERY);

		$this->assertEquals([Contract::WALLET, NULL], SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscription['id'])), 'le rythme du contrat se lit hors du mode facture');

	}

	/**
	 * Un contrat repris par la migration garde le rythme `monthly` que la reprise a posé à la place
	 * de `none`, et son mode `sale` : il se règle à la distribution, sans rythme.
	 */
	public function testAMigratedContractIsSettledBySale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bérénice'), $eProduct, $ePoint, $cDistribution);

		// L'état que les deux fichiers de migration laissent sur un contrat qui valait `none`.
		$this->contractMode($eContract, Contract::SALE, Contract::MONTHLY);

		$this->assertEquals([Contract::SALE, NULL], SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscription['id'])), 'un contrat migré depuis none ne se règle pas à la distribution');

	}

	/**
	 * La dérogation posée par le producteur ne suit plus le contrat, ni pour le mode ni pour le
	 * rythme ; rendue au contrat, la souscription le suit de nouveau, et le rythme posé tombe avec.
	 */
	public function testTheProducerSetsAndRemovesADerogation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Corentin'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::INVOICE, 'invoicing' => Subscription::BY_DELIVERY]),
			'le producteur ne pose pas la facture à chaque livraison'
		);

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$this->assertEquals([Subscription::INVOICE, Subscription::BY_DELIVERY], SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscription['id'])), 'la dérogation suit encore le rythme du contrat');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SALE, 'invoicing' => Subscription::BY_DELIVERY]),
			'le producteur ne pose pas le règlement à la distribution'
		);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals([Subscription::SALE, NULL], [$eSubscriptionRead['paymentMode'], $eSubscriptionRead['invoicing']], 'un rythme posé hors du mode facture reste en base');
		$this->assertEquals([Subscription::SALE, NULL], SubscriptionLib::getPaymentMode($eSubscriptionRead), 'un adhérent à la distribution suit le contrat facturé');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => '', 'invoicing' => '']),
			'le producteur ne rend pas la souscription au contrat'
		);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals([NULL, NULL], [$eSubscriptionRead['paymentMode'], $eSubscriptionRead['invoicing']], 'la souscription rendue au contrat garde une valeur');
		$this->assertEquals([Contract::INVOICE, Contract::MONTHLY], SubscriptionLib::getPaymentMode($eSubscriptionRead), 'la souscription rendue au contrat ne le suit pas');

	}

	/**
	 * L'échéancier est un mode comme les trois autres : `build()` l'accepte sur le contrat comme en
	 * dérogation, sans rythme, et la souscription le rend tel quel.
	 */
	public function testTheScheduleIsAModeLikeTheOthers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$eContractRead = ContractLib::getById($eContract['id']);

		$fw = new \FailWatch();

		$eContractRead->build(['paymentMode'], ['paymentMode' => Contract::SCHEDULE]);

		$this->assertEquals([], array_column($fw->get(), 1), 'le contrat refuse l\'échéancier');
		$this->assertEquals(Contract::SCHEDULE, $eContractRead['paymentMode'], 'le contrat construit ne porte pas l\'échéancier');

		$this->contractMode($eContract, Contract::SCHEDULE, Contract::MONTHLY);

		$this->assertEquals([Contract::SCHEDULE, NULL], SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscriptionAgathe['id'])), 'la souscription ne suit pas le contrat sous l\'échéancier, ou lui garde un rythme');

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscriptionBruno['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => Subscription::BY_DELIVERY]),
			'le producteur ne pose pas la dérogation à l\'échéancier'
		);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscriptionBruno['id']);

		$this->assertEquals([Subscription::SCHEDULE, NULL], [$eSubscriptionRead['paymentMode'], $eSubscriptionRead['invoicing']], 'la dérogation à l\'échéancier garde un rythme en base');
		$this->assertEquals([Subscription::SCHEDULE, NULL], SubscriptionLib::getPaymentMode($eSubscriptionRead), 'la dérogation à l\'échéancier suit le contrat facturé');

	}

	/** En mode facture, une dérogation sans rythme se refuse, au nom du champ du rythme. */
	public function testAnInvoiceDerogationNeedsItsRhythm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Delphine'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::invoicing.missing'],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::INVOICE, 'invoicing' => '']),
			'une facture sans rythme est acceptée'
		);

	}

	/** `build()` refuse une valeur hors de l'enum, sur le contrat comme sur la souscription. */
	public function testBuildRefusesAValueOutsideTheEnum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Émile'), $eProduct, $ePoint, $cDistribution);

		$eContract = ContractLib::getById($eContract['id']);

		foreach([
			'paymentMode' => ['none', 'Contract::paymentMode.check'],
			'invoicing' => ['none', 'Contract::invoicing.check']
		] as $property => [$value, $expected]) {

			$fw = new \FailWatch();

			$eContract->build([$property], [$property => $value]);

			$this->assertEquals([$expected], array_column($fw->get(), 1), 'le contrat accepte '.$property.' = '.$value);

		}

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::paymentMode.check'],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => 'cheque', 'invoicing' => '']),
			'la souscription accepte un mode hors de l\'enum'
		);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::invoicing.check'],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::INVOICE, 'invoicing' => 'weekly']),
			'la souscription accepte un rythme hors de l\'enum'
		);

	}

	/** L'adhérent ne choisit pas comment il règle : ni le panneau ni l'action ne lui sont ouverts. */
	public function testOnlyTheProducerChangesTheMode(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Fanny a un compte : celui du salarié du décor, qui ne gère ni l'AMAP ni le producteur. Le
		// bureau, lui, change le règlement (`SubscriptionBureau.t.php`).
		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Fanny', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\NotAllowedAction::class, 'canUpdatePayment'],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::INVOICE, 'invoicing' => Subscription::MONTHLY]),
			'l\'adhérent change le mode'
		);

		$this->assertEquals(
			[\NotAllowedAction::class, 'canUpdatePayment'],
			$this->executePage('amap/subscription:updatePayment', ['id' => $eSubscription['id']], 'GET'),
			'l\'adhérent ouvre le panneau'
		);

		$this->assertEquals(NULL, SubscriptionLib::getById($eSubscription['id'])['paymentMode'], 'le refus a écrit le mode');

	}

	/**
	 * Le formulaire des réglages d'un contrat de saison propose les quatre modes et poste le mode et
	 * le rythme, et la route les écrit ; celui d'un contrat en commande par date ne propose ni l'un ni
	 * l'autre et s'enregistre sans eux.
	 */
	public function testTheSettingsWriteTheMode(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$warnings = [];

		// ⚠️ L'absence d'avertissement fait partie de ce qui se prouve : un avertissement levé par le
		// champ du réglage ne l'empêche pas de paraître.
		set_error_handler(function(int $level, string $message) use (&$warnings) {

			$warnings[] = $message;

			return TRUE;

		});

		try {
			$html = $this->renderView(
				'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/reglages',
				'amap/contract',
				'/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages'
			);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'le réglage du mode lève un avertissement au rendu');

		preg_match_all('/<input [^>]*name="paymentMode" type="radio" value="([^"]*)"/', $html, $matches);

		$modes = $matches[1];
		sort($modes);

		$expected = [Contract::WALLET, Contract::SALE, Contract::INVOICE, Contract::SCHEDULE];
		sort($expected);

		$this->assertEquals($expected, $modes, 'le réglage ne propose pas les quatre modes');

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMode' => Contract::SCHEDULE, 'invoicing' => Contract::MONTHLY] + $this->settingsPosted($eContract)),
			'les réglages refusent l\'échéancier'
		);

		$this->assertEquals(Contract::SCHEDULE, ContractLib::getById($eContract['id'])['paymentMode'], 'les réglages n\'ont pas écrit l\'échéancier');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::BY_DELIVERY] + $this->settingsPosted($eContract)),
			'les réglages refusent le mode facture'
		);

		$eContractRead = ContractLib::getById($eContract['id']);

		$this->assertEquals([Contract::INVOICE, Contract::BY_DELIVERY], [$eContractRead['paymentMode'], $eContractRead['invoicing']], 'les réglages n\'ont pas écrit le mode');

		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentMode.check'],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMode' => '', 'invoicing' => Contract::MONTHLY] + $this->settingsPosted($eContract)),
			'les réglages acceptent un contrat de saison sans mode'
		);

	}

	/**
	 * Un contrat qui passe en cagnotte après des signatures ouvre la cagnotte de chaque adhérent signé,
	 * comme sa signature l'aurait fait sous ce mode (CAG-01). Une dérogation garde son mode, et sa
	 * souscription n'ouvre rien.
	 */
	public function testAContractTurnedToWalletOpensTheSignedWallets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->contractMode($eContract, Contract::SALE, Contract::MONTHLY);

		$cSubscription = new \Collection();

		foreach(['Agathe', 'Bruno', 'Chloé'] as $firstName) {
			$cSubscription[$firstName] = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
		}

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $cSubscription['Chloé']['id'], 'paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]),
			'témoin : la dérogation de Chloé est refusée'
		);

		foreach($cSubscription as $firstName => $eSubscription) {
			$this->assertEquals(NULL, $this->walletOf($eSubscription), 'témoin : la cagnotte de '.$firstName.' est ouverte sous un contrat réglé à la distribution');
		}

		$this->connect(self::USER);

		$eContractRead = ContractLib::getById($eContract['id']);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY] + $this->settingsPosted($eContractRead)),
			'les réglages refusent le passage du contrat en cagnotte'
		);

		foreach(['Agathe', 'Bruno'] as $firstName) {
			$this->assertEquals(0.0, $this->walletOf($cSubscription[$firstName]), 'le passage du contrat en cagnotte n\'ouvre pas à zéro la cagnotte de '.$firstName);
			$this->assertEquals(1, $this->countOpenings($cSubscription[$firstName]), 'le passage du contrat en cagnotte n\'écrit pas une ligne d\'ouverture, et une seule, pour '.$firstName);
		}

		$this->assertEquals(NULL, $this->walletOf($cSubscription['Chloé']), 'la souscription réglée sur facture par dérogation ouvre une cagnotte');

	}

	/** Le solde de la cagnotte de l'adhérent chez le producteur, `NULL` tant qu'elle n'est pas ouverte. */
	private function walletOf(Subscription $eSubscription): ?float {

		return \selling\Customer::model()
			->select('wallet')
			->whereId($this->customerProducer($eSubscription))
			->get()['wallet'];

	}

	private function countOpenings(Subscription $eSubscription): int {

		return \payment\Wallet::model()
			->whereCustomer($this->customerProducer($eSubscription))
			->whereSource(\payment\Wallet::INITIAL)
			->count();

	}

	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

	}

	/** Le mode et le rythme posés sur le contrat comme le reste du produit, par le Lib. */
	private function contractMode(Contract $eContract, string $paymentMode, string $invoicing): void {

		$eContract['paymentMode'] = $paymentMode;
		$eContract['invoicing'] = $invoicing;

		// Sans `build()`, qui vérifierait l'appartenance des deux valeurs à leur enum : le décor veut un
		// état du contrat, pas le formulaire, que `testTheSettingsWriteTheMode()` éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

	}

	/** Ce que le formulaire des réglages reposte hors du mode, rubriques comprises. */
	private function settingsPosted(Contract $eContract): array {

		return [
			'id' => $eContract['id'],
			'places' => '',
			'subscriptionEndAt' => '',
			'subscriptionDelay' => '',
			'subscriptionLate' => $eContract['subscriptionLate'],
			'absencesMin' => '',
			'absencesMax' => '',
			'absence' => $eContract['absence'],
			'absenceDelay' => $eContract['absenceDelay'],
			'saleDelay' => $eContract['saleDelay'],
			// Les moyens que le contrat accepte déjà, qu'un règlement par facture exige (étape `empty`).
			'paymentMethods' => $eContract['paymentMethods'],
			'paymentCheckOrder' => '',
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'conditions' => ''
		];

	}

}
?>
