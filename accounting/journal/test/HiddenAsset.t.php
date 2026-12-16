<?php
namespace journal;

/**
 * Le point de clôture hiddenAsset : les achats passés en charge qui pourraient être des
 * immobilisations (OperationLib::getPotentialAssets()).
 *
 * Il ne doit montrer que ce que la structure peut encore juger : un achat de l'exercice, à partir
 * du plafond des biens de faible valeur (BOI-BIC-CHG-20-30-10 § 20, 30 et 40), qui n'est ni une
 * reprise de FEC ni déjà lié à une fiche. Mesuré en dev le 2026-10-20 : 136 des 193 lignes signalées
 * venaient d'un FEC, recopiées d'une comptabilité que le cabinet avait déjà jugée.
 *
 * Les à-nouveaux et les reprises de FEC sont écartés par la même condition que getWithoutAsset(),
 * son pendant dans l'autre sens : le test vérifie aussi que celui-ci rend ce qu'il rendait.
 *
 * Chaque cas regarde si l'écriture qu'il pose est dans la liste, jamais le nombre de lignes : la
 * structure de référence porte ses propres écritures, que les essais manuels déplacent.
 *
 * Lancement : dev/test package=journal file=HiddenAsset
 */
class HiddenAssetTest extends \account\AccountingTest {

	public function testChargeAboveThresholdIsReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		foreach(['6063' => '60630000', '6064' => '60640000', '615' => '61500000'] as $accountNumber => $accountLabel) {

			$eOperation = $this->createOperation($eFinancialYear, $accountNumber, $accountLabel, 600.00);

			$this->assertTrue($this->isReported($eOperation, $eFinancialYear), 'un achat de 600 € en '.$accountNumber.' est signalé');

		}

	}

	/**
	 * 500 € pile est signalé : un composant de cette valeur s'identifie (BOI-BIC-CHG-20-10-10 § 90),
	 * et le point ne bloque rien. 499,99 € reste dans la tolérance.
	 */
	public function testThresholdIsIncluded(): void {

		$eFinancialYear = $this->eFinancialYear();

		$eOperationAtThreshold = $this->createOperation($eFinancialYear, '615', '61500000', 500.00);
		$eOperationBelow = $this->createOperation($eFinancialYear, '615', '61500000', 499.99);

		$this->assertTrue($this->isReported($eOperationAtThreshold, $eFinancialYear), 'un achat de 500 € pile est signalé');
		$this->assertFalse($this->isReported($eOperationBelow, $eFinancialYear), 'un achat de 499,99 € ne l\'est pas');

	}

	public function testCreditIsNotReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		$eOperationCredit = $this->createOperation($eFinancialYear, '6063', '60630000', 600.00, type: Operation::CREDIT);

		$this->assertFalse($this->isReported($eOperationCredit, $eFinancialYear), 'un avoir de 600 € n\'est pas un achat');

	}

	public function testFecImportAndOpeningAreNotReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		$eOperationWritten = $this->createOperation($eFinancialYear, '6063', '60630000', 600.00);
		$eOperationFec = $this->createOperation($eFinancialYear, '6063', '60630000', 600.00, hashLetter: JournalSetting::HASH_LETTER_FEC_IMPORT);
		$eOperationRetained = $this->createOperation($eFinancialYear, '6063', '60630000', 600.00, hashLetter: JournalSetting::HASH_LETTER_RETAINED);

		// Le témoin : la même écriture saisie dans l'exercice est signalée, donc le silence des deux
		// autres tient à leur origine et non à une requête qui ne trouve rien.
		$this->assertTrue($this->isReported($eOperationWritten, $eFinancialYear), 'une saisie est signalée');
		$this->assertFalse($this->isReported($eOperationFec, $eFinancialYear), 'une reprise de FEC ne l\'est pas');
		$this->assertFalse($this->isReported($eOperationRetained, $eFinancialYear), 'un à-nouveau ne l\'est pas');

	}

	public function testChargeLinkedToAnAssetIsNotReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		$eOperation = $this->createOperation($eFinancialYear, '615', '61500000', 1200.00);

		$this->assertTrue($this->isReported($eOperation, $eFinancialYear), 'sans lien, l\'écriture est signalée');

		// Un lien pour une part seulement : une fois une fiche posée sur l'écriture, quelqu'un l'a jugée.
		\asset\AssetLib::attach(new OperationAsset([
			'operation' => $eOperation,
			'asset' => $this->createAsset(),
			'amount' => 400.00,
			'mode' => OperationAsset::ADD,
		]));

		$this->assertFalse($this->isReported($eOperation, $eFinancialYear), 'liée à une fiche, même pour une part, elle ne l\'est plus');

	}

	/** getWithoutAsset() partage la condition : il rend ce qu'il rendait. */
	public function testWithoutAssetKeepsItsScope(): void {

		$eFinancialYear = $this->eFinancialYear();

		$eOperationWritten = $this->createOperation($eFinancialYear, '215', '21540000', 600.00);
		$eOperationFec = $this->createOperation($eFinancialYear, '215', '21540000', 600.00, hashLetter: JournalSetting::HASH_LETTER_FEC_IMPORT);
		$eOperationRetained = $this->createOperation($eFinancialYear, '215', '21540000', 600.00, hashLetter: JournalSetting::HASH_LETTER_RETAINED);
		$eOperationCharge = $this->createOperation($eFinancialYear, '6063', '60630000', 600.00);

		$operationIds = OperationLib::getWithoutAsset($eFinancialYear)->getIds();

		$this->assertTrue(in_array($eOperationWritten['id'], $operationIds), 'une immobilisation saisie attend sa fiche');
		$this->assertFalse(in_array($eOperationFec['id'], $operationIds), 'une reprise de FEC non');
		$this->assertFalse(in_array($eOperationRetained['id'], $operationIds), 'un à-nouveau non');
		$this->assertFalse(in_array($eOperationCharge['id'], $operationIds), 'une charge non plus');

	}

	private function isReported(Operation $eOperation, \financialYear\FinancialYear $eFinancialYear): bool {
		return in_array($eOperation['id'], OperationLib::getPotentialAssets($eFinancialYear)->getIds());
	}

	private function eFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	private function createOperation(\financialYear\FinancialYear $eFinancialYear, string $accountNumber, string $accountLabel, float $amount, string $type = Operation::DEBIT, string $hashLetter = JournalSetting::HASH_LETTER_WRITE): Operation {

		if(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->empty()) {
			throw new \Exception('Compte '.$accountNumber.' absent du plan de la structure de référence #'.static::STRUCTURE);
		}

		return OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash($hashLetter),
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'date' => $eFinancialYear['endDate'],
			'paymentDate' => NULL,
			'description' => 'TEST immobilisation passée en charge',
			'document' => 'TEST immobilisation passée en charge',
			'amount' => $amount,
			'type' => $type,
			'isOpening' => FALSE,
			'vatRate' => 0,
		]);

	}

	private function createAsset(): \asset\Asset {

		$e = new \asset\Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 400.0,
			'residualValue' => 0.0,
			'description' => 'TEST immobilisation passée en charge '.uniqid(),
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 36,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 36,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'endDate' => '2026-12-31',
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		// Hors build() : le test ne juge pas la fiche, il lui faut seulement une fiche existante pour
		// porter le lien. build() vérifierait la cohérence des dates et des durées saisies, qui n'entre
		// pas dans ce que le point de clôture lit.
		\asset\Asset::model()->insert($e);

		return $e;

	}

}
?>
