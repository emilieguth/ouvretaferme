<?php
namespace amap;

/**
 * Dupliquer un contrat sur les dates que le producteur tient ensuite.
 *
 * Ce qui s'y prouve :
 * 1. `ContractLib::getDatesMoved()` pose les dates du contrat sur une autre période : une échéance
 *    garde le rang de son mois et son jour, ramené à la fin d'un mois plus court et à la fin de la
 *    période, la clôture des souscriptions garde son écart avec le début ; une échéance qui tombait
 *    sur une distribution tombe sur une distribution de la copie, au même rang dans son mois, sur la
 *    première qui suit quand son mois n'en a aucune, ou sur la dernière de la copie, et garde sa
 *    date sinon ; une copie sans distribution ne pose aucune échéance ;
 * 2. le nom de la copie remplace les années de l'original par celles de sa période, ou les ajoute
 *    quand elles changent, et son mot de saison par celui des mois qu'elle livre quand aucun ne le
 *    couvre ;
 * 3. la copie proposée va de la première à la dernière date tenue après la fin de l'original, sans
 *    telle date sur toutes les dates tenues à venir, et sans aucune n'a pas de période ;
 * 4. le panneau préremplit ces deux dates sans période à cocher, et la duplication postée prend les
 *    deux dates et le nom postés ; une période où le producteur ne tient rien s'écrit en brouillon
 *    et se refuse à la publication ;
 * 5. sans distribution à venir à l'AMAP, le panneau mène le bureau à poser les dates ; sans date
 *    tenue par le producteur, il le mène à ses dates, et l'action refuse la copie (`heldDates`) ;
 * 6. les échéances de la copie tombent sur ses distributions, celles que le panneau nomme comme
 *    celles que la copie postée porte, et une période sans distribution n'en nomme aucune ;
 * 7. une fin au 31 décembre 9999 se compte jusqu'au bout, à la saisie comme à la duplication.
 * 8. le délai des ventes s'écrit en base à la création, au défaut du schéma, et la copie garde celui
 *    de l'original.
 *
 * La liste des propriétés datées que la copie doit poser est tenue par `ContractDuplicateSentinel`,
 * qui ne dépend d'aucun décor.
 *
 * Décor : celui de `DistributionFixtureTest`, dont `structureFirst` a pour propriétaire
 * `userProducer`. L'heure est figée au 1er septembre 2026 : les distributions de l'AMAP partent
 * trente jours plus tard (`period()`), le jeudi 1er octobre 2026, et comptent 26 jeudis jusqu'au
 * 25 mars 2027 ; les suivantes vont du 30 septembre 2027 au 23 mars 2028.
 *
 * Lancement : dev/test package=amap file=ContractDuplicate
 */
class ContractDuplicateTest extends DistributionFixtureTest {

	const CLOCK = '2026-09-01 10:00:00';

	const NEXT_START = '2027-09-30';
	const NEXT_END = '2028-03-23';

