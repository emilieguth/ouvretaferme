<?php
namespace amap;

/**
 * Sur une saison de paniers en report qui limite les absences, une date décochée en souscrivant est
 * une absence, reportée sur une date cochée que l'adhérent choisit, et payée comme les autres
 * (planche amap-absence-a-la-signature, validée le 05/12).
 *
 * Ce qui s'y prouve :
 * 1. la date décochée s'écrit en ligne `ABSENT`, reportée sur l'accueil choisi, sans compter dans
 *    `absencesSigned`, et compte contre le maximum : il reste une absence sur trois après deux ;
 * 2. le montant reste celui de toutes les distributions, au geste comme à l'écriture, et le geste
 *    rend la question de l'accueil ;
 * 3. une absence de plus que le maximum est refusée, sans demander d'accueil ;
 * 4. une absence sans accueil, ou reportée sur une date décochée, est refusée sous sa ligne, et
 *    rien ne s'écrit ;
 * 5. en déduction, rien ne change : la date décochée n'est pas prise, ni payée, ni absente ;
 * 6. en report, le minimum d'absences s'efface à l'enregistrement, et se garde en déduction ;
 * 7. celui qui inscrit un adhérent pose les mêmes absences, en signant pour lui ou en brouillon ;
 * 8. la fiche d'un brouillon compte ses absences sur le maximum que la signature figera, et le
 *    panneau de signature reçoit chaque absence avec son accueil.
 *
 * Décor : `SubscriptionFixtureTest`, l'horloge posée au 01/06/2026 pour une saison de 14 jeudis à
 * 11 €, au plus 3 absences.
 *
 * Lancement : dev/test package=amap file=SubscriptionAbsentSigned
 */
class SubscriptionAbsentSignedTest extends SubscriptionFixtureTest {

	private const WEEKS = 14;
	private const PRICE = 11.0;
	private const ABSENCES_MAX = 3;

	public function testAnUncheckedDateBecomesAnAbsenceWithItsHost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->absentScene(Contract::POSTPONE);

		$ids = $cDistribution->getIds();

