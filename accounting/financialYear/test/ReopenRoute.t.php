<?php
namespace financialYear;

/**
 * La route `financialYear/:doReopen` refuse ce que l'écran refuse.
 *
 * L'écran ne propose de rouvrir un exercice que si `acceptReOpen()` l'accepte : moins de deux
 * exercices ouverts, et un exercice suivant vide ou encore sans date d'ouverture ni de clôture. La
 * route, elle, ne validait que `isClosed`, donc un POST direct rouvrait un exercice clos derrière un
 * suivant clôturé, ou en faisait un troisième ouvert. Relevé par Bug le 2026-10-01.
 *
 * La page est exécutée pour de vrai (\Page::execute), sur les exercices du décor F1 : 2024 et 2025
 * clos, 2026 ouvert, 2027 ouvert sans dates. Chaque cas en retire ou en ajoute un dans la
 * transaction, pour qu'une seule condition de `acceptReOpen()` le refuse.
 *
 * Lancement : dev/test package=financialYear file=ReopenRoute
 */
class ReopenRouteTest extends \account\AccountingTest {

	private function runReopen(FinancialYear $eFinancialYear): \Action {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		\user\ConnectionLib::setOnline($eUser);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		// StructureLib::load() lit REQUEST(), et la route write() lit POST('id')
		$postBefore = $_POST;
		$requestBefore = $_REQUEST;
		$_POST = ['id' => (string)$eFinancialYear['id']];
		$_REQUEST = $_POST + ['structure' => (string)static::STRUCTURE];

		try {
			\Page::execute([['financialYear/index', 'doReopen', [], NULL]], new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = $postBefore;
			$_REQUEST = $requestBefore;
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('financialYear/:doReopen n\'a levé aucune action');

	}

	private static function getByYear(int $year): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStartDate($year.'-01-01')
			->get();

	}

	private static function isOpen(FinancialYear $eFinancialYear): bool {
		return FinancialYear::model()->whereId($eFinancialYear['id'])->getValue('status') === FinancialYear::OPEN;
	}

	/**
	 * Un exercice clos isolé, sans exercice suivant, loin des années du décor.
	 *
	 * Le statut et la date de clôture s'écrivent par le modèle : `ClosingLib` générerait les
	 * écritures et l'archive d'une vraie clôture, alors que le test ne veut que l'état clos.
	 */
	private function createClosedYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => '1931-01-01',
			'endDate' => '1931-12-31',
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::ACCRUAL,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
		], origin: 'onboarding');

		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '1932-03-31']);

		return self::getByYear(1931);

	}

	/** Retire l'exercice 2027 du décor, ouvert sans dates, pour ramener les exercices ouverts à un seul. */
	private static function removeYear2027(): void {
		FinancialYear::model()->whereStartDate('2027-01-01')->delete();
	}

	/** Le décor porte-t-il ce que les cas supposent ? Sans quoi les refus ne prouveraient rien. */
	public function testFixture(): void {

		$this->assertEquals(FinancialYear::CLOSE, self::getByYear(2024)['status'], '2024 est clos');
		$this->assertEquals(FinancialYear::CLOSE, self::getByYear(2025)['status'], '2025 est clos');
		$this->assertEquals(2, FinancialYear::model()->whereStatus(FinancialYear::OPEN)->count(), 'deux exercices ouverts');

	}

	/** Le cas témoin : un exercice que l'écran accepte de rouvrir, la route le rouvre. */
	public function testReopenAccepted(): void {

		self::removeYear2027();
		$eFinancialYear = $this->createClosedYear();

		$this->assertTrue($eFinancialYear->acceptReOpen(), 'l\'écran propose de rouvrir 1931');
		$this->assertTrue($this->runReopen($eFinancialYear) instanceof \ReloadAction, 'la route rouvre 1931');
		$this->assertTrue(self::isOpen($eFinancialYear), '1931 est ouvert');

	}

	/**
	 * La réouverture laisse sa trace au journal de sécurisation (LPF, art. L. 13) : une ligne de l'événement, au
	 * module comptable, qui désigne l'exercice rouvert. La trace se lit après le dernier identifiant relevé avant
	 * la route, pour ne pas confondre une réouverture plus ancienne du décor avec celle du cas.
	 */
	public function testReopenIsTraced(): void {

		self::removeYear2027();
		$eFinancialYear = $this->createClosedYear();

		$logLastId = (int)\securing\Log::model()->getValue(new \Sql('MAX(id)'));

		$this->assertTrue($this->runReopen($eFinancialYear) instanceof \ReloadAction, 'la route rouvre 1931');

		$cLog = \securing\Log::model()
			->select(\securing\Log::getSelection())
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_REOPEN)
			->whereId('>', $logLastId)
			->getCollection();

		$this->assertEquals(1, $cLog->count(), 'une trace de réouverture, une seule');
		$this->assertEquals([\securing\Log::ACCOUNTING, $eFinancialYear['id']], [$cLog->first()['module'], $cLog->first()['data']['financialYear']['id']], 'au module comptable, sur l\'exercice rouvert');

	}

	/** Deux exercices ouverts : en rouvrir un troisième est refusé. */
	public function testReopenRefusedWithTwoOpenYears(): void {

		$eFinancialYear = $this->createClosedYear();

		$this->assertFalse($eFinancialYear->acceptReOpen(), 'l\'écran refuse un troisième exercice ouvert');
		$this->assertTrue($this->runReopen($eFinancialYear) instanceof \NotExpectedAction, 'la route refuse un troisième exercice ouvert');
		$this->assertFalse(self::isOpen($eFinancialYear), '1931 reste clos');

	}

	/** Un seul exercice ouvert, mais l'exercice suivant est clos : la réouverture est refusée. */
	public function testReopenRefusedBehindClosedNextYear(): void {

		self::removeYear2027();
		$eFinancialYear = self::getByYear(2024);

		$this->assertFalse($eFinancialYear->acceptReOpen(), 'l\'écran refuse de rouvrir 2024 derrière 2025 clos');
		$this->assertTrue($this->runReopen($eFinancialYear) instanceof \NotExpectedAction, 'la route refuse de rouvrir 2024 derrière 2025 clos');
		$this->assertFalse(self::isOpen($eFinancialYear), '2024 reste clos');

	}

	/**
	 * Ce qui refuse de rouvrir, une condition d'acceptReOpen() à la fois : l'exercice suivant clôturé, qui retire
	 * « Rouvrir », puis chaque raison que la fiche de la synthèse montre à la place de « Rouvrir ». L'exercice suivant clôturé une
	 * fois le reste, rouvert ou non : reopen() garde sa date de clôture.
	 */
	public function testReOpenLock(): void {

		$this->assertTrue(self::getByYear(2024)->isNextClosed(), '2024, derrière 2025 clos');
		$this->assertFalse(self::getByYear(2025)->isNextClosed(), '2025, devant 2026 jamais clôturé');
		$this->assertEquals(FinancialYear::REOPEN_LOCK_NEXT_OPENED, self::getByYear(2025)->getReOpenLock(), '2025, devant 2026 ouvert');
		$eFinancialYearIsolated = $this->createClosedYear();
		$this->assertEquals(FinancialYear::REOPEN_LOCK_OPEN_COUNT, $eFinancialYearIsolated->getReOpenLock(), '1931, avec deux exercices déjà ouverts');

		self::removeYear2027();
		FinancialYearLib::reopen(self::getByYear(2025));

		$this->assertTrue(self::getByYear(2024)->isNextClosed(), '2024, derrière 2025 rouvert');
		$this->assertFalse(self::getByYear(2024)->acceptReOpen(), 'que l\'écran refuse aussi');

		FinancialYear::model()->whereStartDate('2026-01-01')->delete();

		$this->assertFalse($eFinancialYearIsolated->isNextClosed(), '1931, sans exercice suivant');
		$this->assertEquals(NULL, $eFinancialYearIsolated->getReOpenLock(), '1931, avec 2025 seul ouvert, rien ne le refuse');

	}

}
?>
