<?php
namespace financialYear;

/**
 * Le changement de type de comptabilité entre deux exercices : OpeningLib::isReversing().
 *
 * Le couple (type de l'exercice clos, type du nouvel exercice) décide de l'extourne à l'ouverture.
 * Trois couples contre-passent les journaux extournables, et un seul ne contre-passe rien : la
 * trésorerie qui passe à l'engagement, dont les créances et dettes constatées à la clôture
 * deviennent les à-nouveaux 411 et 401 que les règlements viendront solder. Le décor porte la
 * créance constatée telle que la trésorerie la passe à la clôture : 411 au débit, 701 au crédit,
 * au journal extournable.
 *
 * Décor posé à des années lointaines, comme OpeningReversalTenue : la structure de référence
 * occupe les années courantes, et la transaction du harnais est annulée après chaque test.
 *
 * Lancement : dev/test package=financialYear file=OpeningReversalSwitch
 */
class OpeningReversalSwitchTest extends \account\AccountingTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;
	// NULL dans la copie publique du dépôt, qui vide la liste (`#[\ClosedSource]`)
	const STRUCTURE_OUTSIDE = FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED[0] ?? NULL;

	private \journal\JournalCode $eJournalCode;
	private \user\User $eUser;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

		$fw = new \FailWatch();

		$this->eJournalCode = new \journal\JournalCode();
		$this->eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'EXT', 'name' => 'Extourne', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($this->eJournalCode);

	}

	/** Les quatre couples, dans l'ordre où la matrice les parcourt. */
	private function couples(): array {

		return [
			[FinancialYear::CASH, FinancialYear::CASH, TRUE],
			[FinancialYear::ACCRUAL, FinancialYear::ACCRUAL, TRUE],
			[FinancialYear::ACCRUAL, FinancialYear::CASH, TRUE],
			[FinancialYear::CASH, FinancialYear::ACCRUAL, FALSE],
		];

	}

	/**
	 * Deux exercices consécutifs au réel simplifié, en tenue complète, chacun du type demandé, le
	 * premier portant une créance constatée à la clôture au journal extournable.
	 */
	private function stage(int $year, string $accountingTypePrevious, string $accountingType): array {

		$cFinancialYear = new \Collection();

		foreach([$year => $accountingTypePrevious, $year + 1 => $accountingType] as $y => $type) {

			$cFinancialYear[$y] = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $y.'-01-01',
				'endDate' => $y.'-12-31',
				'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => $type,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['411', '41100000', \journal\Operation::DEBIT], ['701', '70100000', \journal\Operation::CREDIT]] as [$accountNumber, $accountLabel, $type]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $cFinancialYear[$year],
				'journalCode' => $this->eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $year.'-12-31',
				'description' => 'Créance constatée',
				'document' => 'CREANCE-'.$year,
				'documentDate' => $year.'-12-31',
				'amount' => 512.00,
				'type' => $type,
				'number' => 4242,
				'validatedAt' => ($year + 1).'-01-24 10:00:00',
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return [$cFinancialYear[$year], $cFinancialYear[$year + 1]];

	}

	/**
	 * Les lignes de l'exercice ouvert qui contre-passent la créance : l'extourne va aux OD de bilan.
	 * À l'engagement, l'à-nouveau du client garde le libellé d'origine (bout 34) : il s'écarte par
	 * son marqueur d'ouverture.
	 */
	private function getReversed(FinancialYear $eFinancialYear): \Collection {

		return \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->where('description LIKE "%Créance constatée%"')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

	}

	/** L'à-nouveau du compte client dans l'exercice ouvert. */
	private function getCarried(FinancialYear $eFinancialYear): \journal\Operation {

		return \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('41100000')
			->get();

	}

	/** Ce que la déclaration lit du premier mois de l'exercice : le contrôle de la période, la CA3 et la CA12. */
	private function measureVat(FinancialYear $eFinancialYear): array {

		$search = \vat\VatLib::getSearchForPeriod($eFinancialYear['startDate'], date('Y-m-t', strtotime($eFinancialYear['startDate'])));
		$context = \vat\VatLib::getContext($this->eStructure, $eFinancialYear, $search, 2);

		return [
			'sales' => $context['sales'],
			'taxes' => $context['taxes'],
			'ca3' => \vat\Ca3_2026Lib::getCollected($context, 2),
			'ca12' => \vat\Ca12_2025Lib::getCollected($context, 2),
		];

	}

	/** La règle seule, sans base : les quatre couples, et l'absence d'exercice précédent. */
	public function testRuleByCouple(): void {

		foreach($this->couples() as [$accountingTypePrevious, $accountingType, $expected]) {

			$eFinancialYearPrevious = new FinancialYear(['id' => 1, 'accountingType' => $accountingTypePrevious]);
			$eFinancialYear = new FinancialYear(['id' => 2, 'accountingType' => $accountingType]);

			$this->assertEquals($expected, OpeningLib::isReversing($eFinancialYearPrevious, $eFinancialYear), $accountingTypePrevious.' vers '.$accountingType);

		}

		$this->assertTrue(OpeningLib::isReversing(new FinancialYear(), new FinancialYear(['id' => 2, 'accountingType' => FinancialYear::ACCRUAL])), 'sans exercice précédent, rien ne change');

	}

	/**
	 * La matrice des quatre couples à l'ouverture : la créance constatée est contre-passée dans
	 * trois cas, reportée telle quelle sur le compte client dans le quatrième. Le journal est coché
	 * dans les quatre cas, un POST forgé ne change pas la règle.
	 */
	public function testReversalFollowsCouple(): void {

		$year = 1930;

		foreach($this->couples() as [$accountingTypePrevious, $accountingType, $expected]) {

			$label = $accountingTypePrevious.' vers '.$accountingType;

			[$eFinancialYearPrevious, $eFinancialYear] = $this->stage($year, $accountingTypePrevious, $accountingType);

			$this->assertEquals($accountingTypePrevious, $eFinancialYearPrevious['accountingType'], $label.' : l\'exercice clos porte bien son type');
			$this->assertEquals($accountingType, $eFinancialYear['accountingType'], $label.' : le nouvel exercice porte bien son type');

			OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, [(string)$this->eJournalCode['id']]);

			$cOperationReversed = $this->getReversed($eFinancialYear);
			$eOperationCarried = $this->getCarried($eFinancialYear);

			$this->assertEquals(\journal\Operation::DEBIT, $eOperationCarried['type'], $label.' : le compte client est reporté au débit dans les quatre cas');
			$this->assertEquals(512.00, $eOperationCarried['amount'], $label.' : pour le montant de la créance');

			if($expected) {

				$this->assertEquals(2, $cOperationReversed->count(), $label.' : la créance constatée est contre-passée');

				$byAccount = [];
				foreach($cOperationReversed as $eOperation) {
					$byAccount[$eOperation['accountLabel']] = $eOperation['type'];
				}

				$this->assertEquals(\journal\Operation::CREDIT, $byAccount['41100000'] ?? NULL, $label.' : le client débité à la clôture est crédité à l\'ouverture');
				$this->assertEquals(\journal\Operation::DEBIT, $byAccount['70100000'] ?? NULL, $label.' : la vente créditée à la clôture est débitée à l\'ouverture');

			} else {

				$this->assertEquals(0, $cOperationReversed->count(), $label.' : rien n\'est contre-passé, la créance devient un à-nouveau');

			}

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYear), $label.' : l\'exercice ouvert reste équilibré');

			// Chaque tour repart d'un terrain vierge : la transaction du harnais ne s'annule
			// qu'entre tests, pas entre tours.
			\journal\Operation::model()->whereFinancialYear('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
			FinancialYear::model()->whereId('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
			FinancialYearLib::deleteCache($this->eStructure);

			$year += 4;

		}

		$this->assertEquals(1930 + 4 * 4, $year, 'les quatre couples : 4 tours');

	}

	/**
	 * Porte fermée, un exercice à l'engagement s'écrit comme en trésorerie : ses règlements portent le
	 * produit (FecLib::acceptSettlement()). La trésorerie qui passe à un tel exercice extourne donc ses
	 * créances constatées, sans quoi la vente serait comptée à la clôture puis au règlement. La
	 * structure connectée est remplacée par une structure hors liste, comme dans AccrualSwitch : la
	 * porte ne lit que l'identifiant, et la base reste celle du décor.
	 */
	public function testGateClosedReversesCashToAccrual(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(1960, FinancialYear::CASH, FinancialYear::ACCRUAL);

		$this->assertFalse(OpeningLib::isReversing($eFinancialYearPrevious, $eFinancialYear), 'porte ouverte, la créance devient un à-nouveau');

		// La copie publique du dépôt reçoit la liste vide (`#[\ClosedSource]`) : sans structure exclue, la porte n'a pas de côté fermé
		if(self::STRUCTURE_OUTSIDE === NULL) {
			$this->assertTrue(new \structure\Structure(['id' => \structure\Structure::getConnected()['id'] + 1])->acceptAccrual(), 'sans structure exclue, toute structure passe la porte');
			return;
		}

		$eStructureConnected = \structure\Structure::getConnected();

		// Les fonctionnalités se chargent par identifiant, et le témoin n'est pas une structure du décor : il porte celles du décor.
		$eStructureOutside = clone $eStructureConnected;
		$eStructureOutside['id'] = self::STRUCTURE_OUTSIDE;
		$eStructureOutside->conf(\structure\Feature::class)->merge(array_diff_key($eStructureConnected->conf(\structure\Feature::class)->getArrayCopy(), ['id' => TRUE, 'structure' => TRUE]));

		\structure\Structure::setConnected($eStructureOutside);

		try {

			$this->assertFalse($eStructureOutside->acceptAccrual(), 'la structure témoin est hors de la porte');
			$this->assertTrue(OpeningLib::isReversing($eFinancialYearPrevious, $eFinancialYear), 'porte fermée, la trésorerie vers l\'engagement extourne');

			OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, [(string)$this->eJournalCode['id']]);

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

		$byAccount = [];
		foreach($this->getReversed($eFinancialYear) as $eOperation) {
			$byAccount[$eOperation['accountLabel']] = $eOperation['type'];
		}

		$this->assertEquals(['41100000' => \journal\Operation::CREDIT, '70100000' => \journal\Operation::DEBIT], $byAccount, 'la créance constatée est contre-passée');
		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYear), 'l\'exercice ouvert reste équilibré');

	}

	/**
	 * Ce que l'ouverture à l'engagement laisse aux comptes des tiers après une clôture en trésorerie :
	 * les créances au 411 et les dettes au 401 du groupe de la constatation, sommées à part. La saisie
	 * à la main (4181), qui s'extourne, n'y entre pas, ni la créance du décor hors de ce groupe.
	 */
	public function testAccrualCarried(): void {

		$year = 1990;

		[$eFinancialYearPrevious] = $this->stage($year, FinancialYear::CASH, FinancialYear::ACCRUAL);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL);

		$lines = [
			['FAC-1', '411', '41100000', \journal\Operation::DEBIT, 120.00],
			['FAC-1', '701', '70100000', \journal\Operation::CREDIT, 100.00],
			['FAC-1', '44587', '44587000', \journal\Operation::CREDIT, 20.00],
			['AVOIR-1', '411', '41100000', \journal\Operation::CREDIT, 24.00],
			['AVOIR-1', '701', '70100000', \journal\Operation::DEBIT, 20.00],
			['AVOIR-1', '44587', '44587000', \journal\Operation::DEBIT, 4.00],
			['DET-1', '606', '60600000', \journal\Operation::DEBIT, 50.00],
			['DET-1', '44566', '44566000', \journal\Operation::DEBIT, 10.00],
			['DET-1', '401', '40100000', \journal\Operation::CREDIT, 60.00],
			['SAISIE', '4181', '41810000', \journal\Operation::DEBIT, 60.00],
			['SAISIE', '701', '70100000', \journal\Operation::CREDIT, 60.00],
		];

		foreach($lines as [$document, $accountNumber, $accountLabel, $type, $amount]) {

			// Le groupe tel que la clôture l'écrit (ReconciliationLib::writeEntry()) : sans build(), qui
			// vérifierait une saisie que le cas ne fait pas, seuls la lettre et les comptes comptant ici
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYearPrevious,
				'journalCode' => $this->eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $year.'-12-31',
				'description' => 'Constatée à la clôture',
				'document' => $document,
				'documentDate' => $year.'-12-31',
				'amount' => $amount,
				'type' => $type,
				'number' => 4244,
				'validatedAt' => ($year + 1).'-01-24 10:00:00',
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		$this->assertEquals(['receivable' => 96.00, 'debt' => 60.00], OpeningLib::getAccrualCarried($eFinancialYearPrevious), 'la créance moins l\'avoir au 411, la dette au 401, sans la saisie ni la créance hors du groupe');

	}

	/**
	 * Le groupe des créances et dettes constatées par la clôture (lettre HASH_LETTER_ACCRUAL) : une
	 * pièce constatée au compte de son client, une saisie à la main en 4181. La trésorerie qui continue
	 * en trésorerie contre-passe les deux ; celle qui passe à l'engagement ne contre-passe que la
	 * saisie, la pièce devenant un à-nouveau que son règlement soldera. L'extourne garde la lettre du
	 * groupe devant celle des à-nouveaux, ce que le livre des recettes lit pour l'écarter.
	 */
	public function testAccrualGroupReversal(): void {

		$year = 1970;

		foreach([[FinancialYear::CASH, ['SAISIE', 'FAC-1']], [FinancialYear::ACCRUAL, ['SAISIE']]] as [$accountingType, $documentsExpected]) {

			$label = 'trésorerie vers '.$accountingType;

			[$eFinancialYearPrevious, $eFinancialYear] = $this->stage($year, FinancialYear::CASH, $accountingType);

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL);

			$lines = [
				['FAC-1', '411', '41100000', \journal\Operation::DEBIT, 120.00],
				['FAC-1', '701', '70100000', \journal\Operation::CREDIT, 100.00],
				['FAC-1', '44587', '44587000', \journal\Operation::CREDIT, 20.00],
				['SAISIE', '4181', '41810000', \journal\Operation::DEBIT, 60.00],
				['SAISIE', '701', '70100000', \journal\Operation::CREDIT, 60.00],
			];

			foreach($lines as [$document, $accountNumber, $accountLabel, $type, $amount]) {

				// Le groupe tel que la clôture l'écrit (ReconciliationLib::writeEntry()), dont seule la lettre compte ici
				$eOperation = new \journal\Operation([
					'financialYear' => $eFinancialYearPrevious,
					'journalCode' => $this->eJournalCode,
					'accountNumber' => $accountNumber,
					'accountLabel' => $accountLabel,
					'date' => $year.'-12-31',
					'description' => 'Constatée à la clôture',
					'document' => $document,
					'documentDate' => $year.'-12-31',
					'amount' => $amount,
					'type' => $type,
					'number' => 4243,
					'validatedAt' => ($year + 1).'-01-24 10:00:00',
					'hash' => $hash,
					'createdBy' => $this->eUser,
				]);

				$eOperation['occurredAt'] ??= $eOperation['date'];
				\journal\Operation::model()->insert($eOperation);

			}

			OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, [(string)$this->eJournalCode['id']]);

			$cOperationReversed = \journal\Operation::model()
				->select(['accountLabel', 'type', 'amount', 'hash', 'journalCode'])
				->whereFinancialYear($eFinancialYear)
				->whereIsOpening(FALSE)
				->where('description LIKE "%Constatée à la clôture%"')
				->sort(['accountLabel' => SORT_ASC, 'amount' => SORT_ASC])
				->getCollection();

			$reversed = [];
			foreach($cOperationReversed as $eOperation) {
				$reversed[] = $eOperation['accountLabel'].' '.$eOperation['type'].' '.$eOperation['amount'];
			}

			$expected = [];
			foreach($lines as [$document, , $accountLabel, $type, $amount]) {
				if(in_array($document, $documentsExpected)) {
					$expected[] = $accountLabel.' '.(($type === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT).' '.$amount;
				}
			}
			sort($expected);
			sort($reversed);

			$this->assertEquals($expected, $reversed, $label.' : chaque ligne contre-passée de son côté opposé');

			$hashes = array_unique($cOperationReversed->getColumn('hash'));

			$this->assertEquals(1, count($hashes), $label.' : l\'extourne du groupe est un groupe');
			$this->assertEquals([\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN)['id']], array_values(array_unique($cOperationReversed->getColumnCollection('journalCode')->getIds())), $label.' : aux OD de bilan, que l\'ouverture suivante n\'extourne pas de nouveau');
			$this->assertTrue(str_ends_with(current($hashes), \journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED), $label.' : qui garde la lettre du groupe devant celle des à-nouveaux');
			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYear), $label.' : l\'exercice ouvert reste équilibré');

			// L'extourne ne porte aucune règle de TVA, comme la constatation : retirée, la déclaration
			// du mois de l'ouverture ne bouge pas
			$vat = $this->measureVat($eFinancialYear);
			\journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereHash(current($hashes))->delete();

			$this->assertEquals($vat, $this->measureVat($eFinancialYear), $label.' : contrôle, CA3 et CA12 du mois de l\'ouverture identiques avec et sans extourne');

			\journal\Operation::model()->whereFinancialYear('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
			FinancialYear::model()->whereId('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
			FinancialYearLib::deleteCache($this->eStructure);

			$year += 4;

		}

	}

}
?>
