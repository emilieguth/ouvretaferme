<?php
namespace amap;

/**
 * Le décor des cotisations dues, partagé par `CustomerPaymentTest` et `MembershipBatchGestureTest` :
 * les réglages de la cotisation posés par la page Cotisation du bureau, des adhésions que le bureau
 * enregistre à un tarif et sous un moyen, et ce que la liste des adhérents et la fiche en préparent.
 *
 * Aucune méthode de test ici : c'est un décor, comme `MembershipRequestFixtureTest` dont il hérite.
 * Isolation : une transaction par méthode, annulée en tearDown().
 */
abstract class MembershipDueFixtureTest extends MembershipRequestFixtureTest {

	const ORDER = 'zzTest AMAP des Tilleuls';

	public function setUp(): void {

		// ⚠️ `MethodLib` mémoïse les moyens par structure pour tout le processus, et un fichier joué
		// avant celui-ci a pu les lire dans une transaction annulée depuis.
		\payment\MethodLib::deleteCache($this->getStructure($this->amap));

		parent::setUp();

	}

	/**
	 * L'AMAP du décor réglée par la page Cotisation du bureau : les tarifs, les moyens acceptés, donnés
	 * par leur clé, et le renouvellement. Rejouée sur une AMAP déjà réglée, elle remplace les réglages,
	 * comme le bureau qui enregistre de nouveau la page.
	 */
	protected function settle(array $prices, array $fqns, string $renewAt = Configuration::ANNIVERSARY, ?string $renewDate = NULL): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		// La vente de la cotisation ne se crée que pour une structure légale, ce que le décor commun
		// d'AMAP ne pose pas. Écrit en direct : `build()` vérifierait le formulaire de l'identité légale,
		// que ce test n'éprouve pas, et la transaction de la méthode défait l'écriture.
		\structure\Structure::model()->update($eStructure, ['isLegal' => TRUE]);

		$this->configure($eStructure, features: ['membership', 'form'], fields: []);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		if($eConfiguration['membershipProduct']->empty()) {

			$eConfiguration['membershipProduct'] = ConfigurationLib::createMembershipProduct($eStructure, $eStructure->conf(\selling\Configuration::class)['defaultVat']);

			// Le produit de cotisation n'est posé qu'à la création de l'AMAP (`createForStructure()`),
			// que le décor commun a précédée. Écrit en direct : aucun formulaire ne poste ce produit,
			// `build()` n'a rien à vérifier qui s'applique, et la transaction de la méthode défait l'écriture.
			Configuration::model()
				->select(['membershipProduct'])
				->update($eConfiguration);

		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', [
			'amap' => $eStructure['id'],
			'name' => array_keys($prices),
			'amount' => array_map(fn(float $amount) => (string)$amount, array_values($prices)),
			'membershipPer' => Configuration::HOUSEHOLD,
			'membershipRenewAt' => $renewAt,
			'membershipRenewDate' => $renewDate ?? '',
			'membershipPaidOn' => Configuration::ACCEPTED,
			'membershipMethods' => array_map(fn(string $fqn) => (string)\payment\MethodLib::getByFqn($eStructure, $fqn)['id'], $fqns),
			'membershipCheckOrder' => self::ORDER,
			'membershipIban' => '',
			'membershipTransferLabel' => '',
			'emailMembership' => '0',
			'emailMembershipDays' => '30'
		]), 'témoin : les réglages de la cotisation ne s\'enregistrent pas');

		$this->cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);

		$this->forgetSeed();

		return $this->getStructure($this->amap);

	}

	/**
	 * Une adhésion enregistrée par le bureau, au tarif nommé et au montant de ce tarif, sur la période
	 * donnée. Le moyen choisi devient le règlement attendu de la vente (`MembershipLib::create()`).
	 */
	protected function adhere(\structure\Structure $eStructure, string $firstName, string $priceName, string $startAt, string $endAt, \payment\Method $eMethod = new \payment\Method()): Membership {

		$eCustomer = $this->createCustomer($eStructure, $firstName, '');
		$eMembershipPrice = $this->cMembershipPrice->find(fn(MembershipPrice $e) => $e['name'] === $priceName)->first();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', [
			'amap' => $eStructure['id'],
			'customer' => $eCustomer['id'],
			'price' => (string)$eMembershipPrice['id'],
			'amount' => (string)$eMembershipPrice['amount'],
			'startAt' => $startAt,
			'endAt' => $endAt,
			'method' => $eMethod->empty() ? '' : (string)$eMethod['id']
		]), 'témoin : l\'adhésion de '.$firstName.' est refusée');

		return Membership::model()
			->select(Membership::getSelection())
			->whereCustomer($eCustomer)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Une seconde adhésion du même adhérent, que le bureau enregistre comme la première. */
	protected function adhereAgain(\structure\Structure $eStructure, Membership $eMembership, string $priceName, string $startAt, string $endAt): Membership {

		$eMembershipPrice = $this->cMembershipPrice->find(fn(MembershipPrice $e) => $e['name'] === $priceName)->first();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', [
			'amap' => $eStructure['id'],
			'customer' => $eMembership['customer']['id'],
			'price' => (string)$eMembershipPrice['id'],
			'amount' => (string)$eMembershipPrice['amount'],
			'startAt' => $startAt,
			'endAt' => $endAt,
			'method' => ''
		]), 'témoin : la seconde adhésion est refusée');

		return Membership::model()
			->select(Membership::getSelection())
			->whereCustomer($eMembership['customer'])
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Une part de la cotisation reçue, comme le formulaire des règlements de la vente l'écrit. */
	protected function payPartly(Membership $eMembership, \payment\Method $eMethod, float $amount): void {

		\payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($eMembership['sale']['id']), new \Collection([
			new \payment\Payment([
				'method' => $eMethod,
				'amountIncludingVat' => $amount,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date()
			])
		]));

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, \selling\SaleLib::getById($eMembership['sale']['id'])['paymentStatus'], 'témoin : la cotisation n\'est pas réglée en partie');

	}

	/** Ce que la liste « Dans l'AMAP » prépare, sous les jetons de `$get`. */
	protected function listData(\structure\Structure $eStructure, array $get = []): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/adherents', $get, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'témoin : la liste des adhérents ne s\'ouvre pas');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La ligne de l'adhérent de cette adhésion dans la liste, vide s'il n'y est pas. */
	protected function findCustomer(\Collection $cCustomer, Membership $eMembership): \selling\Customer {
		return $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer->is($eMembership['customer']))->first() ?? new \selling\Customer();
	}

	/** Ce que la fiche de l'adhérent prépare. */
	protected function sheetData(\selling\Customer $eCustomer): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction('adherent/'.$eCustomer['id'], [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'témoin : la fiche de l\'adhérent ne s\'ouvre pas');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	protected function shift(string $modifier): string {
		return date('Y-m-d', strtotime(\Clock::date().' '.$modifier));
	}

}
?>
