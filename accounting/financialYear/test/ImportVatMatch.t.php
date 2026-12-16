<?php
namespace financialYear;

/**
 * Appariement d'une ligne de TVA importée avec sa contrepartie HT, et taux qui en est déduit
 * (ImportLib::findVatOrigin()).
 *
 * Le taux posé ici part directement dans la déclaration (CA3 / CA12) : un taux inventé y ouvre sa
 * propre ligne. Les cas couverts viennent tous de FEC réels.
 *
 * Les charges y sont des achats de marchandises (607), que le plan comptable livré rattache au 44566 :
 * une ligne HT n'est candidate que si son compte désigne un compte de TVA.
 *
 * Lancement : dev/test package=financialYear file=ImportVatMatch
 */
class ImportVatMatchTest extends \account\AccountingTest {

	private array $vatRates;

	public function init(): void {

		parent::init();

		// getVatRates() lit le pays et le code postal de la structure, qui disent sa grille
		$this->eStructure = \structure\Structure::model()
			->select(['id', 'version', 'legalPostcode', 'legalCountry' => \user\Country::getSelection()])
			->whereId(self::STRUCTURE)
			->get();

		$this->vatRates = \product\ProductSetting::getVatRates($this->eStructure);

	}

	private function operation(float $amount, int $id = 1, ?string $description = NULL): \journal\Operation {

		return new \journal\Operation(['id' => $id, 'amount' => $amount, 'type' => \journal\Operation::DEBIT, 'description' => $description]);

	}

	/**
	 * Les contreparties reçoivent les ids 2, 3, 4… dans l'ordre donné, la ligne de TVA l'id 1 : la
	 * première de la liste est donc aussi la plus proche dans l'écriture.
	 *
	 * @param array<float> $amounts montants HT des contreparties possibles
	 * @param array<?string> $descriptions libellés des contreparties, dans le même ordre
	 * @return array{0: ?float, 1: ?float} montant de la contrepartie retenue, taux retenu
	 */
	private function match(float $vatAmount, array $amounts, ?string $description = NULL, array $descriptions = []): array {

		$cOperationOrigin = new \Collection();

		foreach($amounts as $key => $amount) {
			$cOperationOrigin->append($this->operation($amount, $key + 2, $descriptions[$key] ?? NULL));
		}

		[$eOperationOrigin, $vatRate] = ImportLib::findVatOrigin($this->eStructure, $cOperationOrigin, $this->operation($vatAmount, 1, $description), $this->vatRates);

		return [$eOperationOrigin === NULL ? NULL : $eOperationOrigin['amount'], $eOperationOrigin === NULL ? NULL : $vatRate];

	}

	/**
	 * Frais Stripe : 0,12 € de base et 0,02 € de TVA. Le rapport brut donne 16,67 %, mais 20 % reproduit
	 * bien les 0,02 € — c'est le taux réellement appliqué.
	 */
	public function testSmallAmountUsesReproducedRate(): void {

		$this->assertEquals([0.12, 20.0], $this->match(0.02, [0.12]));

	}

	/** Même écriture, autre mois : 0,21 / 0,04 donnait 19,05 %. */
	public function testSmallAmountUsesReproducedRateAgain(): void {

		$this->assertEquals([0.21, 20.0], $this->match(0.04, [0.21]));

	}

	/**
	 * Le centime de tolérance laisse 5,50 % reproduire lui aussi les 0,02 € (0,0066 → 0,01, à un centime
	 * près) : c'est le taux le plus proche du rapport réel qui doit l'emporter, pas le premier de la liste.
	 */
	public function testSmallAmountPrefersClosestRate(): void {

		[, $vatRate] = $this->match(0.02, [0.12]);

		$this->assertDiffer(5.5, $vatRate);

	}