	public function testTheMovedDatesKeepTheirRank(): void {

		$eContract = new Contract([
			'startAt' => '2026-12-03',
			'endAt' => '2027-05-27',
			'subscriptionEndAt' => '2026-11-26',
			'paymentDates' => ['2027-01-07', '2027-03-31']
		]);

		// Une seule distribution dans la copie, aucune dans le contrat : les échéances suivent leur mois.
		$cDistributionOne = $this->held(['2027-11-04']);

		$eContractMoved = ContractLib::getDatesMoved($eContract, '2027-11-04', '2028-04-27', $cDistributionOne);

		$this->assertEquals(['2027-11-04', '2028-04-27'], [$eContractMoved['startAt'], $eContractMoved['endAt']], 'la période n\'est pas celle qu\'on lui donne');
		$this->assertEquals('2027-10-28', $eContractMoved['subscriptionEndAt'], 'la clôture des souscriptions ne garde pas sa semaine d\'avance sur le début');
		$this->assertEquals(['2027-12-07', '2028-02-29'], $eContractMoved['paymentDates'], 'une échéance ne garde pas le rang de son mois, ou un 31 ne se ramène pas à la fin de février');

		$eContractShort = ContractLib::getDatesMoved($eContract, '2027-11-04', '2028-01-27', $cDistributionOne);

		$this->assertEquals(['2027-12-07', '2028-01-27'], $eContractShort['paymentDates'], 'une échéance dépasse la fin de la période');

		$eContractEmpty = ContractLib::getDatesMoved(new Contract([
			'startAt' => '2026-12-03',
			'endAt' => '2027-05-27',
			'subscriptionEndAt' => NULL,
			'paymentDates' => NULL
		]), '2027-11-04', '2028-04-27', new \Collection());

		$this->assertEquals([NULL, NULL], [$eContractEmpty['subscriptionEndAt'], $eContractEmpty['paymentDates']], 'une date absente en reçoit une');

		// Le 7 janvier, hors des dates tenues du contrat, garde son jour même quand la copie livre en
		// décembre ; le 21 janvier, deuxième des trois jeudis tenus en janvier, prend le quatrième des
		// cinq jeudis de décembre (⌈2 × 5 / 3⌉).
		$eContractHeld = new Contract([
			'startAt' => '2026-12-03',
			'endAt' => '2027-05-27',
			'subscriptionEndAt' => NULL,
			'paymentDates' => ['2027-01-07', '2027-01-21']
		]);

		$held = fn(array $dates) => $this->held(array_merge($this->thursdays('2027-01-14', '2027-01-28'), $dates));

		$this->assertEquals(
			['2027-12-07', '2027-12-23'],
			ContractLib::getDatesMoved($eContractHeld, '2027-11-04', '2028-04-27', $held($this->thursdays('2027-12-02', '2027-12-30')))['paymentDates'],
			'une échéance tenue ne prend pas la distribution de même rang dans son mois, ou une échéance hors distribution bouge'
		);

		// Décembre ne livre rien dans la copie : le 21 janvier prend la première distribution qui suit,
		// le 6 janvier 2028, ou la dernière de la copie quand aucune ne suit. Le 7 janvier garde son jour.
		$this->assertEquals(
			['2027-12-07', '2028-01-06'],
			ContractLib::getDatesMoved($eContractHeld, '2027-11-04', '2028-04-27', $held(array_merge($this->thursdays('2027-11-04', '2027-11-25'), ['2028-01-06', '2028-01-13'])))['paymentDates'],
			'une échéance tenue dont le mois ne livre rien dans la copie ne prend pas la distribution qui suit'
		);

		$this->assertEquals(
			['2027-11-25', '2027-12-07'],
			ContractLib::getDatesMoved($eContractHeld, '2027-11-04', '2028-04-27', $held($this->thursdays('2027-11-04', '2027-11-25')))['paymentDates'],
			'une échéance tenue sans distribution après elle dans la copie ne se replie pas sur la dernière distribution de la copie'
		);

		// Une copie sans aucune distribution ne pose aucune échéance, pas même celle qui gardait son jour.
		$this->assertEquals(
			NULL,
			ContractLib::getDatesMoved($eContractHeld, '2027-11-04', '2028-04-27', $held([]))['paymentDates'],
			'une copie sans distribution pose des échéances'
		);

		// Le contrat 249976 de la dev : deux jeudis, le 19 et le 26 novembre 2026, réglés à chacun, copié
		// du 1er février au 31 mars 2027. L'AMAP ne livre ensuite que les quatre jeudis de mars. Novembre,
		// seul mois du contrat, devient février, qui ne livre rien : les deux échéances prennent le
		// 4 mars, première distribution qui suit, et n'en font qu'une.
		$eContractNovember = new Contract([
			'startAt' => '2026-11-19',
			'endAt' => '2026-11-26',
			'subscriptionEndAt' => NULL,
			'paymentDates' => ['2026-11-19', '2026-11-26']
		]);

		$cDistributionNovember = $this->held(['2026-11-19', '2026-11-26', '2027-03-04', '2027-03-11', '2027-03-18', '2027-03-25']);

		$this->assertEquals(
			['2027-03-04'],
			ContractLib::getDatesMoved($eContractNovember, '2027-02-01', '2027-03-31', $cDistributionNovember)['paymentDates'],
			'deux échéances tenues d\'un mois qui ne livre rien dans la copie ne prennent pas ensemble la distribution qui suit'
		);

		$this->assertEquals(
			NULL,
			ContractLib::getDatesMoved($eContractNovember, '2027-02-01', '2027-02-28', $cDistributionNovember)['paymentDates'],
			'249976 copié sur février, qui ne livre rien, pose des échéances'
		);

		// Le 19 novembre et le 3 décembre 2026, copiés du 1er février au 31 mars 2027, où l'AMAP ne livre
		// que le 4 février : novembre devient février, le 19 y prend le 4 ; décembre devient mars, qui
		// ne livre rien et qu'aucune distribution ne suit, et le 3 se replie sur le 4 février : une seule
		// échéance, que le panneau nomme sous l'échéancier. Sur facture, il n'en nomme aucune.
		$eContractDecember = new Contract([
			'startAt' => '2026-11-19',
			'endAt' => '2026-12-03',
			'subscriptionEndAt' => NULL,
			'paymentDates' => ['2026-11-19', '2026-12-03']
		]);

		$cDistributionFebruary = $this->held(['2026-11-19', '2026-12-03', '2027-02-04']);

		$eContractFebruary = ContractLib::getDatesMoved($eContractDecember, '2027-02-01', '2027-03-31', $cDistributionFebruary);

		$this->assertEquals(['2027-02-04'], $eContractFebruary['paymentDates'], 'une échéance qu\'aucune distribution ne suit ne se replie pas sur la dernière de la copie, ou ne fusionne pas');

		ContractLib::fillPeriodSchedule(new Contract(['paymentMode' => Contract::SCHEDULE]), $eContractFebruary);

		$this->assertEquals(['2027-02-04'], $eContractFebruary['scheduleDates'], 'le panneau ne nomme pas l\'échéance de la copie');

		ContractLib::fillPeriodSchedule(new Contract(['paymentMode' => Contract::INVOICE]), $eContractFebruary);

		$this->assertEquals(NULL, $eContractFebruary['scheduleDates'], 'le panneau nomme des échéances sur facture');

		// Trois échéances sur les trois derniers jeudis de janvier, un seul jeudi tenu en décembre :
		// elles n'en font qu'une, et la liste reste sous le nombre de distributions (`paymentDates.tooMany`).
		$cDistributionMerged = $held(['2027-12-09']);

		$eContractMerged = ContractLib::getDatesMoved(new Contract([
			'startAt' => '2026-12-03',
			'endAt' => '2027-05-27',
			'subscriptionEndAt' => NULL,
			'paymentDates' => ['2027-01-14', '2027-01-21', '2027-01-28']
		]), '2027-11-04', '2028-04-27', $cDistributionMerged);

		$this->assertEquals(['2027-12-09'], $eContractMerged['paymentDates'], 'deux échéances arrivées sur la même distribution n\'en font pas une');
		$this->assertTrue(count($eContractMerged['paymentDates']) <= ContractLib::getHeldByPeriod($cDistributionMerged, '2027-11-04', '2028-04-27')->count(), 'la copie porte plus d\'échéances que de distributions');

	}

