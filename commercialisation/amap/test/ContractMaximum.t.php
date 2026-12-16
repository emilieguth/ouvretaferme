<?php
namespace amap;

/**
 * Les bornes d'une saison de paniers se règlent en absences (décidé le 2026-11-25, planche
 * amap-b12-absences) : un maximum d'absences fait le nombre de dates qu'une souscription retient au
 * moins, un minimum d'absences celui qu'elle retient au plus. Un champ vide veut dire sans limite.
 *
 * Ce qui s'y prouve :
 * 1. deux bornes égales s'enregistrent, et la souscription retient exactement 12 dates sur 14 ;
 * 2. un maximum seul s'enregistre et laisse la souscription cocher toutes les dates, 10 au moins ;
 * 3. un minimum au-dessus du maximum, ou des absences qui couvrent toute la période, sont refusés
 *    sous leur champ ;
 * 4. un minimum plus haut que ce qu'une souscription signée compte d'absences est refusé (`locked`),
 *    avec le compte des souscriptions et le minimum, et passe dès qu'il ne manque d'absence à
 *    personne ; un minimum gardé ou baissé n'est pas jugé ;
 * 5. une souscription signée entre l'étape `locked` et l'écriture se compte sous le verrou du contrat
 *    (`ContractLib::update()`), et le minimum relevé n'est pas écrit.
 *
 * Le montant de la saison et les échéances bornés par le minimum d'absences sont dans
 * `SubscriptionMaximum.t.php`.
 *
 * Décor : `SubscriptionFixtureTest`, l'horloge posée au 01/06/2026 pour une saison de 14 jeudis à 11 €,
 * en déduction.
 *
 * Lancement : dev/test package=amap file=ContractMaximum
 */
class ContractMaximumTest extends SubscriptionFixtureTest {

	private const WEEKS = 14;
	private const PRICE = 11.0;

