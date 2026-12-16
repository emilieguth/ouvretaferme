<?php
namespace amap;

/**
 * Les deux premières marches du parcours d'ouverture, « Le type de contrat » et « La période »,
 * rouvertes sur un brouillon écrit (décidé le 2026-11-23).
 *
 * Ce qui s'y prouve :
 * 1. la période d'un brouillon se change, et ce qui se règle sur elle se rejuge contre la période
 *    postée : une clôture des souscriptions enregistrée, une échéance ou un engagement qu'elle ne
 *    contient plus sont refusés par leur propre étape ;
 * 2. une période changée garde les lignes et les réglages du brouillon ;
 * 3. le type se change sur un brouillon seulement, et par le producteur seul : refusé sur un contrat
 *    publié, sur un contrat archivé, et au bureau ;
 * 4. le type quitté remet ses réglages et les quantités des lignes aux valeurs d'un contrat né avec
 *    le nouveau, dans les deux sens, et les lignes restent ; la marche sait, avant le geste, si un
 *    réglage saisi se perd ;
 * 5. un type posté égal à celui du contrat n'écrit rien ;
 * 6. une copie dont le type change perd le lien avec son original, que lit la reprise de l'adhérent
 *    (`SubscriptionLib::getContinuations()`) ;
 * 7. le type et la période se rouvrent depuis la barre des marches sur un brouillon, et pas sur un
 *    contrat publié (la barre de chaque marche, vue dans Chrome) ;
 * 8. le type et la période se relisent sous verrou : un élément lu brouillon et publié en base avant
 *    l'écriture est refusé par la porte de chaque geste, et la transaction se referme.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit jeudis tenue par le producteur et un
 * brouillon de panier de saison qui la couvre, avec une formule à 55,00 € la distribution.
 *
 * Lancement : dev/test package=amap file=ContractTunnelReopen
 */
class ContractTunnelReopenTest extends SubscriptionFixtureTest {

