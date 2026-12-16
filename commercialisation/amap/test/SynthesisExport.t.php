<?php
namespace amap;

/**
 * Les deux bilans du bureau en tableur (lot J3) : le bilan par adhérent
 * (`amap/csv:exportBalance`) et les livraisons d'un mois (`amap/csv:exportDeliveries`), lus dans
 * la `CsvAction` que la page lève, comme le trésorier les téléchargerait.
 *
 * Les deux entrées de la page Adhérents des réglages sont éprouvées avec les autres dans
 * `SettingsTest::testCustomersPage()`. Ce qui s'y prouve :
 *
 * 1. le bilan porte, pour chaque adhérent, sa dernière adhésion et son règlement, puis le nombre et
 *    le montant de ses contrats sur la période de cette adhésion : deux contrats additionnés, aucun
 *    contrat à zéro, deux souscriptions au même contrat comptées pour un contrat et deux montants,
 *    une adhésion réglée et une qui ne l'est pas ;
 * 2. sans la cotisation, le bilan n'a pas les colonnes de l'adhésion ;
 * 3. les livraisons d'un mois : une ligne par date, adhérent, contrat et produit, l'absence écartée
 *    de sa date et son report ajouté à la date qui l'accueille, deux souscriptions au même contrat
 *    additionnées en une ligne ;
 * 4. un mois sans distribution rend l'en-tête seul ;
 * 5. les mois proposés sont ceux des distributions actives du mois en cours, des onze précédents et
 *    de toutes celles à venir, dans l'ordre du calendrier ; un mois dont la seule date est annulée
 *    n'y figure pas, et une AMAP sans distribution n'en propose aucun ;
 * 6. une commande par date, dont la souscription n'a ni produit ni prix (K2a), ne fait pas tomber
 *    l'export : l'adhérent y a ses dates, sous le produit d'une case ou sous un produit vide selon
 *    que les cases sont lues ou non ;
 * 7. les portes : une structure productrice n'a pas ces exports, qui n'administre pas l'AMAP non plus.
 *
 * Isolation : la transaction de `DistributionFixtureTest`, une par méthode. Les adhérents du décor
 * portent un prénom propre à ce fichier, et les lignes se lisent par ce prénom : l'AMAP semée vit
 * d'un lancement à l'autre et peut porter d'autres adhérents.
 *
 * Lancement : dev/test package=amap file=SynthesisExport
 */
class SynthesisExportTest extends SubscriptionFixtureTest {

	const IDENTITY = ['Nom', 'Prénom', 'E-mail'];
	const MEMBERSHIP = ['Adhésion', 'Début de l\'adhésion', 'Fin de l\'adhésion', 'Règlement de l\'adhésion', 'Montant de l\'adhésion'];
	const CONTRACTS_MEMBERSHIP = ['Contrats pendant l\'adhésion', 'Montant des contrats pendant l\'adhésion'];
	const CONTRACTS_CURRENT = ['Contrats en cours', 'Montant des contrats en cours'];
	const DELIVERIES = ['Date', 'Nom', 'Prénom', 'Contrat', 'Producteur', 'Produit', 'Quantité'];

	public function testTheBalanceCarriesMembershipAndContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(privatePrice: 3.5);

		$eContractSecond = $this->contract(
			$this->producer($eContract),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractSecond, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractSecond);

		$eCustomerTwo = $this->customer($eStructureAmap, 'J3 Ambre');
		$eCustomerNone = $this->customer($eStructureAmap, 'J3 Basile');
		$eCustomerTwice = $this->customer($eStructureAmap, 'J3 Céleste');

		$this->engage($eStructureAmap, $eContract, $eCustomerTwo, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractSecond, $eCustomerTwo, $eProduct, $ePoint, $cDistribution);

		$this->engage($eStructureAmap, $eContract, $eCustomerTwice, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerTwice, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$eMethod = \payment\MethodLib::getByFqn($eStructureAmap, \payment\MethodLib::CHECK);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', $this->membership($eStructureAmap, $eCustomerTwo)), 'témoin : l\'adhésion à régler est enregistrée');

