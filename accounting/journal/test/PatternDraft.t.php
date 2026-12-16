<?php
namespace journal;

/**
 * Mettre une saisie déjà enregistrée en modèle : ce que PatternDraftLib sait déduire, et ce qu'il
 * refuse de deviner.
 *
 * Le contrôle qui compte est l'aller-retour : la trame déduite d'un groupe, rejouée par
 * PatternLib::toOperations() sur le montant de sa contrepartie, doit redonner les mêmes écritures.
 * Les autres cas éprouvent les refus, parce qu'une trame fausse se découvre à la saisie suivante et
 * non au moment où on la crée.
 *
 * Lancement : dev/test package=journal file=PatternDraft
 */
class PatternDraftTest extends \account\AccountingTest {

	/** Un compte de charge qui appelle de la TVA, sa classe de TVA étant 44566 au plan. */
	const ACCOUNT_CHARGE = '607';
	const LABEL_CHARGE = '60700000';

	const ACCOUNT_CHARGE_OTHER = '606';
	const LABEL_CHARGE_OTHER = '60600000';

	const ACCOUNT_VAT = '44566';
	const LABEL_VAT = '44566000';

	const ACCOUNT_BANK = '512';
	const LABEL_BANK = '51210000';

	const ACCOUNT_CASH = '53';
	const LABEL_CASH = '53100000';

	const ACCOUNT_OWNER = '108';
	const LABEL_OWNER = '10800000';

	private int $id = 0;

	/**
	 * Une écriture de groupe, sous la forme que getByHash() rend.
	 *
	 * Les collections déléguées sont posées vides : PatternDraftLib les interroge toutes, et un
	 * élément construit à la main ne les porte pas.
	 */
	private function operation(
		string $accountNumber, string $accountLabel, string $type, float $amount,
		float $vatRate = 0.0, ?Operation $eOperationParent = NULL,
		?string $document = NULL, ?string $description = 'TEST saisie',
		bool $hasCashflow = FALSE, ?string $vatRule = NULL, bool $hasAsset = FALSE,
		?string $vatAccountNumber = NULL
	): Operation {

		$this->id++;

		return new Operation([
			'id' => $this->id,
			'hash' => 'testdraft0000000000w',
			'isOpening' => FALSE,
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'type' => $type,
			'amount' => $amount,
			'vatRate' => $vatRate,
			'vatAccountNumber' => $vatAccountNumber,
			'vatRule' => $vatRule,
			'description' => $description,
			'document' => $document,
			'date' => '2026-07-06',
			'thirdParty' => new \thirdParty\ThirdParty(),
			'operation' => $eOperationParent ?? new Operation(),
			'cOperationAsset' => $hasAsset ? new \Collection([new OperationAsset()]) : new \Collection(),
			'cOperationCashflow' => $hasCashflow ? new \Collection([new OperationCashflow()]) : new \Collection(),
		]);

	}