	/**
	 * Le nom de la copie remplace les années de l'original par celles de sa période, les ajoute quand
	 * elles changent et que le nom n'en porte pas, et laisse le nom tel quel quand elles ne changent
	 * pas ; son mot de saison suit les mois qu'elle livre.
	 */
	public function testTheNameTakesTheYearsOfTheCopy(): void {

		$cDistributionUpcoming = $this->held($this->thursdays('2027-10-07', '2028-03-16'));

		$name = fn(string $name, string $startAt, string $endAt, \Collection $cDistributionUpcoming) => ContractLib::getDuplicateProposed($this->original($name, $startAt, $endAt), $cDistributionUpcoming, $cDistributionUpcoming)['name'];

		$this->assertEquals('Panier hiver 2027-2028', $name('Panier hiver 2026-2027', '2026-10-01', '2027-03-25', $cDistributionUpcoming), 'les années de l\'original ne sont pas remplacées');
		$this->assertEquals('Panier hiver 2027-2028', $name('Panier hiver', '2026-10-01', '2027-03-25', $cDistributionUpcoming), 'un nom sans années ne les reçoit pas quand elles changent');

		$cDistributionAutumn = $this->held($this->thursdays('2027-09-02', '2027-11-25'));

		$this->assertEquals('Légumes automne 2027', $name('Légumes printemps 2027', '2027-03-04', '2027-06-24', $cDistributionAutumn), 'une copie dans la même année change ses années, ou garde un mot de saison qu\'elle ne livre pas');
		$this->assertEquals('Légumes', $name('Légumes', '2027-03-04', '2027-06-24', $cDistributionAutumn), 'une copie dans la même année reçoit des années');

	}