		$eSaleTwo = Membership::model()
			->select(['sale'])
			->whereCustomer($eCustomerTwo)
			->get()['sale'];

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('selling/sale:doUpdatePaymentCollection', [
			'id' => $eSaleTwo['id'],
			'payment' => ['', ''],
			'method' => [$eMethod['id'], ''],
			'status' => [\payment\Payment::PAID, ''],
			'amountIncludingVat' => ['25', ''],
			'paidAt' => [\Clock::date(), '']
		]), 'témoin : l\'adhésion est réglée depuis le panneau');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', $this->membership($eStructureAmap, $eCustomerNone)), 'témoin : l\'adhésion à régler est enregistrée');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', $this->membership($eStructureAmap, $eCustomerTwice)), 'témoin : la troisième adhésion est enregistrée');

		$export = $this->export('amap/csv:exportBalance', ['id' => $eStructureAmap['id']]);

		$this->assertEquals(array_merge(self::IDENTITY, self::MEMBERSHIP, self::CONTRACTS_MEMBERSHIP), $export[0], 'l\'en-tête du bilan avec la cotisation');

		$lines = $this->byFirstName($export, 1);

		$startAt = \Clock::date();
		$endAt = date('Y-m-d', strtotime($startAt.' + 1 year - 1 day'));

		$this->assertEquals([
			'zzTest G2', 'J3 Ambre', NULL,
			s("Valide"), $startAt, $endAt, s("Payé"), 25.0,
			2, 56.0
		], $lines['J3 Ambre'] ?? NULL, 'deux contrats de 8 paniers à 3,50 €, et l\'adhésion réglée');

		$this->assertEquals([
			'zzTest G2', 'J3 Basile', NULL,
			s("Cotisation à régler"), $startAt, $endAt, s("Non payé"), 25.0,
			0, 0.0
		], $lines['J3 Basile'] ?? NULL, 'aucun contrat, et l\'adhésion à régler');

		$this->assertEquals([
			'zzTest G2', 'J3 Céleste', NULL,
			s("Cotisation à régler"), $startAt, $endAt, s("Non payé"), 25.0,
			1, 56.0
		], $lines['J3 Céleste'] ?? NULL, 'deux souscriptions au même contrat font un contrat et deux montants');

		$this->configureMembership($eStructureAmap, [], NULL);

		$export = $this->export('amap/csv:exportBalance', ['id' => $eStructureAmap['id']]);

		$this->assertEquals(array_merge(self::IDENTITY, self::CONTRACTS_CURRENT), $export[0], 'sans la cotisation, l\'en-tête n\'a pas l\'adhésion et les contrats sont ceux en cours');

	}

	public function testTheDeliveriesOfAMonth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerAbsent = $this->customer($eStructureAmap, 'J3 Ambre');
		$eCustomerPresent = $this->customer($eStructureAmap, 'J3 Basile');
		$eCustomerTwice = $this->customer($eStructureAmap, 'J3 Céleste');

		$eSubscriptionAbsent = $this->engage($eStructureAmap, $eContract, $eCustomerAbsent, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerPresent, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerTwice, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerTwice, $eProduct, $ePoint, $cDistribution);

		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[$eDistribution['id']] = $this->getDeliveryDate($eDistribution);
		}

		$counts = array_count_values(array_map(fn(string $date) => substr($date, 0, 7), $dates));
		arsort($counts);
		$month = array_key_first($counts);

		$datesMonth = array_filter($dates, fn(string $date) => str_starts_with($date, $month));

		if($this->assertDecorPresent(count($datesMonth) >= 2, 'un mois de la saison qui compte deux distributions') === FALSE) {
			return;
		}

		[$distributionAbsent, $distributionHost] = array_keys($datesMonth);

		SubscriptionDistributionLib::absent(
			SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscriptionAbsent)
				->whereDistribution($distributionAbsent)
				->get(),
			['postponedTo' => (string)$distributionHost]
		);

		$this->connect(self::USER);

		$export = $this->export('amap/csv:exportDeliveries', ['id' => $eStructureAmap['id'], 'month' => $month]);

		$this->assertEquals(self::DELIVERIES, $export[0], 'l\'en-tête des livraisons');

		$expected = [];

		foreach($datesMonth as $distribution => $date) {

			$quantities = [
				'J3 Ambre' => match($distribution) {
					$distributionAbsent => NULL,
					$distributionHost => 2.0,
					default => 1.0
				},
				'J3 Basile' => 1.0,
				'J3 Céleste' => 2.0
			];

			foreach($quantities as $firstName => $quantity) {

				if($quantity !== NULL) {
					$expected[] = [$date, 'zzTest G2', $firstName, $eContract['name'], self::NAME_STRUCTURE_FIRST, $eProduct['name'], $quantity];
				}

			}

		}

		$lines = array_values(array_filter(array_slice($export, 1), fn(array $line) => in_array($line[2], ['J3 Ambre', 'J3 Basile', 'J3 Céleste'], TRUE)));

		$this->assertEquals($expected, $lines, 'une ligne par date, adhérent, contrat et produit, l\'absence écartée, son report ajouté à la date qui l\'accueille et les deux souscriptions au même contrat additionnées');

		$this->assertEquals([self::DELIVERIES], $this->export('amap/csv:exportDeliveries', ['id' => $eStructureAmap['id'], 'month' => '2001-01']), 'un mois sans distribution rend l\'en-tête seul');

	}

	public function testTheMonthsCoverTheLastTwelveMonthsAndWhatComes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene(4);

		// Quatre jeudis à partir de J+30 : le premier passe un an en arrière, hors des douze mois, le
		// deuxième glisse dix jours avant aujourd'hui, le dernier part seul dans un mois plus loin, et
		// s'annule.
		$eDistributionPrevious = $this->nth($cDistribution, 0);
		$eDistributionPast = $this->nth($cDistribution, 1);
		$eDistributionCanceled = $this->nth($cDistribution, $cDistribution->count() - 1);
		$monthUpcoming = substr($this->getDeliveryDate($this->nth($cDistribution, 2)), 0, 7);

		$datePrevious = new \DateTimeImmutable(\Clock::date())->modify('-1 year')->format('Y-m-d');
		$datePast = new \DateTimeImmutable(\Clock::date())->modify('-10 days')->format('Y-m-d');
		$dateCanceled = new \DateTimeImmutable(\Clock::date())->modify('+100 days')->format('Y-m-d');

		$this->redate($eDistributionPrevious, $datePrevious);
		$this->redate($eDistributionPast, $datePast);
		$this->redate($eDistributionCanceled, $dateCanceled);
		$this->cancelAll(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]));

		$expected = [];

		foreach(DistributionLib::getByAmap($eStructureAmap) as $eDistribution) {

			$date = $this->getDeliveryDate($eDistribution);

			if($eDistribution['status'] === Distribution::ACTIVE and $date >= $datePast) {
				$expected[] = substr($date, 0, 7);
			}

		}

		$expected = array_values(array_unique($expected));

		$months = CsvLib::getDeliveriesMonths($eStructureAmap);

		$this->assertEquals($expected, $months, 'un mois par distribution active des douze derniers mois et de celles à venir, dans l\'ordre du calendrier');
		$this->assertTrue(in_array($monthUpcoming, $months, TRUE), 'un mois à venir est proposé');
		$this->assertTrue(in_array(substr($datePast, 0, 7), $months, TRUE), 'un mois passé aussi');
		$this->assertFalse(in_array(substr($datePrevious, 0, 7), $months, TRUE), 'un mois d\'il y a un an est encore proposé');
		$this->assertFalse(in_array(substr($dateCanceled, 0, 7), $months, TRUE), 'un mois dont la seule distribution est annulée n\'a rien à livrer');

		$this->assertEquals([], CsvLib::getDeliveriesMonths($this->getStructure($this->structureFirst)), 'une structure sans aucune distribution n\'a aucun mois à proposer');

		// Le menu Exporter ne s'offre qu'à qui la route d'export accepte : la scène a mis le producteur en
		// ligne, l'administrateur de l'AMAP revient.
		$this->connect(self::USER);

		$title = new CustomerUi()->getTitle($this->getStructure($this->amap), [\selling\Customer::ACTIVE => 1, \selling\Customer::INACTIVE => 0], 1, \selling\Customer::ACTIVE, $months, $monthUpcoming);

		$this->assertTrue(str_contains($title, '<a href="/amap/csv:exportDeliveries?id='.$eStructureAmap['id'].'&month='.$monthUpcoming.'" data-ajax-download'), 'le mois courant ne télécharge pas ses livraisons depuis la liste des adhérents');

		$this->cancelAll(DistributionLib::getByAmap($eStructureAmap));

		$this->assertEquals([], CsvLib::getDeliveriesMonths($eStructureAmap), 'une AMAP sans distribution active n\'a aucun mois à proposer');

	}

	/**
	 * La borne basse est le 1er du mois qui précède de onze mois le mois en cours : le 31 octobre 2026,
	 * novembre 2025 est encore proposé, le 1er novembre il ne l'est plus. Les dates posées pour l'an
	 * prochain le sont toujours, à leur place dans le calendrier, et le trésorier qui fait son bilan
	 * en fin d'année trouve encore les mois qui viennent de finir.
	 */
	public function testTheMonthsStartElevenMonthsBeforeTheCurrentMonth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-10-31 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene(6);

		$dates = ['2025-11-06', '2026-11-26', '2026-12-17', '2027-10-07', '2027-11-04', '2027-11-25'];

		foreach($dates as $position => $date) {
			$this->redate($this->nth($cDistribution, $position), $date);
		}

		$this->assertEquals(['2025-11', '2026-11', '2026-12', '2027-10', '2027-11'], CsvLib::getDeliveriesMonths($eStructureAmap), 'le 31/10, novembre 2025 n\'est pas proposé, ou les mois ne suivent pas le calendrier');

		$this->setClock('2026-11-01 10:00:00');

		$this->assertEquals(['2026-11', '2026-12', '2027-10', '2027-11'], CsvLib::getDeliveriesMonths($eStructureAmap), 'le 1er/11, novembre 2025 est encore proposé');

		$this->setClock('2026-12-28 10:00:00');

		$this->assertEquals(['2026-11', '2026-12', '2027-10', '2027-11'], CsvLib::getDeliveriesMonths($eStructureAmap), 'le 28/12, les mois qui viennent de finir ne sont plus proposés');

	}

	public function testAnOrderByDateKeepsItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$number = [];
		$dates = [];

		foreach([0, 1, 2] as $position) {

			$eDistribution = $this->nth($cDistribution, $position);

			$number[$eDistribution['id'].'_'.$eProduct['id']] = '2';
			$number[$eDistribution['id'].'_'.$eProductSecond['id']] = '1';
			$dates[] = $this->getDeliveryDate($eDistribution);

		}

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, $number));

		$this->assertEquals([], $fails, 'témoin : la commande par date est enregistrée');

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect(self::USER);

		$datesExported = [];

		foreach(array_unique(array_map(fn(string $date) => substr($date, 0, 7), $dates)) as $month) {

			foreach(array_slice($this->export('amap/csv:exportDeliveries', ['id' => $eStructureAmap['id'], 'month' => $month]), 1) as $line) {

				if($line[2] !== $eCustomer['firstName']) {
					continue;
				}

				$this->assertEquals($eContract['name'], $line[3], 'la ligne de la commande par date porte son contrat');
				$this->assertTrue(in_array($line[5], ['', $eProduct['name'], $eProductSecond['name']], TRUE), 'le produit est celui d\'une case, ou vide quand les cases ne sont pas lues');

				$datesExported[$line[0]] = $line[0];

			}

		}

		$this->assertEquals($dates, array_values($datesExported), 'la commande par date a ses trois dates dans les livraisons');

	}

	public function testTheDoors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		foreach(['amap/csv:exportBalance', 'amap/csv:exportDeliveries'] as $path) {

			$this->assertEquals(\CsvAction::class, $this->executePage($path, ['id' => $this->amap], 'GET')[0], 'témoin : le propriétaire de l\'AMAP télécharge '.$path);

			$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage($path, ['id' => $this->producer], 'GET'), 'une structure productrice n\'a pas '.$path);

		}

		$this->connect($this->userProducer);

		foreach(['amap/csv:exportBalance', 'amap/csv:exportDeliveries'] as $path) {
			$this->assertEquals([\NotAllowedAction::class, 'canPersonalData'], $this->executePage($path, ['id' => $this->amap], 'GET'), 'qui n\'administre pas l\'AMAP n\'a pas '.$path);
		}

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/**
	 * La cotisation allumée ou éteinte, avec son produit. Sans `build()`, qui jugerait la cotisation
	 * contre la liste des fonctionnalités et le signe du montant : le décor veut un état des réglages,
	 * pas le formulaire du bureau. La structure est déclarée comme celle de `MembershipTest`, sans quoi
	 * la vente de la cotisation ne se crée pas.
	 */
	private function configureMembership(\structure\Structure $eStructureAmap, array $features, ?float $amount): void {

		// build() tire isLegal du type et le pose à TRUE pour une AMAP : la valeur est la même, sans rejouer le formulaire administratif.
		\structure\Structure::model()->update($eStructureAmap, ['isLegal' => TRUE]);

		// build() exige hasVat non nul et retient l'ancienne valeur pour une bascule de TVA : le décor pose un état de départ, sans bascule à suivre.
		\structure\Configuration::model()
			->whereStructure($eStructureAmap)
			->update(['hasVat' => FALSE]);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		if($eConfiguration['membershipProduct']->empty()) {
			$eConfiguration['membershipProduct'] = ConfigurationLib::createMembershipProduct($eStructureAmap, $eStructureAmap->conf(\selling\Configuration::class)['defaultVat']);
		}

		$eConfiguration['features'] = $features;
		$eConfiguration['membershipRenewAt'] = Configuration::ANNIVERSARY;
		$eConfiguration['membershipRenewDate'] = NULL;

		Configuration::model()
			->select(['features', 'membershipRenewAt', 'membershipRenewDate', 'membershipProduct'])
			->update($eConfiguration);

		$this->setMembershipPrice($eStructureAmap, $amount);

		// `ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

	}

	/** Ce que le formulaire d'adhésion du bureau poste, sur un an à partir d'aujourd'hui. */
	private function membership(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): array {

		return [
			'amap' => $eStructureAmap['id'],
			'customer' => $eCustomer['id'],
			'price' => (string)MembershipPriceLib::getByAmap($eStructureAmap)->first()['id'],
			'amount' => '25',
			'startAt' => \Clock::date(),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 1 year - 1 day')),
			'method' => ''
		];

	}

	/** Le fichier tel que la route le lève, en-tête en première ligne. */
	private function export(string $path, array $input): array {

		$action = $this->executePageAction($path, $input, 'GET');

		if(($action instanceof \CsvAction) === FALSE) {
			throw new \Exception($path.' a levé '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		return new \ReflectionProperty(\CsvAction::class, 'lines')->getValue($action);

	}

	/** Les lignes indexées par prénom, l'en-tête écarté. */
	private function byFirstName(array $export, int $column): array {

		$lines = [];

		foreach(array_slice($export, 1) as $line) {
			$lines[$line[$column]] = $line;
		}

		return $lines;

	}

}
?>