	public function testEqualBoundsMakeAnExactNumber(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , $cDistribution] = $this->contractScene();

		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '2', '2')[0], 'un minimum égal au maximum ne s\'enregistre pas');

		$eContractRead = $this->read($eContract);

		$this->assertEquals([2, 2], [$eContractRead['absencesMin'], $eContractRead['absencesMax']], 'les deux bornes ne sont pas écrites');
		$this->assertEquals([12, 12], [SubscriptionLib::getDistributionsKeptMin($eContractRead, $cDistribution), SubscriptionLib::getDistributionsKeptMax($eContractRead, $cDistribution, 0)], 'deux bornes égales ne font pas un nombre exact de dates');

	}

	public function testAMaximumAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , $cDistribution] = $this->contractScene();

		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '', '4')[0], 'un maximum sans minimum ne s\'enregistre pas');

		$eContractRead = $this->read($eContract);

		$this->assertEquals([NULL, 4], [$eContractRead['absencesMin'], $eContractRead['absencesMax']], 'le maximum seul n\'est pas écrit tel quel');
		$this->assertEquals(self::WEEKS - 4, SubscriptionLib::getDistributionsKeptMin($eContractRead, $cDistribution), 'la souscription ne voit pas le maximum seul');
		$this->assertEquals(self::WEEKS, SubscriptionLib::getKeptDefault($eContractRead, $cDistribution, 0)->count(), 'la souscription ne coche plus d\'office toutes les dates');

	}

	public function testBoundsBeyondThePeriodOrCrossedAreRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->contractScene();

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMin.aboveMaximum'],
			$this->updateEngagement($eContract, '6', '4'),
			'un minimum au-dessus du maximum n\'est pas refusé'
		);

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMax.tooHigh'],
			$this->updateEngagement($eContract, '', (string)self::WEEKS),
			'un maximum qui couvre toute la période n\'est pas refusé'
		);

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMin.tooHigh'],
			$this->updateEngagement($eContract, (string)self::WEEKS, ''),
			'un minimum qui couvre toute la période n\'est pas refusé'
		);

		$eContractRead = $this->read($eContract);

		$this->assertEquals([NULL, NULL], [$eContractRead['absencesMin'], $eContractRead['absencesMax']], 'une borne refusée est écrite');

		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '', (string)(self::WEEKS - 1))[0], 'un maximum qui laisse une date est refusé');

	}

	public function testAMinimumAboveWhatIsSignedIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->contractScene(member: TRUE);

		$this->tune($eContract, ['absencesMax' => 6, 'absencesMin' => NULL]);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 0, 12)) + $this->consent()),
			'témoin : la souscription sur 12 dates n\'est pas signée'
		);

		$eSubscription = Subscription::model()
			->select(['absencesSigned', 'absencesBefore'])
			->whereContract($eContract)
			->get();

		$this->assertEquals([2, 0], [$eSubscription['absencesSigned'], $eSubscription['absencesBefore']], 'la signature ne fige pas les deux dates laissées');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMin.locked'],
			$this->updateEngagement($eContract, '3', '6'),
			'un minimum de 3 absences passe alors qu\'une souscription signée n\'en compte que 2'
		);

		$this->assertEquals(NULL, $this->read($eContract)['absencesMin'], 'le minimum refusé est écrit');

		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '2', '6')[0], 'un minimum égal à ce qui est signé est refusé');
		$this->assertEquals(2, $this->read($eContract)['absencesMin'], 'le minimum accepté n\'est pas écrit');

		// Une souscription signée sous un minimum posé après elle : le minimum gardé ou baissé passe,
		// les réglages le repostant avec tout le reste ; seul celui qu'on relève encore est jugé.
		$this->tune($eContract, ['absencesMin' => 3]);

		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '3', '6')[0], 'un minimum reposté tel quel est refusé sous une souscription signée qui ne l\'atteignait déjà pas');
		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '1', '6')[0], 'un minimum baissé est refusé');

		$this->assertEquals(
			[\FailAction::class, 'Contract::absencesMin.locked'],
			$this->updateEngagement($eContract, '4', '6'),
			'un minimum relevé au-dessus d\'une souscription signée passe'
		);

		// Le message s'accorde au compte et au minimum que l'étape laisse sur l'élément. Les deux bornes
		// se construisent ensemble, sur les distributions que la page lit avant, comme `doUpdateRule`.
		$eContractRefused = $this->read($eContract);
		$eContractRefused['cDistribution'] = ContractLib::getDistributionsByContract($eContractRefused);

		$fw = new \FailWatch();
		$eContractRefused->build(['absencesMax', 'absencesMin'], ['absencesMax' => '', 'absencesMin' => '13']);

		$this->assertTrue($fw->has('Contract::absencesMin.locked'), 'un minimum de 13 passe sous une souscription signée qui en compte 2');
		$this->assertEquals(1, $eContractRefused['subscriptionsBelow'], 'le refus ne compte pas les souscriptions signées sous le minimum');
		$this->assertEquals(13, $eContractRefused['absencesMinRefused'], 'le refus ne porte pas le minimum refusé');

	}

	public function testASignatureBetweenTheCheckAndTheWriteIsCounted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->contractScene(member: TRUE);

		$this->tune($eContract, ['absencesMax' => 6, 'absencesMin' => NULL]);

		$eUserMember = \user\ConnectionLib::getOnline();

		// L'étape `locked` passe : aucune souscription signée.
		$this->connect($this->userProducer);

		$eContractBuilt = $this->read($eContract);
		$eContractBuilt['cDistribution'] = ContractLib::getDistributionsByContract($eContractBuilt);

		$fw = new \FailWatch();
		$eContractBuilt->build(['absencesMax', 'absencesMin'], ['absencesMax' => '6', 'absencesMin' => '3']);

		$this->assertTrue($fw->ok(), 'témoin : le minimum de 3 est refusé sans aucune souscription signée');

		// Une adhérente signe 12 dates sur 14, donc 2 absences, avant l'écriture.
		$this->connect($eUserMember['id']);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 0, 12)) + $this->consent()),
			'témoin : la souscription sur 12 dates n\'est pas signée'
		);

		$this->connect($this->userProducer);

		$fw = new \FailWatch();
		ContractLib::update($eContractBuilt, ['absencesMax', 'absencesMin']);

		$this->assertTrue($fw->has('Contract::absencesMin.locked'), 'le minimum de 3 s\'écrit sous une souscription signée entre l\'étape et l\'écriture, qui n\'en compte que 2');
		$this->assertEquals(NULL, $this->read($eContract)['absencesMin'], 'le minimum refusé sous le verrou est écrit');

	}

	/**
	 * La saison de 14 jeudis à 11 € et son contrat ouvert, le producteur connecté. Avec `$member`,
	 * une adhérente qui a son compte, connectée à sa place, pour souscrire.
	 */
	private function contractScene(bool $member = FALSE): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: self::WEEKS, privatePrice: self::PRICE);

		// Le minimum d'absences n'existe qu'en déduction : en report, une date décochée est une absence
		// reportée et payée (`SubscriptionAbsentSigned.t.php`).
		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eCustomer = new \selling\Customer();

		if($member) {

			$eUserMember = $this->createMember();
			$eCustomer = $this->customer($eStructureAmap, 'Nadia', $eUserMember);

			$this->connect($eUserMember['id']);

		}

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer];

	}

	/** Le panneau « L'engagement » de la fiche du contrat, posté comme le navigateur le poste. */
	private function updateEngagement(Contract $eContract, string $minimum, string $maximum): array {

		return $this->executePage('amap/contract:doUpdateRule', [
			'id' => $eContract['id'],
			'rule' => ContractLib::RULE_ENGAGEMENT,
			'absencesMin' => $minimum,
			'absencesMax' => $maximum
		]);

	}

	private function read(Contract $eContract): Contract {
		return ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);
	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `SubscriptionMaximumTest::createMember()` : l'inscription
		// construit le compte avec son mot de passe et sa confirmation, que ce compte de décor n'a pas,
		// et il ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Maximum contrat',
			'email' => 'zztest.contrat.maximum@example.org',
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