	/**
	 * Base éclatée sur deux comptes dont un seul est soumis : 8,54 € valent 20 % de 36,84 + 5,85, mais
	 * seule la ligne à 5,85 est candidate. Le rapport brut donnerait 145,98 % — aucun taux n'est posé.
	 */
	public function testSplitBaseGivesNoRate(): void {

		$this->assertEquals([NULL, NULL], $this->match(8.54, [5.85]));

	}

	/** TVA calculée sur le TTC dans le FEC d'origine : 8,06 sur 32,24 donne 25 %, au-delà du taux légal. */
	public function testRateAboveLegalMaximumGivesNoRate(): void {

		$this->assertEquals([NULL, NULL], $this->match(8.06, [32.24]));

	}

	/**
	 * Une TVA partiellement déductible descend sous le taux légal sans jamais le dépasser : le rapport
	 * brut est alors conservé tel quel.
	 */
	public function testPartiallyDeductibleRateIsKept(): void {

		$this->assertEquals([100.0, 15.37], $this->match(15.37, [100.0]));

	}

	/** Écart d'arrondi sous la tolérance : le taux légal est rendu, pas le rapport brut. */
	public function testRoundingGapSnapsToLegalRate(): void {

		$this->assertEquals([100.0, 5.5], $this->match(5.47, [100.0]));

	}

	/**
	 * L'arrondi joue aussi au-dessus du taux le plus élevé : 20,30 % redevient 20 %. La borne de
	 * plausibilité porte sur le taux retenu, pas sur le rapport, sans quoi ces écritures perdraient
	 * leur taux.
	 */
	public function testRoundingGapAboveLegalMaximumSnapsToLegalRate(): void {

		$this->assertEquals([100.0, 20.0], $this->match(20.30, [100.0]));

	}

	/**
	 * Plusieurs candidates : seule celle dont un taux légal reproduit le montant est retenue. Le rapport
	 * brut ne reprend jamais la main ici, il désignerait souvent la mauvaise ligne.
	 */
	public function testSeveralCandidatesUsesReproducedAmount(): void {

		$this->assertEquals([50.0, 20.0], $this->match(10.0, [37.0, 50.0]));

	}

	/**
	 * Vente de marché d'une structure (11/10/2025) : 0,26 € de TVA valent 5,5 % d'un pâté à 4,74 € comme
	 * 2,1 % d'une farine à 12,32 €, et le rapport réel de la farine (2,11 %) est le plus proche de son
	 * taux. C'est pourtant le pâté qui porte cette TVA : son libellé est recopié sur la ligne de TVA,
	 * celui de la farine non. La farine est placée en premier pour que la proximité ne la sauve pas.
	 */
	public function testSameDescriptionWinsOverClosestRate(): void {

		$this->assertEquals([4.74, 5.5], $this->match(0.26, [12.32, 4.74], 'Pâté de canard', ['Farine blé BIO', 'Pâté de canard']));

	}

	/**
	 * Sans libellé pour trancher, la contrepartie est la plus proche dans l'écriture : la TVA suit son
	 * HT. Les deux ordres sont joués pour prouver que c'est bien la position qui décide, et non le
	 * rapport réel, qui désignerait la farine dans les deux cas.
	 */
	public function testWithoutDescriptionNearestLineWins(): void {

		$this->assertEquals([4.74, 5.5], $this->match(0.26, [4.74, 12.32]));
		$this->assertEquals([12.32, 2.1], $this->match(0.26, [12.32, 4.74]));

	}

	/** Plusieurs candidates et aucune reproduction exacte : rien n'est posé. */
	public function testSeveralCandidatesWithoutMatchGivesNoRate(): void {

		$this->assertEquals([NULL, NULL], $this->match(9.13, [37.0, 51.0]));

	}

	/** Une ligne de TVA à 0 n'a rien à apparier : n'importe quel taux la reproduirait. */
	public function testZeroVatGivesNoRate(): void {

		$this->assertEquals([NULL, NULL], $this->match(0.0, [100.0]));

	}