	/**
	 * La copie proposée va de la première à la dernière date tenue à venir après la fin de l'original.
	 * Sans telle date, elle prend toutes les dates tenues à venir, la période d'un contrat neuf
	 * (`getNew()`), et sans aucune, elle n'a pas de période.
	 */
	public function testTheProposalTakesTheDatesAfterTheOriginal(): void {

		$eContract = $this->original('Légumes', '2027-03-04', '2027-06-24');

		$cDistributionUpcoming = $this->held($this->thursdays('2027-05-06', '2027-09-30'));

		$eContractNext = ContractLib::getDuplicateProposed($eContract, $cDistributionUpcoming, $cDistributionUpcoming);

		$this->assertEquals(['2027-07-01', '2027-09-30'], [$eContractNext['startAt'], $eContractNext['endAt']], 'la copie ne va pas de la première à la dernière date tenue après l\'original');

		$cDistributionBefore = $this->held($this->thursdays('2027-05-06', '2027-06-24'));

		$eContractBefore = ContractLib::getDuplicateProposed($eContract, $cDistributionBefore, $cDistributionBefore);

		$this->assertEquals(['2027-05-06', '2027-06-24'], [$eContractBefore['startAt'], $eContractBefore['endAt']], 'sans date tenue après l\'original, la copie ne prend pas la période d\'un contrat neuf');

		$eContractNone = ContractLib::getDuplicateProposed($eContract, new \Collection(), new \Collection());

		$this->assertEquals([NULL, NULL], [$eContractNone['startAt'], $eContractNone['endAt']], 'sans date tenue à venir, la copie reçoit une période');

	}

	/**
	 * Le panneau propose la copie sur les dates tenues après l'original, sans choix de période, et la
	 * duplication postée prend les deux dates et le nom postés.
	 */
	public function testThePanelProposesTheDatesAfterTheOriginal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		[$eProducer, $eContract] = $this->seasons('2026-10-01', '2026-12-31');

		$data = $this->data($this->executePageAction('amap/contract:duplicate', ['id' => $eContract['id']], 'GET'));

		$this->assertEquals(['2027-01-07', '2028-03-16'], [$data->eContractNext['startAt'], $data->eContractNext['endAt']], 'la copie proposée ne va pas de la première date tenue après l\'original à la dernière');
		$this->assertEquals(35, $data->cDistributionNext->count(), 'la copie proposée ne couvre pas les jeudis qu\'il tient');

