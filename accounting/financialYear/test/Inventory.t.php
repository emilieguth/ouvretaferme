<?php
namespace financialYear;

/**
 * L'inventaire des stocks : ce qu'il écrit, et ce qu'il réécrit.
 *
 * Deux défauts sont surveillés ici, et ce sont les deux qui coûteraient cher en production.
 *
 * Le premier est comptable : les écritures doivent s'équilibrer et aller dans le bon sens. Un
 * inventaire qui débite là où il devrait créditer double l'erreur au lieu de la corriger, et la
 * balance reste équilibrée — donc rien d'autre ne le signalerait.
 *
 * Le second est destructeur : réenregistrer ne doit toucher qu'aux écritures produites par
 * l'inventaire précédent. La première version de ce code effaçait tout le journal de stock, ce qui
 * aurait supprimé les inventaires importés d'un autre logiciel — 25 des 418 bases de la copie de
 * production en portent.
 *
 * Lancement : dev/test package=financialYear file=Inventory
 */
class InventoryTest extends \account\AccountingTest {

	private function eFinancialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/** Une ligne telle que InventoryLib::getLines() la produit. */
	private function line(string $accountLabel, float $current): array {

		return [
			'accountLabel' => $accountLabel,
			'description' => 'Compte de test',
			'eAccount' => \account\AccountLib::askByClass(mb_substr($accountLabel, 0, 3)),
			'eInventory' => new Inventory(),
			'current' => $current,
			'value' => NULL,
			'variationClass' => InventoryLib::getVariationClass($accountLabel),
			'variationAccountLabel' => \account\AccountLabelLib::pad(InventoryLib::getVariationClass($accountLabel)),
		];

	}

	private function sum(\Collection $cOperation, string $accountPrefix, string $type): float {

		$total = 0.0;

		foreach($cOperation as $eOperation) {
			if(str_starts_with($eOperation['accountLabel'], $accountPrefix) and $eOperation['type'] === $type) {
				$total += $eOperation['amount'];
			}
		}

		return round($total, 2);

	}

	/**
	 * Ce qui a été acheté se solde en 603, ce qui a été produit en 713. La frontière passe entre le
	 * 32 et le 33 : approvisionnements et marchandises d'un côté, en-cours et produits de l'autre.
	 */
	public function testVariationClassFollowsTheOrigin(): void {

		foreach(['30110000', '31100000', '31114000', '31200000', '32600000', '37400000'] as $accountLabel) {
			$this->assertEquals(\account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS, InventoryLib::getVariationClass($accountLabel), $accountLabel.' est acheté');
		}

		// 3112 et 3113, les animaux, 3114 et 3115, les avances aux cultures : rangés sous 31 par le plan agricole,
		// ils sont une production stockée (notice 2139, case EG ; règlement ANC 2020-04, 713553 et 713554)
		foreach(['31120000', '31130000', '31141000', '31151000', '33121000', '34150000', '35500000', '36100000'] as $accountLabel) {
			$this->assertEquals(\account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS, InventoryLib::getVariationClass($accountLabel), $accountLabel.' est produit');
		}

	}

	/**
	 * Le cœur : un stock qui passe de 2 736,37 € à 1 500 € produit quatre lignes, deux groupes
	 * équilibrés, et laisse le compte de stock exactement à la valeur comptée.
	 */
	public function testOperationsCancelThenRecord(): void {

		$eFinancialYear = $this->eFinancialYear();
		$line = $this->line('31100000', 2736.37);

		$cOperation = InventoryLib::getOperations($eFinancialYear, $line, 1500.0, 'testhash0000000000o');

		$this->assertEquals(4, $cOperation->count(), 'une annulation et une constatation, deux lignes chacune');

		// Le compte de stock : crédité de l'ancien, débité du nouveau.
		$this->assertEquals(2736.37, $this->sum($cOperation, '311', \journal\Operation::CREDIT), 'l\'ancien stock est annulé');
		$this->assertEquals(1500.0, $this->sum($cOperation, '311', \journal\Operation::DEBIT), 'le stock compté est enregistré');

		// La contrepartie, en miroir exact.
		$this->assertEquals(2736.37, $this->sum($cOperation, '603', \journal\Operation::DEBIT), 'la contrepartie de l\'annulation');
		$this->assertEquals(1500.0, $this->sum($cOperation, '603', \journal\Operation::CREDIT), 'la contrepartie de la constatation');

		// Chaque groupe doit s'équilibrer pour lui-même, sans quoi la balance ne tomberait plus.
		$debit = 0.0;
		$credit = 0.0;

		foreach($cOperation as $eOperation) {

			$this->assertEquals($eFinancialYear['endDate'], $eOperation['date'], 'écriture datée du dernier jour');
			$this->assertDiffer(NULL, $eOperation['document'], 'écriture documentée, sans quoi elle bloquerait la clôture');

			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$debit += $eOperation['amount'];
			} else {
				$credit += $eOperation['amount'];
			}

		}