	/** Attache une écriture de TVA à une ligne, comme OperationLib::createVatOperation le fait. */
	private function withVat(Operation $eOperation, float $amount): array {

		return [$eOperation, $this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, $eOperation['type'], $amount, eOperationParent: $eOperation)];

	}

	private function group(array $operations): \Collection {

		$cOperation = new \Collection();

		foreach($operations as $operation) {

			foreach(is_array($operation) ? $operation : [$operation] as $eOperation) {
				$cOperation[$eOperation['id']] = $eOperation;
			}

		}

		return $cOperation;

	}

	/**
	 * La trame déduite, postée comme le formulaire la posterait.
	 *
	 * Le contrôle qui compte n'est pas PatternLib::checkLines() seul : PatternLine::build() porte ses
	 * propres callbacks, dont `vatRate.notAllowed`, et une trame peut passer les premiers en échouant
	 * aux seconds. Le POST complet est le seul à les traverser tous.
	 *
	 * Les champs que l'écran désactive ne sont pas postés, exactement comme le navigateur les omet :
	 * c'est ce qui fait de ce rejeu une épreuve fidèle.
	 */
	private function post(Pattern $ePattern): array {

		$input = [
			'name' => $ePattern['name'] ?: 'TEST trame',
			'document' => $ePattern['document'],
			'privateShare' => $ePattern['privateShare'],
			'privateAccountNumber' => $ePattern['privateAccountNumber'],
			'privateAccountLabel' => $ePattern['privateAccountLabel'],
		];

		$index = 0;

		foreach(PatternLib::attachAccounts($ePattern['cPatternLine']) as $ePatternLine) {

			foreach(['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed'] as $property) {
				$input[$property][$index] = $ePatternLine[$property];
			}

			// Miroir de JournalPattern.refreshVatFields() : la règle reste saisissable partout sauf sur
			// un complément de TVA, et le taux comme le coefficient ne le sont que si le compte ouvre la
			// TVA (l'attribut data-vat, posé par attachAccounts) ou si la règle nomme son compte de TVA.
			if($ePatternLine['amountMode'] !== PatternLine::VAT_COMPLEMENT) {

				$input['vatRule'][$index] = $ePatternLine['vatRule'];

				if($ePatternLine['accountAcceptsVat'] or in_array($ePatternLine['vatRule'], PatternLine::VAT_RULES_WITH_ACCOUNT, TRUE)) {
					$input['vatRate'][$index] = $ePatternLine['vatRate'];
					$input['vatCoefficient'][$index] = $ePatternLine['vatCoefficient'];
				}

			}

			$input['lineId'][$index] = '';

			$index++;

		}

		return $input;

	}

	/** Le cas courant : un achat réglé par la banque, TVA déductible, une seule charge. */
	public function testPurchaseWithVatGivesOneFullLine(): void {

		$eOperationCharge = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 71.22, 20.0);

		$cOperation = $this->group([
			$eOperationCharge,
			$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 14.24, eOperationParent: $eOperationCharge),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 85.46, hasCashflow: TRUE),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe se met en modèle');
		$this->assertEquals(1, $ePattern['cPatternLine']->count(), 'la contrepartie de banque n\'est pas une écriture de la trame');
		$this->assertEquals(NULL, $ePattern['privateShare'], 'aucune part privée');

		$ePatternLine = $ePattern['cPatternLine']->first();

		$this->assertEquals(self::ACCOUNT_CHARGE, $ePatternLine['accountNumber'], 'le compte de charge est repris');
		$this->assertEquals(self::LABEL_CHARGE, $ePatternLine['accountLabel'], 'le numéro de compte est repris');
		$this->assertEquals(Operation::DEBIT, $ePatternLine['type'], 'le sens est repris');
		$this->assertEquals(PatternLine::FULL, $ePatternLine['amountMode'], 'une seule écriture prend tout le montant');
		$this->assertEquals(20.0, $ePatternLine['vatRate'], 'le taux observé est écrit, et non hérité du compte');
		$this->assertEquals(100.0, $ePatternLine['vatCoefficient'], 'toute la TVA est déduite');

	}

	/** Deux charges pour un même règlement : des parts, et la dernière prend ce qui reste. */
	public function testSeveralLinesGiveShares(): void {

		$cOperation = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 30.00, description: 'TEST première'),
			$this->operation(self::ACCOUNT_CHARGE_OTHER, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 70.00, description: 'TEST seconde'),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe se met en modèle');
		$this->assertEquals(2, $ePattern['cPatternLine']->count(), 'deux écritures ventilent le règlement');

		$cPatternLine = $ePattern['cPatternLine'];

		$this->assertEquals(PatternLine::PERCENTAGE, $cPatternLine->first()['amountMode'], 'la première écriture prend une part');
		$this->assertEquals(30.0, $cPatternLine->first()['amountValue'], 'sa part est celle qu\'elle avait');
		$this->assertEquals(PatternLine::REMAINING, $cPatternLine->last()['amountMode'], 'la dernière prend ce qui reste');
		$this->assertEquals('TEST première', $cPatternLine->first()['description'], 'des libellés distincts sont repris');

	}

	/** Deux écritures au même libellé ne le portent pas : ce serait le figer sur toutes les saisies. */
	public function testSharedDescriptionIsNotKept(): void {

		$cOperation = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 30.00),
			$this->operation(self::ACCOUNT_CHARGE_OTHER, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 70.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $ePattern['cPatternLine']->first()['description'], 'un libellé commun ne se recopie pas');

	}

	/** La part privée : même sens que la charge, compte de l'exploitant, jamais de TVA. */
	public function testPrivateShareIsRecognized(): void {

		$eOperationCharge = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 80.00, 20.0);

		$cOperation = $this->group([
			$eOperationCharge,
			$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 16.00, eOperationParent: $eOperationCharge),
			$this->operation(self::ACCOUNT_OWNER, self::LABEL_OWNER, Operation::DEBIT, 24.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 120.00, hasCashflow: TRUE),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe se met en modèle');
		$this->assertEquals(20.0, $ePattern['privateShare'], 'la part privée est celle du compte de l\'exploitant');
		$this->assertEquals(self::ACCOUNT_OWNER, $ePattern['privateAccountNumber'], 'le compte de la part privée est repris');
		$this->assertEquals(self::LABEL_OWNER, $ePattern['privateAccountLabel'], 'son numéro de compte aussi');
		$this->assertEquals(1, $ePattern['cPatternLine']->count(), 'la part privée n\'est pas une écriture de la trame');
		$this->assertEquals(PatternLine::FULL, $ePattern['cPatternLine']->first()['amountMode'], 'la charge prend tout ce qui reste après la part privée');

	}

	/** Deux règlements pour un même achat : rien ne dit lequel la trame ventilerait. */
	public function testSeveralCounterpartsAreRefused(): void {

		$cOperation = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 100.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 60.00, hasCashflow: TRUE),
			$this->operation(self::ACCOUNT_CASH, self::LABEL_CASH, Operation::CREDIT, 40.00),
		]);

		PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(PatternDraftLib::SEVERAL_TREASURY, $refusal, 'un règlement partagé entre deux trésoreries ne se met pas en modèle');

	}

	/** Une vente au comptant : les deux sens n'ont qu'une écriture, la trésorerie tranche. */
	public function testCashSaleTakesTreasuryAsCounterpart(): void {

		$cOperation = $this->group([
			$this->operation('707', '70700000', Operation::CREDIT, 100.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::DEBIT, 100.00),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe se met en modèle');
		$this->assertEquals(1, $ePattern['cPatternLine']->count(), 'une seule écriture, le produit');
		$this->assertEquals('707', $ePattern['cPatternLine']->first()['accountNumber'], 'la banque est la contrepartie, pas la vente');

	}

	/** Une écriture rattachée à une immobilisation ne se rejoue pas : la fiche ne suivrait pas. */
	public function testAssetIsRefused(): void {

		$cOperation = $this->group([
			$this->operation('215', '21500000', Operation::DEBIT, 100.00, hasAsset: TRUE),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(PatternDraftLib::ASSET, $refusal, 'une immobilisation ne se met pas en modèle');

	}

	/** Un groupe qui ne s'équilibre pas donnerait des parts fausses. */
	public function testUnbalancedGroupIsRefused(): void {

		$cOperation = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 60.00),
			$this->operation(self::ACCOUNT_CHARGE_OTHER, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 30.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(PatternDraftLib::UNBALANCED, $refusal, 'un groupe déséquilibré est écarté');

	}

	/**
	 * Une TVA partiellement déduite exige l'écriture qui porte le reste, celle que
	 * PatternLib::checkVatComplement réclame. Les deux sens sont éprouvés : sans elle le groupe est
	 * refusé, avec elle la trame la reconnaît.
	 */
	public function testPartialVatNeedsItsComplement(): void {

		$eOperationCharge = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 80.00, 20.0);

		$cOperation = $this->group([
			$eOperationCharge,
			$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 12.80, eOperationParent: $eOperationCharge),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 92.80, hasCashflow: TRUE),
		]);

		PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(PatternDraftLib::VAT_PARTIAL, $refusal, 'sans écriture de complément, la trame serait inenregistrable');

		$eOperationChargeFull = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 80.00, 20.0);

		$cOperationComplete = $this->group([
			$eOperationChargeFull,
			$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 12.80, eOperationParent: $eOperationChargeFull),
			$this->operation(self::ACCOUNT_CHARGE_OTHER, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 3.20),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 96.00, hasCashflow: TRUE),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperationComplete, $refusal);

		$this->assertEquals(NULL, $refusal, 'avec son complément, le groupe se met en modèle');
		$this->assertEquals(80.0, $ePattern['cPatternLine']->first()['vatCoefficient'], 'la part déduite est celle qui a été inscrite');
		$this->assertEquals(PatternLine::VAT_COMPLEMENT, $ePattern['cPatternLine']->last()['amountMode'], 'l\'écriture qui porte le reste est reconnue');

	}

	/**
	 * Les parts produites doivent passer les contrôles de la trame, et c'est plus étroit qu'il n'y
	 * paraît : PatternLib::checkCoverage refuse des parts qui totalisent 100, alors qu'une écriture
	 * d'un centime dans un groupe de 291 € pèse 0,003 % et disparaît à l'arrondi. Groupe réel de la
	 * structure de référence (hash 69f9185671eeb507d58c), qui a fait tomber la première version.
	 */
	public function testSmallLineDoesNotSaturateTheShares(): void {

		$cOperation = $this->group([
			$this->withVat($this->operation('628', '62800000', Operation::DEBIT, 2.50, 20.0), 0.50),
			$this->withVat($this->operation('624', '62400000', Operation::DEBIT, 92.02, 20.0), 18.40),
			$this->withVat($this->operation('60223', '60223000', Operation::DEBIT, 132.36, 20.0), 26.47),
			$this->operation('6063', '60630000', Operation::DEBIT, 27.00),
			$this->operation('658', '65800000', Operation::DEBIT, 0.01),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 299.26, hasCashflow: TRUE),
		]);

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe se met en modèle');
		$this->assertEquals(5, $ePattern['cPatternLine']->count(), 'les cinq charges deviennent des écritures');

		$cPatternLineRemaining = $ePattern['cPatternLine']->find(fn(PatternLine $ePatternLine) => $ePatternLine['amountMode'] === PatternLine::REMAINING);

		$this->assertEquals(1, $cPatternLineRemaining->count(), 'une seule écriture prend ce qui reste');
		$this->assertEquals('60223', $cPatternLineRemaining->first()['accountNumber'], 'c\'est la plus grosse qui absorbe l\'écart d\'arrondi');

		foreach($ePattern['cPatternLine'] as $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::PERCENTAGE) {
				$this->assertEquals(TRUE, $ePatternLine['amountValue'] >= 0.01, 'aucune part ne tombe sous le plancher du schéma');
			}

		}

		$fw = new \FailWatch();

		$this->assertEquals(TRUE, PatternLib::checkLines($ePattern['cPatternLine'], $ePattern), 'les contrôles de la trame acceptent ces écritures');
		$this->assertEquals(TRUE, $fw->ok(), 'et aucun refus n\'est journalisé');

	}

	/**
	 * Une TVA portée sur un compte que le plan dit exonéré se reprend, parce que l'écriture existe.
	 *
	 * Groupe réel de la structure de référence (hash ab40f2803987a4afa25f), signalé le 2026-09-08 :
	 * un 758 « Indemnités et autres produits », sans classe de TVA au plan, qui porte pourtant 0,05 €
	 * au 44571 sous la règle « TVA collectée ». C'est cette règle qui a permis la saisie
	 * (OperationLib::manageVat la fait primer sur le compte) et qui la refera au rejeu.
	 */
	public function testVatOnExemptAccountFollowsTheRule(): void {

		$eOperationProduct = $this->operation('758', '75800000', Operation::CREDIT, 0.94, 5.50, vatRule: Operation::VAT_STD_COLLECTED);

		$cOperation = $this->group([
			$eOperationProduct,
			$this->operation('44571', '44571000', Operation::CREDIT, 0.05, eOperationParent: $eOperationProduct),
			$this->operation('5113', '51130000', Operation::DEBIT, 0.99),
		]);

		$ePatternLine = PatternDraftLib::getDraft($cOperation)['cPatternLine']->first();

		$this->assertEquals('758', $ePatternLine['accountNumber'], 'le produit est la seule écriture de la trame');
		$this->assertEquals(5.50, $ePatternLine['vatRate'], 'le taux de l\'écriture est repris');
		$this->assertEquals(100.0, $ePatternLine['vatCoefficient'], 'toute la TVA inscrite est déduite');
		$this->assertEquals(Operation::VAT_STD_COLLECTED, $ePatternLine['vatRule'], 'et la règle qui l\'a permise voyage avec');

	}

	/**
	 * Sans règle propre, la règle se lit dans le compte de TVA que l'écriture a réellement employé.
	 *
	 * 590 lignes d'une structure au 2026-09-08 sont dans ce cas, dont 551 au 44573 : elles ont
	 * versé leur TVA quelque part, et c'est là que se lit ce que la trame doit refaire. Sans cette
	 * lecture, elles perdaient leur TVA en silence.
	 *
	 * Le troisième cas est celui où rien ne se déduit — un compte de TVA qui n'est ni collecté ni
	 * déductible : la ligne est alors reprise sans TVA, faute de savoir où verser.
	 */
	public function testVatRuleIsReadFromTheVatAccount(): void {

		$eOperationSale = $this->operation('758', '75800000', Operation::CREDIT, 0.94, 5.50, vatAccountNumber: '44573000');

		$cOperation = $this->group([
			$eOperationSale,
			$this->operation('44573000', '44573000', Operation::CREDIT, 0.05, eOperationParent: $eOperationSale),
			$this->operation('5113', '51130000', Operation::DEBIT, 0.99),
		]);

		$ePatternLine = PatternDraftLib::getDraft($cOperation)['cPatternLine']->first();

		$this->assertEquals(5.50, $ePatternLine['vatRate'], 'le taux est repris');
		$this->assertEquals(Operation::VAT_STD_COLLECTED, $ePatternLine['vatRule'], 'le 4457x dit que la TVA était collectée');

		$eOperationUnknown = $this->operation('758', '75800000', Operation::CREDIT, 0.94, 5.50, vatAccountNumber: '44581000');

		$cOperationUnknown = $this->group([
			$eOperationUnknown,
			$this->operation('44581000', '44581000', Operation::CREDIT, 0.05, eOperationParent: $eOperationUnknown),
			$this->operation('5113', '51130000', Operation::DEBIT, 0.99),
		]);

		$ePatternLineUnknown = PatternDraftLib::getDraft($cOperationUnknown)['cPatternLine']->first();

		$this->assertEquals(NULL, $ePatternLineUnknown['vatRate'], 'un compte de TVA qui ne dit ni collectée ni déductible ne se reprend pas');
		$this->assertEquals(NULL, $ePatternLineUnknown['vatRule'], 'et aucune règle n\'est inventée');

	}

	/** La pièce comptable ne se recopie que lorsqu'elle nomme une nature de justificatif. */
	public function testDocumentIsKeptOnlyWhenGeneric(): void {

		$cOperation = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 100.00, document: 'Ticket de caisse'),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		$this->assertEquals('Ticket de caisse', PatternDraftLib::getDraft($cOperation)['document'], 'une nature de justificatif se répète');

		$cOperationNumbered = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 100.00, document: 'FA2026-0142'),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		$this->assertEquals(NULL, PatternDraftLib::getDraft($cOperationNumbered)['document'], 'un numéro de pièce ne se répète pas');

	}

	/**
	 * Toute trame produite s'enregistre.
	 *
	 * Le contrat que la fonctionnalité promet : « il n'y a plus qu'à cliquer sur Enregistrer ». Il ne
	 * se dérive d'aucun cas particulier, donc il se vérifie sur tous à la fois — chaque montage des
	 * tests ci-dessus est reposté comme le formulaire le posterait, et doit traverser
	 * PatternLine::build() et PatternLib::checkLines() sans un seul refus. C'est ce contrôle qui
	 * manquait le 2026-09-08, quand une TVA reprise sur un compte exonéré passait checkLines() et se
	 * faisait refuser par `vatRate.notAllowed`.
	 */
	public function testEveryDraftCanBeSaved(): void {

		foreach($this->savableGroups() as $label => $cOperation) {

			$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

			$this->assertEquals(NULL, $refusal, $label.' : le groupe se met en modèle');

			$fw = new \FailWatch();
			new Pattern()->build(PatternLib::getPropertiesUpdate(), $this->post($ePattern), new \PropertyList('create'));

			$this->assertEquals(TRUE, $fw->ok(), $label.' : la trame déduite s\'enregistre sans un refus');

		}

	}

	/** Les montages des tests ci-dessus, rassemblés pour être reposés d'un bloc. */
	private function savableGroups(): array {

		$eOperationCharge = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 71.22, 20.0);
		$eOperationPrivateCharge = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 80.00, 20.0);
		$eOperationPartial = $this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 80.00, 20.0);
		$eOperationExempt = $this->operation('758', '75800000', Operation::CREDIT, 0.94, 5.50, vatRule: Operation::VAT_STD_COLLECTED);
		$eOperationDerived = $this->operation('758', '75800000', Operation::CREDIT, 0.94, 5.50, vatAccountNumber: '44573000');

		return [
			'achat avec TVA' => $this->group([
				$eOperationCharge,
				$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 14.24, eOperationParent: $eOperationCharge),
				$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 85.46, hasCashflow: TRUE),
			]),
			'deux charges en parts' => $this->group([
				$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 30.00, description: 'TEST première'),
				$this->operation(self::ACCOUNT_CHARGE_OTHER, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 70.00, description: 'TEST seconde'),
				$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
			]),
			'part privée' => $this->group([
				$eOperationPrivateCharge,
				$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 16.00, eOperationParent: $eOperationPrivateCharge),
				$this->operation(self::ACCOUNT_OWNER, self::LABEL_OWNER, Operation::DEBIT, 24.00),
				$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 120.00, hasCashflow: TRUE),
			]),
			'vente au comptant' => $this->group([
				$this->operation('707', '70700000', Operation::CREDIT, 100.00),
				$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::DEBIT, 100.00),
			]),
			'TVA partiellement déduite' => $this->group([
				$eOperationPartial,
				$this->operation(self::ACCOUNT_VAT, self::LABEL_VAT, Operation::DEBIT, 12.80, eOperationParent: $eOperationPartial),
				$this->operation(self::ACCOUNT_CHARGE_OTHER, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 3.20),
				$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 96.00, hasCashflow: TRUE),
			]),
			'petite ligne parmi cinq' => $this->group([
				$this->withVat($this->operation('628', '62800000', Operation::DEBIT, 2.50, 20.0), 0.50),
				$this->withVat($this->operation('624', '62400000', Operation::DEBIT, 92.02, 20.0), 18.40),
				$this->withVat($this->operation('60223', '60223000', Operation::DEBIT, 132.36, 20.0), 26.47),
				$this->operation('6063', '60630000', Operation::DEBIT, 27.00),
				$this->operation('658', '65800000', Operation::DEBIT, 0.01),
				$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 299.26, hasCashflow: TRUE),
			]),
			'compte exonéré au plan' => $this->group([
				$eOperationExempt,
				$this->operation('44571', '44571000', Operation::CREDIT, 0.05, eOperationParent: $eOperationExempt),
				$this->operation('5113', '51130000', Operation::DEBIT, 0.99),
			]),
			'règle lue dans le compte de TVA' => $this->group([
				$eOperationDerived,
				$this->operation('44573000', '44573000', Operation::CREDIT, 0.05, eOperationParent: $eOperationDerived),
				$this->operation('5113', '51130000', Operation::DEBIT, 0.99),
			]),
		];

	}

	/**
	 * Un compte que le plan ne porte plus n'entre pas dans une trame.
	 *
	 * PatternLine::build() le refuse par `accountNumber.notExists`, et la trame déduite le
	 * recopierait sans le savoir : l'écran proposerait alors un modèle que l'enregistrement rejette
	 * sur un champ que personne n'a rempli. Le cas se présente sur une écriture ancienne, dont
	 * l'exercice avait un autre plan.
	 */
	public function testAccountAbsentFromThePlanIsRefused(): void {

		$cOperation = $this->group([
			$this->operation('9999', '99990000', Operation::DEBIT, 100.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(PatternDraftLib::ACCOUNT_UNKNOWN, $refusal, 'un compte hors du plan est écarté');

	}

	/**
	 * Où l'enregistrement ramène, selon le lieu d'où l'on est parti.
	 *
	 * Le troisième cas est celui qui compte : l'origine revient du navigateur, donc elle vaut
	 * n'importe quoi, et PatternUi::getOriginUrl() est appelée après que la trame a été créée. Un
	 * lieu inconnu ne doit ni lever ni rediriger ailleurs que dans le produit — il ramène à la
	 * bibliothèque, et c'est aussi ce qu'obtiendrait un troisième point d'entrée non encore nommé.
	 */
	public function testOriginDecidesWhereWeReturn(): void {

		$cOperation = HistoryFixtureTest::operations(\financialYear\FinancialYearLib::getCurrentOpenFinancialYear(), [
			[self::ACCOUNT_CHARGE, Operation::DEBIT, 100.0],
			[self::ACCOUNT_BANK, Operation::CREDIT, 100.0],
		]);

		$eOperation = OperationLib::getById($cOperation->first()['id']);

		$urlOperation = PatternUi::getOriginUrl($this->eStructure, $eOperation, 'operation');
		$urlBook = PatternUi::getOriginUrl($this->eStructure, $eOperation, 'book');
		$urlLibrary = PatternUi::getOriginUrl($this->eStructure, $eOperation, 'une origine que personne ne sert');

		$this->assertEquals(TRUE, str_contains($urlOperation, '/journal/operation/'), 'depuis une écriture, on y revient');
		$this->assertEquals(TRUE, str_contains($urlOperation, 'id='.$eOperation['id']), 'et sur celle d\'où l\'on vient');
		$this->assertEquals(TRUE, str_contains($urlBook, '/journal/livre-journal?hash='.$eOperation['hash']), 'depuis le livre journal, on y revient filtré sur le groupe');
		$this->assertEquals(TRUE, str_ends_with($urlLibrary, '/journal/trames'), 'un lieu inconnu ramène à la bibliothèque');
		$this->assertEquals($urlLibrary, PatternUi::getOriginUrl($this->eStructure, $eOperation, NULL), 'une origine absente fait de même');

	}

	/**
	 * L'aller-retour, sur des écritures réellement enregistrées : la trame déduite d'un groupe,
	 * rejouée sur le montant de sa contrepartie, redonne les mêmes montants et les mêmes comptes.
	 */
	public function testRoundTripRebuildsTheSameOperations(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_BUY)['id'];

		$cOperationCreated = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate'], 1 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => self::ACCOUNT_CHARGE, 1 => self::ACCOUNT_BANK],
			'accountLabel' => [0 => self::LABEL_CHARGE, 1 => self::LABEL_BANK],
			'description' => [0 => 'TEST aller-retour', 1 => 'TEST aller-retour'],
			'document' => [0 => '', 1 => ''],
			'thirdParty' => [0 => '', 1 => ''],
			'type' => [0 => Operation::DEBIT, 1 => Operation::CREDIT],
			'amount' => [0 => 100.00, 1 => 120.00],
			'vatRate' => [0 => 20.00, 1 => 0],
			'vatValue' => [0 => 20.00, 1 => 0],
		]);

		$this->assertEquals(TRUE, $cOperationCreated->notEmpty(), 'la saisie de référence est enregistrée');

		$cOperation = OperationLib::getByHash($cOperationCreated->first()['hash']);

		$this->assertEquals(3, $cOperation->count(), 'le groupe porte la charge, sa TVA et la contrepartie');

		$ePattern = PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe enregistré se met en modèle');

		$cOperationReplayed = PatternLib::toOperations($ePattern, 120.00, 'TEST rejeu', $eFinancialYear['startDate'], $eFinancialYear, TRUE);

		$this->assertEquals(1, $cOperationReplayed->count(), 'le rejeu produit la seule écriture de la trame');

		$eOperationReplayed = $cOperationReplayed->first();

		$this->assertEquals(self::ACCOUNT_CHARGE, $eOperationReplayed['accountNumber'], 'le rejeu retrouve le compte');
		$this->assertEquals(100.00, $eOperationReplayed['amount'], 'le rejeu retrouve le hors taxes');
		$this->assertEquals(20.00, $eOperationReplayed['vatAmount'], 'le rejeu retrouve la TVA');
		$this->assertEquals(120.00, $eOperationReplayed['amountIncludingVAT'], 'le rejeu retrouve le TTC');

	}

	/**
	 * Un compte détaillé qui ne descend pas de son compte non plus, et la part privée compte comme
	 * les autres : Pattern::build() la contrôle par les deux mêmes callbacks.
	 *
	 * Le cas n'est pas théorique : deux groupes de la structure 7 le portent, hérités d'un plan
	 * antérieur. Un refus plutôt qu'une exception, parce que l'écran interroge la déduction pour
	 * décider d'afficher « Créer une trame » : une exception y ferait tomber la fiche de l'écriture
	 * (mesuré, HTTP 500 sur /journal/operation/?structure=7&id=510).
	 */
	public function testInconsistentAccountIsRefused(): void {

		$cOperation = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE_OTHER, Operation::DEBIT, 100.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		PatternDraftLib::getDraft($cOperation, $refusal);

		$this->assertEquals(PatternDraftLib::ACCOUNT_INCONSISTENT, $refusal, 'un compte détaillé qui ne descend pas du compte est écarté');

		$cOperationPrivate = $this->group([
			$this->operation(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, Operation::DEBIT, 80.00),
			$this->operation(self::ACCOUNT_OWNER, self::LABEL_CHARGE, Operation::DEBIT, 20.00),
			$this->operation(self::ACCOUNT_BANK, self::LABEL_BANK, Operation::CREDIT, 100.00, hasCashflow: TRUE),
		]);

		PatternDraftLib::getDraft($cOperationPrivate, $refusalPrivate);

		$this->assertEquals(PatternDraftLib::ACCOUNT_INCONSISTENT, $refusalPrivate, 'la part privée est contrôlée comme les autres');

	}

	/**
	 * L'aller-retour sur une trame en parts : le total est retrouvé au centime, chaque ligne à
	 * l'arrondi des parts près.
	 *
	 * C'est le contrat réel, et ce n'est pas celui du test ci-dessus : une trame à une seule écriture
	 * est en mode FULL et ne passe par aucun pourcentage, donc elle ne peut pas éprouver l'arrondi.
	 * Le schéma borne une part à un centième de pourcent (`?decimal(5, 2)`), si bien que chaque part
	 * porte jusqu'à un demi-centième de pourcent d'erreur — 0,36 € sur les 7 188,80 € de ce montage —
	 * et que la ligne qui prend le reste encaisse la somme des erreurs des autres. Le total, lui, est
	 * exact par construction. Mesuré sur les écritures réelles de deux structures le 2026-09-09 :
	 * 195 groupes sur 4 135 portent un écart, au plus 0,62 €.
	 *
	 * Le test affirme aussi que l'écart **existe** : sans cela il passerait pour la mauvaise raison le
	 * jour où le rejeu cesserait de ventiler.
	 */
	public function testRoundTripOnSharesKeepsTheTotal(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_BUY)['id'];

		$total = 7188.80;

		$cOperationCreated = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate'], 1 => $eFinancialYear['startDate'], 2 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => self::ACCOUNT_CHARGE, 1 => self::ACCOUNT_CHARGE_OTHER, 2 => self::ACCOUNT_BANK],
			'accountLabel' => [0 => self::LABEL_CHARGE, 1 => self::LABEL_CHARGE_OTHER, 2 => self::LABEL_BANK],
			'description' => [0 => 'TEST parts', 1 => 'TEST parts', 2 => 'TEST parts'],
			'document' => [0 => '', 1 => '', 2 => ''],
			'thirdParty' => [0 => '', 1 => '', 2 => ''],
			'type' => [0 => Operation::DEBIT, 1 => Operation::DEBIT, 2 => Operation::CREDIT],
			'amount' => [0 => 2003.21, 1 => 5185.59, 2 => $total],
			'vatRate' => [0 => 0, 1 => 0, 2 => 0],
			'vatValue' => [0 => 0, 1 => 0, 2 => 0],
		]);

		$this->assertEquals(TRUE, $cOperationCreated->notEmpty(), 'la saisie de référence est enregistrée');

		$ePattern = PatternDraftLib::getDraft(OperationLib::getByHash($cOperationCreated->first()['hash']), $refusal);

		$this->assertEquals(NULL, $refusal, 'le groupe se met en modèle');
		$this->assertEquals(2, $ePattern['cPatternLine']->count(), 'la trame porte les deux charges, pas le règlement');

		$cOperationReplayed = PatternLib::toOperations($ePattern, $total, 'TEST rejeu', $eFinancialYear['startDate'], $eFinancialYear, TRUE);

		$amounts = [];

		foreach($cOperationReplayed as $eOperationReplayed) {
			$amounts[$eOperationReplayed['accountNumber']] = (float)$eOperationReplayed['amountIncludingVAT'];
		}

		$this->assertEquals($total, round(array_sum($amounts), 2), 'le rejeu ventile exactement le montant de la contrepartie');

		// Un demi-centième de pourcent du total, la moitié du pas que le schéma laisse à une part.
		$tolerance = round($total * 0.0001 / 2, 2);

		$gapCharge = abs($amounts[self::ACCOUNT_CHARGE] - 2003.21);
		$gapOther = abs($amounts[self::ACCOUNT_CHARGE_OTHER] - 5185.59);

		$this->assertEquals(TRUE, $gapCharge > 0.0, 'la part arrondie ne redonne pas le montant saisi, elle en approche');
		$this->assertEquals(TRUE, $gapCharge <= $tolerance, 'et elle en approche à moins de '.$tolerance.' € (écart mesuré : '.round($gapCharge, 2).' €)');
		$this->assertEquals(TRUE, $gapOther <= $tolerance, 'la ligne qui prend le reste encaisse l\'écart, sans le dépasser (écart mesuré : '.round($gapOther, 2).' €)');

	}

}
?>
