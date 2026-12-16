<?php
namespace amap;

/**
 * Le minimum d'absences d'une saison de paniers (décidé le 2026-11-25, planche amap-b12-absences) :
 * entre 2 et 6 absences sur une saison de 14, donc entre 8 et 12 dates retenues.
 *
 * Ce qui s'y prouve :
 * 1. la fiche du contrat annonce la saison au plus de dates que le minimum laisse, 12 × 11 €
 *    (`ContractProductLib::fillAmounts()`) ;
 * 2. l'écran de souscription coche d'office les 12 premières dates et chiffre la saison sur elles ;
 * 3. « Je m'engage » sur les 14 dates est refusé par l'étape `Subscription::kept.maximum`, sans rien
 *    écrire, et passe sur 12 avec des échéances qui totalisent 132 €, la signature figeant les deux
 *    dates laissées et ce qu'il reste d'absences à poser ;
 * 4. un contrat sans minimum d'absences ne change pas : 14 dates cochées, 154 € ;
 * 5. un brouillon posé sur 14 dates avant que le contrat demande 2 absences ne se signe pas
 *    (`Subscription::contract.signAbsencesMin`), et se signe à 132 € une fois ramené à 12 dates ;
 * 6. un brouillon de 12 dates dont une n'est plus livrée se signe sous 2 absences au moins : seules les
 *    dates offertes se comptent ;
 * 7. une souscription jugée sur 14 dates avant que le minimum passe à 2 absences est refusée sous le
 *    verrou du contrat (`Subscription::kept.absencesMin`), sans rien écrire ;
 * 8. à une entrée en cours de saison, les distributions passées comptent pour le minimum, jamais pour
 *    le maximum ;
 * 9. un changement de formule garde les absences de l'ancienne souscription.
 *
 * Décor : `SubscriptionFixtureTest`, l'horloge posée au 01/06/2026 pour une saison de 14 jeudis à
 * 11 €, réglée à la distribution en une échéance au jour de la signature, et une adhérente qui a son
 * compte.
 *
 * Lancement : dev/test package=amap file=SubscriptionMaximum
 */
class SubscriptionMaximumTest extends SubscriptionFixtureTest {

	private const WEEKS = 14;
	private const PRICE = 11.0;
	private const ABSENCES_MIN = 2;
	private const ABSENCES_MAX = 6;
	private const MINIMUM = self::WEEKS - self::ABSENCES_MAX;
	private const MAXIMUM = self::WEEKS - self::ABSENCES_MIN;

	private int $userMember;

	public function testTheContractAnnouncesTheSeasonAtTheMaximum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->maximumScene(TRUE);

		$this->assertEquals(self::MAXIMUM * self::PRICE, $this->amountByPeriod($eContract), 'la fiche du contrat n\'annonce pas la saison au maximum');

		$this->tune($eContract, ['absencesMin' => NULL]);