	/**
	 * Écrit un couple HT / TVA comme le ferait l'import d'un FEC, puis lance l'appariement et rend la
	 * ligne HT relue en base.
	 */
	private function matchCouple(string $accountNumber, ?string $vatRule, string $vatAccountNumber, ?string $vatRuleVat): \journal\Operation {

		$eFinancialYear = $this->financialYearByYear('2026');
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		$values = [
			'hash' => $hash,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'description' => 'Test appariement TVA',
			'type' => \journal\Operation::DEBIT,
		];

		$eOperationOrigin = new \journal\Operation([
			...$values,
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'amount' => 0.12,
			'vatRule' => $vatRule,
		]);

		$eOperationVat = new \journal\Operation([
			...$values,
			'accountNumber' => $vatAccountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($vatAccountNumber),
			'amount' => 0.02,
			'vatRule' => $vatRuleVat,
		]);

		// Un par un : l'insertion d'une collection ne renseigne pas les id des éléments
		$eOperationOrigin['occurredAt'] ??= $eOperationOrigin['date'];
		\journal\Operation::model()->insert($eOperationOrigin);
		$eOperationVat['occurredAt'] ??= $eOperationVat['date'];
		\journal\Operation::model()->insert($eOperationVat);

		ImportLib::matchVatOperations($this->eStructure, $eFinancialYear, [$hash]);

		return \journal\Operation::model()
			->select(['id', 'operation', 'vatRate', 'vatAccountNumber', 'vatRule'])
			->whereId($eOperationOrigin['id'])
			->get();

	}

