<?php
namespace journal;

/**
 * La date de survenance d'une écriture (`Operation.occurredAt`) : posée à la date d'écriture par les deux seuls points
 * qui insèrent une écriture (`OperationLib::create()`, `createCollection()`), gardée quand l'appelant la donne, déplacée
 * avec une date d'écriture corrigée tant qu'elle lui était égale (`OperationLib::update()`). Le FEC la dit dans
 * EcritureLib quand elle diffère de EcritureDate, et seulement alors, sans toucher PieceDate (`FecLib::generate()`).
 *
 * Aucun chemin ne redate encore une écriture : une survenance distincte se pose ici par le Lib, à la création.
 *
 * Lancement : dev/test package=journal file=OperationOccurredAt
 */
class OperationOccurredAtTest extends \account\AccountingTest {

	private const DATE = '2026-03-12';
	private const DATE_OCCURRED = '2026-02-27';

	private \financialYear\FinancialYear $eFinancialYear;

	public function testEveryWriteFillsTheOccurrenceDate(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			// Les quatre régimes écrivent dans la même transaction : chacun reconnaît ses écritures à son libellé
			$tag = '(test survenance, '.$regime.')';

			$this->setRegime($accountingMode, $hasVat);

			$eOperation = $this->createFromValues('Semences '.$tag);
			$this->assertEquals(self::DATE, $this->read($eOperation['id'])['occurredAt'], $regime.' : une écriture saisie prend sa date d\'écriture');

			$cOperation = new \Collection([
				$this->newOperation('Clôture sans survenance '.$tag),
				$this->newOperation('Clôture avec survenance '.$tag, self::DATE_OCCURRED),
			]);

			OperationLib::createCollection($cOperation);

			$cOperationRead = Operation::model()
				->select(['description', 'date', 'occurredAt'])
				->whereDescription('LIKE', 'Clôture % '.$tag)
				->getCollection(index: 'description');

			$this->assertEquals(self::DATE, $cOperationRead['Clôture sans survenance '.$tag]['occurredAt'], $regime.' : une écriture produite d\'un coup prend sa date d\'écriture');
			$this->assertEquals(self::DATE_OCCURRED, $cOperationRead['Clôture avec survenance '.$tag]['occurredAt'], $regime.' : une survenance donnée est gardée');

		});

	}

	public function testACorrectedDateMovesTheOccurrenceThatEqualedIt(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			// Les quatre régimes écrivent dans la même transaction : chacun reconnaît ses écritures à son libellé
			$tag = '(test survenance, '.$regime.')';

			$this->setRegime($accountingMode, $hasVat);

			$eOperation = $this->createFromValues('Engrais '.$tag);

			$eOperation['date'] = '2026-03-20';
			OperationLib::update($eOperation, ['date']);

			$this->assertEquals('2026-03-20', $this->read($eOperation['id'])['occurredAt'], $regime.' : la survenance égale à la date suit la date corrigée');

			// Le panneau renvoie la date à chaque enregistrement, même inchangée
			OperationLib::update($eOperation, ['date']);

			$this->assertEquals('2026-03-20', $this->read($eOperation['id'])['occurredAt'], $regime.' : une date renvoyée sans changement ne change rien');

			$eOperationDistinct = $this->newOperation('Fioul '.$tag, self::DATE_OCCURRED);
			OperationLib::create($eOperationDistinct);

			$eOperationDistinct['date'] = '2026-03-25';
			OperationLib::update($eOperationDistinct, ['date']);

			$eOperationRead = $this->read($eOperationDistinct['id']);
			$this->assertEquals('2026-03-25', $eOperationRead['date'], $regime.' : la date d\'écriture est corrigée');
			$this->assertEquals(self::DATE_OCCURRED, $eOperationRead['occurredAt'], $regime.' : une survenance distincte garde le jour de l\'opération');

		});

	}

	/**
	 * Le panneau d'une écriture réécrit ses lignes et recrée celles que le produit dérive, comme la TVA
	 * (`OperationLib::prepareOperations()`, `'update'`) ; quand le groupe ne se réécrit pas en place, il le
	 * reconstruit entier. Une survenance distincte reste à tout le groupe dans les deux cas.
	 */
	public function testAPanelCorrectionKeepsADistinctOccurrenceOnTheWholeGroup(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			// Les quatre régimes écrivent dans la même transaction : chacun reconnaît ses écritures à son libellé
			$tag = '(test survenance, '.$regime.')';

			$this->setRegime($accountingMode, $hasVat);

			foreach(['en place' => FALSE, 'reconstruit' => TRUE] as $way => $rebuild) {

				$eOperation = $this->createByEntry('Bâche '.$way.' '.$tag, $hasVat);

				// Sans build() : aucun geste ne sépare encore la survenance de la date, le cas pose celle qu'un redatage laisserait
				Operation::model()
					->whereHash($eOperation['hash'])
					->update(['occurredAt' => self::DATE_OCCURRED]);

				$cOperation = OperationLib::prepareOperations($this->eStructure, $this->buildInput($eOperation, '2026-03-20', $hasVat, $rebuild), 'update');

				$this->assertTrue($cOperation->notEmpty(), $regime.', '.$way.' : la correction est enregistrée');

				$cOperationGroup = Operation::model()
					->select(['date', 'occurredAt', 'operation'])
					->whereHash($cOperation->first()['hash'])
					->getCollection();

				$this->assertEquals($hasVat ? 1 : 0, $cOperationGroup->find(fn(Operation $e) => $e['operation']->notEmpty())->count(), $regime.', '.$way.' : la TVA est dérivée quand la structure est assujettie');
				$this->assertEquals(['2026-03-20'], array_values(array_unique($cOperationGroup->getColumn('date'))), $regime.', '.$way.' : la date du groupe est corrigée');
				$this->assertEquals([self::DATE_OCCURRED], array_values(array_unique($cOperationGroup->getColumn('occurredAt'))), $regime.', '.$way.' : tout le groupe garde la survenance, TVA recréée et ligne ajoutée comprises');

			}

		});

	}

	/**
	 * Le FEC est un document remis à l'administration : son libellé porte la survenance quand elle diffère, et la date
	 * de la pièce reste celle de la pièce (LPF, art. A47 A-1).
	 */
	public function testTheFecSaysTheOccurrenceOnlyWhenItDiffers(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			// Les quatre régimes écrivent dans la même transaction : chacun reconnaît ses écritures à son libellé
			$tag = '(test survenance, '.$regime.')';

			$this->setRegime($accountingMode, $hasVat);

			OperationLib::create($this->newOperation('Paille '.$tag));
			OperationLib::create($this->newOperation('Ficelle '.$tag, self::DATE_OCCURRED, documentDate: '2026-03-01'));

			$fec = \financialYear\FecLib::generate($this->eFinancialYear, from: self::DATE, to: self::DATE);
			$headers = array_flip($fec[0]);

			$rows = [];

			foreach(array_slice($fec, 1) as $row) {
				if(str_contains($row[$headers['EcritureLib']], $tag)) {
					$rows[] = $row;
				}
			}

			$this->assertEquals(2, count($rows), $regime.' : les deux écritures du cas sont au FEC');

			$labels = array_column($rows, $headers['EcritureLib']);
			sort($labels);

			$this->assertEquals([
				'Ficelle '.$tag.', survenance le 27/02/2026',
				'Paille '.$tag,
			], $labels, $regime.' : EcritureLib porte la survenance quand elle diffère, et seulement alors');

			foreach($rows as $row) {
				$this->assertEquals('20260312', $row[$headers['EcritureDate']], $regime.' : EcritureDate reste la date de comptabilisation');
			}

			$pieceDates = array_column($rows, $headers['PieceDate'], $headers['EcritureLib']);
			$this->assertEquals('20260301', $pieceDates['Ficelle '.$tag.', survenance le 27/02/2026'], $regime.' : PieceDate reste la date de la pièce');

		});

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$this->eFinancialYear = $this->financialYearByYear('2026');

		$this->setClock(self::DATE.' 10:00:00');

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures, et
		// l'assujettissement se choisit dans la configuration, que le cas ne fait que lire
		$values = [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		];

		\financialYear\FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update($values);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->eFinancialYear = $this->financialYearByYear('2026');

	}

	private function createFromValues(string $description): Operation {

		return OperationLib::createFromValues([
			'financialYear' => $this->eFinancialYear['id'],
			'date' => self::DATE,
			'accountNumber' => '606',
			'accountLabel' => \account\AccountLabelLib::pad('606'),
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => $description,
			'type' => Operation::DEBIT,
			'amount' => 12.0,
			'vatRate' => 0.0,
		]);

	}

	/** Une saisie par le chemin du formulaire, qui dérive la TVA quand la structure est assujettie. */
	private function createByEntry(string $description, bool $hasVat): Operation {

		$cOperation = OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $this->eFinancialYear['id'],
			'date' => [0 => self::DATE],
			'accountNumber' => [0 => '60611'],
			'accountLabel' => [0 => \account\AccountLabelLib::pad('60611')],
			'description' => [0 => $description],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 100.00],
			'vatRate' => [0 => $hasVat ? 20.0 : 0.0],
			'vatValue' => [0 => $hasVat ? 20.0 : 0.0],
		]);

		return OperationLib::getById($cOperation->first()['id']);

	}

	/**
	 * Le POST du panneau. Un identifiant posté qui n'est pas du groupe fait reconstruire le groupe entier
	 * (`OperationLib::acceptUpdateInPlace()`) : la seconde ligne, ajoutée au panneau, sert à cela.
	 */
	private function buildInput(Operation $eOperation, string $date, bool $hasVat, bool $rebuild): array {

		$input = [
			'hash' => $eOperation['hash'],
			'financialYear' => $eOperation['financialYear']['id'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $date],
			'accountNumber' => [0 => $eOperation['accountNumber']],
			'accountLabel' => [0 => $eOperation['accountLabel']],
			'description' => [0 => $eOperation['description']],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => $eOperation['type']],
			'amount' => [0 => (float)$eOperation['amount']],
			'vatRate' => [0 => $hasVat ? 20.0 : 0.0],
			'vatValue' => [0 => $hasVat ? 20.0 : 0.0],
		];

		if($rebuild) {
			$input['id'][1] = 999999999;
			$input['date'][1] = $date;
			$input['accountNumber'][1] = '60612';
			$input['accountLabel'][1] = \account\AccountLabelLib::pad('60612');
			$input['description'][1] = $eOperation['description'];
			$input['document'][1] = '';
			$input['thirdParty'][1] = '';
			$input['type'][1] = Operation::DEBIT;
			$input['amount'][1] = 10.00;
			$input['vatRate'][1] = 0.0;
			$input['vatValue'][1] = 0.0;
		}

		return $input;

	}

	private function newOperation(string $description, ?string $occurredAt = NULL, ?string $documentDate = NULL): Operation {

		$eOperation = new Operation([
			'financialYear' => $this->eFinancialYear,
			'date' => self::DATE,
			'accountNumber' => '606',
			'accountLabel' => \account\AccountLabelLib::pad('606'),
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => $description,
			'documentDate' => $documentDate,
			'type' => Operation::DEBIT,
			'amount' => 12.0,
		]);

		if($occurredAt !== NULL) {
			$eOperation['occurredAt'] = $occurredAt;
		}

		return $eOperation;

	}

	private function read(int $id): Operation {

		return Operation::model()
			->select(['date', 'occurredAt'])
			->whereId($id)
			->get();

	}

}
?>
