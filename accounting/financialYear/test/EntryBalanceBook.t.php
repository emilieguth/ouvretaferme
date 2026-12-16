<?php
namespace financialYear;

/**
 * Le bilan d'entrée du premier exercice au réel qui suit un livre des recettes (EntryBalanceLib::getBookProposal()) :
 * ce que l'ouverture propose, ce qu'elle refuse tant qu'une valeur manque, ce qu'elle écrit une fois le solde des
 * comptes bancaires et la durée restante des biens saisis, la reprise des fiches, et l'effet nul sur le résultat
 * d'une créance encaissée après l'ouverture, retenue ou non.
 *
 * Décor à des années lointaines sur F5, l'horloge posée dans chacune : la pièce et son règlement se datent du jour,
 * et la transaction du harnais est annulée après chaque méthode.
 *
 * Lancement : dev/test package=financialYear file=EntryBalanceBook
 */
class EntryBalanceBookTest extends EntryBalanceBookFixtureTest {

	const AMOUNT = 100.00;

	/**
	 * Un terrain de 30 000 se reprend à sa valeur, sans champ. Un matériel de 50 000 mis en service le
	 * 01/01/1976 a couru 60 mois au 01/01/1981 : avec 180 mois restants, il se propose à
	 * 50 000 × 180 ÷ 240 = 37 500, et l'écart de 12 500 va au 28x. Le compte bancaire se saisit, à découvert
	 * de 500 : il s'écrit au crédit, et le compte de l'exploitant prend l'écart dans son sens.
	 */
	public function testAssetsAndBank(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1980);

		$eAssetLand = $this->createAsset('2111', 30000.00, '1976-01-01');
		$eAssetMachine = $this->createAsset('2154', 50000.00, '1976-01-01');

		$this->closePreviousYear($eFinancialYearPrevious);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$eOperationLand = $this->findByAsset($cOperation, $eAssetLand);
		$eOperationMachine = $this->findByAsset($cOperation, $eAssetMachine);

		$this->assertEquals([NULL, 30000.00, FALSE], [$eOperationLand['entryKey'], $eOperationLand['entryProposed'], $eOperationLand['entryRequired']], 'le terrain à sa valeur, sans champ');
		$this->assertEquals([EntryBalanceLib::RULE_ASSET.'-'.$eAssetMachine['id'], NULL, TRUE, 60], [$eOperationMachine['entryKey'], $eOperationMachine['entryProposed'], $eOperationMachine['entryRequired'], $eOperationMachine['entryElapsed']], 'le matériel attend sa durée restante, 60 mois écoulés');

