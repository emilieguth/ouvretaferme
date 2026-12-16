<?php
namespace bank;

/**
 * La période déclarée sans opération, posée sur un trou d'import (règles R-32 à R-39 de la
 * spécification du chantier import-bank-pdf, cas limites CL-66 à CL-77).
 *
 * Chaque méthode monte un compte neuf et ses imports dans le mois du jour du test : les trous qu'elle
 * lit sont les siens. Celui d'avant le premier import, qui part du début de l'exercice ouvert de la
 * structure hôte, est écarté par `getGap()`, qui cherche un trou par ses dates.
 *
 * Lancement : dev/test package=bank file=EmptyPeriod
 */
class EmptyPeriodTest extends BankFixtureTest {

	/** L'auteur des déclarations, fictif, hors des identifiants de la base. */
	const USER_AUTHOR = 910001;

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER_AUTHOR]));

	}

	/** L'utilisateur connecté est une propriété du processus, que le rollback n'annule pas. */
	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** R-32 : la déclaration couvre le trou entier ; R-34 : le trou disparaît de la liste et de la chronologie. */
	public function testAGapIsDeclared(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 5);
		$this->createAccountImport(Import::FULL, 11, 15);

		$this->assertEquals(TRUE, $this->getGap(6, 10)['declarable'] ?? NULL, 'le trou du 6 au 10 se déclare');

		[$eEmptyPeriod, $fw] = $this->declare(6, 10);

		$this->assertTrue($fw->ok() and $eEmptyPeriod->notEmpty(), 'la déclaration est posée');
		$this->assertEquals(NULL, $this->getGap(6, 10), 'le trou ne se signale plus');
		$this->assertEquals(
			[['from' => $this->getDay(6), 'to' => $this->getDay(10)]],
			ImportLib::getGaps($this->getCoveringImports(), $this->getDay(1)),
			'les imports seuls laissent le trou : la déclaration ne couvre rien pour l\'import (R-35)'
		);

		$periods = array_values(array_filter(
			ImportLib::getChronology($this->getBankAccount())['periods'],
			fn(array $period) => $period['emptyPeriod']->notEmpty()
		));

		$this->assertEquals(1, count($periods), 'la déclaration se range dans la chronologie (R-37)');
		$this->assertEquals([$this->getDay(6), $this->getDay(10)], [$periods[0]['from'], $periods[0]['to']], 'à sa période');
		$this->assertTrue($periods[0]['emptyPeriod']['createdBy']->notEmpty(), 'avec son auteur');

	}

	/** R-32 : une partie de trou, ou une période qui déborde sur un import, ne se déclare pas. */
	public function testOnlyAnExactGapIsDeclared(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 5);
		$this->createAccountImport(Import::FULL, 11, 15);

		foreach([[6, 9], [7, 10], [3, 10], [6, 12]] as [$from, $to]) {

			[$eEmptyPeriod, $fw] = $this->declare($from, $to);

			$this->assertTrue($eEmptyPeriod->empty() and $fw->has('EmptyPeriod::endDate.gap'), 'du '.$from.' au '.$to.', la période n\'est pas un trou du compte');

		}

		[, $fw] = $this->declare(6, 10);
		$this->assertTrue($fw->ok(), 'le trou exact se déclare');

		[$eEmptyPeriod, $fw] = $this->declare(6, 10);
		$this->assertTrue($eEmptyPeriod->empty() and $fw->has('EmptyPeriod::endDate.gap'), 'une seconde fois, il n\'est plus un trou');

	}

	/** R-32b, CL-77 : un refus de soldes qui recoupe le trou retire le geste, un refus d'autre compte non. */
	public function testARefusedBalanceForbidsTheDeclaration(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 5);
		$this->createAccountImport(Import::FULL, 11, 15);
		$this->createAccountImport(Import::REFUSED, refusal: Import::ACCOUNT, result: ['from' => $this->getDay(6), 'to' => $this->getDay(10)]);

		$this->assertEquals(TRUE, $this->getGap(6, 10)['declarable'] ?? NULL, 'un relevé d\'un autre compte ne dit rien de celui-ci');

		$this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(9), 'to' => $this->getDay(12)]);

		$this->assertEquals(FALSE, $this->getGap(6, 10)['declarable'] ?? NULL, 'un relevé refusé pour ses soldes recoupe le trou');

		[$eEmptyPeriod, $fw] = $this->declare(6, 10);

		$this->assertTrue($eEmptyPeriod->empty() and $fw->has('EmptyPeriod::endDate.gap'), 'et la déclaration est refusée, même postée à la main');

	}

	/**
	 * G2 (décidé le 2026-11-03) : un trou reste d'un seul tenant dans la chronologie, comme dans la liste des
	 * opérations (X1), et porte les relevés refusés qui le recoupent, cause du trou ; un refus qui n'en
	 * recoupe aucun garde sa propre période. Un refus qui ne touche que le premier ou le dernier jour du
	 * trou le recoupe, comme un refus d'un jour sur un trou d'un jour (CL-55).
	 */
	public function testARefusedStatementGoesUnderItsGap(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 3);
		$this->createAccountImport(Import::FULL, 7, 9);
		$this->createAccountImport(Import::FULL, 13, 15);
		$this->createAccountImport(Import::FULL, 19, 21);
		$this->createAccountImport(Import::FULL, 25, 25);
		$this->createAccountImport(Import::FULL, 27, 28);
		$eImport4 = $this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(4), 'to' => $this->getDay(6)]);
		$eImport10 = $this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(10), 'to' => $this->getDay(10)]);
		$eImport18 = $this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(18), 'to' => $this->getDay(18)]);
		$eImport22 = $this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(22), 'to' => $this->getDay(23)]);
		$eImport23 = $this->createAccountImport(Import::REFUSED, refusal: Import::TOTALS, result: ['from' => $this->getDay(23), 'to' => $this->getDay(23)]);
		$eImport26 = $this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(26), 'to' => $this->getDay(26)]);
		$eImport14 = $this->createAccountImport(Import::REFUSED, refusal: Import::BALANCE, result: ['from' => $this->getDay(14), 'to' => $this->getDay(14)]);

		$periods = ImportLib::getChronology($this->getBankAccount())['periods'];

		$gaps = [];

		foreach($periods as $period) {

			if($this->getPeriodKind($period) === 'trou' and $period['from'] >= $this->getDay(1)) {
				$ids = $period['cImportRefused']->getIds();
				sort($ids);
				$gaps[] = [$period['from'], $period['to'], $ids];
			}

		}

		$ids22 = [$eImport22['id'], $eImport23['id']];
		sort($ids22);

		$this->assertEquals(
			[
				[$this->getDay(26), $this->getDay(26), [$eImport26['id']]],
				[$this->getDay(22), $this->getDay(24), $ids22],
				[$this->getDay(16), $this->getDay(18), [$eImport18['id']]],
				[$this->getDay(10), $this->getDay(12), [$eImport10['id']]],
				[$this->getDay(4), $this->getDay(6), [$eImport4['id']]],
			],
			$gaps,
			'chaque trou reste entier, sous lui les refus qui le recoupent : deux qui se chevauchent, un sur son premier jour, un sur son dernier, un d\'un jour sur un trou d\'un jour'
		);

		$refused = array_values(array_map(
			fn(array $period) => [$period['from'], $period['to'], $period['import']['id']],
			array_filter($periods, fn(array $period) => $this->getPeriodKind($period) === Import::REFUSED)
		));

		$this->assertEquals([[$this->getDay(14), $this->getDay(14), $eImport14['id']]], $refused, 'seul le refus posé sur des jours couverts garde sa période');

		$this->assertEquals(
			[[$this->getDay(4), $this->getDay(6)], [$this->getDay(10), $this->getDay(12)], [$this->getDay(16), $this->getDay(18)], [$this->getDay(22), $this->getDay(24)], [$this->getDay(26), $this->getDay(26)]],
			array_values(array_filter(array_map(fn(array $gap) => [$gap['from'], $gap['to']], ImportLib::getGapsByAccount($this->getBankAccount())), fn(array $gap) => $gap[0] >= $this->getDay(1))),
			'la liste des opérations garde les mêmes trous'
		);

	}

	/** R-36, CL-68, CL-69 : la déclaration disparaît quand des imports couvrent toute sa période, pas avant. */
	public function testTheDeclarationDisappearsOnceFullyCovered(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 5);
		$this->createAccountImport(Import::FULL, 11, 15);

		$this->declare(6, 10);

		$this->createAccountImport(Import::PARTIAL, 6, 8);
		ImportLib::afterImport($this->eStructure, $this->getBankAccount(), new \Collection(), []);

		$this->assertEquals(1, EmptyPeriodLib::getByAccount($this->getBankAccount())->count(), 'couverte en partie, elle reste entière');
		$this->assertEquals(NULL, $this->getGap(9, 10), 'et retient encore le reste du trou');

		$this->createAccountImport(Import::PROCESSING);
		$this->createAccountImport(Import::REFUSED, refusal: Import::UNREADABLE, result: ['from' => $this->getDay(9), 'to' => $this->getDay(10)]);
		ImportLib::afterImport($this->eStructure, $this->getBankAccount(), new \Collection(), []);

		$this->assertEquals(1, EmptyPeriodLib::getByAccount($this->getBankAccount())->count(), 'un relevé en lecture ou refusé ne couvre rien');

		$eImportEnd = $this->createAccountImport(Import::NONE, 9, 10);
		ImportLib::afterImport($this->eStructure, $this->getBankAccount(), new \Collection(), []);

		$this->assertTrue(EmptyPeriodLib::getByAccount($this->getBankAccount())->empty(), 'deux imports bout à bout la couvrent, un import sans opération compris : elle disparaît');

		ImportLib::delete(ImportLib::getById($eImportEnd['id']));

		$this->assertEquals(TRUE, $this->getGap(9, 10)['declarable'] ?? NULL, 'l\'import qui l\'a fait disparaître supprimé, ses jours redeviennent un trou ordinaire (R-38)');
		$this->assertTrue(EmptyPeriodLib::getByAccount($this->getBankAccount())->empty(), 'et la déclaration ne revient pas');

	}

	/** R-37 : retirer la déclaration fait réapparaître le trou. */
	public function testTheDeclarationIsWithdrawn(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 5);
		$this->createAccountImport(Import::FULL, 11, 15);

		[$eEmptyPeriod] = $this->declare(6, 10);

		EmptyPeriodLib::delete($eEmptyPeriod);

		$this->assertEquals(TRUE, $this->getGap(6, 10)['declarable'] ?? NULL, 'le trou réapparaît');

	}

	/** Le compte supprimé emporte ses déclarations. */
	public function testTheAccountTakesItsDeclarations(): void {

		if($this->assertDecorPresent($this->hasCoverage(), 'un exercice ouvert de la structure hôte qui commence au plus tard le premier jour du mois') === FALSE) {
			return;
		}

		$this->createAccountImport(Import::FULL, 1, 5);
		$this->createAccountImport(Import::FULL, 11, 15);

		$this->declare(6, 10);

		BankAccountLib::delete($this->getBankAccount());

		$this->assertEquals(0, EmptyPeriod::model()->whereAccount($this->getBankAccount())->count(), 'aucune déclaration ne reste sans son compte');

	}

	/** Hors d'un exercice ouvert, aucun trou ne se calcule (R-26) : le mois du test doit y tomber, ou chaque cas mentirait. */
	private function hasCoverage(): bool {

		$start = ImportLib::getCoverageStart(new \Collection());

		return ($start !== NULL and $start <= $this->getDay(1));

	}

	private function declare(int $from, int $to): array {

		$fw = new \FailWatch();

		$eEmptyPeriod = new EmptyPeriod();
		$eEmptyPeriod->build(EmptyPeriodLib::getPropertiesCreate(), [
			'account' => $this->getBankAccount()['id'],
			'startDate' => $this->getDay($from),
			'endDate' => $this->getDay($to),
		]);

		if($fw->ko()) {
			return [new EmptyPeriod(), $fw];
		}

		EmptyPeriodLib::create($eEmptyPeriod);

		return [$eEmptyPeriod, $fw];

	}

	private function getPeriodKind(array $period): string {

		if($period['emptyPeriod']->notEmpty()) {
			return 'declaration';
		} else if($period['import']->empty()) {
			return 'trou';
		} else {
			return $period['import']['status'];
		}

	}

	private function getGap(int $from, int $to): ?array {

		foreach(ImportLib::getGapsByAccount($this->getBankAccount()) as $gap) {

			if($gap['from'] === $this->getDay($from) and $gap['to'] === $this->getDay($to)) {
				return $gap;
			}

		}

		return NULL;

	}

	private function getCoveringImports(): \Collection {

		return Import::model()
			->select(['startDate', 'endDate', 'status'])
			->whereAccount($this->getBankAccount())
			->getCollection();

	}

	private function createAccountImport(string $status, ?int $from = NULL, ?int $to = NULL, ?string $refusal = NULL, array $result = []): Import {

		$eImport = new Import([
			'filename' => 'periode-'.uniqid().'.pdf',
			'account' => $this->getBankAccount(),
			'source' => Import::PDF,
			'status' => $status,
			'refusal' => $refusal,
			'startDate' => ($from === NULL) ? NULL : $this->getDay($from).' 00:00:00',
			'endDate' => ($to === NULL) ? NULL : $this->getDay($to).' 23:59:59',
			'processedAt' => ($status === Import::PROCESSING) ? NULL : \Clock::datetime(),
			// Un relevé lu porte toujours ses mouvements écartés, même aucun, comme StatementReadLib::write() les pose
			'result' => in_array($status, [Import::FULL, Import::PARTIAL, Import::NONE]) ? $result + ['coveredBy' => []] : $result,
		]);

		ImportLib::create($eImport);

		return $eImport;

	}

	private function getDay(int $day): string {

		return date('Y-m-', strtotime(\Clock::date())).sprintf('%02d', $day);

	}

}
?>