		$this->assertEquals(round($debit, 2), round($credit, 2), 'l\'ensemble s\'équilibre');

	}

	/**
	 * Un stock épuisé n'est pas un stock oublié : l'annulation reste à passer, et elle seule. Sans
	 * elle, le bilan garderait la valeur de l'an dernier — c'est précisément le défaut que le point
	 * de clôture reproche.
	 */
	public function testOperationsCancelOnlyWhenNothingLeft(): void {

		$eFinancialYear = $this->eFinancialYear();

		$cOperation = InventoryLib::getOperations($eFinancialYear, $this->line('35500000', 1233.96), 0.0, 'testhash0000000001o');

		$this->assertEquals(2, $cOperation->count(), 'l\'annulation seule');
		$this->assertEquals(1233.96, $this->sum($cOperation, '355', \journal\Operation::CREDIT), 'le compte de stock est soldé');
		$this->assertEquals(1233.96, $this->sum($cOperation, '713', \journal\Operation::DEBIT), 'contrepartie en 713, ce sont des produits');

	}

	/**
	 * Un compte déjà à zéro inventorié à zéro n'a rien à écrire. Le cas paraît théorique, il ne
	 * l'est pas : c'est l'état d'un compte l'année suivant son épuisement, et produire deux
	 * écritures à 0,00 € y polluerait le journal chaque année.
	 */
	public function testOperationsWriteNothingOnAnEmptyAccount(): void {

		$cOperation = InventoryLib::getOperations($this->eFinancialYear(), $this->line('31100000', 0.0), 0.0, 'testhash0000000002o');

		$this->assertEquals(0, $cOperation->count(), 'rien à annuler, rien à constater');

	}

	/**
	 * Un stock qui augmente : la contrepartie doit finir créditrice, ce qui **diminue** la charge.
	 * Le sens inverse gonflerait le résultat du double de la variation.
	 */
	public function testGrowingStockReducesTheCharge(): void {

		$cOperation = InventoryLib::getOperations($this->eFinancialYear(), $this->line('31100000', 1000.0), 2500.0, 'testhash0000000003o');

		$variation = $this->sum($cOperation, '603', \journal\Operation::CREDIT) - $this->sum($cOperation, '603', \journal\Operation::DEBIT);

		$this->assertEquals(1500.0, $variation, 'le 603 est créditeur de la hausse du stock');

	}

	/**
	 * Le sélecteur d'ajout ne propose que des comptes de stock, et jamais ceux qui sont déjà à
	 * l'écran : les proposer deux fois offrirait de saisir deux valeurs pour le même compte.
	 */
	public function testAddableAccountsAreStockAccountsOnly(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();

		$accounts = InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, []);

		$this->assertTrue($accounts !== [], 'le plan comporte des comptes de stock');

		foreach($accounts as $accountLabel => $label) {
			$this->assertEquals('3', mb_substr($accountLabel, 0, 1), $accountLabel.' est de classe 3');
			$this->assertDiffer('39', mb_substr($accountLabel, 0, 2), $accountLabel.' n\'est pas une dépréciation');
		}

		$accountLabel = array_key_first($accounts);
		$accountsAfter = InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, [$accountLabel => $this->line($accountLabel, 0.0)]);

		$this->assertFalse(array_key_exists($accountLabel, $accountsAfter), 'un compte déjà affiché n\'est plus proposable');
		$this->assertEquals(count($accounts) - 1, count($accountsAfter), 'et lui seul disparaît');

	}

	/**
	 * Un compte ajouté par le sélecteur n'a rien à annuler : il n'a jamais rien porté. Écrire une
	 * annulation à 0,00 € y polluerait le journal, et une annulation du solde d'un autre compte
	 * serait pire.
	 */
	public function testAddedAccountOnlyRecords(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();

		$accountLabel = array_key_first(InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, []));

		$cInventory = new \Collection();
		$cInventory[$accountLabel] = new Inventory([
			'financialYear' => $eFinancialYear,
			'accountLabel' => $accountLabel,
			'value' => 450.0,
		]);

		InventoryLib::record($eStructure, $eFinancialYear, $cInventory);

		$eInventory = InventoryLib::getByFinancialYear($eFinancialYear)[$accountLabel];
		$cOperation = \journal\Operation::model()->select(\journal\Operation::getSelection())->whereHash($eInventory['hash'])->getCollection();

		$this->assertEquals(2, $cOperation->count(), 'la constatation seule');
		$this->assertEquals(450.0, $this->sum($cOperation, mb_substr($accountLabel, 0, 3), \journal\Operation::DEBIT), 'le compte de stock est débité');

		$balances = \journal\OperationLib::getStockBalances($eFinancialYear);
		$this->assertEquals(450.0, round($balances[$accountLabel], 2), 'le compte porte la valeur comptée');

	}

	/**
	 * Un compte inventorié l'an dernier puis épuisé ne laisse aucune trace comptable cette année :
	 * ni solde, ni à-nouveau, ni écriture. Sans reprise de l'inventaire précédent il disparaîtrait
	 * de l'écran, alors que c'est justement celui qu'il faut recompter — le livret appelle ça
	 * reconduire la méthode d'un exercice à l'autre.
	 */
	public function testPreviousInventoryKeepsAccountsVisible(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		$this->assertTrue($eFinancialYearPrevious->notEmpty(), 'la structure de référence a un exercice précédent');

		// Un compte du plan qu'aucune écriture ne touche sur l'exercice courant : sans la reprise,
		// il n'a aucune raison d'apparaître.
		$accountLabel = array_key_first(InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, InventoryLib::getLines($eStructure, $eFinancialYear)));

		$this->assertFalse(array_key_exists($accountLabel, InventoryLib::getLines($eStructure, $eFinancialYear)), 'le compte est absent au départ');

		// Inventorié à l'exercice précédent, sans écriture : le stock y a été ramené à zéro.
		InventoryLib::create(new Inventory([
			'financialYear' => $eFinancialYearPrevious,
			'accountLabel' => $accountLabel,
			'value' => 0.0,
		]));

		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);

		$this->assertTrue(array_key_exists($accountLabel, $lines), 'il remonte sur l\'exercice suivant');
		$this->assertEquals(0.0, $lines[$accountLabel]['current'], 'sans solde à annuler');
		$this->assertEquals(NULL, $lines[$accountLabel]['value'], 'et sans valeur, elle reste à compter');

		// Et il cesse d'être proposé à l'ajout, puisqu'il est déjà à l'écran.
		$this->assertFalse(array_key_exists($accountLabel, InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, $lines)), 'plus proposable à l\'ajout');

	}

	/**
	 * La racine 603/713 n'est qu'un défaut : une structure qui tient des sous-comptes de variation
	 * — 60311 pour les engrais, 60327 pour les emballages, comme le font les inventaires importés
	 * d'autres logiciels — doit voir l'écriture partir sur celui qu'elle a choisi.
	 */
	public function testChosenVariationAccountIsUsed(): void {

		$eFinancialYear = $this->eFinancialYear();

		$line = $this->line('31100000', 1000.0);
		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS), $line['variationAccountLabel'] ?? NULL, 'la racine par défaut');

		$line['variationAccountLabel'] = '60311000';

		$cOperation = InventoryLib::getOperations($eFinancialYear, $line, 1500.0, 'testhash0000000004o');

		$this->assertEquals(1000.0, $this->sum($cOperation, '60311000', \journal\Operation::DEBIT), 'l\'annulation part sur le sous-compte');
		$this->assertEquals(1500.0, $this->sum($cOperation, '60311000', \journal\Operation::CREDIT), 'la constatation aussi');
		$this->assertEquals(0.0, $this->sum($cOperation, '60300000', \journal\Operation::DEBIT), 'et rien sur la racine');

	}

	/**
	 * Reconduire la méthode, c'est aussi reconduire les comptes : une structure qui ventile ses
	 * variations en sous-comptes doit les retrouver l'année suivante plutôt que de tout
	 * reparamétrer. Sans cela le même stock changerait de contrepartie d'un exercice à l'autre, et
	 * la comparaison perdrait son sens.
	 */
	public function testPreviousVariationAccountIsCarriedOver(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$accountLabel = array_key_first(InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, InventoryLib::getLines($eStructure, $eFinancialYear)));
		$racine = \account\AccountLabelLib::pad(InventoryLib::getVariationClass($accountLabel));

		InventoryLib::create(new Inventory([
			'financialYear' => $eFinancialYearPrevious,
			'accountLabel' => $accountLabel,
			'value' => 0.0,
			'variationAccountLabel' => '60327000',
		]));

		$line = InventoryLib::getLines($eStructure, $eFinancialYear)[$accountLabel];

		$this->assertDiffer($racine, $line['variationAccountLabel'], 'ce n\'est pas la racine qui est proposée');
		$this->assertEquals('60327000', $line['variationAccountLabel'], 'mais le compte de l\'an dernier');

		// Le choix de l'exercice courant, lui, prime toujours sur celui de l'an dernier.
		InventoryLib::create(new Inventory([
			'financialYear' => $eFinancialYear,
			'accountLabel' => $accountLabel,
			'value' => 120.0,
			'variationAccountLabel' => '60311000',
		]));

		$line = InventoryLib::getLines($eStructure, $eFinancialYear)[$accountLabel];

		$this->assertEquals('60311000', $line['variationAccountLabel'], 'le choix de cette année prime');

	}

	/**
	 * e10 : une avance aux cultures inventoriée contre 6031 avant que 3114 et 3115 passent en production
	 * stockée ne reconduit pas ce 6031, que build() refuserait : la ligne repart de la racine 713. Une
	 * contrepartie de l'an dernier restée dans la famille, elle, se reconduit toujours.
	 */
	public function testPreviousVariationAccountOutsideTheClassIsDropped(): void {

		$line = InventoryLib::getLine(new \Collection(), '31151000', new Inventory(), 0.0, '60310000');
		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS), $line['variationAccountLabel'], 'le 6031 de l\'an dernier n\'est pas repris');

		$build = function(string $variationAccountLabel): bool {
			$fw = new \FailWatch();
			new Inventory(['accountLabel' => '31151000'])->build(['variationAccountLabel'], ['variationAccountLabel' => $variationAccountLabel], new \PropertyList('update'));
			return $fw->ok();
		};

		$this->assertFalse($build('60310000'), 'build() refuse le 6031 sur une avance aux cultures');
		$this->assertTrue($build($line['variationAccountLabel']), 'et accepte la contrepartie proposée');

		$line = InventoryLib::getLine(new \Collection(), '31151000', new Inventory(), 0.0, '71355400');
		$this->assertEquals('71355400', $line['variationAccountLabel'], 'un 7135 de l\'an dernier se reconduit');

		$line = InventoryLib::getLine(new \Collection(), '30110000', new Inventory(), 0.0, '60327000');
		$this->assertEquals('60327000', $line['variationAccountLabel'], 'un approvisionnement garde son sous-compte de 603');

	}

	/**
	 * Retirer une ligne enregistrée emporte ses écritures : le compte revient à ce qu'il portait
	 * avant le comptage, et non à zéro. Mettre 0 dans le formulaire dirait autre chose — un stock
	 * épuisé, pas un inventaire qu'on n'a jamais fait.
	 */
	public function testDeleteRemovesLineAndItsOperations(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();

		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);
		$accountLabel = array_key_first(InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, $lines));

		// Un solde antérieur, étranger à l'inventaire : c'est lui qui doit réapparaître.
		foreach(InventoryLib::getOperations($eFinancialYear, $this->line($accountLabel, 0.0), 480.0, 'testhash0000000006o') as $eOperation) {
			$eOperation['hash'] = NULL;
			\journal\OperationLib::create($eOperation);
		}

		$cInventory = new \Collection();
		$cInventory[$accountLabel] = new Inventory([
			'financialYear' => $eFinancialYear,
			'accountLabel' => $accountLabel,
			'value' => 1100.0,
		]);

		InventoryLib::record($eStructure, $eFinancialYear, $cInventory);

		$eInventory = InventoryLib::getByFinancialYear($eFinancialYear)[$accountLabel];
		$hash = $eInventory['hash'];

		$this->assertEquals(4, \journal\Operation::model()->whereHash($hash)->count(), 'les écritures de l\'inventaire sont en place');

		InventoryLib::delete($eInventory);

		$this->assertFalse(InventoryLib::getByFinancialYear($eFinancialYear)->offsetExists($accountLabel), 'la ligne a disparu');
		$this->assertEquals(0, \journal\Operation::model()->whereHash($hash)->count(), 'ses écritures aussi');

		$balances = \journal\OperationLib::getStockBalances($eFinancialYear);
		$this->assertEquals(480.0, round($balances[$accountLabel], 2), 'le compte retrouve son solde d\'avant le comptage');

		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);
		$this->assertEquals(NULL, $lines[$accountLabel]['value'], 'et l\'écran ne montre plus aucune valeur comptée');

	}

	/**
	 * Une écriture de stock saisie au livre journal, sans passer par l'inventaire.
	 *
	 * Elle n'a pas de hash, donc rien ne l'exclut du solde : l'écran la montre, l'enregistrement
	 * l'annule comme n'importe quel autre mouvement, et le compte finit à la valeur comptée et non à
	 * la somme des deux. C'est le solde du compte qui commande, jamais l'origine des écritures.
	 */
	public function testManualOperationIsTakenIntoAccount(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();

		// Les lignes courantes sont passées au sélecteur : le compte retenu est donc libre de toute
		// écriture et de toute ligne d'inventaire, y compris celles posées par les autres tests.
		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);
		$accountLabel = array_key_first(InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, $lines));

		foreach(InventoryLib::getOperations($eFinancialYear, $this->line($accountLabel, 0.0), 620.0, 'testhash0000000005o') as $eOperation) {
			$eOperation['hash'] = NULL;
			\journal\OperationLib::create($eOperation);
		}

		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);

		$this->assertTrue(array_key_exists($accountLabel, $lines), 'le compte apparaît à l\'écran sans ligne d\'inventaire');
		$this->assertEquals(620.0, $lines[$accountLabel]['current'], 'et son solde est celui de la saisie manuelle');
		$this->assertEquals(NULL, $lines[$accountLabel]['value'], 'rien n\'a encore été compté');

		$cInventory = new \Collection();
		$cInventory[$accountLabel] = new Inventory([
			'financialYear' => $eFinancialYear,
			'accountLabel' => $accountLabel,
			'value' => 900.0,
		]);

		InventoryLib::record($eStructure, $eFinancialYear, $cInventory);

		$balances = \journal\OperationLib::getStockBalances($eFinancialYear);
		$this->assertEquals(900.0, round($balances[$accountLabel], 2), 'le compte porte la valeur comptée, pas la somme des deux');

		$eInventory = InventoryLib::getByFinancialYear($eFinancialYear)[$accountLabel];
		$this->assertEquals(4, \journal\Operation::model()->whereHash($eInventory['hash'])->count(), 'annulation de la saisie manuelle, puis constatation');

	}

	/**
	 * De bout en bout, et surtout : réenregistrer remplace au lieu d'accumuler.
	 */
	public function testRecordReplacesItsOwnOperations(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->eFinancialYear();

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_STOCK);
		$this->assertTrue($eJournalCode->notEmpty(), 'le journal de stock existe dans le plan');

		// Le solde que le compte porte déjà, relevé avant d'y toucher.
		//
		// Il ne vaut pas zéro : la structure de référence a un bilan d'ouverture, qui reprend les
		// comptes de stock par un à-nouveau. Le figer à zéro rendait ce test dépendant de l'état des
		// données — il est tombé le jour où l'exercice courant a été ouvert, sur un compte qui portait
		// alors 350 € d'à-nouveau, alors que rien du code testé n'avait bougé.
		$linesBefore = InventoryLib::getLines($eStructure, $eFinancialYear);
		$currentBefore = $linesBefore['31111000']['current'] ?? 0.0;

		// Une écriture de stock étrangère à l'inventaire, dans le même journal : c'est elle qui ne
		// doit jamais disparaître. Elle tient lieu des inventaires importés d'un autre logiciel.
		$hashForeign = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);
		$lineForeign = $this->line('31111000', 0.0);

		foreach(InventoryLib::getOperations($eFinancialYear, $lineForeign, 800.0, $hashForeign) as $eOperation) {
			\journal\OperationLib::create($eOperation);
		}

		$countForeign = \journal\Operation::model()->whereHash($hashForeign)->count();
		$this->assertEquals(2, $countForeign, 'l\'écriture étrangère est en place');

		// L'inventaire porte sur un autre compte, qui vient d'être créé par l'écriture ci-dessus.
		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);
		$this->assertTrue(array_key_exists('31111000', $lines), 'le compte mouvementé apparaît dans les lignes');
		$this->assertEquals($currentBefore + 800.0, $lines['31111000']['current'], 'avec son solde');

		$cInventory = new \Collection();
		$cInventory['31111000'] = new Inventory([
			'financialYear' => $eFinancialYear,
			'accountLabel' => '31111000',
			'value' => 1200.0,
		]);

		InventoryLib::record($eStructure, $eFinancialYear, $cInventory);

		$lines = InventoryLib::getLines($eStructure, $eFinancialYear);
		$this->assertEquals(1200.0, $lines['31111000']['value'], 'la valeur comptée est retenue');
		$this->assertEquals($currentBefore + 800.0, $lines['31111000']['current'], 'le solde à annuler ignore nos propres écritures');

		$eInventory = InventoryLib::getByFinancialYear($eFinancialYear)['31111000'];
		$this->assertDiffer(NULL, $eInventory['hash'], 'la ligne retient le hash de ses écritures');

		$countFirst = \journal\Operation::model()->whereHash($eInventory['hash'])->count();
		$this->assertEquals(4, $countFirst, 'annulation et constatation');

		// Le hash est relevé maintenant : record() le remplace sur l'élément lui-même, et le relire
		// après coup rendrait le nouveau — l'assertion passerait sans rien vérifier.
		$hashFirst = $eInventory['hash'];

		// Deuxième passage : c'est ici que la première version détruisait tout.
		$cInventory['31111000'] = $eInventory;
		$cInventory['31111000']['value'] = 1750.0;

		InventoryLib::record($eStructure, $eFinancialYear, $cInventory);

		$eInventoryAfter = InventoryLib::getByFinancialYear($eFinancialYear)['31111000'];

		$this->assertDiffer($hashFirst, $eInventoryAfter['hash'], 'un nouveau groupe d\'écritures');
		$this->assertEquals(0, \journal\Operation::model()->whereHash($hashFirst)->count(), 'les écritures du premier passage ont disparu');
		$this->assertEquals(4, \journal\Operation::model()->whereHash($eInventoryAfter['hash'])->count(), 'remplacées, pas ajoutées');
		$this->assertEquals($countForeign, \journal\Operation::model()->whereHash($hashForeign)->count(), 'l\'écriture étrangère est intacte');

		$balances = \journal\OperationLib::getStockBalances($eFinancialYear);
		$this->assertEquals(1750.0, round($balances['31111000'], 2), 'le compte porte exactement la valeur comptée');

	}

}
?>
