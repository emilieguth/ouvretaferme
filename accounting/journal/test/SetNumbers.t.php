<?php
namespace journal;

/**
 * Numéroter les écritures qui n'ont pas encore de numéro ne doit pas déplacer le compteur.
 *
 * Le défaut : setNumbers() parcourait TOUTES les écritures de l'exercice et incrémentait son
 * compteur à chaque groupe rencontré, y compris ceux qui portaient déjà un numéro — l'UPDATE étant
 * filtré sur `number IS NULL`, ces groupes-là n'étaient pas renumérotés, mais ils consommaient
 * quand même un numéro. Sur un exercice vierge, le cas de la clôture, ça ne se voyait pas. Sur un
 * exercice déjà numéroté qu'on complète après coup, les numéros neufs partaient très au-delà du
 * dernier attribué : mesuré 1075 et 1076 sur un exercice dont le dernier numéro était 537.
 *
 * Le test reproduit exactement cette situation : on numérote tout, on ajoute une écriture, on
 * renumérote. Sur un exercice où rien n'est encore numéroté, le compteur bogué donnerait le même
 * résultat que le compteur correct — d'où la première passe, sans laquelle le test ne prouve rien.
 *
 * La numérotation passe par un seul chemin, `OperationLib::lockWhere()`, que la clôture (`setNumbers()`), le
 * verrouillage jusqu'à une date et celui d'une déclaration de TVA empruntent tous. Les cas suivants éprouvent
 * ce que l'obligation `entry-numbering` du registre lui demande : aucun numéro consommé à vide, aucun numéro
 * pris deux fois. Ils partent d'un exercice que OTF numérote lui-même : un exercice repris d'un FEC garde la
 * numérotation du cabinet, trous compris, et n'éprouve rien.
 *
 * Lancement : dev/test package=journal file=SetNumbers
 */
class SetNumbersTest extends \account\AccountingTest {

	/** Le code MySQL de « Lock wait timeout exceeded », que `Database::handleFailure()` ne nomme pas. */
	const LOCK_WAIT_TIMEOUT = 1205;

	/**
	 * Le libellé des lignes qu'une seconde connexion valide hors de la transaction du test : le rollback ne les
	 * couvre pas, elles se retirent par lui après chaque cas, et au lancement suivant si un processus tué n'a pas
	 * atteint son tearDown().
	 */
	const DESCRIPTION_COMMITTED = 'Numéro validé par une seconde connexion';

	public function init(): void {

		parent::init();

		$this->clean();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->clean();

	}

	protected function clean(): void {

		// Hors du Lib : ces lignes ont été validées par une seconde connexion, que le rollback du test ne couvre
		// pas, et une ligne numérotée est intangible pour OperationLib::delete(). Rien n'est à vérifier par build().
		Operation::model()
			->whereDescription(self::DESCRIPTION_COMMITTED)
			->delete();

	}

