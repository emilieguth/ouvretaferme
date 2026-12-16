<?php
namespace amap;

/**
 * Le décor des fichiers du solde d'un contrat (G9-29, puis chantier sans saison, lot 3) :
 * `BalanceProducerTest` (le bilan du contrat archivé et son e-mail), `BalanceExportTest` (les
 * exports) et `ContractArchiveBalanceTest` (ce que l'archivage relève, ferme et verrouille).
 *
 * Il pose une saison de huit semaines à 12,50 € le panier, réglée par la cagnotte, et les gestes que
 * les bilans lisent : créditer une cagnotte, livrer une distribution, annuler une date, archiver le
 * contrat par sa page. Aucune méthode de test ici, comme `SubscriptionFixtureTest` dont il hérite.
 */
class BalanceFixtureTest extends SubscriptionFixtureTest {

	protected \structure\Structure $sceneAmap;
	protected \product\Product $sceneProduct;
	protected \shop\Point $scenePoint;

	/**
	 * La saison du décor, réglée par la cagnotte, avec une souscription signée, qui ouvre la cagnotte
	 * de l'adhérent chez le producteur.
	 *
	 * `$weeksAfter` prolonge le contrat sur une seconde saison : une date posée tant de semaines après
	 * la dernière pour chaque nombre, que le producteur tient et que la souscription garde. Elles sont
	 * rendues à part, la saison du décor restant celle des huit premières dates.
	 */
	protected function closeScene(string $firstName, array $weeksAfter = []): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 8, privatePrice: 12.5);

		$cDistributionAfter = new \Collection();

		foreach($weeksAfter as $weeks) {
			$cDistributionAfter->mergeCollection($this->dateAfter($eStructureAmap, $cDistribution, $weeks), reindex: FALSE);
		}

		if($cDistributionAfter->notEmpty()) {
			$distributionsAfter = [];

			foreach($cDistributionAfter as $eDistribution) {
				$distributionsAfter[] = $eDistribution;
			}

			$this->hold($this->producer($eContract), $cDistributionAfter, ...$distributionsAfter);
			$this->movePeriod($eContract, $eContract['startAt'], max(array_map(fn(Distribution $eDistribution) => $this->getDeliveryDate($eDistribution), $distributionsAfter)));
		}

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `DistributionCancelDeductedTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution, array_merge($cDistribution->getIds(), $cDistributionAfter->getIds()));

		$this->sceneAmap = $eStructureAmap;
		$this->sceneProduct = $eProduct;
		$this->scenePoint = $ePoint;

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution, $cDistributionAfter];

	}

	/**
	 * Un second contrat du même producteur sur la même période, réglé par la cagnotte, avec sa propre
	 * formule à 12,50 €. Un adhérent qui signe les deux n'a qu'une cagnotte chez le producteur, et ses
	 * ventes d'une même date réunissent les deux contrats. Rend le contrat relu et sa formule.
	 */
	protected function secondContract(Contract $eContract): array {

		$eContractSecond = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);

		$eCatalog = $this->ownCatalog($this->shop($this->sceneAmap));
		$eProduct = $this->product(12.5);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContractSecond, $eProduct, $eCatalog);

		$this->open($eContractSecond);

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$eContractSecond['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContractSecond, ['paymentMode']);

		return [ContractLib::getById($eContractSecond['id'], Contract::getSelection()), $eProduct];

	}

	/**
	 * Une distribution posée tant de semaines après la dernière du décor, le même jour de la
	 * semaine.
	 */
	protected function dateAfter(\structure\Structure $eStructure, \Collection $cDistribution, int $weeks): \Collection {

		$date = new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)))->modify('+'.$weeks.' weeks')->format('Y-m-d');

		$this->dates($eStructure, [$date]);

		$cDistributionAfter = new \Collection();

		foreach(DistributionLib::getByAmap($eStructure) as $eDistribution) {
			if($eDistribution['shopDate']['deliveryDate'] === $date) {
				$cDistributionAfter[$eDistribution['id']] = $eDistribution;
			}
		}

		return $cDistributionAfter;

	}

	/** Le nom du refus que lève ce geste, sans son paquet, ou `NULL` s'il passe. */
	protected function failOf(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
			return substr($fail, strpos($fail, '\\') + 1);
		}

		return NULL;

	}

	protected function engageOther(Contract $eContract, \Collection $cDistribution, string $firstName): Subscription {
		return $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, $firstName), $this->sceneProduct, $this->scenePoint, $cDistribution);
	}

	/** Le lendemain de la dernière distribution de la saison. */
	protected function after(\Collection $cDistribution): string {
		return new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)))->modify('+1 day')->format('Y-m-d').' 10:00:00';
	}

	/**
	 * L'archivage posté par le panneau, qui se recharge : rend son message de succès, ou la classe et
	 * l'état d'un refus. `$notify` à `NULL` ne poste pas la case, comme le panneau du producteur.
	 */
	protected function archiveWith(Contract $eContract, ?bool $notify = NULL): string {

		$input = ['id' => $eContract['id']];

		if($notify !== NULL) {
			$input['notify'] = $notify ? '1' : '0';
		}

		$action = $this->executePageAction('amap/contract:doArchive', $input);

		if($action instanceof \ReloadAction) {
			return new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);
		}

		if($action instanceof \NotAction) {
			$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action) ?? '';
			return get_class($action).(preg_match('/can not validate ([a-zA-Z]+)/', $wrong, $match) ? ' '.$match[1] : '');
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

	/**
	 * Le panneau d'archivage ouvert de ce côté (`amap` pour la fiche du collectif) : ce qu'il relève
	 * d'ouvert (`open`), le côté que la page lui reconnaît (`side`), si le contrat a livré (`hasDates`),
	 * s'il offre de prévenir le producteur (`notify`), et son corps rendu (`body`).
	 */
	protected function archivePanel(Contract $eContract, string $origin): array {

		$action = $this->executePageAction('amap/contract:archive', ['id' => $eContract['id'], 'origin' => $origin], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau d\'archivage a levé '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return [
			'open' => $data->open,
			'side' => $data->side,
			'hasDates' => $data->hasDates,
			'notify' => $data->notify,
			'body' => new ContractUi()->archive($data->e, $data->open, $data->side, $data->hasDates, $data->notify)->body
		];

	}

	/**
	 * Les ventes de cette distribution, créées comme la tâche de nuit les crée, puis livrées : une
	 * livraison débite la cagnotte de chaque adhérent dont le solde couvre sa vente
	 * (`SaleWalletDebitTest`), et laisse les autres impayées.
	 */
	protected function deliver(Contract $eContract, Distribution $eDistribution): void {

		$cSale = SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

	}

	/** La fiche de l'adhérent chez le producteur, qui porte sa cagnotte. */
	protected function customerProducerOf(Subscription $eSubscription): \selling\Customer {

		$customer = SubscriptionLib::getById($eSubscription['id'], ['customerProducer'])['customerProducer']['id'];

		return $this->inStructure($this->structureProducerOf($eSubscription), fn() => \selling\CustomerLib::getById($customer));

	}

	/** Un crédit de la cagnotte de l'adhérent chez le producteur. */
	protected function credit(Subscription $eSubscription, float $amount): void {

		$eCustomer = $this->customerProducerOf($eSubscription);

		// Sans `build()`, qui vérifierait le montant positif et le libellé du formulaire de crédit : le
		// décor veut un solde exact, et le crédit n'est pas ce que les bilans éprouvent
		// (`WalletCreditTest`). La ligne de la cagnotte est une ligne du producteur, qui l'écrit.
		$this->inStructure($eCustomer['structure'], fn() => \payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $eCustomer['structure'],
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => round($amount, 2),
			'description' => 'zzTest bilan',
			'createdAt' => \Clock::datetime()
		])));

	}

	/** L'annulation que le bureau joue, avec la garde de ses ventes. */
	protected function cancel(\Collection $cDistribution): void {

		$cDistributionRead = DistributionLib::getByIds($cDistribution->getIds());

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionRead);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionRead);

	}

	protected function only(Distribution $eDistribution): \Collection {
		return new \Collection([$eDistribution['id'] => $eDistribution]);
	}

	/** Des distributions posées sur ces jours, par le même chemin que « Poser les dates ». */
	protected function dates(\structure\Structure $eStructure, array $dates): void {

		$eShop = $this->shop($eStructure);

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructure, $eShop, min($dates), max($dates), $dates);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates refusées : '.json_encode($fw->get())));

		DistributionLib::createCollection($eStructure, $cDate);

	}

	// Les deux suivantes reprennent `ContractAmapSideTest` à l'identique, pour les bilans que le
	// référent lit. Leur mise en commun dans `AmapFixture` redresse toutes leurs copies d'un coup, ce
	// qui fait un lot à elle seule.

	protected function createUser(string $email, string $lastName): \user\User {

		// Construit à la main : l'inscription construit le compte avec son mot de passe et sa
		// confirmation, que ce compte de décor n'a pas, et il ne se connecte que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte '.$email.' : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	/** La désignation par le panneau du bureau, `build()` compris. */
	protected function designate(Producer $eProducer, \user\User $eUser): void {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

	}

}
?>
