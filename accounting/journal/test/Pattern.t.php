<?php
namespace journal;

/**
 * Ce que l'enregistrement et la liste du panneau garantissent, éprouvé sur le jeu livré d'origine.
 *
 * Lancement : dev/test package=journal file=Pattern
 */
class PatternTest extends \account\AccountingTest {

	private function createDefaultPatterns(): \Collection {

		foreach(Pattern::model()->select('id')->getCollection() as $ePattern) {
			PatternLib::delete($ePattern);
		}

		PatternLib::createDefault(\financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

		return Pattern::model()
			->select(Pattern::getSelection())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ce que le formulaire poste pour une trame, champ par champ, sans rien changer.
	 */
	private function getInput(Pattern $ePattern): array {

		$input = [
			'name' => $ePattern['name'],
			'privateShare' => $ePattern['privateShare'],
			'privateAccountNumber' => $ePattern['privateAccountNumber'],
			'privateAccountLabel' => $ePattern['privateAccountLabel'],
		];

		$index = 0;

		foreach(PatternLib::getLines($ePattern) as $ePatternLine) {

			foreach(['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'] as $property) {
				$input[$property][$index] = $ePatternLine[$property];
			}

			$input['lineId'][$index] = $ePatternLine['id'];

			$index++;

		}

		return $input;

	}

	/**
	 * Une trame refusée par ses contrôles ne change rien en base.
	 *
	 * Les contrôles de trame tournent dans `Pattern::build()`, avant toute écriture : c'est ce qui
	 * fait que `doUpdate()` s'arrête à son `validate()` sans appeler `PatternLib::update()`. Quand
	 * ils tournaient après `syncLines()`, la trame refusée à l'écran était déjà écrite.
	 */
	public function testRefusedPatternLeavesLinesUntouched(): void {

		$cPattern = $this->createDefaultPatterns();

		// La trame des semences : une seule écriture, « tout le montant ».
		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$this->assertEquals(TRUE, $ePattern->notEmpty(), 'une trame à une seule écriture est posée');

		$before = PatternLib::getLines($ePattern)->first()->extracts(['amountMode', 'amountValue']);

		// Une part de 30 % seule ne couvre pas le montant : refus `linesNotCovered`.
		$input = $this->getInput($ePattern);
		$input['amountMode'][0] = 'percentage';
		$input['amountValue'][0] = 30;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(FALSE, $fw->ok(), 'la trame est refusée dès le build');
		$this->assertEquals(TRUE, $fw->has('Pattern::linesNotCovered'), 'le refus est celui de la couverture');

		$after = PatternLib::getLines($ePattern)->first()->extracts(['amountMode', 'amountValue']);

		$this->assertEquals($before, $after, 'la ligne en base n\'a pas bougé');

	}

	/**
	 * Le contrepoint : la même trame, complétée jusqu'à 100 %, s'enregistre.
	 */
	public function testAcceptedPatternIsWritten(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['amountMode'][0] = 'percentage';
		$input['amountValue'][0] = 30;

		// Une seconde écriture qui prend le reste, sur le même compte.
		foreach(['accountNumber', 'accountLabel', 'description', 'type', 'vatRate', 'vatCoefficient'] as $property) {
			$input[$property][1] = $input[$property][0];
		}
		$input['amountMode'][1] = 'remaining';
		$input['amountValue'][1] = NULL;
		$input['amountFixed'][1] = NULL;
		$input['lineId'][1] = '';

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la trame complétée est acceptée');

		PatternLib::update($ePattern, PatternLib::getPropertiesUpdate());

		$cPatternLine = PatternLib::getLines($ePattern);

		$this->assertEquals(2, $cPatternLine->count(), 'les deux écritures sont écrites');
		$this->assertEquals([PatternLine::PERCENTAGE, PatternLine::REMAINING], $cPatternLine->getColumn('amountMode'), 'dans l\'ordre posté');

	}

	/**
	 * De la TVA sous une règle qui n'en admet pas est refusée, règle héritée du compte comprise.
	 *
	 * Le compte 627 des frais bancaires est exonéré par AccountSetting::VAT_RULES_ACCOUNTS, alors
	 * qu'une partie des services bancaires porte bien une TVA déductible. Y saisir un taux sans
	 * choisir de règle laissait la trame s'enregistrer : les écritures produites portaient le taux
	 * et la règle exonérée du compte, et OperationLib::manageVat() ne les refusait qu'à
	 * l'enregistrement, sur un message qui parle d'écritures alors qu'on éditait une trame.
	 */
	public function testVatUnderAnExemptRuleIsRefused(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['accountNumber'][0] = '627';
		$input['accountLabel'][0] = '62700000';
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 100;
		// Aucune règle choisie : c'est celle du compte qui s'applique, et elle est exonérée
		$input['vatRule'][0] = '';

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(FALSE, $fw->ok(), 'la trame est refusée');
		$this->assertEquals(TRUE, $fw->has('PatternLine::vatRule.exemptWithVat'), 'et le refus nomme la règle exonérée');

	}

	/**
	 * Le contrepoint : la même écriture, sous une règle qui déduit, passe.
	 *
	 * Sans quoi le contrôle interdirait le cas qui l'a fait écrire, la part des frais bancaires
	 * qui porte réellement une TVA déductible.
	 */
	public function testVatUnderADeductibleRuleIsAccepted(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['accountNumber'][0] = '627';
		$input['accountLabel'][0] = '62700000';
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 100;
		$input['vatRule'][0] = PatternLine::VAT_STD_DEDUCTIBLE;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la trame est acceptée : '.json_encode($fw->get()));

	}

	/**
	 * Un taux nul sur un compte exonéré reste accepté : il dit « pas de TVA », ce que la règle du
	 * compte confirme au lieu de le contredire. C'est la part exonérée des frais bancaires.
	 */
	public function testAZeroRateUnderAnExemptRuleIsAccepted(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['accountNumber'][0] = '627';
		$input['accountLabel'][0] = '62700000';
		$input['vatRate'][0] = 0;
		$input['vatCoefficient'][0] = 100;
		$input['vatRule'][0] = '';

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la trame est acceptée : '.json_encode($fw->get()));

	}

	/**
	 * Les trames livrées avec le plan comptable passent toutes le contrôle.
	 *
	 * Le garde-fou du contrôle lui-même : elles couvrent les comptes exonérés comme les autres, et
	 * un contrôle trop large les refuserait toutes en bloc au premier enregistrement.
	 */
	public function testDefaultPatternsStayValid(): void {

		$cPattern = $this->createDefaultPatterns();

		foreach($cPattern as $ePattern) {

			$fw = new \FailWatch();

			$ePattern->build(PatternLib::getPropertiesUpdate(), $this->getInput($ePattern));

			$this->assertEquals(TRUE, $fw->ok(), 'la trame livrée « '.$ePattern['name'].' » reste acceptée : '.json_encode($fw->get()));

		}

	}

	/**
	 * Une TVA partiellement déductible sans écriture de complément est refusée.
	 *
	 * C'est le cas qui fait disparaître de l'argent : à 80 % de coefficient sur 120 € TTC, la trame
	 * ne produit que 116 € et les 4 € restants ne sont imputés nulle part. La documentation promet
	 * ce refus (« ou qui en laisserait une partie nulle part ») ; rien ne le tenait.
	 */
	public function testPartialVatWithoutComplementIsRefused(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$this->assertEquals(TRUE, $ePattern->notEmpty(), 'une trame à une seule écriture est posée');

		$input = $this->getInput($ePattern);
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 80;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(FALSE, $fw->ok(), 'la trame est refusée');
		$this->assertEquals(TRUE, $fw->has('PatternLine::vatCoefficient.missingVatComplement'), 'le refus est celui du complément manquant');
		$this->assertEquals(TRUE, $fw->has('PatternLine::vatCoefficient.line'), 'et la ligne fautive est désignée');

		// Le contrepoint : la même trame avec son complément passe.
		foreach(['accountNumber', 'accountLabel', 'description', 'type'] as $property) {
			$input[$property][1] = $input[$property][0];
		}
		$input['amountMode'][1] = 'vat-complement';
		$input['amountValue'][1] = NULL;
		$input['amountFixed'][1] = NULL;
		$input['vatRate'][1] = NULL;
		$input['vatCoefficient'][1] = NULL;
		$input['lineId'][1] = '';

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la même trame complétée est acceptée');

	}

	/**
	 * Le panneau écarte les trames désactivées, sauf celle qu'il vient d'appliquer.
	 *
	 * La bibliothèque, elle, les montre toutes : c'est le seul écran d'où on les réactive.
	 */
	public function testInactivePatternIsHiddenUnlessApplied(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePatternInactive = $cPattern->first();
		$ePatternInactive['status'] = Pattern::INACTIVE;
		PatternLib::update($ePatternInactive, ['status']);

		$cPanel = PatternLib::getAll(onlyActive: TRUE);

		$this->assertEquals(9, $cPanel->count(), 'le panneau écarte la trame désactivée');
		$this->assertEquals(FALSE, $cPanel->offsetExists($ePatternInactive['id']), 'et c\'est bien elle qui manque');

		$cPanelApplied = PatternLib::getAll(onlyActive: TRUE, search: new \Search(['patternApplied' => $ePatternInactive]));

		$this->assertEquals(10, $cPanelApplied->count(), 'la trame appliquée est épargnée');
		$this->assertEquals($ePatternInactive['id'], $cPanelApplied->first()['id'], 'et elle passe en tête');

		$cLibrary = PatternLib::getAll();

		$this->assertEquals(10, $cLibrary->count(), 'la bibliothèque montre tout');

	}

	/**
	 * Une trame désactivée sort de la liste de choix, mais son identifiant reste postable : le panneau
	 * ouvert avant la désactivation le garde en main. Elle ne doit alors rien produire.
	 */
	public function testInactivePatternProducesNothing(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $this->findDefault($cPattern, fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL);

		$this->assertEquals(1, $this->apply($ePattern, 120.0)->count(), 'la trame active produit son écriture');

		$ePattern['status'] = Pattern::INACTIVE;
		PatternLib::update($ePattern, ['status']);

		$this->assertEquals(0, $this->apply(PatternLib::getById($ePattern['id']), 120.0)->count(), 'la trame désactivée ne produit rien');

	}

	/**
	 * Applique une trame en imposant le régime de TVA, sans toucher à la configuration de la
	 * structure : aucune structure de dev n'est à la fois non assujettie et porteuse du jeu complet
	 * (`getHasVatByFinancialYear()` répond « assujettie » dès qu'une écriture 445 existe, et les
	 * cinq structures qui ont le jeu livré en portent toutes).
	 */
	private function applyWithVat(Pattern $ePattern, float $amount, bool $hasVat): \Collection {

		return PatternLib::toOperations(
			$ePattern, $amount, 'TEST', date('Y-m-d'),
			\financialYear\FinancialYearLib::getCurrentOpenFinancialYear(),
			$hasVat
		);

	}

	private function totalOf(\Collection $cOperation): float {

		$total = 0.0;

		foreach($cOperation as $eOperation) {
			$total = round($total + $eOperation['amount'], 2);
		}

		return $total;

	}

	/**
	 * Sur une structure non assujettie, une trame ne retire aucune TVA : le montant saisi ressort
	 * entier. C'est le défaut trouvé après la recette de `tiers-multiples` — 120 € en donnaient 100.
	 */
	public function testWithoutVatTheAmountStaysWhole(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $this->findDefault($cPattern, fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL);

		$cSansVat = $this->applyWithVat($ePattern, 120.0, FALSE);

		$this->assertEquals(1, $cSansVat->count(), 'une seule écriture');
		$this->assertEquals(120.0, $cSansVat->first()['amount'], 'le montant saisi ressort entier');
		$this->assertEquals(0.0, $cSansVat->first()['vatAmount'], 'aucune TVA');
		$this->assertEquals(\journal\Operation::VAT_0, $cSansVat->first()['vatRule'], 'et la règle est celle que Operation::build() enregistrerait');
		$this->assertEquals(FALSE, $cSansVat->first()['patternVatUnknown'] ?? FALSE, 'sans réclamer un taux de compte qui n\'aurait pas de sens');

		$cAvecVat = $this->applyWithVat($ePattern, 120.0, TRUE);
		$eAvecVat = $cAvecVat->first();

		// Le taux dépend de la trame retenue : ce qui se vérifie, c'est que le régime assujetti
		// continue de découper le montant saisi en hors taxes et TVA, et non sa valeur exacte.
		$this->assertEquals(TRUE, $eAvecVat['amount'] < 120.0, 'le régime assujetti sort toujours un hors taxes');
		$this->assertEquals(120.0, round($eAvecVat['amount'] + $eAvecVat['vatAmount'], 2), 'et les deux reconstituent le montant saisi');

	}

	/**
	 * Une ligne « complément de TVA » n'a plus d'objet sans TVA : elle disparaît au lieu de produire
	 * la part non déduite d'une taxe inexistante.
	 */
	public function testWithoutVatTheComplementLineDisappears(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $this->findDefault($cPattern, fn($e) => $e['cPatternLine']->find(
			fn($eLine) => $eLine['amountMode'] === PatternLine::VAT_COMPLEMENT
		)->notEmpty());

		$cAvecVat = $this->applyWithVat($ePattern, 120.0, TRUE);

		$this->assertEquals(2, $cAvecVat->count(), 'avec TVA, la charge et son complément');
		$this->assertEquals(104.0, $this->totalOf($cAvecVat), 'pour un total hors taxes');

		$cSansVat = $this->applyWithVat($ePattern, 120.0, FALSE);

		$this->assertEquals(1, $cSansVat->count(), 'sans TVA, le complément disparaît');
		$this->assertEquals(120.0, $this->totalOf($cSansVat), 'et le montant saisi ressort entier');

	}

	/**
	 * Un montant fixe est déclaré hors taxes : sans TVA il n'a plus à être converti en TTC avant
	 * d'être retranché, sans quoi le reste est amputé deux fois.
	 */
	public function testWithoutVatTheFixedAmountIsNotConverted(): void {

		$ePattern = $this->makePattern([
			['accountNumber' => '6241', 'accountLabel' => '62410000', 'type' => 'debit', 'amountMode' => 'fixed-amount', 'amountFixed' => 9.0, 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
			['accountNumber' => '60614', 'accountLabel' => '60614000', 'type' => 'debit', 'amountMode' => 'remaining', 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
		]);

		$cSansVat = $this->applyWithVat($ePattern, 120.0, FALSE);

		$this->assertEquals(2, $cSansVat->count(), 'le port et le reste');
		$this->assertEquals(9.0, $cSansVat->first()['amount'], 'le port garde son montant déclaré');
		$this->assertEquals(120.0, $this->totalOf($cSansVat), 'et les deux couvrent le montant saisi');

	}

	/**
	 * La part privée se prend sur le montant d'entrée avant tout autre calcul : elle ne bouge pas
	 * d'un régime à l'autre, c'est le reste de la charge qui change.
	 */
	public function testWithoutVatThePrivateShareStaysTheSame(): void {

		$ePattern = $this->makePattern([
			['accountNumber' => '60614', 'accountLabel' => '60614000', 'type' => 'debit', 'amountMode' => 'full', 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
		], privateShare: 20.0);

		$cSansVat = $this->applyWithVat($ePattern, 120.0, FALSE);

		[$ePrivate, $eCharge] = array_values(iterator_to_array($cSansVat));

		$this->assertEquals(24.0, $ePrivate['amount'], 'la part privée vaut 20 % du montant saisi');
		$this->assertEquals(96.0, $eCharge['amount'], 'et la charge prend tout le reste');
		$this->assertEquals(120.0, $this->totalOf($cSansVat), 'sans rien perdre en route');

	}

	/**
	 * La branche qui pouvait détruire des données : sur une structure non assujettie, l'écran ne
	 * poste plus les trois champs de TVA, et un champ absent du POST est lu à NULL puis écrit sur
	 * l'élément existant. Les taux doivent survivre, c'est le point 3 de l'arbitrage — le jour où la
	 * structure devient assujettie, ses trames redeviennent justes sans migration.
	 */
	public function testWithoutVatSavingKeepsTheRatesInDatabase(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $this->findDefault($cPattern, fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL);
		$ePatternLine = PatternLib::getLines($ePattern)->first();

		$rate = $ePatternLine['vatRate'];
		$coefficient = $ePatternLine['vatCoefficient'];

		$this->assertEquals(TRUE, $rate !== NULL, 'la trame de départ porte bien un taux');

		// Le POST d'un écran sans TVA : les trois champs n'y sont pas du tout.
		$input = $this->getInput($ePattern);
		unset($input['vatRate'], $input['vatCoefficient'], $input['vatRule']);

		$cBuilt = PatternLineLib::buildFromInput($ePattern, $input, hasVat: FALSE);

		$this->assertEquals(1, $cBuilt->count(), 'la ligne est construite malgré les champs absents');

		PatternLib::syncLines($ePattern, $cBuilt);

		$ePatternLineAfter = PatternLib::getLines(PatternLib::getById($ePattern['id']))->first();

		$this->assertEquals($rate, $ePatternLineAfter['vatRate'], 'le taux est intact après enregistrement');
		$this->assertEquals($coefficient, $ePatternLineAfter['vatCoefficient'], 'le coefficient aussi');

		// Et le contrôle en négatif : construits, les mêmes champs absents effaceraient tout.
		$cEcrase = PatternLineLib::buildFromInput($ePattern, $input, hasVat: TRUE);

		$this->assertEquals(NULL, $cEcrase->first()['vatRate'], 'construits, les champs absents valent NULL');

	}

	/**
	 * La suggestion ne parle que si une seule trame sort du lot.
	 *
	 * Le cas se rencontre dans le jeu livré : « Carburant non stocké » et « Carburant pour véhicule
	 * de tourisme » réclament tous deux la classe 60614. Le départage arrêté par l'utilisatrice le
	 * 29/08 est la trame la plus employée, et le silence à égalité.
	 */
	public function testSuggestNeedsASingleWinner(): void {

		$cPattern = $this->createDefaultPatterns();
		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$cCarburant = $cPattern->find(fn(Pattern $e) => $e['cPatternLine']->find(
			fn($eLine) => $eLine['accountNumber'] === '60614'
		)->notEmpty());

		$this->assertEquals(2, $cCarburant->count(), 'deux trames livrées réclament la classe 60614');

		// À égalité d'usage, personne : le silence est la réponse par défaut.
		$this->assertEquals(TRUE, PatternLib::suggest('60614000', 120.0, $eFinancialYear)->empty(), 'à égalité, aucune suggestion');

		$eGagnante = $cCarburant->first();
		PatternLib::incrementUsed($eGagnante);

		$eSuggeree = PatternLib::suggest('60614000', 120.0, $eFinancialYear);

		$this->assertEquals($eGagnante['id'], $eSuggeree['id'], 'la plus employée sort du lot');

		// Un compte qu'aucune trame ne décrit : silence.
		$this->assertEquals(TRUE, PatternLib::suggest('99999999', 120.0, $eFinancialYear)->empty(), 'un compte inconnu ne suggère rien');

	}

	/**
	 * Le compte se rapproche par sa classe et non par égalité : les trames portent `accountNumber`
	 * (la classe, 60614) quand l'écriture porte `accountLabel` (60614000). L'oubli rendait zéro
	 * trame, en silence.
	 */
	public function testSuggestMatchesOnTheAccountClass(): void {

		$cPattern = $this->createDefaultPatterns();
		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$ePattern = $this->findDefault($cPattern, fn(Pattern $e) => $e['cPatternLine']->count() === 1 and $e['cPatternLine']->first()['accountNumber'] === '627');

		PatternLib::incrementUsed($ePattern);

		$this->assertEquals(
			$ePattern['id'],
			PatternLib::suggest('62700000', 120.0, $eFinancialYear)['id'],
			'le compte à huit chiffres retrouve la trame par sa classe'
		);

	}

	/**
	 * Une trame que le montant met en dépassement n'est jamais suggérée : la suggérer reviendrait à
	 * proposer un geste que l'application refuserait ensuite.
	 */
	public function testSuggestSkipsAPatternInOverflow(): void {

		$this->createDefaultPatterns();
		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$ePattern = $this->makePattern([
			['accountNumber' => '627', 'accountLabel' => '62700000', 'type' => 'debit', 'amountMode' => 'fixed-amount', 'amountFixed' => 50.0],
			['accountNumber' => '627', 'accountLabel' => '62700000', 'type' => 'debit', 'amountMode' => 'remaining'],
		]);

		// Deux fois, pour qu'elle gagnerait le départage si le dépassement ne l'écartait pas.
		PatternLib::incrementUsed($ePattern);
		PatternLib::incrementUsed($ePattern);

		$eSurMontantSuffisant = PatternLib::suggest('62700000', 120.0, $eFinancialYear);

		$this->assertEquals($ePattern['id'], $eSurMontantSuffisant['id'], 'sur un montant suffisant, elle est bien la plus employée');

		$eSurMontantInsuffisant = PatternLib::suggest('62700000', 10.0, $eFinancialYear);

		$this->assertEquals(FALSE, $eSurMontantInsuffisant->is($ePattern), 'sous son montant fixe, elle n\'est plus suggérée');

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = \thirdParty\ThirdPartyLib::getByName($name);

		if($eThirdParty->notEmpty()) {
			return $eThirdParty;
		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/**
	 * Les tiers d'une trame passent par le champ multiple, donc par un tableau posté.
	 */
	private function setThirdParties(Pattern $ePattern, array $ids): void {

		$input = $this->getInput($ePattern);
		$input['thirdParty'] = $ids;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'les tiers postés sont acceptés');

		PatternLib::update($ePattern, PatternLib::getPropertiesUpdate());

	}

	/**
	 * Une trame porte autant de tiers qu'on lui en donne, et la table fille suit exactement le POST :
	 * ce qui disparaît du champ disparaît du lien, sans toucher au reste de la trame.
	 */
	public function testThirdPartiesFollowTheInput(): void {

		$cPattern = $this->createDefaultPatterns();
		$ePattern = $cPattern->first();

		$eBank1 = $this->createThirdParty('TEST Banque A');
		$eBank2 = $this->createThirdParty('TEST Banque B');
		$eBank3 = $this->createThirdParty('TEST Banque C');

		$this->setThirdParties($ePattern, [$eBank1['id'], $eBank2['id'], $eBank3['id']]);

		$this->assertEquals(
			[$eBank1['id'], $eBank2['id'], $eBank3['id']],
			PatternThirdPartyLib::getThirdPartiesByPattern($ePattern)->getIds(),
			'les trois tiers sont rattachés'
		);

		$this->setThirdParties($ePattern, [$eBank2['id'], $eBank2['id']]);

		$this->assertEquals(
			[$eBank2['id']],
			PatternThirdPartyLib::getThirdPartiesByPattern($ePattern)->getIds(),
			'le doublon ne compte qu\'une fois et les retirés sont partis'
		);

		$this->assertEquals(
			$cPattern->first()['name'],
			PatternLib::getById($ePattern['id'])['name'],
			'le reste de la trame n\'a pas bougé'
		);

		$this->setThirdParties($ePattern, []);

		$this->assertEquals(0, PatternThirdPartyLib::getThirdPartiesByPattern($ePattern)->count(), 'un champ vide détache tout');

	}

	/**
	 * Supprimer une trame casse ses liens, sans quoi le tiers resterait rattaché à un identifiant mort
	 * et refuserait sa propre suppression.
	 */
	public function testDeletingAPatternBreaksItsLinks(): void {

		$cPattern = $this->createDefaultPatterns();
		$ePattern = $cPattern->first();

		$eThirdParty = $this->createThirdParty('TEST Tiers supprimé');

		$this->setThirdParties($ePattern, [$eThirdParty['id']]);

		PatternLib::delete($ePattern);

		$this->assertEquals(
			FALSE,
			PatternThirdParty::model()->whereThirdParty($eThirdParty)->exists(),
			'plus aucun lien après la suppression'
		);

	}

	/**
	 * Un tiers rattaché à une trame refuse d'être supprimé : le contrôle interroge maintenant la
	 * table fille, la colonne qu'il lisait avant n'existe plus.
	 */
	public function testAttachedThirdPartyRefusesDeletion(): void {

		$cPattern = $this->createDefaultPatterns();
		$ePattern = $cPattern->first();

		$eThirdParty = $this->createThirdParty('TEST Tiers rattaché');

		$this->setThirdParties($ePattern, [$eThirdParty['id']]);

		$fw = new \FailWatch();

		\thirdParty\ThirdPartyLib::delete($eThirdParty);

		$this->assertEquals(FALSE, $fw->ok(), 'la suppression est refusée');
		$this->assertEquals(TRUE, \thirdParty\ThirdPartyLib::getById($eThirdParty['id'])->notEmpty(), 'et le tiers est toujours là');

	}

	/**
	 * La règle de pré-remplissage, dans son ordre : le tiers saisi passe avant le tiers unique de la
	 * trame, qui passe avant celui que la banque a calculé. Une trame à plusieurs tiers ne tranche
	 * pas et laisse répondre la banque.
	 */
	public function testThirdPartyResolutionOrder(): void {

		$cPattern = $this->createDefaultPatterns();
		$ePattern = $cPattern->first();

		$eEntered = $this->createThirdParty('TEST Saisi');
		$eSuggested = $this->createThirdParty('TEST Calculé');
		$eOwn = $this->createThirdParty('TEST Trame');
		$eOther = $this->createThirdParty('TEST Trame bis');

		$this->setThirdParties($ePattern, [$eOwn['id']]);
		$ePattern = PatternLib::getById($ePattern['id']);

		$this->assertEquals(
			$eEntered['id'],
			PatternLib::resolveThirdParty($ePattern, $eEntered, $eSuggested)['id'],
			'le tiers déjà saisi passe devant tout'
		);

		$this->assertEquals(
			$eOwn['id'],
			PatternLib::resolveThirdParty($ePattern, new \thirdParty\ThirdParty(), $eSuggested)['id'],
			'le tiers rattaché à la trame passe devant celui que la banque a calculé'
		);

		$this->assertEquals(
			$eOwn['id'],
			PatternLib::resolveThirdParty($ePattern)['id'],
			'la trame à un seul tiers le pose'
		);

		$this->setThirdParties($ePattern, [$eOwn['id'], $eOther['id']]);
		$ePattern = PatternLib::getById($ePattern['id']);

		$this->assertEquals(
			$eSuggested['id'],
			PatternLib::resolveThirdParty($ePattern, new \thirdParty\ThirdParty(), $eSuggested)['id'],
			'la trame à plusieurs tiers ne tranche pas, la banque répond'
		);

		$this->assertEquals(
			TRUE,
			PatternLib::resolveThirdParty($ePattern)->empty(),
			'la trame à plusieurs tiers ne pré-remplit pas quand la banque se tait'
		);

	}

	/**
	 * Le tiers résolu se pose sur chaque écriture produite, y compris la ligne de part privée qui
	 * n'a pas de PatternLine.
	 */
	public function testAppliedOperationsCarryTheResolvedThirdParty(): void {

		$ePattern = $this->makePattern([
			['accountNumber' => '60614', 'accountLabel' => '60614000', 'type' => 'debit', 'amountMode' => 'full', 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
		], privateShare: 20.0);

		$eThirdParty = $this->createThirdParty('TEST Fournisseur unique');

		$this->setThirdParties($ePattern, [$eThirdParty['id']]);
		$ePattern = PatternLib::getById($ePattern['id']);

		$cOperation = PatternLib::apply($ePattern, 120.0, 'TEST', date('Y-m-d'), \financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

		$this->assertEquals(2, $cOperation->count(), 'la part privée et la charge');

		foreach($cOperation as $eOperation) {
			$this->assertEquals($eThirdParty['id'], $eOperation['thirdParty']['id'], 'chaque écriture porte le tiers résolu');
		}

		// Le chemin bancaire, celui où le défaut s'est vu : deux tiers d'une même commune, et le
		// libellé faisait gagner le voisin sur la trame qui nommait pourtant le bon
		$overflow = NULL;

		$cOperation = PatternLib::apply(
			$ePattern, 120.0, 'TEST', date('Y-m-d'), \financialYear\FinancialYearLib::getCurrentOpenFinancialYear(), $overflow,
			eThirdPartySuggested: $this->createThirdParty('TEST Voisin calculé')
		);

		foreach($cOperation as $eOperation) {
			$this->assertEquals($eThirdParty['id'], $eOperation['thirdParty']['id'], 'le tiers de la trame tient devant celui que la banque a calculé');
		}

	}

	/**
	 * Au-delà du plafond, l'enregistrement échoue franchement : rien n'est écrit et le message
	 * se rattache au champ.
	 */
	public function testTooManyThirdPartiesIsRefused(): void {

		$cPattern = $this->createDefaultPatterns();
		$ePattern = $cPattern->first();

		$ids = [];

		for($i = 0; $i <= JournalSetting::PATTERN_THIRD_PARTY_MAX; $i++) {
			$ids[] = $this->createThirdParty('TEST Plafond '.$i)['id'];
		}

		$input = $this->getInput($ePattern);
		$input['thirdParty'] = $ids;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(FALSE, $fw->ok(), 'le dépassement du plafond est refusé');
		$this->assertEquals(0, PatternThirdPartyLib::getThirdPartiesByPattern($ePattern)->count(), 'et rien n\'est rattaché');

	}

	/**
	 * Une trame construite pour le test, par le chemin du produit (`build()` puis `update()`).
	 * Le jeu livré ne porte plus ni part privée ni montant fixe depuis le 29/08 : ces deux
	 * fonctions du produit n'ont plus de support parmi les trames posées, il faut donc le fabriquer
	 * plutôt que de le chercher.
	 */
	private function makePattern(array $lines, ?float $privateShare = NULL): Pattern {

		$ePattern = $this->createDefaultPatterns()->first();

		$input = [
			'name' => $ePattern['name'],
			'privateShare' => $privateShare,
			'privateAccountNumber' => ($privateShare === NULL) ? NULL : '108',
			'privateAccountLabel' => ($privateShare === NULL) ? NULL : \account\AccountLabelLib::pad('108'),
		];

		foreach($lines as $index => $line) {

			foreach(['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'] as $property) {
				$input[$property][$index] = $line[$property] ?? NULL;
			}

			$input['lineId'][$index] = '';

		}

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la trame fabriquée est acceptée');

		PatternLib::update($ePattern, PatternLib::getPropertiesUpdate());

		return PatternLib::getById($ePattern['id']);

	}

	private function findDefault(\Collection $cPattern, \Closure $match): Pattern {

		$ePattern = $cPattern->find($match)->first();

		$this->assertEquals(TRUE, $ePattern->notEmpty(), 'la trame attendue est posée');

		return $ePattern;

	}

	private function apply(Pattern $ePattern, float $amount): \Collection {

		return PatternLib::apply($ePattern, $amount, 'TEST', date('Y-m-d'), \financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

	}

	/**
	 * Une écriture en TVA auto-liquidée reçoit le montant en hors taxes, et non en TTC.
	 *
	 * C'est le piège du lot : `getVatAmount()` extrait la TVA d'un TTC, alors qu'une facture
	 * intracommunautaire n'en porte aucune. Sans la bascule, 84,15 € à 20 % rendrait 70,12 HT et
	 * 14,03 de TVA — un groupe équilibré, donc aucun message, et une déclaration fausse.
	 */
	public function testAutoLiquidationTakesTheAmountAsExcludingVat(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 100;
		$input['vatRule'][0] = PatternLine::VAT_AUTO_LIQUIDATION;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la trame auto-liquidée est acceptée');

		PatternLib::update($ePattern, PatternLib::getPropertiesUpdate());

		$ePattern['cPatternLine'] = PatternLib::getLines($ePattern);

		$cOperation = $this->apply($ePattern, 84.15);

		$this->assertEquals(1, $cOperation->count(), 'une seule écriture, les deux lignes de TVA sont créées à l\'enregistrement');

		$eOperation = $cOperation->first();

		$this->assertEquals(84.15, round($eOperation['amount'], 2), 'le montant saisi est le hors taxes');
		$this->assertEquals(16.83, round($eOperation['vatAmount'], 2), 'la TVA s\'ajoute au lieu d\'être extraite');
		$this->assertEquals(84.15, round($eOperation['amountIncludingVAT'], 2), 'et le TTC reste le hors taxes');
		$this->assertEquals(PatternLine::VAT_AUTO_LIQUIDATION, $eOperation['vatRule'], 'la règle descend de la ligne jusqu\'à l\'écriture');

	}

	/**
	 * Une écriture auto-liquidée déduit toute sa TVA, ou elle est refusée.
	 *
	 * Le produit fabrique la TVA due et la TVA déductible depuis la même valeur : à 80 % de
	 * déduction le groupe ne boucle plus (+3,37 € sur 84,15) et l'écran du journal n'a aucun
	 * contrôle d'équilibre pour le dire. À 0 % il ne produit aucune ligne de TVA du tout, et une
	 * acquisition intracommunautaire passe sans TVA déclarée.
	 */
	public function testAutoLiquidationRefusesPartialDeduction(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		foreach([80, 0] as $coefficient) {

			$input = $this->getInput($ePattern);
			$input['vatRate'][0] = 20;
			$input['vatCoefficient'][0] = $coefficient;
			$input['vatRule'][0] = PatternLine::VAT_AUTO_LIQUIDATION;

			$fw = new \FailWatch();

			$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

			$this->assertEquals(FALSE, $fw->ok(), 'une déduction de '.$coefficient.' % est refusée');
			$this->assertEquals(TRUE, $fw->has('PatternLine::vatRule.needsFullVat'), 'et le refus dit pourquoi');

		}

		// Le contrepoint : à 100 % elle passe.
		$input = $this->getInput($ePattern);
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 100;
		$input['vatRule'][0] = PatternLine::VAT_AUTO_LIQUIDATION;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la déduction totale est acceptée');

	}

	/**
	 * Une part privée et une écriture auto-liquidée ne vont pas ensemble.
	 *
	 * La part privée s'ampute des bases avant le calcul de la TVA, donc la TVA due suivrait la
	 * seule part professionnelle : sur 120 € à 20 % de part privée, 4,80 € de TVA due
	 * échapperaient à la déclaration. L'écriture serait pourtant équilibrée, et rien ne le dirait.
	 * Interdiction provisoire : la combinaison est légitime, c'est le calcul qui ne sait pas la
	 * porter.
	 */
	public function testAutoLiquidationRefusesPrivateShare(): void {

		$ePattern = $this->makePattern([
			['accountNumber' => '60614', 'accountLabel' => '60614000', 'type' => 'debit', 'amountMode' => 'full', 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
		], privateShare: 20.0);

		$input = $this->getInput($ePattern);
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 100;
		$input['vatRule'][0] = PatternLine::VAT_AUTO_LIQUIDATION;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(FALSE, $fw->ok(), 'la combinaison est refusée');
		$this->assertEquals(TRUE, $fw->has('Pattern::privateShareWithAutoLiquidation'), 'et le refus dit pourquoi');

		// Le contrepoint : la même trame sans part privée passe.
		$input['privateShare'] = NULL;
		$input['privateAccountNumber'] = NULL;
		$input['privateAccountLabel'] = NULL;

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'sans part privée, elle est acceptée');

	}

	/**
	 * Le cas dur du recalage : deux écritures au même taux, une auto-liquidée et une ordinaire.
	 *
	 * `getVats()` recale chaque taux sur son sous-total. Les deux lignes tomberaient dans le même
	 * seau de 20 % alors que leurs bases ne veulent pas dire la même chose — l'une est un TTC,
	 * l'autre un HT. À taux différents le défaut ne se déclencherait pas.
	 */
	public function testAutoLiquidationStaysOutOfTheVatRecalculation(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['amountMode'][0] = 'percentage';
		$input['amountValue'][0] = 50;
		$input['vatRate'][0] = 20;
		$input['vatCoefficient'][0] = 100;
		$input['vatRule'][0] = PatternLine::VAT_AUTO_LIQUIDATION;

		foreach(['accountNumber', 'accountLabel', 'description', 'type'] as $property) {
			$input[$property][1] = $input[$property][0];
		}
		$input['amountMode'][1] = 'percentage';
		$input['amountValue'][1] = 50;
		$input['amountFixed'][1] = NULL;
		$input['vatRate'][1] = 20;
		$input['vatCoefficient'][1] = 100;
		$input['vatRule'][1] = NULL;
		$input['lineId'][1] = '';

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'les deux écritures au même taux sont acceptées');

		PatternLib::update($ePattern, PatternLib::getPropertiesUpdate());

		$ePattern['cPatternLine'] = PatternLib::getLines($ePattern);

		$cOperation = $this->apply($ePattern, 100.0);

		$this->assertEquals(2, $cOperation->count(), 'les deux écritures sont produites');

		[$eAuto, $eOrdinaire] = array_values(iterator_to_array($cOperation));

		$this->assertEquals([50.0, 10.0], [round($eAuto['amount'], 2), round($eAuto['vatAmount'], 2)], 'l\'auto-liquidée prend sa base en hors taxes');
		$this->assertEquals([41.67, 8.33], [round($eOrdinaire['amount'], 2), round($eOrdinaire['vatAmount'], 2)], 'l\'ordinaire extrait la sienne du TTC');

	}

	/**
	 * Trois parts qui font 100 % retombent sur l'entrée au centime près.
	 *
	 * 33,34 / 33,33 / 33,33 sur 100,01 € : chaque part arrondie au centime en rend 33,34 / 33,33 /
	 * 33,33, soit 100,00 — un centime disparaissait. Sans écriture « ce qui reste » pour l'absorber,
	 * c'est la dernière part qui reprend l'écart.
	 */
	public function testSharesAbsorbTheRoundingOnTheLastOne(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->count() === 1 and $e['privateShare'] === NULL)->first();

		$input = $this->getInput($ePattern);
		$input['amountMode'][0] = 'percentage';
		$input['amountValue'][0] = 33.34;
		// Le taux est posé ici et non hérité de la trame : le jeu livré a changé le 29/08, et c'est
		// le taux réduit que ce cas décrit.
		$input['vatRate'][0] = 5.5;
		$input['vatCoefficient'][0] = 100;

		foreach([1, 2] as $index) {

			foreach(['accountNumber', 'accountLabel', 'description', 'type', 'vatRate', 'vatCoefficient'] as $property) {
				$input[$property][$index] = $input[$property][0];
			}

			$input['amountMode'][$index] = 'percentage';
			$input['amountValue'][$index] = 33.33;
			$input['amountFixed'][$index] = NULL;
			$input['lineId'][$index] = '';

		}

		$fw = new \FailWatch();

		$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

		$this->assertEquals(TRUE, $fw->ok(), 'trois parts qui font 100 % sont acceptées');

		PatternLib::update($ePattern, PatternLib::getPropertiesUpdate());

		// L'élément en mémoire porte encore l'ancienne collection : `apply()` la relit telle quelle.
		$ePattern['cPatternLine'] = PatternLib::getLines($ePattern);

		$cOperation = $this->apply($ePattern, 100.01);

		$this->assertEquals(3, $cOperation->count(), 'les trois écritures sont produites');

		$total = round($cOperation->sum(fn($e) => $e['amountIncludingVAT']), 2);

		$this->assertEquals(100.01, $total, 'la somme des TTC vaut exactement l\'entrée');

		// La TVA passe avant la répartition : elle vaut celle de la facture, pas la somme de trois arrondis.
		$this->assertEquals(5.21, round($cOperation->sum(fn($e) => $e['vatAmount']), 2), 'la TVA totale est celle de 100,01 € à 5,5 %');
		$this->assertEquals(94.80, round($cOperation->sum(fn($e) => $e['amount']), 2), 'et le hors taxes suit');

		foreach($cOperation as $eOperation) {

			$this->assertEquals(
				round($eOperation['amountIncludingVAT'], 2),
				round($eOperation['amount'] + $eOperation['vatAmount'], 2),
				'l\'écriture de '.$eOperation['amountIncludingVAT'].' équilibre son hors taxes et sa TVA'
			);

		}

		// Le centime va toujours à la même écriture, quel que soit le nombre de relances.
		$ttc = fn(\Collection $c) => $c->makeArray(fn($e) => round($e['amountIncludingVAT'], 2));

		$this->assertEquals([33.34, 33.33, 33.34], $ttc($cOperation), 'la dernière part porte le centime');

		foreach([2, 3] as $tour) {
			$this->assertEquals($ttc($cOperation), $ttc($this->apply($ePattern, 100.01)), 'le tour '.$tour.' rend exactement la même chose');
		}

	}

	/**
	 * « 9 € HT de port à 20 % » + le reste à 5,5 %, sur 120 € TTC.
	 *
	 * Le port se retire en TTC (10,80) avant la ventilation ; le reste, 109,20, se décompose par
	 * son taux : 103,51 HT et 5,69 de TVA. La somme des TTC vaut exactement l'entrée.
	 */
	public function testFixedAmountIsTakenBeforeRemaining(): void {

		$ePattern = $this->makePattern([
			['accountNumber' => '6241', 'accountLabel' => '62410000', 'type' => 'debit', 'amountMode' => 'fixed-amount', 'amountFixed' => 9.0, 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
			['accountNumber' => '60112', 'accountLabel' => '60112000', 'type' => 'debit', 'amountMode' => 'remaining', 'vatRate' => 5.5, 'vatCoefficient' => 100.0],
		]);

		$cOperation = $this->apply($ePattern, 120.0);

		$this->assertEquals(2, $cOperation->count(), 'deux écritures');

		[$ePort, $eRest] = array_values(iterator_to_array($cOperation));

		$this->assertEquals([9.00, 1.80, 10.80], [$ePort['amount'], $ePort['vatAmount'], $ePort['amountIncludingVAT']], 'le port');
		$this->assertEquals([103.51, 5.69, 109.20], [$eRest['amount'], $eRest['vatAmount'], $eRest['amountIncludingVAT']], 'le reste');
		$this->assertEquals(120.0, round($ePort['amountIncludingVAT'] + $eRest['amountIncludingVAT'], 2), 'la somme des TTC est l\'entrée');

	}

	/**
	 * Carburant à 20 % avec 20 % de part privée, sur 120 € TTC : 24 € partent sur le compte de
	 * l'exploitant, sans TVA et en première position ; la charge garde 96 € TTC, soit 80 HT et 16.
	 */
	public function testPrivateShareIsTakenPerLine(): void {

		$ePattern = $this->makePattern([
			['accountNumber' => '60614', 'accountLabel' => '60614000', 'type' => 'debit', 'amountMode' => 'full', 'vatRate' => 20.0, 'vatCoefficient' => 100.0],
		], privateShare: 20.0);

		$cOperation = $this->apply($ePattern, 120.0);

		$this->assertEquals(2, $cOperation->count(), 'la part privée et la charge');

		[$ePrivate, $eCharge] = array_values(iterator_to_array($cOperation));

		$this->assertEquals($ePattern['privateAccountNumber'], $ePrivate['accountNumber'], 'la part privée part sur le compte de la trame');
		$this->assertEquals(24.0, $ePrivate['amount'], 'et pèse 20 % de l\'entrée');
		$this->assertEquals(FALSE, $ePrivate->offsetExists('vatRate'), 'sans TVA');
		$this->assertEquals([80.0, 16.0, 96.0], [$eCharge['amount'], $eCharge['vatAmount'], $eCharge['amountIncludingVAT']], 'la charge nette de la part privée');

	}

}