		// Le 3e et le 9e jeudi décochés, reçus le 5e et le 2e : un accueil peut précéder l'absence.
		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->postAbsent($eContract, $eCustomer, $eProduct, $ePoint, $ids, [$ids[2] => $ids[4], $ids[8] => $ids[1]]) + $this->consent()),
			'la souscription avec deux absences reportées n\'est pas signée'
		);

		$eSubscription = $this->readSubscription($eContract, $eCustomer);

		$this->assertEquals(Subscription::SIGNED, $eSubscription['status'], 'témoin : la souscription n\'est pas signée');

		$this->assertEquals(
			[$ids[2] => $ids[4], $ids[8] => $ids[1]],
			$this->absences($eSubscription),
			'les dates décochées ne sont pas écrites en absences reportées sur leur accueil'
		);

		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);

		$this->assertEquals([self::WEEKS - 2, 2], [$counts[SubscriptionDistribution::KEPT], $counts[SubscriptionDistribution::ABSENT]], 'la souscription ne garde pas 12 dates à leur jour et 2 absences');
		$this->assertEquals(0, $eSubscription['absencesSigned'], 'une absence reportée compte aussi dans absencesSigned, donc deux fois contre le maximum');

		$eSubscription['contract'] = $eContract;


		$this->assertEquals(1, SubscriptionLib::getAbsencesLeft($eSubscription, $counts), 'il ne reste pas une absence sur trois après deux');
		$this->assertEquals(self::WEEKS, SubscriptionLib::getBilledDistributions($eContract, $counts[SubscriptionDistribution::KEPT], $counts[SubscriptionDistribution::ABSENT]), 'le report ne facture pas les 14 distributions');

	}

	public function testTheAmountStaysTheSame(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->absentScene(Contract::POSTPONE);

		$ids = $cDistribution->getIds();

		$input = $this->postAbsent($eContract, $eCustomer, $eProduct, $ePoint, $ids, [$ids[2] => $ids[4], $ids[8] => '']);

		$eSubscription = $this->plannedData($input)->eSubscription;

		$this->assertEquals(self::WEEKS * self::PRICE, $eSubscription['amountShown'], 'deux absences reportées retirent leur montant du contrat');
		$this->assertEquals(self::WEEKS, array_sum($eSubscription['served']), 'l\'échéancier annoncé ne compte pas les livraisons des absences');

		// La question de l'accueil revient du serveur avec le choix déjà fait, et la ligne sans choix.
		$hosts = $this->plannedHtml($input, '#subscription-hosts');

		$this->assertTrue(str_contains($hosts, 'name="postponedTo['.$ids[2].']"') and str_contains($hosts, 'name="postponedTo['.$ids[8].']"'), 'le geste ne rend pas une ligne par absence');
		$this->assertTrue(str_contains($hosts, 'value="'.$ids[4].'" selected="selected"'), 'le geste perd l\'accueil déjà choisi');
		$this->assertFalse(str_contains($hosts, 'value="'.$ids[8].'"'), 'une date décochée est proposée comme accueil');
		$this->assertTrue(str_contains($hosts, '<option value="" selected="selected"'), 'la ligne sans choix reçoit d\'office la première date retenue');

		$this->assertEquals('<div id="subscription-hosts"></div>', $this->plannedHtml($this->post($eContract, $eCustomer, $eProduct, $ePoint, $ids), '#subscription-hosts'), 'la question de l\'accueil se pose sans aucune absence');

	}

	public function testTheLimitRefuses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->absentScene(Contract::POSTPONE);

		$ids = $cDistribution->getIds();

		// La quatrième, sans accueil : le refus du maximum d'absences vient seul, l'absence de trop se
		// recoche. Il compte des absences, comme l'écran, et non des distributions à retenir.
		$this->assertEquals(
			[\FailAction::class, 'Subscription::kept.absencesMax'],
			$this->executePage('amap/subscription:doSubscribe', $this->postAbsent($eContract, $eCustomer, $eProduct, $ePoint, $ids, [$ids[2] => $ids[0], $ids[4] => $ids[0], $ids[6] => $ids[0], $ids[8] => '']) + $this->consent()),
			'une quatrième absence passe quand le contrat en permet trois, ou demande encore son accueil'
		);

		$this->assertTrue($this->readSubscription($eContract, $eCustomer)->empty(), 'la souscription refusée est écrite');

	}

	public function testALineWithoutAChoiceIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->absentScene(Contract::POSTPONE);

		$ids = $cDistribution->getIds();

		$action = $this->executePageAction('amap/subscription:doSubscribe', $this->postAbsent($eContract, $eCustomer, $eProduct, $ePoint, $ids, [$ids[2] => $ids[4], $ids[8] => '']) + $this->consent());

		$this->assertEquals(\FailAction::class, ($action === NULL) ? 'aucune action' : $action::class, 'une absence sans accueil passe');

		$this->assertEquals(
			[['Subscription::postponedTo.missing', AlertUi::getError('Subscription::postponedTo.missing'), 'postponedTo['.$ids[8].']']],
			new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(),
			'le refus ne se rattache pas à la ligne de l\'absence sans accueil'
		);

		// Un accueil sur une autre date décochée ne reçoit rien : elle n'est pas servie.
		$this->assertEquals(
			[\FailAction::class, 'Subscription::postponedTo.host'],
			$this->executePage('amap/subscription:doSubscribe', $this->postAbsent($eContract, $eCustomer, $eProduct, $ePoint, $ids, [$ids[2] => $ids[8], $ids[8] => $ids[1]]) + $this->consent()),
			'une absence reportée sur une date décochée passe'
		);

		$this->assertTrue($this->readSubscription($eContract, $eCustomer)->empty(), 'la souscription refusée est écrite');

	}

	public function testDeductIsIntact(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->absentScene(Contract::DEDUCT);

		$ids = $cDistribution->getIds();
		$kept = array_values(array_diff($ids, [$ids[2], $ids[8]]));

		$this->assertEquals(self::WEEKS - 2, (int)round($this->plannedData($this->post($eContract, $eCustomer, $eProduct, $ePoint, $kept))->eSubscription['amountShown'] / self::PRICE), 'en déduction, le geste facture les dates décochées');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $kept) + $this->consent()),
			'en déduction, une souscription sans accueil est refusée'
		);

		$eSubscription = $this->readSubscription($eContract, $eCustomer);
		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);

		$this->assertEquals([self::WEEKS - 2, 0], [$counts[SubscriptionDistribution::KEPT], $counts[SubscriptionDistribution::ABSENT]], 'en déduction, une date décochée devient une absence');
		$this->assertEquals(2, $eSubscription['absencesSigned'], 'en déduction, la signature ne fige plus les deux dates laissées');

	}

	public function testTheMinimumIsClearedInReport(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->absentScene(Contract::DEDUCT, member: FALSE);

		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '2', '3')[0], 'témoin : le minimum ne s\'enregistre pas en déduction');
		$this->assertEquals(2, $this->readContract($eContract)['absencesMin'], 'en déduction, le minimum s\'efface');

		// Le panneau des absences poste le régime sans le minimum.
		$this->assertEquals(
			\ReloadAction::class,
			$this->executePage('amap/contract:doUpdateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_ABSENCES, 'absence' => Contract::POSTPONE, 'absenceDelay' => '0'])[0],
			'témoin : le passage en report ne s\'enregistre pas'
		);

		$this->assertEquals([Contract::POSTPONE, NULL], [$this->readContract($eContract)['absence'], $this->readContract($eContract)['absencesMin']], 'le passage en report garde le minimum');

		// Un minimum reposté sur un contrat en report s'efface sans refus, même au-dessus du maximum.
		$this->assertEquals(\ReloadAction::class, $this->updateEngagement($eContract, '5', '3')[0], 'un minimum posté en report est refusé');
		$this->assertEquals([NULL, 3], [$this->readContract($eContract)['absencesMin'], $this->readContract($eContract)['absencesMax']], 'en report, le minimum posté s\'écrit');

	}

	public function testTheEnrollmentByAThirdParty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->absentScene(Contract::POSTPONE, member: FALSE);

		$ids = $cDistribution->getIds();

		$eCustomerSigned = $this->customer($eStructureAmap, 'Nathan');
		$eCustomerDraft = $this->customer($eStructureAmap, 'Paule');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::postponedTo.missing'],
			$this->executePage('amap/subscription:doSignCreate', $this->postAbsent($eContract, $eCustomerSigned, $eProduct, $ePoint, $ids, [$ids[2] => '']) + $this->consent() + ['origin' => 'contract']),
			'le producteur inscrit une absence sans accueil'
		);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSignCreate', $this->postAbsent($eContract, $eCustomerSigned, $eProduct, $ePoint, $ids, [$ids[2] => $ids[3]]) + $this->consent() + ['origin' => 'contract']),
			'le producteur n\'inscrit pas l\'adhérent avec une absence reportée'
		);

		$eSubscriptionSigned = $this->readSubscription($eContract, $eCustomerSigned);

		$this->assertEquals([Subscription::SIGNED, 0, [$ids[2] => $ids[3]]], [$eSubscriptionSigned['status'], $eSubscriptionSigned['absencesSigned'], $this->absences($eSubscriptionSigned)], 'l\'inscription signée par le producteur n\'écrit pas l\'absence reportée');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doCreate', $this->postAbsent($eContract, $eCustomerDraft, $eProduct, $ePoint, $ids, [$ids[2] => $ids[3]]) + ['origin' => 'contract']),
			'le producteur n\'inscrit pas l\'adhérent en brouillon avec une absence reportée'
		);

		$eSubscriptionDraft = $this->readSubscription($eContract, $eCustomerDraft);

		$this->assertEquals([Subscription::DRAFT, [$ids[2] => $ids[3]]], [$eSubscriptionDraft['status'], $this->absences($eSubscriptionDraft)], 'le brouillon n\'écrit pas l\'absence reportée');

	}

	public function testTheDraftCountsItsAbsences(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->absentScene(Contract::POSTPONE, member: FALSE);

		$ids = $cDistribution->getIds();

		$eCustomer = $this->customer($eStructureAmap, 'Odile');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doCreate', $this->postAbsent($eContract, $eCustomer, $eProduct, $ePoint, $ids, [$ids[2] => $ids[4], $ids[8] => $ids[1]]) + ['origin' => 'contract']),
			'témoin : le brouillon avec deux absences reportées ne s\'écrit pas'
		);

		$eSubscription = $this->readSubscription($eContract, $eCustomer);

		$this->assertEquals([Subscription::DRAFT, NULL], [$eSubscription['status'], $eSubscription['absencesSigned']], 'témoin : le brouillon a déjà le nombre que la signature fige, et la suite ne prouverait rien');


		$data = $this->viewData(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'],
			['id' => $this->structureFirst, 'amap' => $eContract['producer']['id'], 'subscription' => $eSubscription['id']]
		);

		$this->assertEquals(
			[2, self::ABSENCES_MAX],
			[$data->eSubscription['absentInContract'], $data->absencesAllowed],
			'la fiche du brouillon ne compte pas ses deux absences sur les trois que la signature permettra'
		);

		$dataSign = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'));

		$this->assertEquals(
			[$ids[2] => $ids[4], $ids[8] => $ids[1]],
			$dataSign->cSubscriptionDistributionAbsent->makeArray(fn(SubscriptionDistribution $e, &$key) => [$key = $e['distribution']['id'], $e['postponedTo']['id']][1]),
			'le panneau de signature ne reçoit pas les deux absences du brouillon avec leur accueil'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'témoin : le brouillon ne se signe pas'
		);

		$this->assertEquals(0, $this->readSubscription($eContract, $eCustomer)['absencesSigned'], 'la signature ne fige pas le nombre que la fiche du brouillon a lu');

	}

	/**
	 * La saison de 14 jeudis à 11 €, au plus 3 absences, sous le régime `$absence`, le producteur
	 * connecté. Avec `$member`, une adhérente qui a son compte, connectée à sa place, pour souscrire.
	 */
	private function absentScene(string $absence, bool $member = TRUE): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: self::WEEKS, privatePrice: self::PRICE);

		$this->tune($eContract, ['absence' => $absence, 'absencesMax' => self::ABSENCES_MAX, 'absencesMin' => NULL]);

		$eContract = $this->readContract($eContract);

		$eCustomer = new \selling\Customer();

		if($member) {

			$eUserMember = $this->createMember();
			$eCustomer = $this->customer($eStructureAmap, 'Nadia', $eUserMember);

			$this->connect($eUserMember['id']);

		}

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer];

	}

	/**
	 * Le formulaire posté avec les dates de `$ids` cochées, sauf les clés de `$postponedTo`, et
	 * l'accueil de chacune, `''` pour une ligne laissée sans choix.
	 */
	private function postAbsent(Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, array $ids, array $postponedTo): array {

		return $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_values(array_diff($ids, array_keys($postponedTo)))) + [
			'postponedTo' => array_map(fn(int|string $host) => (string)$host, $postponedTo)
		];

	}

	/** Le HTML que la réponse au geste pose sur `$target`. */
	private function plannedHtml(array $input, string $target): string {

		foreach($this->renderPlanned($input) as [$selector, , $html]) {
			if($selector === $target) {
				return $html;
			}
		}

		return '';

	}

	/** Les absences écrites, la date quittée vers son accueil. */
	private function absences(Subscription $eSubscription): array {

		return SubscriptionDistribution::model()
			->select(['distribution', 'postponedTo'])
			->whereSubscription($eSubscription)
			->whereStatus(SubscriptionDistribution::ABSENT)
			->sort(['distribution' => SORT_ASC])
			->getCollection()
			->makeArray(fn(SubscriptionDistribution $e, &$key) => [$key = $e['distribution']['id'], $e['postponedTo']['id']][1]);

	}

	private function readSubscription(Contract $eContract, \selling\Customer $eCustomer): Subscription {

		return Subscription::model()
			->select(['id', 'status', 'absencesSigned', 'absencesBefore'])
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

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

	private function readContract(Contract $eContract): Contract {
		return ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);
	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `ContractMaximumTest::createMember()` : ce compte de décor n'a
		// pas de mot de passe et ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Absence à la signature',
			'email' => 'zztest.absence.signature@example.org',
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