		$this->assertEquals(self::WEEKS * self::PRICE, $this->amountByPeriod($eContract), 'la fiche d\'un contrat sans minimum d\'absences n\'annonce plus la saison entière');

	}

	public function testTheFormChecksTheFirstDatesUpToTheMaximum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->maximumScene(TRUE);

		$path = 'amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire';

		$data = $this->viewData($path);

		$this->assertEquals([self::MINIMUM, self::MAXIMUM], [$data->minimum, $data->maximum], 'l\'écran ne traduit pas les absences du contrat en dates');
		$this->assertEquals(array_slice($cDistribution->getIds(), 0, self::MAXIMUM), $data->cDistributionKept->getIds(), 'l\'écran ne retient pas d\'office les premières dates jusqu\'au minimum d\'absences');
		$this->assertEquals(self::MAXIMUM * self::PRICE, $data->eSubscription['amount'], 'le montant de la saison n\'est pas celui des dates retenues');

	}

	public function testSigningBeyondTheMaximumIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->maximumScene(TRUE);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::kept.maximum'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'« Je m\'engage » passe sur toutes les dates d\'un contrat qui demande 2 absences'
		);

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'la souscription refusée a été écrite');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 0, self::MAXIMUM)) + $this->consent()),
			'« Je m\'engage » refuse les 12 dates que le contrat permet'
		);

		$eSubscription = SubscriptionLib::getById(Subscription::model()->whereContract($eContract)->getValue('id'));

		$this->assertEquals(Subscription::SIGNED, $eSubscription['status'], 'la souscription sur 12 dates n\'est pas signée');
		$this->assertEquals(self::MAXIMUM * self::PRICE, SubscriptionPaymentLib::getBySubscription($eSubscription)->sum('amount'), 'les échéances ne totalisent pas les 12 dates');
		$this->assertEquals([self::ABSENCES_MIN, 0], [$eSubscription['absencesSigned'], $eSubscription['absencesBefore']], 'la signature ne fige pas les deux dates laissées');
		$this->assertEquals(self::ABSENCES_MAX - self::ABSENCES_MIN, SubscriptionLib::getAbsencesLeft($eSubscription, SubscriptionDistributionLib::countBySubscription($eSubscription)), 'les dates laissées à la signature ne comptent pas dans le maximum d\'absences');

	}

	public function testWithoutMaximumNothingChanges(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->maximumScene(FALSE);

		$path = 'amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire';

		$data = $this->viewData($path);

		$this->assertEquals(NULL, $data->maximum, 'un contrat sans minimum d\'absences borne les dates');
		$this->assertEquals(self::WEEKS, $data->cDistributionKept->count(), 'un contrat sans minimum d\'absences ne coche plus toutes ses dates');
		$this->assertEquals(self::WEEKS * self::PRICE, $data->eSubscription['amount'], 'un contrat sans minimum d\'absences ne chiffre plus la saison entière');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'« Je m\'engage » refuse toutes les dates d\'un contrat sans minimum d\'absences'
		);

	}

	/**
	 * Un brouillon de 14 dates, posé tant que le contrat ne demandait pas d'absence, ne se signe plus
	 * une fois le contrat à 2 absences au moins : signé tel quel, il ferait une souscription sans
	 * absence que `Contract::absencesMin.locked` interdit sur les signées. Le refus tombe sous le
	 * bouton et n'écrit rien. Ramené à 12 dates, le même brouillon se signe, et ses échéances
	 * totalisent 132 €.
	 */
	public function testADraftAboveTheMaximumSignsOnlyOnceBroughtWithin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->maximumScene(FALSE);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'témoin : la souscription posée n\'est pas un brouillon');

		$this->tune($eContract, ['absencesMin' => self::ABSENCES_MIN]);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::contract.signAbsencesMin'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'le brouillon de 14 dates se signe sur un contrat qui demande 2 absences'
		);

		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'la signature refusée a écrit le brouillon');

		// Aucun écran ne décoche les dates d'un brouillon : le décor les retire par le Lib, comme le
		// ferait une nouvelle inscription sur 12 dates.
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);

		foreach($cSubscriptionDistribution->slice(self::MAXIMUM, preserveKeys: TRUE) as $eSubscriptionDistribution) {
			SubscriptionDistributionLib::delete($eSubscriptionDistribution);
		}

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'le brouillon ramené à 12 dates ne se signe pas'
		);

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'le brouillon ramené à 12 dates n\'est pas signé');
		$this->assertEquals(self::MAXIMUM * self::PRICE, SubscriptionPaymentLib::getBySubscription($eSubscription)->sum('amount'), 'les échéances du brouillon signé ne suivent pas ses 12 dates');

	}

	/**
	 * Un brouillon de 12 dates sur 14, dont le producteur annule ensuite la livraison de l'une, se signe
	 * sur un contrat à 2 absences au moins : la date annulée n'est plus offerte, la saison en compte 13,
	 * le brouillon en retient 11 parmi elles, et la signature fige ces 2 absences.
	 */
	public function testACanceledDeliveryOfTheDraftLeavesTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->maximumScene(FALSE);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 0, self::MAXIMUM)));

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $this->nth($cDistribution, 0)['id'],
			'message' => ''
		]), 'témoin : le producteur n\'annule pas sa livraison');

		$this->tune($eContract, ['absencesMin' => self::ABSENCES_MIN]);

		$this->connect($this->userMember);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'le brouillon dont une date n\'est plus livrée compte cette date parmi les 12 qu\'il retient'
		);

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(Subscription::SIGNED, $eSubscription['status'], 'le brouillon n\'est pas signé');
		$this->assertEquals([self::ABSENCES_MIN, 0], [$eSubscription['absencesSigned'], $eSubscription['absencesBefore']], 'la signature ne fige pas les 2 dates offertes que le brouillon laisse');

	}

	/**
	 * Une souscription jugée sur 14 dates tant que le contrat ne demandait pas d'absence, puis écrite
	 * signée après que le producteur a relevé le minimum à 2 : `build()` l'a acceptée sur l'état d'avant,
	 * et l'étape `kept.absencesMin` la refuse sous le verrou du contrat (`checkLocked()`), sans rien
	 * écrire.
	 */
	public function testAMinimumRaisedBetweenTheCheckAndTheWriteIsCounted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->maximumScene(FALSE);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		// Le chemin de `subscribe()`, arrêté avant l'écriture.
		$eSubscription = SubscriptionLib::getNew($eContract);

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareStart($eSubscription, $this->getCustomerPosted($eSubscription, $input));
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesCreate(), $input);

		$this->assertTrue($fw->ok(), 'témoin : les 14 dates sont refusées sur un contrat sans minimum d\'absences ('.json_encode($fw->get()).')');

		$this->tune($eContract, ['absencesMin' => self::ABSENCES_MIN]);

		$eSubscription['status'] = Subscription::SIGNED;
		$eSubscription['signedAt'] = \Clock::datetime();

		$fw = new \FailWatch();

		SubscriptionLib::create($eSubscription, byMember: TRUE);

		$this->assertTrue($fw->has('Subscription::kept.absencesMin'), 'la souscription jugée sur 14 dates s\'écrit signée sous un minimum relevé à 2 absences entre le jugement et l\'écriture');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'la souscription refusée sous le verrou a été écrite');

	}

	/**
	 * À une entrée en cours de saison, les distributions d'avant l'entrée comptent comme des absences
	 * pour le minimum, jamais pour le maximum (D1 de la planche) : 3 passées couvrent les 2 absences
	 * demandées, la souscription peut retenir les 11 qui restent, et le maximum de 6 absences se compte
	 * entier sur elles, 5 dates au moins.
	 */
	public function testPastDistributionsCountForTheMinimumOnly(): void {

		$dates = ['2026-06-04', '2026-06-11', '2026-06-18', '2026-06-25', '2026-07-02', '2026-07-09', '2026-07-16', '2026-07-23', '2026-07-30', '2026-08-06', '2026-08-13', '2026-08-20', '2026-08-27', '2026-09-03'];

		$cDistribution = new \Collection();

		foreach($dates as $position => $date) {
			$cDistribution[$position + 1] = new Distribution(['id' => $position + 1, 'shopDate' => new \shop\Date(['deliveryDate' => $date])]);
		}

		$eContract = new Contract(['profile' => Contract::SEASON_BASKET, 'absencesMin' => self::ABSENCES_MIN, 'absencesMax' => self::ABSENCES_MAX, 'distributionsMin' => NULL]);

		$eSubscription = new Subscription(['contract' => $eContract, 'startAt' => $cDistribution[4]['shopDate']['deliveryDate'], 'endAt' => $cDistribution[self::WEEKS]['shopDate']['deliveryDate'], 'cDistributionContract' => $cDistribution]);

		$absencesBefore = SubscriptionLib::getAbsencesBefore($eSubscription);
		$cDistributionRemaining = SubscriptionLib::getRemaining($eSubscription);

		$this->assertEquals(3, $absencesBefore, 'les distributions d\'avant l\'entrée ne sont pas comptées');
		$this->assertEquals(self::WEEKS - 3, SubscriptionLib::getDistributionsKeptMax($eContract, $cDistributionRemaining, $absencesBefore), 'les distributions passées ne couvrent pas le minimum d\'absences');
		$this->assertEquals(self::WEEKS - 3 - self::ABSENCES_MAX, SubscriptionLib::getDistributionsKeptMin($eContract, $cDistributionRemaining), 'les distributions passées entament le maximum d\'absences');

		// Une seule passée ne couvre qu'une absence sur deux : la souscription en laisse encore une.
		$eSubscription['startAt'] = $cDistribution[2]['shopDate']['deliveryDate'];

		$this->assertEquals(self::WEEKS - 2, SubscriptionLib::getDistributionsKeptMax($eContract, SubscriptionLib::getRemaining($eSubscription), SubscriptionLib::getAbsencesBefore($eSubscription)), 'une passée couvre plus d\'une absence');

		SubscriptionLib::prepareAbsences($eSubscription, array_slice(SubscriptionLib::getRemaining($eSubscription)->getIds(), 0, self::WEEKS - 2));

		$this->assertEquals([1, 1], [$eSubscription['absencesSigned'], $eSubscription['absencesBefore']], 'la signature ne fige pas la date laissée et la passée');

	}

	/**
	 * La souscription qu'un changement de formule ouvre garde ce que l'ancienne n'avait pas retenu et
	 * son entrée, plus les absences posées sur l'ancienne avant la date du changement, que ses lignes
	 * ne portent pas ; celles d'après sont recopiées en lignes et ne s'ajoutent pas.
	 */
	public function testAFormulaChangeKeepsTheAbsences(): void {

		$eSubscriptionFrom = new Subscription(['absencesSigned' => 2, 'absencesBefore' => 1]);

		$line = fn(string $status, string $date) => new SubscriptionDistribution(['status' => $status, 'distribution' => new Distribution(['shopDate' => new \shop\Date(['deliveryDate' => $date])])]);

		$cSubscriptionDistribution = new \Collection([
			$line(SubscriptionDistribution::ABSENT, '2026-06-11'),
			$line(SubscriptionDistribution::KEPT, '2026-06-18'),
			$line(SubscriptionDistribution::ABSENT, '2026-07-02')
		]);

		$eSubscriptionNew = new Subscription();

		SubscriptionLib::prepareAbsencesChanged($eSubscriptionNew, $eSubscriptionFrom, $cSubscriptionDistribution, '2026-06-25');

		$this->assertEquals([3, 1], [$eSubscriptionNew['absencesSigned'], $eSubscriptionNew['absencesBefore']], 'la nouvelle souscription ne garde pas les absences de l\'ancienne');

		SubscriptionLib::prepareAbsencesChanged($eSubscriptionNew, new Subscription(['absencesSigned' => NULL, 'absencesBefore' => NULL]), $cSubscriptionDistribution, '2026-06-25');

		$this->assertEquals([NULL, NULL], [$eSubscriptionNew['absencesSigned'], $eSubscriptionNew['absencesBefore']], 'une ancienne souscription sans ses nombres en donne à la nouvelle');

	}

	/**
	 * La saison de 14 jeudis à 11 €, son contrat à 6 absences au plus, au moins 2 quand `$bounded`
	 * est vrai, et l'adhérente connectée.
	 */
	private function maximumScene(bool $bounded): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: self::WEEKS, privatePrice: self::PRICE);

		$this->tune($eContract, [
			'absencesMax' => self::ABSENCES_MAX,
			'absencesMin' => $bounded ? self::ABSENCES_MIN : NULL,
			'absence' => Contract::DEDUCT
		]);

		$eUserMember = $this->createMember();
		$this->userMember = $eUserMember['id'];

		$eCustomer = $this->customer($eStructureAmap, 'Nathalie', $eUserMember);

		$this->connect($this->userMember);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer];

	}

	/** Le montant de la saison que la fiche annonce pour la formule unique, préparé comme la fiche le prépare. */
	private function amountByPeriod(Contract $eContract): ?float {

		$eContractRead = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);
		ContractLib::prepareSettings($eContractRead);

		$cContractProduct = ContractProductLib::getByContract($eContractRead);
		ContractProductLib::applyPrices($cContractProduct);

		$eContractRead['cContractProduct'] = $cContractProduct;
		ContractProductLib::fillAmounts($eContractRead);

		return $cContractProduct->first()['amountByPeriod'];

	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `SubscriptionSubscribeTest::createMember()` : l'inscription
		// construit le compte avec son mot de passe et sa confirmation, que ce compte de décor n'a pas,
		// et il ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Maximum',
			'email' => 'zztest.souscription.maximum@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte de l\'adhérente : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

}
?>