	/**
	 * Frais bancaires 627 : le compte les dit hors TVA, mais le cabinet a passé de la TVA déductible en
	 * face. Sans report de la règle, les deux lignes du couple repartent contradictoires et le contrôle
	 * d'intégrité \vat\DevObserverLib::checkVatRules() les signale.
	 */
	public function testBankChargeTakesVatRuleFromVatOperation(): void {

		$eOperationOrigin = $this->matchCouple('627', \journal\Operation::VAT_0, '44566', \journal\Operation::VAT_STD_DEDUCTIBLE);

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $eOperationOrigin['vatRule']);
		$this->assertEquals(20.0, (float)$eOperationOrigin['vatRate']);
		$this->assertEquals('44566', $eOperationOrigin['vatAccountNumber']);

	}

	/** Immobilisation de classe 2 : son compte ne dit que « soumise », la TVA sur immos tranche. */
	public function testAssetTakesVatRuleFromVatOperation(): void {

		$eOperationOrigin = $this->matchCouple('213', \journal\Operation::VAT_STD, '44562', \journal\Operation::VAT_STD_DEDUCTIBLE);

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $eOperationOrigin['vatRule']);
		$this->assertEquals('44562', $eOperationOrigin['vatAccountNumber']);

	}

	/** Le cas courant reste inchangé : une charge 607 est déjà déductible des deux côtés. */
	public function testChargeKeepsItsVatRule(): void {

		$eOperationOrigin = $this->matchCouple('607', \journal\Operation::VAT_STD_DEDUCTIBLE, '44566', \journal\Operation::VAT_STD_DEDUCTIBLE);

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $eOperationOrigin['vatRule']);

	}

	/**
	 * Écrit une écriture de plusieurs lignes dans l'ordre donné, comme le ferait l'import d'un FEC,
	 * lance l'appariement et rend les lignes relues en base, dans le même ordre.
	 *
	 * @param array<array{0: string, 1: float, 2: string}> $lines compte, montant, libellé
	 */
	private function matchEntry(array $lines): \Collection {

		$eFinancialYear = $this->financialYearByYear('2026');
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		$ids = [];

		foreach($lines as [$accountNumber, $amount, $description]) {

			$eOperation = new \journal\Operation([
				'hash' => $hash,
				'financialYear' => $eFinancialYear,
				'date' => $eFinancialYear['startDate'],
				'description' => $description,
				'type' => \journal\Operation::DEBIT,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'amount' => $amount,
				'vatRule' => \journal\Operation::VAT_STD_DEDUCTIBLE,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);
			$ids[] = $eOperation['id'];

		}

		ImportLib::matchVatOperations($this->eStructure, $eFinancialYear, [$hash]);

		$cOperation = \journal\Operation::model()
			->select(['id', 'operation', 'vatRate', 'description'])
			->whereId('IN', $ids)
			->getCollection(index: 'id');

		return new \Collection(array_map(fn($id) => $cOperation[$id], $ids));

	}

	/**
	 * Facture d'abattoir de la même structure (31/03/2025) : la TVA d'une taxe sanitaire logée en 634, compte
	 * que le plan dit hors TVA, n'a aucune contrepartie possible. Traitée dans l'ordre du fichier, elle
	 * prenait le forfait de lavage qui suit (0,93 € à 2,1 % donnent bien 0,02 €), et la vraie TVA du
	 * forfait restait orpheline. Le couple au libellé identique doit passer avant.
	 */
	public function testOrphanVatLineDoesNotStealALaterCounterpart(): void {

		$cOperation = $this->matchEntry([
			['634', 0.31, 'Taxe sanitaire découpe'],
			['44566', 0.02, 'Taxe sanitaire découpe'],
			['605', 0.93, 'Forfait lavage'],
			['44566', 0.19, 'Forfait lavage'],
		]);

		$this->assertTrue($cOperation[1]['operation']->empty(), 'la TVA de la taxe reste sans contrepartie');
		$this->assertEquals(20.0, (float)$cOperation[2]['vatRate']);
		$this->assertEquals($cOperation[2]['id'], $cOperation[3]['operation']['id']);

	}

	/**
	 * Rejoué sur une écriture déjà appariée, l'appariement garde chaque ligne de TVA rattachée sur sa contrepartie,
	 * même quand le libellé en désignerait une autre, et ne sert que la TVA restée sans contrepartie, sur une ligne HT
	 * encore libre. C'est ce qui permet de rattacher après coup la TVA qu'un plan incomplet avait laissée orpheline
	 * (migration/2026-11-24-compte-601-tva-deductible.md) sans défaire ce qui était déjà rattaché.
	 */
	public function testReplayKeepsExistingLinks(): void {

		$cOperation = $this->matchEntry([
			['607', 100.0, 'Achat A'],
			['607', 100.0, 'Achat B'],
			['44566', 20.0, 'Achat B'],
			['44566', 20.0, 'Achat A'],
		]);

		// Un rattachement fait à la main, croisé, et la seconde TVA remise sans contrepartie. Écrit sans build() : le
		// test pose l'état qu'il éprouve, celui d'une écriture modifiée à l'écran puis d'un import au plan incomplet
		\journal\Operation::model()->update($cOperation[2], ['operation' => $cOperation[0]]);
		\journal\Operation::model()->update($cOperation[3], ['operation' => NULL]);

		ImportLib::matchVatOperations($this->eStructure, $this->financialYearByYear('2026'), [
			\journal\Operation::model()->select('hash')->whereId($cOperation[0]['id'])->getValue('hash'),
		]);

		$cOperationAfter = \journal\Operation::model()
			->select(['id', 'operation'])
			->whereId('IN', $cOperation->getIds())
			->getCollection(index: 'id');

		$this->assertEquals($cOperation[0]['id'], $cOperationAfter[$cOperation[2]['id']]['operation']['id'], 'la TVA rattachée à la main garde sa contrepartie');
		$this->assertEquals($cOperation[1]['id'], $cOperationAfter[$cOperation[3]['id']]['operation']['id'], 'la TVA sans contrepartie prend la seule ligne HT libre');

	}

	/**
	 * Les sous-comptes de TVA sont appariés comme les comptes principaux.
	 *
	 * L'appariement ne retenait que 44566, 44571 et 44562. Un plan qui subdivise sa TVA laissait donc
	 * ses lignes sans contrepartie, et \vat\VatLib::getForCheck() les écarte faute de savoir à quel
	 * taux les ranger : la TVA d'un 44573 ou d'un 44575 n'entrait dans aucune déclaration. Mesuré sur
	 * deux structures ayant réellement importé un FEC : 880 puis 121 écritures dans ce cas.
	 */
	public function testVatSubAccountsAreMatched(): void {

		foreach(['44573000', '44575000', '445711', '445662', '44568'] as $vatAccountNumber) {

			$eOperationOrigin = $this->matchCouple('607', \journal\Operation::VAT_STD_DEDUCTIBLE, $vatAccountNumber, \journal\Operation::VAT_STD_DEDUCTIBLE);

			$this->assertEquals($vatAccountNumber, $eOperationOrigin['vatAccountNumber'], 'sous-compte '.$vatAccountNumber.' apparié');
			$this->assertEquals(20.0, (float)$eOperationOrigin['vatRate'], 'taux déduit pour le '.$vatAccountNumber);

		}

	}

	/**
	 * Le crédit de TVA à reporter n'est pas la taxe d'une opération : il n'a pas de contrepartie HT
	 * à trouver, et s'en inventer une lui ferait poser un taux sur une écriture qui n'en a pas.
	 */
	public function testVatCreditIsNeverMatched(): void {

		$eOperationOrigin = $this->matchCouple('607', \journal\Operation::VAT_STD_DEDUCTIBLE, '44567', \journal\Operation::VAT_STD_DEDUCTIBLE);

		$this->assertEquals(NULL, $eOperationOrigin['vatAccountNumber'], 'aucun appariement sur le crédit de TVA');

	}

	/**
	 * Le compte de TVA d'une classe se résout en remontant la hiérarchie.
	 *
	 * C'est ce qui fait qu'une ligne de vente imputée sur un compte feuille est reconnue comme
	 * contrepartie possible : le plan ne porte pas toujours le compte de TVA sur ses comptes les plus
	 * fins, un import FEC crée un 70111 nu sous un 7011 qui, lui, désigne le 44571. Sans la remontée,
	 * la ligne de TVA en face ne trouvait aucune contrepartie et sortait de la déclaration — mesuré
	 * sur une structure réelle : 922 lignes orphelines, ramenées à 24.
	 */
	public function testVatClassWalksUpTheAccountHierarchy(): void {

		$vatClasses = ['70' => '44571', '7011' => '44571', '607' => '44566'];

		$resolve = fn(string $class) => \account\AccountLib::getVatClassForClass($class, $vatClasses);

		$this->assertEquals('44571', $resolve('7011'), 'le compte porte lui-même son compte de TVA');
		$this->assertEquals('44571', $resolve('70111'), 'compte feuille : la classe parente tranche');
		$this->assertEquals('44571', $resolve('70113000'), 'compte feuille complété de zéros');
		$this->assertEquals('44571', $resolve('706'), 'aucune classe intermédiaire, on remonte jusqu\'au 70');
		$this->assertEquals('44566', $resolve('6071'), 'même remontée côté achats');
		$this->assertEquals(NULL, $resolve('512'), 'un compte de banque ne désigne aucun compte de TVA');
		$this->assertEquals(NULL, $resolve(''), 'classe vide');

	}

	/**
	 * Une ligne de TVA sans règle n'en impose aucune : certains imports ne la posent pas, et elle
	 * effacerait alors celle que le compte de la ligne HT a permis de déduire.
	 */
	public function testVatOperationWithoutRuleKeepsTheOriginRule(): void {

		$eOperationOrigin = $this->matchCouple('607', \journal\Operation::VAT_STD_DEDUCTIBLE, '44566', NULL);

		$this->assertEquals('44566', $eOperationOrigin['vatAccountNumber'], 'appariement fait malgré la règle absente');
		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $eOperationOrigin['vatRule'], 'la règle de la ligne HT est conservée');

	}

	/**
	 * Un second fichier importé sur le même exercice ne réécrit pas ce qui y est déjà : l'écriture en
	 * place porte le taux brut qu'un import plus ancien posait (10,01) et une ligne de TVA sans
	 * rattachement, que l'appariement d'aujourd'hui corrigerait tous les deux. Mesuré le 30/09 sur la
	 * copie de prod : 2 965 écritures sur 21 exercices auraient été réécrites au prochain import.
	 */
	public function testSecondImportLeavesEarlierEntries(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		$values = [
			'hash' => $hash,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'description' => 'zzVatMatchAi en place',
			'type' => \journal\Operation::DEBIT,
			'vatRule' => \journal\Operation::VAT_STD_DEDUCTIBLE,
		];

		// Sans build() : le décor reproduit une écriture laissée par un import ancien, dont le taux brut
		// n'est pas un taux que la saisie accepterait.
		$eOperationEarlier = new \journal\Operation([...$values, 'accountNumber' => '607', 'accountLabel' => \account\AccountLabelLib::pad('607'), 'amount' => 100.00, 'vatRate' => 10.01, 'vatAccountNumber' => '44566']);
		$eOperationEarlierVat = new \journal\Operation([...$values, 'accountNumber' => '44566', 'accountLabel' => \account\AccountLabelLib::pad('44566'), 'amount' => 10.00]);

		$eOperationEarlier['occurredAt'] ??= $eOperationEarlier['date'];
		\journal\Operation::model()->insert($eOperationEarlier);
		$eOperationEarlierVat['occurredAt'] ??= $eOperationEarlierVat['date'];
		\journal\Operation::model()->insert($eOperationEarlierVat);

		$content = implode("\n", [
			'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit',
			'ACH|Achats|1|20260310|60700000|Achats|||F1|20260310|zzVatMatchAi nouveau|50,00|0,00',
			'ACH|Achats|1|20260310|44566000|TVA déductible|||F1|20260310|zzVatMatchAi nouveau|10,00|0,00',
			'ACH|Achats|1|20260310|40100000|Fournisseurs|||F1|20260310|zzVatMatchAi nouveau|0,00|60,00',
		]);

		// Sans build() : l'import est posé tel que la file le trouve après le dépôt, que ce cas n'éprouve pas
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzVatMatchAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => $content,
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		// La file passe la structure entière, dont matchVatOperations() lit le pays
		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le second fichier est écrit') === FALSE) {
			return;
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountNumber', 'description', 'operation', 'vatRate', 'vatAccountNumber'])
			->whereFinancialYear($eFinancialYear)
			->whereDescription('LIKE', 'zzVatMatchAi%')
			->getCollection(index: 'id');

		$this->assertEquals(10.01, (float)$cOperation[$eOperationEarlier['id']]['vatRate'], 'le taux de l\'écriture en place est gardé');
		$this->assertTrue($cOperation[$eOperationEarlierVat['id']]['operation']->empty(), 'la ligne de TVA en place reste sans rattachement');

		$eOperationNew = $cOperation->find(fn($e) => $e['description'] === 'zzVatMatchAi nouveau' and $e['accountNumber'] === '607')->first();
		$eOperationNewVat = $cOperation->find(fn($e) => $e['description'] === 'zzVatMatchAi nouveau' and $e['accountNumber'] === '44566')->first();

		$this->assertEquals(20.0, (float)$eOperationNew['vatRate'], 'la ligne HT du fichier importé reçoit son taux');
		$this->assertEquals($eOperationNew['id'], $eOperationNewVat['operation']['id'], 'la ligne de TVA du fichier importé est rattachée');

	}

}
?>