		$this->assertFalse(property_exists($data, 'periods'), 'le panneau propose encore des périodes à choisir');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => '2027-10-07',
			'endAt' => '2028-03-16',
			'name' => 'zzTest G9-27 posté'
		]), 'la duplication est refusée');

		$eContractNext = $this->last($eProducer);

		$this->assertEquals(['2027-10-07', '2028-03-16'], [$eContractNext['startAt'], $eContractNext['endAt']], 'la copie ne prend pas les deux dates postées');
		$this->assertEquals('zzTest G9-27 posté', $eContractNext['name'], 'le nom posté n\'est pas celui de la copie');

	}

	/**
	 * Le délai des ventes s'écrit en base à la création, au défaut du schéma, et la copie garde celui de
	 * l'original, comme le moyen par défaut des échéances.
	 */
	public function testTheSaleDelayIsWrittenAtCreationAndCopied(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		[$eProducer, $eContract] = $this->seasons('2026-10-01', '2026-12-31');

		$this->assertEquals(6, $this->readSaleDelay($eContract), 'la création n\'écrit pas le délai par défaut du schéma, 6 jours');

		// Le décor veut un délai qui n'est pas le défaut : `build()` vérifierait la plage du schéma, que 9 tient.
		Contract::model()->update($eContract, ['saleDelay' => 9]);

		$eMethodCash = \payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CASH);

		// Le décor pose un moyen par défaut sans passer par le formulaire : `build()` vérifierait qu'il est
		// parmi les moyens acceptés, ce que la liste posée avec lui assure.
		Contract::model()->update($eContract, ['paymentMethods' => [$eMethodCash['id']], 'paymentMethodDefault' => $eMethodCash]);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => '2027-10-07',
			'endAt' => '2028-03-16',
			'name' => 'zzTest A2 délai'
		]), 'la duplication est refusée');

		$this->assertEquals(9, $this->readSaleDelay($this->last($eProducer)), 'la copie ne garde pas le délai de l\'original');

		$eContractCopy = $this->last($eProducer);

		$this->assertTrue(
			Contract::model()->select('paymentMethodDefault')->whereId($eContractCopy['id'])->getValue('paymentMethodDefault')->is($eMethodCash),
			'la copie ne garde pas le moyen par défaut de l\'original'
		);

	}

	/**
	 * Une copie postée sur une période où le producteur ne tient rien s'écrit en brouillon, comme un
	 * contrat neuf au tunnel, et c'est sa publication qui la refuse.
	 */
	public function testAPeriodWithoutHeldDatesIsRefusedAtPublication(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		[$eProducer, $eContract] = $this->seasons('2026-10-01', '2026-12-31');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => '2027-04-01',
			'endAt' => '2027-09-23',
			'name' => $eContract['name']
		]), 'la copie sur une période sans date tenue est refusée à l\'écriture');

		$eContractCopy = ContractLib::getByProducerAndId($eProducer, $this->last($eProducer)['id']);

		$this->assertEquals(Contract::DRAFT, $eContractCopy['status'], 'la copie n\'est pas un brouillon');

		$eContractCopy['cContractProduct'] = ContractProductLib::getByContract($eContractCopy);
		$eContractCopy['cDistribution'] = ContractLib::getDistributionsByContract($eContractCopy);

		$this->assertTrue(in_array(Contract::PUBLISH_REFUSED_DISTRIBUTIONS, $eContractCopy->getPublishRefusals(), TRUE), 'la publication d\'une copie sans date tenue n\'est pas refusée');

	}

	/**
	 * L'AMAP n'a aucune distribution à venir : la duplication ne s'ouvre pas, et le panneau mène le
	 * bureau à poser les dates, le producteur au seul constat.
	 */
	public function testWithoutDistributionsThePanelLeadsToTheDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-06-15 10:00:00');
		$this->connect($this->userProducer);

		$eProducer = $this->link($this->structureFirst);
		$this->holdDate($eProducer, '+1 day');

		$eContract = $this->contract($eProducer, '2026-06-18', '2026-06-18');

		// La seule date de l'AMAP est passée.
		$this->setClock('2026-06-20 10:00:00');

		$data = $this->data($this->executePageAction('amap/contract:duplicate', ['id' => $eContract['id']], 'GET'));

		$this->assertEquals(0, $data->eProducer['holds'], 'le panneau compte une date tenue passée');
		$this->assertEquals(0, $data->eProducer['distributionsDesignable'], 'le décor laisse une distribution à venir à l\'AMAP');
		$this->assertFalse(property_exists($data, 'eContractNext'), 'une copie est préparée sans date tenue');

		$url = DistributionUi::urlCreateCollection($data->eStructureAmap);

		$this->assertFalse(str_contains($this->panel($data), $url), 'le producteur, qui ne gère pas l\'AMAP, est mené à poser les dates');

		$this->connect(self::USER);
		$this->assertTrue(str_contains($this->panel($data), $url), 'le bureau de l\'AMAP n\'est pas mené à poser les dates');

	}

	/**
	 * L'AMAP a des distributions à venir et le producteur n'en tient aucune : le panneau le mène à ses
	 * dates, et l'action refuse la copie (`heldDates`), une période postée comprise, sans rien écrire.
	 */
	public function testWithoutHeldDatesTheCopyIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure, 26);

		$eProducer = $this->link($this->structureFirst);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$eContract = $this->contract($eProducer, '2026-10-01', '2026-12-31');
		$before = $this->last($eProducer)['id'];

		// Il ne tient plus aucune des distributions de l'AMAP.
		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, new \Collection());

		$data = $this->data($this->executePageAction('amap/contract:duplicate', ['id' => $eContract['id']], 'GET'));

		$this->assertEquals(0, $data->eProducer['holds'], 'le panneau compte des dates que le producteur ne tient plus');
		$this->assertTrue($data->eProducer['distributionsDesignable'] > 0, 'l\'AMAP n\'a pas ses distributions à venir');
		$this->assertFalse(property_exists($data, 'eContractNext'), 'le panneau prépare une copie sans date tenue');
		$this->assertTrue(str_contains($this->panel($data), DistributionUi::urlUpdateHolder($data->eProducer)), 'le panneau ne mène pas le producteur à ses dates');

		$duplicate = fn(string $startAt, string $endAt): array => $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => $startAt,
			'endAt' => $endAt,
			'name' => $eContract['name']
		]);

		$this->assertEquals([\FailAction::class, 'Contract::startAt.heldDates'], $duplicate('2027-09-02', '2028-06-29'), 'la copie passe sans date tenue');
		$this->assertEquals([\FailAction::class, 'Contract::startAt.heldDates'], $duplicate('', ''), 'la copie sans période passe sans date tenue');
		$this->assertEquals($before, $this->last($eProducer)['id'], 'un refus a créé une copie');

	}

	/**
	 * Un contrat de deux jeudis, le 19 et le 26 novembre, réglé à chacun d'eux, copié sur les quatre
	 * jeudis de mars 2027 : ses échéances prennent le 2e et le 4e, comme elles tenaient le 1er et le
	 * 2e des siens. Le panneau les nomme à la saisie des deux dates, et la copie postée les porte.
	 */
	public function testTheCopiedPaymentDatesFallOnDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		[$eProducer, $eContract] = $this->seasons('2026-11-19', '2026-11-26');

		$eContract = $this->pay($eContract, ['2026-11-19', '2026-11-26']);

		$this->assertEquals(
			['2027-03-11', '2027-03-25'],
			ContractLib::getDatesMoved($eContract, '2027-03-04', '2027-03-25', DistributionHolderLib::getInContractByProducer($eProducer))['paymentDates'],
			'les échéances de la copie ne tombent pas sur ses distributions'
		);

		$dataTerms = $this->data($this->executePageAction('amap/contract:getDuplicateTerms', ['id' => $eContract['id'], 'startAt' => '2027-03-04', 'endAt' => '2027-03-25'], 'GET'));

		$this->assertEquals(['2027-03-11', '2027-03-25'], $dataTerms->eContractCopy['scheduleDates'], 'la saisie des deux dates ne nomme pas les échéances de la copie');

		$dataInvalid = $this->data($this->executePageAction('amap/contract:getDuplicateTerms', ['id' => $eContract['id'], 'startAt' => '2027-03-25', 'endAt' => '2027-03-04'], 'GET'));

		$this->assertTrue($dataInvalid->eContractCopy->empty(), 'deux dates qui ne font pas une période préparent une copie');
		$this->assertEquals('', ContractUi::getPaymentDatesTerms($dataInvalid->eContractCopy), 'deux dates qui ne font pas une période nomment des échéances');

		// Du vendredi 5 au mercredi 10 mars 2027, aucun jeudi : la copie n'a aucune échéance, et le
		// panneau n'en nomme aucune.
		$dataEmpty = $this->data($this->executePageAction('amap/contract:getDuplicateTerms', ['id' => $eContract['id'], 'startAt' => '2027-03-05', 'endAt' => '2027-03-10'], 'GET'));

		$this->assertTrue($dataEmpty->cDistribution->empty(), 'du 5 au 10 mars 2027, le décor livre des distributions');
		$this->assertEquals(NULL, $dataEmpty->eContractCopy['paymentDates'], 'une période sans distribution pose des échéances');
		$this->assertEquals('', ContractUi::getPaymentDatesTerms($dataEmpty->eContractCopy), 'le panneau nomme des échéances sur une période sans distribution');

		// La copie proposée part du jeudi 3 décembre 2026 : les deux échéances de novembre prennent le
		// rang de leur mois, décembre, et y tombent sur les jeudis de même rang parmi les cinq.
		$data = $this->data($this->executePageAction('amap/contract:duplicate', ['id' => $eContract['id']], 'GET'));

		$this->assertEquals($data->eContractNext['paymentDates'], ContractLib::getDatesMoved($eContract, $data->eContractNext['startAt'], $data->eContractNext['endAt'], DistributionHolderLib::getInContractByProducer($eProducer))['paymentDates'], 'le panneau ne nomme pas les échéances que la copie postée sur ses deux dates porterait');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => $data->eContractNext['startAt'],
			'endAt' => $data->eContractNext['endAt'],
			'name' => $eContract['name']
		]), 'la duplication sur les dates proposées est refusée');

		$this->assertEquals($data->eContractNext['paymentDates'], $this->last($eProducer)['paymentDates'], 'la copie postée ne porte pas les échéances que le panneau nommait');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => '2027-03-04',
			'endAt' => '2027-03-25',
			'name' => $eContract['name']
		]), 'la duplication sur d\'autres dates est refusée');

		$this->assertEquals(['2027-03-11', '2027-03-25'], $this->last($eProducer)['paymentDates'], 'la copie postée ne porte pas les échéances sur ses distributions');

		// Sous la cagnotte et à chaque distribution, les dates gardées en base ne se nomment pas.
		foreach([Contract::WALLET => 'sous la cagnotte', Contract::SALE => 'à chaque distribution'] as $paymentMode => $case) {

			$eContractKept = new Contract(['endAt' => '2027-03-25', 'paymentDates' => ['2027-03-11']]);
			ContractLib::fillPeriodSchedule(new Contract(['paymentMode' => $paymentMode]), $eContractKept);

			$this->assertEquals(NULL, $eContractKept['scheduleDates'], 'une période '.$case.' a des dates');
			$this->assertEquals('', ContractUi::getPaymentDatesTerms($eContractKept), 'le panneau nomme des dates '.$case);

		}

		$eContractNone = new Contract(['endAt' => '2027-03-25', 'paymentDates' => NULL]);
		ContractLib::fillPeriodSchedule($eContract, $eContractNone);

		$this->assertEquals([], $eContractNone['scheduleDates'], 'une période sans échéance posée en reçoit');
		$this->assertEquals('', ContractUi::getPaymentDatesTerms($eContractNone), 'le panneau nomme des échéances qu\'aucune date ne pose');

	}

	/**
	 * Une fin au 31 décembre 9999, que le type date accepte : les mois de la période se comptent
	 * jusqu'au bout, à la saisie (GET) comme à la duplication (POST), au lieu de tourner sans fin
	 * quand le mois d'après s'écrit sur cinq chiffres.
	 */
	public function testAPeriodEndingInYear9999Ends(): void {

		$this->assertEquals(['9999-11-01', '9999-12-01'], ContractLib::getPeriodMonths(new Contract(['startAt' => '9999-11-15', 'endAt' => '9999-12-31'])), 'les mois de la fin de l\'an 9999 ne se comptent pas');

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		[$eProducer, $eContract] = $this->seasons('2026-11-19', '2026-11-26');

		$eContract = $this->pay($eContract, ['2026-11-19', '2026-11-26']);

		$dataTerms = $this->data($this->executePageAction('amap/contract:getDuplicateTerms', ['id' => $eContract['id'], 'startAt' => '2027-03-04', 'endAt' => '9999-12-31'], 'GET'));

		$this->assertEquals('9999-12-31', $dataTerms->eContractCopy['endAt'], 'la saisie d\'une fin en 9999 ne prépare pas la copie');

		[$class] = $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => '2027-03-04',
			'endAt' => '9999-12-31',
			'name' => $eContract['name']
		]);

		$this->assertTrue(in_array($class, [\RedirectAction::class, \FailAction::class], TRUE), 'la duplication d\'une fin en 9999 ne rend ni copie ni refus');

	}

	public function testTheNameTakesTheWordOfTheSeasonItCovers(): void {

		$name = fn(string $name, string $from, string $to) => ContractLib::getNameSeasonWord($name, $this->held($this->thursdays($from, $to)));

		$this->assertEquals('Légumes printemps 2027', $name('Légumes automne 2027', '2027-03-04', '2027-06-24'), 'l\'automne copié sur mars à juin ne devient pas le printemps');
		$this->assertEquals('PANIER ÉTÉ', $name('PANIER HIVER', '2027-07-01', '2027-08-26'), 'le mot remplacé ne garde pas les capitales du nom');
		$this->assertEquals('Paniers automne', $name('Paniers ete', '2027-09-02', '2027-11-25'), 'un mot écrit sans accent n\'est pas reconnu');
		$this->assertEquals('Légumes automne-hiver', $name('Légumes automne-hiver', '2027-07-01', '2027-08-26'), 'un nom qui porte deux mots de saison change');
		$this->assertEquals('Pain automnal', $name('Pain automnal', '2027-03-04', '2027-04-29'), 'un mot qui n\'est pas un mot de saison entier change');

	}

	/**
	 * Les deux saisons du décor, et un contrat de la première, du `$startAt` au `$endAt`. Le producteur
	 * tient chaque jeudi de la saison en cours, et dans la suivante tous sauf le premier, celui du
	 * 23 décembre et le dernier : il y livre du 7 octobre 2027 au 16 mars 2028, 23 jeudis.
	 */
	private function seasons(string $startAt, string $endAt): array {

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure, 26);

		$eShop = $this->shop($eStructure);
		$calendar = DistributionLib::getCollectionCalendar(ConfigurationLib::readByStructure($eStructure), $eShop, DistributionLib::getCollectionPoints($eStructure), self::NEXT_START, self::NEXT_END, Producer::W1, NULL);

		DistributionLib::createCollection($eStructure, $this->prepare($eStructure, $eShop, self::NEXT_START, self::NEXT_END, $calendar['datesChecked']));

		$cDistributionNext = DistributionLib::getByPeriod($eStructure, self::NEXT_START, self::NEXT_END);
		$cDistributionHeld = $cDistributionNext->find(fn(Distribution $eDistribution) => in_array($eDistribution['shopDate']['deliveryDate'], [self::NEXT_START, '2027-12-23', self::NEXT_END], TRUE) === FALSE);

		$eProducer = $this->link($this->structureFirst);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);
		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionNext, $cDistributionHeld);

		$eContract = $this->contract($eProducer, $startAt, $endAt);

		return [$eProducer, ContractLib::getByProducerAndId($eProducer, $eContract['id'])];

	}

	/** Le règlement à l'échéancier, aux `$paymentDates`, posé sur le contrat. */
	private function pay(Contract $eContract, array $paymentDates): Contract {

		$eContract['cDistribution'] = ContractLib::getDistributionsByContract($eContract);

		$fw = new \FailWatch();

		$eContract->build(['paymentMode', 'paymentDates'], [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => $paymentDates
		], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('règlement refusé : '.json_encode($fw->get())));

		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		return ContractLib::getByProducerAndId($eContract['producer'], $eContract['id']);

	}

	/**
	 * Des distributions tenues à ces dates, comme `DistributionHolderLib::getUpcomingByProducer()` les
	 * rend, chacune avec un identifiant tiré de sa date.
	 */
	private function held(array $dates): \Collection {

		sort($dates);

		return new \Collection(array_map(fn(string $date) => new Distribution(['id' => (int)str_replace('-', '', $date), 'shopDate' => new \shop\Date(['deliveryDate' => $date])]), $dates));

	}

	/** Les jeudis de `$from` à `$to`, `$from` étant un jeudi. */
	private function thursdays(string $from, string $to): array {

		$dates = [];

		for($date = new \DateTimeImmutable($from); $date->format('Y-m-d') <= $to; $date = $date->modify('+7 days')) {
			$dates[] = $date->format('Y-m-d');
		}

		return $dates;

	}

	/** Ce que la page du panneau de duplication prépare. */
	private function data(?\Action $action): \stdClass {

		$this->assertTrue($action instanceof \ViewAction, 'le panneau de duplication ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le panneau de duplication, rendu sur ce que sa page prépare. */
	private function panel(\stdClass $data): string {

		// Rendu par l'UI et non par la vue : `view/contract.v.php` et `view/subscription.v.php`
		// déclarent tous deux `updateProduct`, et le registre des vues lève sur un nom pris deux fois
		// quand la passe complète a déjà chargé l'autre fichier.
		if($data->eProducer['holds'] === 0) {
			return new ContractUi()->duplicateMissing($data->e, $data->eProducer, $data->eStructureAmap)->body;
		}

		return new ContractUi()->duplicate($data->e, $data->eContractNext, $data->cDistributionNext)->body;

	}

	/** Le dernier contrat créé sur ce rattachement. */
	private function last(Producer $eProducer): Contract {

		return Contract::model()
			->select(['id', 'name', 'startAt', 'endAt', 'paymentDates'])
			->whereProducer($eProducer)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Un rattachement actif de la structure passée, sur l'AMAP du décor. */
	private function link(int $structure): Producer {

		// Construit à la main comme dans `ContractTest::link()` : l'étape `joinable` de `build()` lit
		// la liste des structures que l'écran de rattachement propose, et ce décor n'éprouve pas le
		// rattachement, seulement ce qui se passe une fois qu'il existe.
		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Un contrat brouillon, relu avec la sélection que les portes et les Lib attendent. */
	private function contract(Producer $eProducer, string $startAt, string $endAt): Contract {

		// Un contrat ne s'ouvre que chez qui tient une date : le producteur qui n'en tient encore aucune
		// en reçoit une, loin de la période passée (`holdDate()`).
		if(DistributionHolderLib::countUpcomingByProducer($eProducer) === 0) {
			$this->holdDate($eProducer);
		}

		// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`), sur une copie :
		// le rattachement de l'appelant ne garde pas un compte que ses dates peuvent démentir ensuite.
		$eProducer = clone $eProducer;
		$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest G4 '.uniqid(),
			'profile' => Contract::SEASON_BASKET,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('contrat refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	private function readSaleDelay(Contract $eContract): int {

		return Contract::model()
			->select('saleDelay')
			->whereId($eContract['id'])
			->getValue('saleDelay');

	}

	/** Un contrat à copier, hors base, sans clôture ni échéance. */
	private function original(string $name, string $startAt, string $endAt): Contract {

		return new Contract([
			'name' => $name,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'subscriptionEndAt' => NULL,
			'paymentDates' => NULL
		]);

	}

}
?>