	public function testThePeriodChangedRejudgesWhatDependsOnIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $cDistribution] = $this->draft();

		$fourth = $this->getDeliveryDate($this->nth($cDistribution, 3));
		$sixth = $this->getDeliveryDate($this->nth($cDistribution, 5));

		$this->tune($eContract, ['subscriptionEndAt' => $sixth]);

		$this->assertEquals(
			[\FailAction::class, 'Contract::subscriptionEndAt.inPeriod, Contract::periodClosing'],
			$this->executePage('amap/contract:doUpdatePeriod', $this->posted($eContract, $eContract['startAt'], $fourth)),
			'une période raccourcie sous la clôture des souscriptions passe'
		);

		$this->tune($eContract, ['subscriptionEndAt' => NULL, 'paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$sixth]]);

		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentDates.afterEnd'],
			$this->executePage('amap/contract:doUpdatePeriod', $this->posted($eContract, $eContract['startAt'], $fourth, [$sixth])),
			'une période raccourcie sous une échéance passe'
		);

		// Quatre absences tiennent sur huit distributions, plus sur quatre, où une souscription doit
		// retenir au moins une date.
		$this->tune($eContract, ['paymentDates' => NULL, 'absencesMax' => 4]);

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMax.tooHigh'],
			$this->executePage('amap/contract:doUpdatePeriod', $this->posted($eContract, $eContract['startAt'], $fourth)),
			'une période raccourcie sous le maximum d\'absences passe'
		);

		// En déduction, seul régime qui connait le minimum.
		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absencesMax' => NULL, 'absencesMin' => 4]);

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMin.tooHigh'],
			$this->executePage('amap/contract:doUpdatePeriod', $this->posted($eContract, $eContract['startAt'], $fourth)),
			'une période raccourcie sous le minimum d\'absences passe'
		);

		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 7)), ContractLib::getById($eContract['id'], ['endAt'])['endAt'], 'une période refusée est écrite');

	}

	public function testThePeriodChangedKeepsTheLinesAndTheSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $cDistribution] = $this->draft();

		$this->tune($eContract, ['absencesMax' => 6, 'absenceDelay' => 2]);

		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePeriod', $this->posted($eContract, $second, $eContract['endAt'])),
			'une période changée qui garde l\'engagement est refusée'
		);

		$eContractRead = ContractLib::getById($eContract['id'], ['startAt', 'absencesMax', 'absenceDelay']);

		$this->assertEquals([$second, 6, 2], [$eContractRead['startAt'], $eContractRead['absencesMax'], $eContractRead['absenceDelay']], 'la période changée n\'est pas écrite, ou les réglages ne restent pas');
		$this->assertEquals(1, ContractProduct::model()->whereContract($eContract)->count(), 'la période changée retire la ligne');

	}

	public function testTheTypeChangesOnADraftByTheProducerOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->draft();

		$posted = ['id' => $eContract['id'], 'profile' => Contract::ORDER_BY_DATE];

		$this->connect(self::USER);

		$this->assertEquals([\NotAllowedAction::class, 'canUpdate'], $this->executePage('amap/contract:doUpdateProfile', $posted), 'le bureau change le type');

		$this->connect($this->userProducer);

		$this->open($eContract);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateProfile'], $this->executePage('amap/contract:doUpdateProfile', $posted), 'le type d\'un contrat publié change');

		$this->tune($eContract, ['status' => Contract::ARCHIVED]);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateProfile'], $this->executePage('amap/contract:doUpdateProfile', $posted), 'le type d\'un contrat archivé change');

		$this->assertEquals(Contract::SEASON_BASKET, ContractLib::getById($eContract['id'], ['profile'])['profile'], 'un refus écrit le type');

	}

	public function testTheTypeLeftGoesBackToItsStartingValues(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract, $eContractProduct] = $this->draft();

		// Une formule qui laisse sa quantité à l'adhérent : la ligne garde alors la valeur de départ.
		$this->quantities($eContractProduct, ['number' => NULL]);

		$this->assertFalse($this->profileSettings($eProducer, $eContract), 'un brouillon aux valeurs de départ perdrait un réglage');

		$this->quantities($eContractProduct, ['number' => 2.0]);

		$this->assertTrue($this->profileSettings($eProducer, $eContract), 'la marche ne sait pas que la quantité d\'une formule se perd');

		$this->quantities($eContractProduct, ['number' => NULL]);
		$this->tune($eContract, ['absenceDelay' => 2]);

		$this->assertTrue($this->profileSettings($eProducer, $eContract), 'la marche ne sait pas qu\'un réglage du panier de saison se perd');

		$this->quantities($eContractProduct, ['number' => 2.0]);
		$this->tune($eContract, ['absencesMin' => 2, 'absence' => Contract::DEDUCT, 'changeDelay' => 1, 'saleDelay' => 5]);

		$this->assertEquals(
			ContractUi::urlContract($eProducer['producer'], $eContract, 'produits'),
			$this->redirection('amap/contract:doUpdateProfile', ['id' => $eContract['id'], 'profile' => Contract::ORDER_BY_DATE]),
			'le changement de type ne mène pas à la marche des produits'
		);

		$eContractRead = ContractLib::getById($eContract['id']);

		$this->assertEquals(Contract::ORDER_BY_DATE, $eContractRead['profile'], 'le type n\'est pas écrit');

		foreach(['absencesMin', 'absence', 'absenceDelay', 'changeDelay', 'saleDelay'] as $property) {
			$this->assertEquals(Contract::model()->getDefaultValue($property), $eContractRead[$property], $property.' ne reprend pas sa valeur de départ');
		}

		$cContractProduct = ContractProductLib::getByContract($eContractRead);

		$this->assertEquals([$eContractProduct['id']], $cContractProduct->getIds(), 'la ligne ne reste pas');
		$this->assertEquals(NULL, $cContractProduct->first()['number'], 'la quantité du panier de saison reste sur la ligne');

		$this->assertFalse($this->profileSettings($eProducer, $eContract), 'la commande par date neuve perdrait un réglage');

		$this->tune($eContractRead, ['subscriptionEndAt' => $eContractRead['endAt'], 'subscriptionEndClosesOrder' => TRUE, 'orderDelay' => 2]);
		$this->quantities($cContractProduct->first(), ['orderMin' => 1.0, 'orderMax' => 3.0]);

		$this->assertTrue($this->profileSettings($eProducer, $eContract), 'la marche ne sait pas qu\'un réglage de la commande par date se perd');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doUpdateProfile', ['id' => $eContract['id'], 'profile' => Contract::SEASON_BASKET]), 'le retour au panier de saison est refusé');

		$eContractBack = ContractLib::getById($eContract['id']);

		$this->assertEquals(
			[Contract::SEASON_BASKET, FALSE, NULL, $eContractRead['endAt']],
			[$eContractBack['profile'], $eContractBack['subscriptionEndClosesOrder'], $eContractBack['orderDelay'], $eContractBack['subscriptionEndAt']],
			'la commande par date ne reprend pas ses valeurs de départ, ou la clôture, commune aux deux types, se perd'
		);

		$eContractProductBack = ContractProductLib::getByContract($eContractBack)->first();

		$this->assertEquals([NULL, NULL], [$eContractProductBack['orderMin'], $eContractProductBack['orderMax']], 'les bornes de la commande par date restent sur la ligne');

	}

	public function testTheSameTypeWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->draft();

		$this->tune($eContract, ['absenceDelay' => 2]);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doUpdateProfile', ['id' => $eContract['id'], 'profile' => Contract::SEASON_BASKET]), 'le type gardé est refusé');

		$this->assertEquals(2, ContractLib::getById($eContract['id'], ['absenceDelay'])['absenceDelay'], 'le type gardé remet ses réglages aux valeurs de départ');

	}

	public function testACopyChangingTypeLosesItsOriginal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContractOriginal, , $cDistribution] = $this->draft();

		$this->connect(self::USER);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->connect($this->userProducer);

		// Le lien que pose la duplication (`ContractLib::duplicate()`), écrit sans elle : elle exigerait
		// un original sur une période passée, et seul le lien compte ici.
		$this->tune($eContract, ['duplicatedFrom' => $eContractOriginal]);

		$data = $this->viewData($this->tunnelPath($eProducer, $eContract, 'type'));

		$this->assertTrue($data->eContract['duplicatedFrom']->notEmpty(), 'la marche ne sait pas que le brouillon est une copie');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doUpdateProfile', ['id' => $eContract['id'], 'profile' => Contract::ORDER_BY_DATE]), 'le type d\'une copie ne change pas');

		$this->assertTrue(ContractLib::getById($eContract['id'], ['duplicatedFrom'])['duplicatedFrom']->empty(), 'la copie garde son original');

		// La lecture de `SubscriptionLib::getContinuations()`, qui mène les adhérents de l'original à sa copie.
		$this->assertEquals(0, Contract::model()->whereDuplicatedFrom($eContractOriginal)->count(), 'l\'original mène encore à la copie');

	}

	public function testTheLaterStepsLinkBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->draft();

		// Ce que la route pose sur le rattachement, et que lit la porte de la période.
		$eContract['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContract['producer']);

		$this->assertEquals([1 => ContractUi::urlUpdateProfile($eProducer['producer'], $eContract)], ContractUi::getTunnelProfileTarget($eProducer['producer'], $eContract), 'le type d\'un brouillon ne se rouvre pas');
		$this->assertEquals([2 => ContractUi::urlPeriod($eProducer['producer'], $eContract)], ContractUi::getTunnelPeriodTarget($eProducer['producer'], $eContract), 'la période d\'un brouillon ne se rouvre pas');

		// `open()` pose aussi l'état sur l'élément.
		$this->open($eContract);

		$this->assertEquals([], ContractUi::getTunnelProfileTarget($eProducer['producer'], $eContract), 'le type d\'un contrat publié se rouvre');
		$this->assertEquals([], ContractUi::getTunnelPeriodTarget($eProducer['producer'], $eContract), 'la période d\'un contrat publié se rouvre');

	}

	public function testTheTypeIsReadAgainUnderLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->draft();

		// Le brouillon lu par la porte, publié en base avant l'écriture.
		$this->open(clone $eContract);

		$eContract['profile'] = Contract::ORDER_BY_DATE;

		// Le refus annule toute la transaction de la méthode, scène comprise, sans point de sauvegarde, et
		// la suite ne fait que lire.
		$this->declareTransactionClosed();

		$this->assertEquals('acceptUpdateProfile', $this->refusal(fn() => ContractLib::updateProfile($eContract, Contract::SEASON_BASKET)), 'un brouillon publié depuis la porte change de type');
		$this->assertFalse(Contract::model()->inTransaction(), 'le refus laisse la transaction ouverte');
		$this->assertEquals(0, Contract::model()->whereId($eContract)->whereProfile(Contract::ORDER_BY_DATE)->count(), 'le type refusé est écrit');

	}

	public function testThePeriodIsReadAgainUnderLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $cDistribution] = $this->draft();

		$this->open(clone $eContract);

		$eContract['startAt'] = $this->getDeliveryDate($this->nth($cDistribution, 1));

		$this->declareTransactionClosed();

		$this->assertEquals('acceptUpdatePeriod', $this->refusal(fn() => ContractLib::updatePeriod($eContract, ['startAt'])), 'un brouillon publié depuis la porte change de période');
		$this->assertFalse(Contract::model()->inTransaction(), 'le refus laisse la transaction ouverte');
		$this->assertEquals(0, Contract::model()->whereId($eContract)->whereStartAt($eContract['startAt'])->count(), 'la période refusée est écrite');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/**
	 * Un brouillon de panier de saison sur huit jeudis tenus, avec une formule à 55,00 € la
	 * distribution, au nom du producteur.
	 *
	 * @return array{0: Producer, 1: Contract, 2: ContractProduct, 3: \Collection}
	 */
	private function draft(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		$eProducer = $this->link($this->structureFirst);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product(55.0);

		$this->offer($eCatalog, $eProduct);
		$eContractProduct = $this->line($eContract, $eProduct, $eCatalog);

		$this->connect($this->userProducer);

		return [$eProducer, ContractLib::getById($eContract['id']), $eContractProduct, $cDistribution];

	}

	/** Ce que poste la marche « La période » : les bornes et les échéances du mode. */
	private function posted(Contract $eContract, string $startAt, string $endAt, array $paymentDates = []): array {

		return [
			'id' => $eContract['id'],
			'startAt' => $startAt,
			'endAt' => $endAt,
			'paymentDates' => ['', ...$paymentDates]
		];

	}

	/**
	 * Les quantités d'une ligne, écrites sans `build()` : ses étapes ne jugent que des bornes que ces
	 * valeurs tiennent, et le décor n'éprouve rien de la ligne.
	 */
	private function quantities(ContractProduct $eContractProduct, array $values): void {

		foreach($values as $property => $value) {
			$eContractProduct[$property] = $value;
		}

		ContractProduct::model()->select(array_keys($values))->update($eContractProduct);

	}

	/** Ce que la route du type pose sur le brouillon pour la confirmation. */
	private function profileSettings(Producer $eProducer, Contract $eContract): bool {
		return $this->viewData($this->tunnelPath($eProducer, $eContract, 'type'))->eContract['profileSettings'];
	}

	private function tunnelPath(Producer $eProducer, Contract $eContract, string $step): string {
		return 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/'.$step;
	}

	/**
	 * La porte que nomme le refus d'un geste du Lib, lue comme `executePage()` la lit : le cadriciel
	 * rend la raison en HTML dans la propriété protégée `wrong`.
	 */
	private function refusal(\Closure $write): string {

		try {
			$write();
		} catch(\NotExpectedAction $action) {
			$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action) ?? '';
			return preg_match('/can not validate ([a-zA-Z]+)/', $wrong, $match) ? $match[1] : $wrong;
		}

		return 'aucun refus';

	}

}
?>