	/** L'exercice ouvert de la structure, à condition que OTF le numérote lui-même. */
	protected function getFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure #'.static::STRUCTURE);
		}

		if(\financialYear\Import::model()->whereFinancialYear($eFinancialYear)->exists()) {
			throw new \Exception('L\'exercice #'.$eFinancialYear['id'].' a été repris d\'un FEC : sa numérotation est celle du cabinet');
		}

		return $eFinancialYear;

	}

	/** `numberHashes()` est privée, pour que rien ne numérote hors du verrou de l'exercice. */
	protected function numberHashes(\financialYear\FinancialYear $eFinancialYear, array $hashes, int $number): int {
		return new \ReflectionMethod(OperationLib::class, 'numberHashes')->invoke(NULL, $eFinancialYear, $hashes, $number);
	}

	protected function getNumber(string $hash): ?int {

		return Operation::model()
			->whereHash($hash)
			->getValue('number');

	}

	/**
	 * Rend le code d'erreur MySQL qu'une connexion neuve rencontre en demandant la ligne de l'exercice, ou NULL si
	 * elle l'obtient. Même sonde que `framework/dev/test/RowLock.t.php`.
	 */
	protected function lockConcurrently(\financialYear\FinancialYear $eFinancialYear): ?int {

		$mFinancialYear = \financialYear\FinancialYear::model();

		$database = new \Database('financialYear');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');
		$database->beginTransaction();

		try {

			$rs = $database->select('SELECT id FROM `'.$mFinancialYear->getDatabase().'`.`'.$mFinancialYear->getTable().'` WHERE id = '.(int)$eFinancialYear['id'].' FOR UPDATE');
			$rs->closeCursor();

			return NULL;

		} catch(\PDOException $e) {

			return (int)($e->errorInfo[1] ?? 0);

		} finally {

			$database->rollBack();

		}

	}

	public function testNewOperationTakesTheNumberRightAfterTheLastOne(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure #'.static::STRUCTURE);
		}

		HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 100.0],
			['401', Operation::CREDIT, 100.0],
		]);
		HistoryFixtureTest::operations($eFinancialYear, [
			['512', Operation::DEBIT, 50.0],
			['706', Operation::CREDIT, 50.0],
		]);

		// Première passe : l'exercice est entièrement numéroté, comme après une clôture.
		OperationLib::setNumbers($eFinancialYear);

		$lastNumber = OperationLib::getLastValidationNumber($eFinancialYear);

		$this->assertTrue($lastNumber > 0, 'l\'exercice porte des écritures numérotées');

		// Un compte pris dans le plan de la structure, et non sur la dernière écriture de l'exercice :
		// celle-ci dépend de ce que les essais manuels y ont laissé, alors que le plan est stable.
		$eAccount = \account\Account::model()
			->select(['id', 'class', 'journalCode'])
			->sort(['class' => SORT_ASC])
			->get();

		if($eAccount->empty()) {
			throw new \Exception('Plan comptable vide sur la structure #'.static::STRUCTURE);
		}

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eAccount['journalCode']['id'] ?? JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $eAccount['class'],
			'accountLabel' => str_pad($eAccount['class'], 8, '0'),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test de numérotation',
			'document' => 'Test de numérotation',
			'amount' => 1.00,
			'type' => Operation::DEBIT,
			'vatRate' => 0,
		]);

		$this->assertEquals(NULL, $eOperation['number'], 'une écriture neuve n\'a pas encore de numéro');

		OperationLib::setNumbers($eFinancialYear);

		$eOperationNumbered = Operation::model()
			->select(['number'])
			->whereId($eOperation['id'])
			->get();

		$this->assertEquals($lastNumber + 1, $eOperationNumbered['number'], 'le numéro suit immédiatement le dernier attribué');
		$this->assertEquals($lastNumber + 1, OperationLib::getLastValidationNumber($eFinancialYear), 'et le compteur de l\'exercice n\'a avancé que d\'un');

	}

	public function testAMissingHashTakesNoNumber(): void {

		$eFinancialYear = $this->getFinancialYear();

		$hashFirst = HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 100.0],
			['401', Operation::CREDIT, 100.0],
		])->first()['hash'];

		$hashSecond = HistoryFixtureTest::operations($eFinancialYear, [
			['512', Operation::DEBIT, 50.0],
			['706', Operation::CREDIT, 50.0],
		])->first()['hash'];

		$number = OperationLib::getLastValidationNumber($eFinancialYear);

		// Le hash du milieu a été choisi puis dissocié avant d'être numéroté : il ne porte plus aucune ligne.
		$hashMissing = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);

		$numberLast = $this->numberHashes($eFinancialYear, [$hashFirst, $hashMissing, $hashSecond], $number);

		$this->assertEquals($number + 1, $this->getNumber($hashFirst), 'le premier groupe prend le numéro qui suit le dernier');
		$this->assertEquals($number + 2, $this->getNumber($hashSecond), 'le groupe disparu n\'a pas consommé de numéro');
		$this->assertEquals($number + 2, $numberLast, 'le dernier numéro rendu est celui du second groupe');
		$this->assertEquals($number + 2, OperationLib::getLastValidationNumber($eFinancialYear), 'la suite de l\'exercice reste continue');

	}

	public function testAnAlreadyNumberedGroupIsNotRenumbered(): void {

		$eFinancialYear = $this->getFinancialYear();

		$hash = HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 10.0],
			['401', Operation::CREDIT, 10.0],
		])->first()['hash'];

		OperationLib::setNumbers($eFinancialYear);

		$number = $this->getNumber($hash);
		$numberLast = OperationLib::getLastValidationNumber($eFinancialYear);

		$this->assertEquals($numberLast, $this->numberHashes($eFinancialYear, [$hash], $numberLast), 'un groupe déjà numéroté ne consomme rien');
		$this->assertEquals($number, $this->getNumber($hash), 'et garde son numéro');

	}

	public function testLockUntilDateStopsAtTheRequestedEntry(): void {

		$eFinancialYear = $this->getFinancialYear();

		OperationLib::setNumbers($eFinancialYear);

		$number = OperationLib::getLastValidationNumber($eFinancialYear);

		// Deux écritures du même jour : le verrouillage s'arrête à celle qu'on lui désigne.
		$cOperationFirst = HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 20.0],
			['401', Operation::CREDIT, 20.0],
		]);

		$cOperationSecond = HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 30.0],
			['401', Operation::CREDIT, 30.0],
		]);

		$numbered = OperationLib::lockUntilDate($eFinancialYear, $eFinancialYear['startDate'], $cOperationFirst->last()['id']);

		$this->assertEquals(1, $numbered, 'un seul groupe numéroté');
		$this->assertEquals($number + 1, $this->getNumber($cOperationFirst->first()['hash']), 'l\'écriture désignée suit le dernier numéro');
		$this->assertEquals(NULL, $this->getNumber($cOperationSecond->first()['hash']), 'l\'écriture d\'après reste à numéroter');

	}

	public function testEachRegimeNumbersAtTheClosingOnly(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			// Le régime se lit sur l'exercice que reçoit la numérotation. L'assujettissement n'y change rien :
			// aucun chemin de la numérotation ne le lit.
			$eFinancialYearRegime = clone $eFinancialYear;
			$eFinancialYearRegime['accountingMode'] = $accountingMode;

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			OperationLib::setNumbers($eFinancialYearRegime);

			$number = OperationLib::getLastValidationNumber($eFinancialYearRegime);

			$hash = HistoryFixtureTest::operations($eFinancialYearRegime, [
				['607', Operation::DEBIT, 40.0],
				['401', Operation::CREDIT, 40.0],
			])->first()['hash'];

			$numbered = OperationLib::lockUntilDate($eFinancialYearRegime, $eFinancialYearRegime['endDate'], NULL);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(0, $numbered, $label.' : le livre des recettes ne verrouille rien en cours d\'exercice');
				$this->assertEquals(NULL, $this->getNumber($hash), $label.' : l\'écriture reste sans numéro');
			} else {
				$this->assertEquals(1, $numbered, $label.' : le verrouillage numérote l\'écriture');
				$this->assertEquals($number + 1, $this->getNumber($hash), $label.' : à la suite du dernier numéro');
			}

			OperationLib::setNumbers($eFinancialYearRegime);

			$this->assertEquals($number + 1, $this->getNumber($hash), $label.' : la clôture numérote, livre des recettes compris');

		});

	}

	public function testTheFinancialYearIsLockedWhileNumbering(): void {

		$eFinancialYear = $this->getFinancialYear();

		HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 15.0],
			['401', Operation::CREDIT, 15.0],
		]);

		// Avant la numérotation, la ligne de l'exercice est libre : ce que la sonde mesure ensuite vient de la
		// numérotation, et non d'une écriture du décor.
		$this->assertEquals(NULL, $this->lockConcurrently($eFinancialYear), 'la ligne de l\'exercice est libre avant la numérotation');

		OperationLib::setNumbers($eFinancialYear);

		// Le commit de lockWhere() est imbriqué dans la transaction du test : le verrou tient jusqu'à son rollback.
		$this->assertEquals(self::LOCK_WAIT_TIMEOUT, $this->lockConcurrently($eFinancialYear), 'une autre numérotation du même exercice attend la première');

	}

	public function testTheNumberingReadsTheLastCommittedNumber(): void {

		$eFinancialYear = $this->getFinancialYear();

		$cOperation = HistoryFixtureTest::operations($eFinancialYear, [
			['607', Operation::DEBIT, 25.0],
			['401', Operation::CREDIT, 25.0],
		]);

		$hash = $cOperation->first()['hash'];

		// Une lecture simple fige l'instantané du test, comme la clôture et la déclaration de TVA le font avant de numéroter.
		$number = OperationLib::getLastValidationNumber($eFinancialYear);

		// Une autre connexion valide entre-temps le numéro N + 5, sur la copie d'une ligne du décor. La ligne se lit
		// depuis la transaction du test, la seule qui la voie, et s'insère telle quelle : un INSERT ... SELECT de
		// l'autre connexion lirait en verrouillant, et buterait sur les lignes que le test tient encore. Hors du Lib :
		// la copie reprend une ligne que build() a déjà validée, seuls son hash et son numéro changent, et un Lib
		// écrirait dans la transaction du test au lieu de valider ailleurs.
		$mOperation = Operation::model();
		$table = '`'.$mOperation->getDatabase().'`.`'.$mOperation->getTable().'`';

		$row = $mOperation->pdo()->select('SELECT * FROM '.$table.' WHERE id = '.(int)$cOperation->first()['id'])->fetch(\PDO::FETCH_ASSOC);

		$database = new \Database('journal');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');

		unset($row['id']);
		$row['number'] = $number + 5;
		$row['hash'] = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$row['description'] = self::DESCRIPTION_COMMITTED;

		$columns = array_map(fn(string $column) => '`'.$column.'`', array_keys($row));
		$values = array_map(fn($value) => ($value === NULL) ? 'NULL' : $database->quote((string)$value), array_values($row));

		$database->beginTransaction();

		try {

			$database->exec('INSERT INTO '.$table.' ('.implode(', ', $columns).') VALUES ('.implode(', ', $values).')');
			$database->commit();

		} catch(\Throwable $e) {
			$database->rollBack();
			throw $e;
		}


		$this->assertEquals($number, OperationLib::getLastValidationNumber($eFinancialYear), 'l\'instantané du test ne voit pas le numéro validé par l\'autre connexion');

		OperationLib::setNumbers($eFinancialYear);

		$this->assertEquals($number + 6, $this->getNumber($hash), 'la numérotation part du dernier numéro validé, et non de l\'instantané');

	}

}
?>