		$cOperationBank = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_TREASURY and $eOperation['eBankAccount']->notEmpty());

		$this->assertEquals($cOperationBank->count() + 1, EntryBalanceLib::getMissing($cOperation, []), 'chaque compte bancaire et le matériel manquent');

		$this->assertFails('EntryBalance::amount.bankMissing', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, []), 'un compte bancaire vide est refusé');
		$this->assertFails('EntryBalance::duration.missing', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['duration' => [$eOperationMachine['entryKey'] => '0']]), 'une durée de 0 est refusée');
		$this->assertFails('EntryBalance::duration.tooLong', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['duration' => [$eOperationMachine['entryKey'] => '541']]), 'une durée totale au-delà de 600 mois est refusée');
		$this->assertFails('EntryBalance::amount.assetAbove', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['duration' => [$eOperationMachine['entryKey'] => '180'], 'amount' => [$eOperationMachine['entryKey'] => '40000']]), 'un bien ne se retient pas au-delà de sa valeur proposée');

		$this->expectNotExpected(fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => ['asset-0' => '10']]), 'une clé que la proposition ne porte pas');

		// Le premier compte à découvert de 500, les autres à zéro.
		$input = $this->getBankInput($cOperation);
		$input['duration'] = [$eOperationMachine['entryKey'] => '180'];

		$bankKey = array_key_first($input['amount']);
		$input['amount'][$bankKey] = '500';
		$input['type'][$bankKey] = \journal\Operation::CREDIT;

		$this->assertFails('EntryBalance::account.stock', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input + ['account' => [EntryBalanceLib::KEY_STOCK_NEW => '411']]), 'un stock ne s\'ajoute que sur un compte de stock');
		$this->assertFails('EntryBalance::account.stock', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input + ['account' => [EntryBalanceLib::KEY_STOCK_NEW => '391']]), 'ni sur une dépréciation de stock');

		$input['account'] = [EntryBalanceLib::KEY_STOCK_NEW => '31'];
		$input['amount'][EntryBalanceLib::KEY_STOCK_NEW] = '1000';

		$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

		$this->assertEquals(0, EntryBalanceLib::getMissing($cOperation, $corrections), 'plus rien ne manque');
		$this->assertEquals([37500.00, 180], [$corrections[$eOperationMachine['entryKey']]['amount'], $corrections[$eOperationMachine['entryKey']]['duration']], 'le matériel à 37 500 sur 180 mois');

		// Le recompte de l'écran : rien ne se chiffre tant qu'une valeur manque ou serait refusée, puis il annonce ce
		// que l'ouverture écrit. À-nouveaux au débit, 80 000 de biens et 1 000 de stock ; au crédit, 12 500 au 28x,
		// 500 de découvert et 68 000 au compte de l'exploitant.
		$inputMissing = $input;
		unset($inputMissing['duration']);

		$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $inputMissing);
		$this->assertEquals([1, FALSE, NULL, NULL], [$preview['missing'], $preview['isOwnerKnown'], $preview['summary'], $preview['totals']], 'sans la durée du matériel, ni le compte de l\'exploitant ni les totaux');
		$this->assertEquals(NULL, $this->findRow($preview['groups'], $eOperationMachine['entryKey'])['entryWritten'], 'le matériel sans durée n\'écrit rien');
		$this->assertEquals([FALSE, 0], [$preview['isJudged'], $preview['fw']->count()], 'tant qu\'une valeur manque, rien n\'est jugé');

		$inputRefused = $input;
		$inputRefused['amount'][$eOperationMachine['entryKey']] = '40000';

		$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $inputRefused);
		$this->assertEquals([0, FALSE, NULL], [$preview['missing'], $preview['isOwnerKnown'], $preview['summary']], 'une valeur que l\'ouverture refuserait ne se chiffre pas');
		$this->assertEquals([TRUE, ['amount['.$eOperationMachine['entryKey'].']']], [$preview['isJudged'], array_column($preview['fw']->format(), 2)], 'son refus est rendu pour le seul champ du matériel');

		$inputNegative = $input;
		$inputNegative['amount'][$eOperationMachine['entryKey']] = '-5';

		$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $inputNegative);
		$this->assertEquals([['EntryBalance::amount.negative', 'amount['.$eOperationMachine['entryKey'].']']], array_map(fn(array $fail) => [$fail[0], $fail[2]], $preview['fw']->format()), 'un bien négatif est refusé par son propre message, sa ligne n\'ayant pas de sens à choisir');

		$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);
		$eOperationOwner = $preview['groups'][EntryBalanceLib::RULE_OWNER]['cOperation']->first();

		$this->assertEquals([0, TRUE], [$preview['missing'], $preview['isOwnerKnown']], 'plus rien ne manque, le compte de l\'exploitant est connu');
		$this->assertEquals([TRUE, 0], [$preview['isJudged'], $preview['fw']->count()], 'la saisie jugée n\'a aucun refus');
		$this->assertEquals([\journal\Operation::CREDIT, 68000.00], [$eOperationOwner['type'], $eOperationOwner['amount']], 'le compte de l\'exploitant au crédit de 68 000');
		$this->assertEquals([81000.00, 81000.00, TRUE], [$preview['summary']['debit'], $preview['summary']['credit'], $preview['summary']['isBalanced']], 'les totaux des à-nouveaux à 81 000');
		$this->assertEquals(['debit' => 50000.00, 'credit' => 12500.00], $this->findRow($preview['groups'], $eOperationMachine['entryKey'])['entryWritten'], 'le matériel écrit sa valeur d\'origine au débit et son amortissement au crédit, sur sa ligne');
		$this->assertEquals(['debit' => 0.00, 'credit' => 500.00], $this->findRow($preview['groups'], $cOperationBank->first()['entryKey'])['entryWritten'], 'le découvert au crédit, dans son sens');
		$this->assertEquals([$preview['summary']['debit'], $preview['summary']['credit']], [$preview['totals']['debit'], $preview['totals']['credit']], 'les totaux de l\'écran sont ceux des à-nouveaux écrits');
		$this->assertEquals($preview['totals'], $this->sumCells($preview['groups']), 'les totaux sont la somme exacte des cases affichées');

		// Le premier rendu se compose des valeurs que son formulaire posterait : le recompte de ces mêmes valeurs
		// rend les mêmes cases.
		$cOperationPage = OpeningLib::getRetainedEarningsToWrite($eFinancialYearPrevious, $eFinancialYearNext, '');
		$inputPage = EntryBalanceLib::getBookInput($cOperationPage);
		$screen = EntryBalanceLib::getBookScreen($cOperationPage, $eFinancialYearPrevious, $eFinancialYearNext, $inputPage);
		$previewPage = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $inputPage);

		$this->assertEquals([$previewPage['missing'], $previewPage['totals'], $this->sumCells($previewPage['groups'])], [$screen['missing'], $screen['totals'], $this->sumCells($screen['groups'])], 'le rendu complet et le recompte des mêmes valeurs ont les mêmes cases');

		$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');
		$this->assertEquals(80000.00, $this->getBalance($eFinancialYearNext, '21'), 'le terrain et le matériel à leur valeur d\'origine');
		$this->assertEquals(-12500.00, $this->getBalance($eFinancialYearNext, '28'), 'l\'écart du matériel au 28x');
		$this->assertEquals(-500.00, $this->getBalance($eFinancialYearNext, '512'), 'le découvert au crédit du 512');
		$this->assertEquals(1000.00, $this->getBalance($eFinancialYearNext, '31'), 'le stock ajouté');
		$this->assertEquals(-(80000.00 - 12500.00 + 1000.00 - 500.00), $this->getBalance($eFinancialYearNext, '108'), 'le compte de l\'exploitant prend l\'écart dans son sens, au crédit');
		$this->assertEquals([0.0, 0.0], [$this->getBalance($eFinancialYearNext, '6'), $this->getBalance($eFinancialYearNext, '7')], 'aucune charge ni aucun produit à l\'ouverture');

		$eAssetMachineRead = \asset\AssetLib::getById($eAssetMachine['id']);

		$this->assertEquals([240, 240, 12500.00], [$eAssetMachineRead['economicDuration'], $eAssetMachineRead['fiscalDuration'], $eAssetMachineRead['economicAmortization']], 'la fiche reprise sur 240 mois, 12 500 déjà amortis');

	}

	/**
	 * Un matériel de 50 000 acquis le 15/12/1984 a couru 48 mois au 01/01/1989 (le mois de l'acquisition ne compte
	 * pas) : avec 72 mois restants, il se propose à 50 000 × 72 ÷ 120 = 30 000. Retenu à 20 000, sa fiche prend
	 * une révision de valeur au premier jour, de base 20 000. La TVA de l'année du livre, sans déclaration à lire,
	 * se saisit : 300 à payer au crédit du 44551.
	 */
	public function testLowerValueAndVat(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1988);

		$eAssetMachine = $this->createAsset('2154', 50000.00, '1984-12-15');

		// La réponse à la porte de l'assujettissement (`financialYear/page/hasVat.p.php`), pour l'année du livre.
		$eConfiguration = $this->eStructure->conf();

		$fw = new \FailWatch();

		$eConfiguration->build(['hasVat'], ['hasVat' => '1']);

		$fw->validate();

		\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $eFinancialYearPrevious['startDate'], $eFinancialYearPrevious['endDate']);

		$this->closePreviousYear($eFinancialYearPrevious);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$eOperationMachine = $this->findByAsset($cOperation, $eAssetMachine);

		$this->assertEquals(48, $eOperationMachine['entryElapsed'], '48 mois écoulés depuis le mois qui suit l\'acquisition');

		$cOperationVat = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_VAT);

		if($this->assertDecorPresent($cOperationVat->count() === 1, 'F5 assujettie : une ligne de TVA de l\'année du livre') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $cOperationVat->first()['entryProposed'], 'sans déclaration, la TVA se saisit');

		$input = $this->getBankInput($cOperation);
		$input['duration'] = [$eOperationMachine['entryKey'] => '72'];
		$input['amount'][$eOperationMachine['entryKey']] = '20000';
		$input['amount'][EntryBalanceLib::RULE_VAT] = '300';
		$input['type'][EntryBalanceLib::RULE_VAT] = \journal\Operation::DEBIT;

		$this->assertEquals([\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS), EntryBalanceLib::RULE_RECEIVABLE, ['debit' => 300.00, 'credit' => 0.00]], $this->getVatChosen($eFinancialYearPrevious, $eFinancialYearNext, $input), 'au débit, la TVA se recompte au 44567, sous les créances');

		$input['type'][EntryBalanceLib::RULE_VAT] = \journal\Operation::CREDIT;

		$this->assertEquals([\account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEBIT_CLASS), EntryBalanceLib::RULE_DEBT, ['debit' => 0.00, 'credit' => 300.00]], $this->getVatChosen($eFinancialYearPrevious, $eFinancialYearNext, $input), 'au crédit, au 44551, sous les dettes');

		$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);
		$this->assertEquals($preview['totals'], $this->sumCells($preview['groups']), 'avec la TVA, les totaux sont encore la somme exacte des cases affichées');
		$this->assertEquals([$preview['summary']['debit'], $preview['summary']['credit']], [$preview['totals']['debit'], $preview['totals']['credit']], 'et ceux des à-nouveaux écrits');

		$inputNegative = $input;
		$inputNegative['amount'][EntryBalanceLib::RULE_VAT] = '-5';

		$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $inputNegative);
		$this->assertEquals(['amount['.EntryBalanceLib::RULE_VAT.']'], array_column($preview['fw']->format(), 2), 'une TVA négative est refusée une seule fois');

		$inputNegative['type'][EntryBalanceLib::RULE_VAT] = \journal\Operation::DEBIT;

		$this->assertEquals([\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS), EntryBalanceLib::RULE_RECEIVABLE, NULL], $this->getVatChosen($eFinancialYearPrevious, $eFinancialYearNext, $inputNegative), 'au débit et refusée, la TVA reste sous les créances, sans rien écrire');

		$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

		$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');
		$this->assertEquals(-30000.00, $this->getBalance($eFinancialYearNext, '28'), 'l\'écart à la valeur retenue au 28x');
		$this->assertEquals(-300.00, $this->getBalance($eFinancialYearNext, '44551'), 'la TVA à payer au crédit du 44551');

		$eAssetMachineRead = \asset\AssetLib::getById($eAssetMachine['id']);

		$this->assertEquals([120, 120, 30000.00, $eFinancialYearNext['startDate']], [$eAssetMachineRead['economicDuration'], $eAssetMachineRead['fiscalDuration'], $eAssetMachineRead['economicAmortization'], $eAssetMachineRead['resumeDate']], 'la fiche reprise sur 120 mois, au premier jour');

		$cRevision = \asset\Revision::model()
			->select(['type', 'date', 'amortizableBase'])
			->whereAsset($eAssetMachine)
			->getCollection();

		$revisions = [];

		foreach($cRevision as $eRevision) {
			$revisions[] = [$eRevision['type'], $eRevision['date'], $eRevision['amortizableBase']];
		}

		$this->assertEquals([[\asset\Revision::VALUE, $eFinancialYearNext['startDate'], 20000.00]], $revisions, 'une révision de valeur au premier jour, de base 20 000');

	}

	/**
	 * Une facture de 100 restée due au dernier jour du livre entre au 411 et se contre-passe au 7x : encaissée
	 * 100 après l'ouverture, elle laisse un résultat nul. Retenue à 60 puis encaissée 100, l'écart de 40 revient
	 * au résultat par le 781 ; encaissée 60, rien.
	 */
	public function testReceivable(): void {

		$this->setAdminOnline();

		$year = 1984;

		foreach([[NULL, 100.00, 0.0], [60.00, 100.00, 40.00], [60.00, 60.00, 0.0]] as [$retained, $paid, $result]) {

			$label = ($retained === NULL ? 'au nominal' : 'retenue à '.$retained).', encaissée '.$paid;

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year);

			$this->setClock($year.'-12-10 12:00:00');
			$eInvoice = $this->createInvoice($this->createSaleWithItems([[self::AMOUNT, 0.0]], withPayment: FALSE));

			$this->closePreviousYear($eFinancialYearPrevious);

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
			$eOperationReceivable = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and $eOperation['eInvoice']->is($eInvoice))->first() ?? new \journal\Operation();

			if($this->assertTrue($eOperationReceivable->notEmpty(), $label.' : la facture due est une créance du bilan d\'entrée') === FALSE) {
				return;
			}

			$this->assertEquals([self::AMOUNT, \journal\Operation::DEBIT, TRUE], [$eOperationReceivable['amount'], $eOperationReceivable['type'], $eOperationReceivable['entryReversed']], $label.' : au débit du 411, contre-passée');

			$input = $this->getBankInput($cOperation);

			if($retained !== NULL) {
				$input['amount'][$eOperationReceivable['entryKey']] = (string)$retained;
			}

			$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);

			$this->assertEquals(['debit' => self::AMOUNT, 'credit' => ($retained === NULL ? 0.0 : self::AMOUNT - $retained)], $this->findRow($preview['groups'], $eOperationReceivable['entryKey'])['entryWritten'], $label.' : la créance au débit, sa dépréciation au crédit, sur sa ligne');
			$this->assertEquals($preview['totals'], $this->sumCells($preview['groups']), $label.' : les totaux sont la somme exacte des cases affichées');
			$this->assertEquals([$preview['summary']['debit'], $preview['summary']['credit']], [$preview['totals']['debit'], $preview['totals']['credit']], $label.' : et ceux des à-nouveaux écrits');

			$inputAbove = $input;
			$inputAbove['amount'][$eOperationReceivable['entryKey']] = (string)(self::AMOUNT + 1);

			$this->assertEquals(NULL, $this->findRow(EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $inputAbove)['groups'], $eOperationReceivable['entryKey'])['entryWritten'], $label.' : retenue au-delà de son nominal, la créance n\'écrit rien');

			$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input));

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');
			$this->assertEquals(0.0, $this->getBalance($eFinancialYearNext, '411'), $label.' : le 411 soldé par la contre-passation');
			$this->assertEquals(-self::AMOUNT + ($retained === NULL ? 0.0 : self::AMOUNT - $retained), \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $label.' : la contre-passation retire la vente, la reprise du 491 remet l\'écart');

			$receivables = \taxReturn\TaxSystemChangeLib::getReceivables($eFinancialYearNext);
			$base = round(self::AMOUNT - ($retained === NULL ? 0.0 : self::AMOUNT - $retained), 2);

			$this->assertEquals([self::AMOUNT, $base, (int)round($base * 13 / 100), FALSE], [$receivables['ht'], $receivables['base'], $receivables['amount'], $receivables['isUnknown']], $label.' : 72 E bis, la créance hors taxes moins sa dépréciation, à 13 %');

			$this->setClock(($year + 1).'-02-01 12:00:00');
			$this->payInvoice($eInvoice, $paid);
			$this->import(($year + 1).'-02-01');

			$this->assertEquals($result, \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $label.' : le résultat du premier exercice au réel');

			$year += 4;

		}

	}

	/**
	 * Après un livre, l'exercice en compta complète resté au micro-BA compose le même bilan d'entrée, sans les
	 * règles du passage au réel (décidé le 2026-11-14). Le matériel de 50 000 mis en service cinq ans avant
	 * l'ouverture vaut 37 500 au linéaire, avec 180 mois restants au réel, sur 240 mois d'usage au micro-BA, où
	 * aucune autre valeur n'est possible. Au micro-BA, la durée d'usage se lit sur la fiche qui en porte une, sans
	 * saisie, et le linéaire se compte au jour près comme le cadre E (BOI-BA-BASE-15-20 § 50 et § 60). La facture de
	 * 100 hors taxes due au dernier jour du livre se reprend à son nominal, sans dépréciation, et sa
	 * contre-passation prend le hash d'une extourne : son encaissement entre une fois au livre des recettes,
	 * comme une recette de son année (BOI-BA-BASE-15-10 § 80). Au réel, la contre-passation garde le hash des
	 * à-nouveaux. Après une compta complète, un micro-BA qui le reste se reporte sans bilan d'entrée.
	 */
	public function testTowardsMicro(): void {

		$this->setAdminOnline();

		$year = 1972;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			foreach([FinancialYear::MICRO_BA, FinancialYear::BA_REEL_SIMPLIFIE] as $taxSystem) {

				$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').', vers '.$taxSystem;
				$isMicro = ($taxSystem === FinancialYear::MICRO_BA);

				[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year);

				// Sans build() : le cas veut l'exercice précédent dans le mode du parcours et le suivant dans le régime
				// demandé, ce que l'écran des paramètres ne change pas une fois l'exercice créé.
				FinancialYear::model()->update($eFinancialYearPrevious, ['accountingMode' => $accountingMode]);
				FinancialYear::model()->update($eFinancialYearNext, ['taxSystem' => $taxSystem]);
				$eFinancialYearPrevious['accountingMode'] = $accountingMode;
				$eFinancialYearNext['taxSystem'] = $taxSystem;

				FinancialYearLib::deleteCache($this->eStructure);

				if($accountingMode === FinancialYear::ACCOUNTING) {

					$this->closePreviousYear($eFinancialYearPrevious);

					$this->assertEquals($isMicro === FALSE, EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext), $label.' : bilan d\'entrée au seul passage au réel');

					$year += 2;
					continue;

				}

				if($hasVat) {
					$this->setHasVat($eFinancialYearPrevious);
					$this->setHasVat($eFinancialYearNext);
				}

				$eAssetMachine = $this->createAsset('2154', 50000.00, ($year - 4).'-01-01');
				$eAssetSprayer = $this->createAsset('2154', 12000.00, ($year - 2).'-06-01', residualValue: 3000.00);

				// Au micro-BA, deux fiches qui portent leur durée d'usage : un tracteur mis en service un 15 du mois,
				// et un outil dont la durée est échue.
				$eAssetTractor = $isMicro ? $this->createAsset('2154', 42000.00, ($year - 3).'-03-15', fiscalDuration: 84) : new \asset\Asset();
				$eAssetExpired = $isMicro ? $this->createAsset('2154', 6000.00, ($year - 4).'-01-01', fiscalDuration: 36) : new \asset\Asset();

				$this->setClock($year.'-12-10 12:00:00');
				$eInvoice = $this->createInvoice($this->createSaleWithItems([$hasVat ? [120.00, 20.0] : [100.00, 0.0]], withPayment: FALSE));

				$this->closePreviousYear($eFinancialYearPrevious);

				$this->assertEquals($isMicro === FALSE, EntryBalanceLib::isFirstReal($eFinancialYearPrevious, $eFinancialYearNext), $label.' : passage au réel');

				$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

				$eOperationMachine = $this->findByAsset($cOperation, $eAssetMachine);
				$eOperationReceivable = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and $eOperation['eInvoice']->is($eInvoice))->first() ?? new \journal\Operation();

				if($this->assertTrue($eOperationReceivable->notEmpty(), $label.' : la facture due est une créance du bilan d\'entrée') === FALSE) {
					return;
				}

				$this->assertEquals([$isMicro === FALSE, TRUE], [$eOperationReceivable['entryKey'] !== NULL, $eOperationReceivable['entryReversed']], $label.' : la créance ne se déprécie qu\'au réel, et se contre-passe toujours');
				$this->assertEquals([TRUE, NULL, $isMicro ? NULL : 60], [$eOperationMachine['entryRequired'], $eOperationMachine['entryDuration'], $eOperationMachine['entryElapsed']], $label.' : le matériel attend sa durée, et 60 mois écoulés au réel');

				// Un bien des tours précédents reste à reprendre, la reprise n'écrivant aucune dotation : il prend 180 mois,
				// sauf au micro-BA quand sa fiche porte déjà sa durée d'usage, que la saisie ne change pas.
				$input = $this->getBankInput($cOperation);
				$input['duration'] = [];

				foreach($cOperation as $eOperation) {
					if($eOperation['entryRule'] === EntryBalanceLib::RULE_ASSET and $eOperation['entryKey'] !== NULL) {
						$input['duration'][$eOperation['entryKey']] = '180';
					}
				}

				// Au micro-BA, 240 mois d'usage laissent au matériel les 180 restants du réel.
				$input['duration'][$eOperationMachine['entryKey']] = $isMicro ? '240' : '180';

				// Le pulvérisateur du décor de recette : 12 000, résiduelle 3 000, 31 mois écoulés et 29 restants, sur 60
				// mois d'usage. Au micro-BA comme au réel, la valeur d'origine au prorata, sans la résiduelle
				// (BOI-BA-BASE-15-20 § 50) : 12 000 × 29 ÷ 60 = 5 800.
				$eOperationSprayer = $this->findByAsset($cOperation, $eAssetSprayer);
				$input['duration'][$eOperationSprayer['entryKey']] = $isMicro ? '60' : '29';

				$this->assertEquals($isMicro ? NULL : 31, $eOperationSprayer['entryElapsed'], $label.' : au réel, le pulvérisateur a couru 31 mois');
				$this->assertEquals(5800.00, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input)[$eOperationSprayer['entryKey']]['amount'], $label.' : la valeur du pulvérisateur sur son prix de revient');

				if($isMicro) {

					// Une fiche sans durée d'usage la demande ; une durée d'usage plus courte que l'écoulé n'est pas
					// refusée, le bien entre à zéro.
					$inputMissing = $input;
					unset($inputMissing['duration'][$eOperationMachine['entryKey']]);

					$this->assertFails('EntryBalance::duration.missing', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputMissing), $label.' : sans durée sur la fiche, la durée d\'usage se saisit');

					$inputExpired = $input;
					$inputExpired['duration'][$eOperationMachine['entryKey']] = '12';

					$correctionExpired = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputExpired)[$eOperationMachine['entryKey']];

					$this->assertEquals([0.0, 12], [$correctionExpired['amount'], $correctionExpired['months']], $label.' : 12 mois d\'usage sur 60 écoulés, le matériel entre à zéro sur 12 mois');

					$inputLong = $input;
					$inputLong['duration'][$eOperationMachine['entryKey']] = (string)(\asset\AssetSetting::AMORTIZATION_DURATION_MAX + 1);

					$this->assertFails('EntryBalance::duration.tooLong', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputLong), $label.' : une durée que la fiche n\'admet pas');

					// Le tracteur porte 84 mois d'usage : sa valeur est proposée sans saisie, et les 180 mois postés pour
					// lui ne changent rien. Mis en service un 15, il a couru 45 mois et 16 jours : le compte en mois
					// entiers en ferait 45 et 19 500, le cadre E compte au jour près et la valeur d'entrée le suit.
					$eOperationTractor = $this->findByAsset($cOperation, $eAssetTractor);
					$eOperationExpired = $this->findByAsset($cOperation, $eAssetExpired);

					$financialYearsTractor = [];

					foreach(range($year - 3, $year) as $yearReputed) {
						$financialYearsTractor[] = ['startDate' => $yearReputed.'-01-01', 'endDate' => $yearReputed.'-12-31', 'isMicro' => TRUE, 'isReputed' => TRUE];
					}

					$reputedTractor = \taxReturn\FixedAssetLib::getReputed($eAssetTractor, $eFinancialYearNext['startDate'], $financialYearsTractor)['reputed'];
					$correctionsMicro = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

					$this->assertEquals(
						[84, TRUE, round(42000.00 - $reputedTractor, 2), round(42000.00 - $reputedTractor, 2), 84],
						[$eOperationTractor['entryDuration'], $eOperationTractor['entryDurationFromAsset'], $eOperationTractor['entryProposed'], $correctionsMicro[$eOperationTractor['entryKey']]['amount'], $correctionsMicro[$eOperationTractor['entryKey']]['months']],
						$label.' : le tracteur sur la durée de sa fiche, à la valeur que laisse le réputé du cadre E'
					);
					// L'écran ne poste aucune durée pour une fiche qui porte la sienne : rien n'y manque.
					$inputScreen = $input;
					unset($inputScreen['duration'][$eOperationTractor['entryKey']], $inputScreen['duration'][$eOperationExpired['entryKey']]);

					$this->assertEquals([FALSE, 0], [$eOperationTractor['entryRequired'], EntryBalanceLib::getMissing($cOperation, EntryBalanceLib::getTypedKeys($inputScreen))], $label.' : la durée du tracteur ne manque pas à l\'écran');

					$this->assertTrue($eOperationTractor['entryProposed'] !== 19500.00, $label.' : l\'écoulé du tracteur se compte au jour près');

					$this->assertEquals([36, 0.0], [$eOperationExpired['entryDuration'], $correctionsMicro[$eOperationExpired['entryKey']]['amount']], $label.' : l\'outil dont la durée d\'usage est échue entre à zéro');

				}

				// À 2 mois restants, 12 000 × 2 ÷ 33 passe sous la résiduelle. Au réel, le refus tombe sur le champ du
				// montant ; au micro-BA, qui n'en a pas, l'ouverture reprend le bien à cette valeur, résiduelle ramenée.
				$inputShort = $input;
				$inputShort['duration'][$eOperationSprayer['entryKey']] = $isMicro ? '33' : '2';

				if($isMicro) {
					$input = $inputShort;
					$this->assertEquals(727.27, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input)[$eOperationSprayer['entryKey']]['amount'], $label.' : à 2 mois restants, aucun refus au micro-BA');
				} else {
					$this->assertFails('EntryBalance::amount.belowResidual', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputShort), $label.' : au réel, une valeur sous la résiduelle se refuse');
				}

				$inputLower = $input;
				$inputLower['amount'][$eOperationMachine['entryKey']] = '30000';

				if($isMicro) {
					$this->assertFails('EntryBalance::amount.assetLinear', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputLower), $label.' : un bien ne se retient pas sous sa valeur au linéaire');
				} else {
					$this->assertEquals(30000.00, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputLower)[$eOperationMachine['entryKey']]['amount'], $label.' : au réel, un bien se retient sous sa valeur proposée');
				}

				$inputEqual = $input;
				$inputEqual['amount'][$eOperationMachine['entryKey']] = '37500';

				$this->assertEquals(37500.00, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputEqual)[$eOperationMachine['entryKey']]['amount'], $label.' : la valeur proposée est admise');

				$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

				$this->assertEquals(37500.00, $corrections[$eOperationMachine['entryKey']]['amount'], $label.' : le matériel à 37 500 sur 180 mois');

				$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

				$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');
				$amortization = 0.0;

				foreach($cOperation as $eOperation) {
					if($eOperation['entryRule'] === EntryBalanceLib::RULE_ASSET and $eOperation['entryKey'] !== NULL) {
						$amortization += $eOperation['eAsset']['value'] - $corrections[$eOperation['entryKey']]['amount'];
					}
				}

				$this->assertEquals(-round($amortization, 2), $this->getBalance($eFinancialYearNext, '28'), $label.' : l\'amortissement au 28x, 12 500 pour le matériel');
				$this->assertEquals(0.0, $this->getBalance($eFinancialYearNext, '491'), $label.' : aucune dépréciation');

				// Resté au micro-BA, l'exercice a un bilan d'entrée sans être un passage au réel : la facture due ne
				// s'ajoute pas au bénéfice (article 72 E bis du CGI).
				$receivables = \taxReturn\TaxSystemChangeLib::getReceivables($eFinancialYearNext);

				$this->assertTrue(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext), $label.' : un bilan d\'entrée dans les deux régimes');
				$this->assertEquals($isMicro ? NULL : 100.00, $receivables === NULL ? NULL : $receivables['ht'], $label.' : 72 E bis au seul passage au réel');

				// La fiche reprise et le cadre E s'accordent au premier jour : le réputé des années du bien, toutes au
				// micro-BA ou au livre, vaut le cumul repris, et la résiduelle ne dépasse pas ce qui reste.
				$eAssetSprayerResumed = \asset\AssetLib::getById($eAssetSprayer['id']);
				$retainedSprayer = $corrections[$eOperationSprayer['entryKey']]['amount'];

				$financialYearsReputed = [];

				foreach(range($year - 2, $year) as $yearReputed) {
					$financialYearsReputed[] = ['startDate' => $yearReputed.'-01-01', 'endDate' => $yearReputed.'-12-31', 'isMicro' => TRUE, 'isReputed' => TRUE];
				}

				$this->assertEquals(
					[$isMicro ? 33 : 60, $isMicro ? 727.27 : 3000.00, round(12000.00 - $retainedSprayer, 2), round(12000.00 - $retainedSprayer, 2)],
					[
						$eAssetSprayerResumed['fiscalDuration'],
						$eAssetSprayerResumed['residualValue'],
						$eAssetSprayerResumed['economicAmortization'],
						\taxReturn\FixedAssetLib::getReputed($eAssetSprayerResumed, $eFinancialYearNext['startDate'], $financialYearsReputed)['reputed'],
					],
					$label.' : la durée de la fiche reprise, sa résiduelle, son cumul repris et le réputé du cadre E au premier jour'
				);

				if($isMicro) {

					$eAssetTractorResumed = \asset\AssetLib::getById($eAssetTractor['id']);
					$eAssetExpiredResumed = \asset\AssetLib::getById($eAssetExpired['id']);
					$amortizedTractor = round(42000.00 - $corrections[$eOperationTractor['entryKey']]['amount'], 2);

					$this->assertEquals(
						[84, $amortizedTractor, $amortizedTractor, 6000.00],
						[
							$eAssetTractorResumed['fiscalDuration'],
							$eAssetTractorResumed['economicAmortization'],
							\taxReturn\FixedAssetLib::getReputed($eAssetTractorResumed, $eFinancialYearNext['startDate'], $financialYearsTractor)['reputed'],
							$eAssetExpiredResumed['economicAmortization'],
						],
						$label.' : le tracteur repris garde sa durée d\'usage, et le cadre E suit son cumul ; l\'outil échu est amorti en entier'
					);

				}

				$hashes = \journal\Operation::model()
					->whereFinancialYear($eFinancialYearNext)
					->whereAccountLabel('LIKE', \journal\IncomeBookLib::SALES_CLASS.'%')
					->getColumn('hash');

				$this->assertEquals(
					[1, $isMicro],
					[count(array_unique($hashes)), str_ends_with($hashes[0] ?? '', \journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED)],
					$label.' : la contre-passation de la vente sous un seul hash, d\'extourne au micro-BA, des à-nouveaux au réel'
				);

				if($isMicro) {

					$this->setClock(($year + 1).'-02-01 12:00:00');
					$this->payInvoice($eInvoice, $hasVat ? 120.00 : 100.00);
					$this->import(($year + 1).'-02-01');

					$sections = \journal\IncomeBookLib::getSections(($year + 1).'-01-01', ($year + 1).'-12-31', new \Collection([$eFinancialYearNext['id'] => FinancialYearLib::getById($eFinancialYearNext['id'])]));

					$this->assertEquals(100.00, array_sum(array_column($sections, 'total')), $label.' : l\'encaissement entre une fois au livre des recettes, hors taxes');

				}

				$year += 2;

			}

		});

	}

	/**
	 * La reprise d'un FEC n'ouvre pas l'exercice qui suit un livre, qui attend le solde des comptes bancaires
	 * et la durée des biens. Le panneau de la durée ne s'ouvre que sur un bien repris de la structure.
	 */
	public function testRefusals(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1996);

		$eAssetLand = $this->createAsset('2111', 30000.00, '1990-01-01');

		$this->closePreviousYear($eFinancialYearPrevious);

		$this->assertTrue(FinancialYearLib::getById($eFinancialYearNext['id'])->acceptOpen(), 'l\'exercice au réel qui suit un livre s\'ouvre');

		$this->expectNotExpected(fn() => EntryBalanceLib::getResumedAsset($eFinancialYearNext, $eAssetLand['id']), 'un terrain n\'a pas de durée restante');
		$this->expectNotExpected(fn() => EntryBalanceLib::getResumedAsset($eFinancialYearNext, 0), 'un bien inconnu');

		// OpeningLib::open() refuse sur ce compte, en défaisant la transaction : celle du harnais, qui ne se rouvre
		// pas, d'où la garde éprouvée par son seul compte.
		$this->assertTrue(EntryBalanceLib::getMissing(EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext), []) > 0, 'sans le solde des comptes bancaires, une valeur manque et l\'ouverture est refusée');

		$refused = FALSE;

		try {
			RepriseLib::open($this->eStructure, ['year' => '1997'], FALSE, fn(string $line) => NULL);
		} catch(\Exception $e) {
			$refused = str_contains($e->getMessage(), 'livre des recettes');
		}

		$this->assertTrue($refused, 'la reprise d\'un FEC n\'ouvre pas l\'exercice qui suit un livre');

	}

	/**
	 * Une facture d'achat de 120 dont 20 de TVA, reçue le 10/12/1970 et due au dernier jour du livre, entre au
	 * crédit du 401 pour 120 et sa TVA au débit du 44589, où elle attend le règlement (article 298 bis du CGI).
	 * Le compte de l'exploitant prend l'écart, 100 au débit. Contre-passée au premier jour, elle laisse le 401
	 * et le 44589 soldés, et la charge au crédit du 607 pour 100 en règle standard à 20 %, TVA au 44589.
	 */
	public function testSupplier(): void {

		$this->setAdminOnline();

		if($this->requirePartner() === FALSE) {
			return;
		}

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1970);

		$this->setHasVat($eFinancialYearPrevious);

		$this->setClock('1970-12-10 12:00:00');
		$eInvoicing = $this->createInvoicingIn(120.00, 20.0);

		$this->closePreviousYear($eFinancialYearPrevious);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$eOperationDebt = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_DEBT and $eOperation['eInvoicing']->is($eInvoicing))->first() ?? new \journal\Operation();

		if($this->assertTrue($eOperationDebt->notEmpty(), 'la facture d\'achat due est une dette du bilan d\'entrée') === FALSE) {
			return;
		}

		$this->assertEquals(
			[\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \journal\Operation::CREDIT, 120.00, NULL, TRUE],
			[substr($eOperationDebt['accountLabel'], 0, 3), $eOperationDebt['type'], $eOperationDebt['amount'], $eOperationDebt['entryKey'], $eOperationDebt['entryReversed']],
			'au crédit du 401 pour 120, sans champ, contre-passée'
		);

		$cOperationVatPending = $cOperation->find(fn($eOperation) => str_starts_with($eOperation['accountLabel'], \account\AccountSetting::VAT_BUY_PENDING_CLASS));

		$this->assertEquals([[\journal\Operation::DEBIT, 20.00]], $cOperationVatPending->makeArray(fn($eOperation) => [$eOperation['type'], $eOperation['amount']]), 'sa TVA au débit du 44589 pour 20');

		$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $this->getBankInput($cOperation)));

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');
		$this->assertEquals(100.00, $this->getBalance($eFinancialYearNext, '108'), 'le compte de l\'exploitant prend l\'écart, 100 au débit');
		$this->assertEquals([0.0, 0.0], [$this->getBalance($eFinancialYearNext, '401'), $this->getBalance($eFinancialYearNext, \account\AccountSetting::VAT_BUY_PENDING_CLASS)], 'le 401 et le 44589 soldés par la contre-passation');

		$cOperationCharge = \journal\Operation::model()
			->select(['type', 'amount', 'vatRule', 'vatAccountNumber', 'vatRate'])
			->whereFinancialYear($eFinancialYearNext)
			->whereAccountLabel('LIKE', self::ACCOUNT_PURCHASE.'%')
			->getCollection();

		$this->assertEquals(
			[[\journal\Operation::CREDIT, 100.00, \journal\Operation::VAT_STD, \account\AccountSetting::VAT_BUY_PENDING_CLASS, 20.0]],
			$cOperationCharge->makeArray(fn($eOperation) => [$eOperation['type'], $eOperation['amount'], $eOperation['vatRule'], $eOperation['vatAccountNumber'], $eOperation['vatRate']]),
			'la charge contre-passée au crédit du 607 pour 100, à 20 % en attente au 44589'
		);

	}

	/**
	 * Un matériel de 50 000 acquis le 15/12/1964, dans le dernier exercice du livre, n'a rien consommé au
	 * 01/01/1965 (le mois de l'acquisition ne compte pas) : E = 0. Une durée restante vide, absente ou nulle est
	 * refusée, qui laisserait la valeur proposée sans durée totale (E + R = 0) ; 601 mois dépassent les 600 d'une
	 * fiche. Avec 60 mois, il se propose à 50 000 × 60 ÷ 60 = 50 000 : rien au 28x, la fiche sur 60 mois.
	 */
	public function testAcquiredInLastMonth(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1964);

		$eAssetMachine = $this->createAsset('2154', 50000.00, '1964-12-15');

		$this->closePreviousYear($eFinancialYearPrevious);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$eOperationMachine = $this->findByAsset($cOperation, $eAssetMachine);

		$this->assertEquals([EntryBalanceLib::RULE_ASSET.'-'.$eAssetMachine['id'], NULL, TRUE, 0], [$eOperationMachine['entryKey'], $eOperationMachine['entryProposed'], $eOperationMachine['entryRequired'], $eOperationMachine['entryElapsed']], 'le matériel attend sa durée restante, aucun mois écoulé');

		$input = $this->getBankInput($cOperation);
		$key = $eOperationMachine['entryKey'];

		$this->assertFails('EntryBalance::duration.missing', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input), 'une durée absente est refusée');
		$this->assertFails('EntryBalance::duration.missing', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input + ['duration' => [$key => '']]), 'une durée vide est refusée');
		$this->assertFails('EntryBalance::duration.missing', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input + ['duration' => [$key => '0']]), 'une durée de 0 est refusée');
		$this->assertFails('EntryBalance::duration.tooLong', fn() => EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input + ['duration' => [$key => '601']]), 'une durée de 601 mois est refusée');

		$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input + ['duration' => [$key => '60']]);

		$this->assertEquals([50000.00, 60], [$corrections[$key]['amount'], $corrections[$key]['duration']], 'le matériel à 50 000 sur 60 mois');

		$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');
		$this->assertEquals([50000.00, 0.0, -50000.00], [$this->getBalance($eFinancialYearNext, '21'), $this->getBalance($eFinancialYearNext, '28'), $this->getBalance($eFinancialYearNext, '108')], 'le matériel à sa valeur d\'origine, rien au 28x, l\'écart au crédit du 108');

		$eAssetMachineRead = \asset\AssetLib::getById($eAssetMachine['id']);

		$this->assertEquals([60, 60, 0.0, '1965-01-01'], [$eAssetMachineRead['economicDuration'], $eAssetMachineRead['fiscalDuration'], $eAssetMachineRead['economicAmortization'], $eAssetMachineRead['resumeDate']], 'la fiche reprise sur 60 mois, rien d\'amorti, au premier jour');

	}

	/**
	 * Un cahier ouvert le 01/03/1968 à 1 000, sorti de 200 le 31/12/1968, entre au bilan d'entrée à son solde du
	 * dernier jour, 800 au débit du 531 (un cahier sans compte, d'un mode sans `fqn`), sans champ requis. Les 50
	 * entrés le 05/01/1969 sont du nouvel exercice.
	 */
	public function testCashRegister(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1968);

		$eRegister = $this->createRegister('1968-03-01', 1000.00, $this->createMethod());

		foreach([['1968-12-31', \cash\Cash::DEBIT, 200.00], ['1969-01-05', \cash\Cash::CREDIT, 50.00]] as [$date, $type, $amount]) {

			// Sans build(), qui borne la saisie aux jours que le cahier n'a pas encore validés depuis l'écran : le
			// décor pose deux mouvements de part et d'autre du dernier jour, hors de toute saisie.
			\cash\CashLib::create(new \cash\Cash([
				'register' => $eRegister,
				'date' => $date,
				'type' => $type,
				'source' => \cash\Cash::OTHER,
				'amountIncludingVat' => $amount,
				'description' => 'Mouvement du décor',
			]));

		}

		$this->closePreviousYear($eFinancialYearPrevious);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$cOperationRegister = $cOperation->find(fn($eOperation) => $eOperation['eRegister']->is($eRegister));

		$this->assertEquals(
			[[EntryBalanceLib::RULE_TREASURY, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS, \journal\Operation::DEBIT, 800.00, EntryBalanceLib::RULE_TREASURY.'-cash-'.$eRegister['id'], FALSE]],
			$cOperationRegister->makeArray(fn($eOperation) => [$eOperation['entryRule'], substr($eOperation['accountLabel'], 0, 3), $eOperation['type'], $eOperation['amount'], $eOperation['entryKey'], $eOperation['entryRequired']]),
			'le cahier à son solde du dernier jour, 800 au débit du 531'
		);

		$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $this->getBankInput($cOperation)));

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');
		$this->assertEquals([800.00, -800.00], [$this->getBalance($eFinancialYearNext, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS), $this->getBalance($eFinancialYearNext, '108')], 'la caisse ouverte à 800, l\'écart au crédit du 108');

	}

	/**
	 * Une charge constatée d'avance de 743 saisie au livre dans un journal extournable (486 au débit, 616 au crédit)
	 * ne se contre-passe pas à l'ouverture qui suit : le bilan d'entrée se compose à neuf et ne reprend aucun solde
	 * du livre, et une extourne écrirait au 616 une charge que rien n'a portée.
	 */
	public function testReversableJournalNotReversed(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1972);

		$fw = new \FailWatch();

		$eJournalCode = new \journal\JournalCode();
		$eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'EXL', 'name' => 'Extourne du livre', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($eJournalCode);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$cOperationBook = new \Collection();

		foreach([['486', \journal\Operation::DEBIT], ['616', \journal\Operation::CREDIT]] as [$accountNumber, $type]) {

			$cOperationBook->append(new \journal\Operation([
				'financialYear' => $eFinancialYearPrevious,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => '1972-12-31',
				'description' => 'Charge constatée d\'avance du livre',
				'document' => 'CCA-1972',
				'documentDate' => '1972-12-31',
				'amount' => 743.00,
				'type' => $type,
				'hash' => $hash,
				'createdBy' => \user\ConnectionLib::getOnline(),
			]));

		}

		// Sans build() : le formulaire d'écriture refuse un exercice au livre, et le décor veut deux lignes d'un
		// montant choisi dans un journal extournable, comme une saisie antérieure au livre les aurait laissées.
		\journal\OperationLib::createCollection($cOperationBook);

		$this->closePreviousYear($eFinancialYearPrevious);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $this->getBankInput($cOperation)));

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');

		$this->assertEquals(0, \journal\Operation::model()
			->whereFinancialYear($eFinancialYearNext)
			->or(
				fn() => $this->whereAccountLabel('LIKE', '486%'),
				fn() => $this->whereAccountLabel('LIKE', '616%'),
			)
			->count(), 'ni le 486 ni le 616 au premier jour : le journal extournable du livre n\'est pas contre-passé');

	}

	/**
	 * Le panneau de la durée restante ne s'enregistre que sur un bien que l'ouverture reprend, l'identifiant venant
	 * du formulaire. Les fiches vivent dans la base de chaque structure : celle d'une autre structure y arrive par un
	 * identifiant que la base connectée ne porte pas, au-delà de toutes les siennes, et la page la refuse. Le bien de
	 * la structure passe la garde, et c'est sa durée vide qui est refusée.
	 */
	public function testDurationPageRefusesAnotherStructureAsset(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1956);

		$eAssetMachine = $this->createAsset('2154', 50000.00, '1950-01-01');

		$this->closePreviousYear($eFinancialYearPrevious);

		$assetIdForeign = \asset\Asset::model()->getValue(new \Sql('MAX(id)', 'int')) + 1;

		$this->assertEquals(\NotExpectedAction::class, $this->executeDurationPage($eFinancialYearNext, $assetIdForeign), 'la fiche d\'une autre structure est refusée');
		$this->assertEquals(\FailAction::class.' financialYear\\EntryBalance::duration.missing', $this->executeDurationPage($eFinancialYearNext, $eAssetMachine['id']), 'le bien de la structure passe la garde, sa durée vide est refusée');

	}

	/**
	 * L'enregistrement du panneau de la durée restante, exécuté comme le navigateur le poste, sans durée, et la classe
	 * de ce qu'il lève, suivie du refus quand c'en est un. Le modèle est executePageAction(), qui met en ligne
	 * l'administrateur de F1 et que F5 refuse donc à sa porte : la page s'exécute ici sous l'administrateur que
	 * setAdminOnline() a mis en ligne.
	 */
	private function executeDurationPage(FinancialYear $eFinancialYear, int $assetId): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = ['id' => (string)$eFinancialYear['id'], 'asset' => (string)$assetId];

		[$postInitial, $requestInitial] = [$_POST, $_REQUEST];
		[$_POST, $_REQUEST] = [$input, $input + ['structure' => (string)static::STRUCTURE]];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'financialYear/index:doEntryBalanceDuration'), new \stdClass());
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : $fail->getLast());
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_POST, $_REQUEST] = [$postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function assertFails(string $failName, \Closure $call, string $label): void {

		$fw = new \FailWatch();

		try {
			$call();
			$this->assertTrue(FALSE, $label.' : aucun refus');
		} catch(\FailAction $e) {
			$this->assertTrue($fw->has($failName), $label);
		}

	}

	private function expectNotExpected(\Closure $call, string $label): void {

		try {
			$call();
			$this->assertTrue(FALSE, $label.' : accepté');
		} catch(\NotExpectedAction $e) {
			$this->assertTrue(TRUE, $label.' : refusé');
		}

	}

	/** Le règlement de la facture, du jour, par un virement rapproché d'un mouvement bancaire du jour. */
	private function payInvoice(\selling\Invoice $eInvoice, float $amount): void {

		$this->createPayment($eInvoice, $amount, $this->getMethodTransfer());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $amount, 'Virement du décor', \Clock::date()),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => $eInvoice,
			'amount' => $amount,
		]));

	}

	private function import(string $from): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/**
	 * La ligne de TVA que le recompte de l'écran rend : son compte, sa rubrique et ce qu'elle écrit.
	 */
	private function getVatChosen(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYearNext, array $input): array {

		foreach(EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input)['groups'] as $rule => $group) {
			foreach($group['cOperation'] as $eOperation) {
				if($eOperation['entryRule'] === EntryBalanceLib::RULE_VAT) {
					return [$eOperation['accountLabel'], $rule, $eOperation['entryWritten']];
				}
			}
		}

		return [];

	}

	/** La ligne d'une clé dans les rubriques de l'écran. */
	private function findRow(array $groups, string $entryKey): \journal\Operation {

		foreach($groups as $group) {
			foreach($group['cOperation'] as $eOperation) {
				if($eOperation['entryKey'] === $entryKey) {
					return $eOperation;
				}
			}
		}

		return new \journal\Operation();

	}

	/** La somme des cases Débit et Crédit que l'écran affiche, ligne d'ajout d'un stock comprise. */
	private function sumCells(array $groups): array {

		$debit = 0.0;
		$credit = 0.0;

		if($groups[EntryBalanceLib::RULE_STOCK]['stockNew'] !== NULL) {
			$debit += $groups[EntryBalanceLib::RULE_STOCK]['stockNew'];
		}

		foreach($groups as $group) {
			foreach($group['cOperation'] as $eOperation) {
				if($eOperation['entryWritten'] !== NULL) {
					$debit += $eOperation['entryWritten']['debit'];
					$credit += $eOperation['entryWritten']['credit'];
				}
			}
		}

		return ['debit' => round($debit, 2), 'credit' => round($credit, 2)];

	}

	/** Le solde d'une classe de comptes sur un exercice, débit positif. */
	private function getBalance(FinancialYear $eFinancialYear, string $class): float {

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', $class.'%')
			->getCollection();

		$balance = 0.0;

		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		return round($balance, 2);

	}

}
?>
