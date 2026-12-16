<?php
namespace taxReturn;

/**
 * Le dépôt de la liasse (incrément 5, bout 2) : la photo gardée au geste et relue à l'identique (R119),
 * les refus du geste (R116, R118, CL-157), la date du dépôt (R117), sa correction et le retour au
 * brouillon (R124, R125), la rectificative (R131), et la saisie fermée sur une liasse déposée (R121).
 *
 * Tout s'écrit dans la transaction d'AccountingTest, sur l'exercice 2025 de F5 (`FixtureLib`), clos,
 * écrit par le décor, qui ne le dépose jamais : chaque méthode le vérifie avant de s'en servir. Le dépôt calcule la
 * liasse entière, comme l'écran : la photo relue se compare à ce calcul.
 *
 * Ni la tenue ni l'assujettissement n'entrent dans le dépôt, qui garde la liasse telle que le calcul la
 * rend dans chacun des quatre régimes : le test tourne sur la tenue de F5, la trésorerie, sans parcours
 * des quatre régimes, que TaxReturn fait pour le calcul.
 *
 * Lancement : dev/test package=taxReturn file=Deposit
 */
class DepositTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Un dépôt porte son auteur (`createdBy`, `updatedBy`), et le CLI n'a personne de connecté. Il calcule
	 * aussi la page 1 de la liasse, qui lit l'identité de la structure connectée : AccountingTest n'en
	 * connecte que l'identifiant, le test la connecte entière comme l'écran.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

		\structure\Structure::setConnected(\structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get());

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructure);
		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

	private function financialYear(): \financialYear\FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->assertEquals(TRUE, $eFinancialYear['endDate'] < \Clock::date(), 'l\'exercice 2025 de F5 est terminé');
		$this->assertEquals(TRUE, DepositLib::getByFinancialYear($eFinancialYear, TaxReturnLib::FORM_2139)->empty(), 'l\'exercice 2025 de F5 n\'est pas déposé');

		return $eFinancialYear;

	}

	private function deposit(\financialYear\FinancialYear $eFinancialYear, string $depositedOn, bool $isConfirmed = TRUE): array {

		$eDeposit = new Deposit([
			'financialYear' => $eFinancialYear,
			'form' => TaxReturnLib::FORM_2139,
			'isConfirmed' => $isConfirmed,
		]);

		$fw = new \FailWatch();

		$eDeposit->build(DepositLib::getPropertiesCreate(), ['depositedOn' => $depositedOn], new \PropertyList('create'));

		if($fw->ok()) {
			DepositLib::create($eDeposit);
		}

		return [$fw, $eDeposit];

	}

	/**
	 * Un dépôt refusé défait sa transaction par `rollBack()`, qui remet la pile du cadriciel à zéro, sans
	 * savepoint (framework/core/Module.php) : il emporte la transaction ouverte par `setUp()` et tout ce
	 * que la méthode a écrit avant lui. Le refus est donc la dernière écriture de sa méthode, et la
	 * transaction est rouverte pour que rien d'écrit ensuite, journal compris, ne reste en base.
	 */
	private function refused(\financialYear\FinancialYear $eFinancialYear, bool $isConfirmed): string {

		$fail = '';

		try {
			$this->deposit($eFinancialYear, \Clock::date(), $isConfirmed);
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
		}

		$this->assertEquals(FALSE, $this->getTransactionModel()->inTransaction(), 'le refus a défait sa transaction');

		$this->getTransactionModel()->beginTransaction();

		return $fail;

	}

	private function countLogs(string $event): int {

		return \securing\Log::model()
			->whereEvent($event)
			->count();

	}

	/**
	 * La photo se compare par son codage, qui porte la classe de chaque élément et de chaque collection :
	 * deux éléments égaux ne sont jamais identiques au sens de `===`.
	 */
	private function encoded(array $photo): string {
		return DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139)['values'];
	}

	/**
	 * Une photo d'aujourd'hui ramenée au format 4 : une seule piste de FM, sous `hint`, pas de seuils du
	 * cadre G dans la page 1, l'écart `deduction` de HL à la place de `parts`, `compensationCredit` et
	 * `areas`, pas de résultat signé, ni dans le résultat ni dans les alertes de FS et FT, et ni déduction ni
	 * net des plus-values taxées selon les règles des particuliers (e8). Le décor ne
	 * porte aucun autre « dont » au-dessus de sa ligne, que le format 4 ignorait.
	 */
	private function toFormat4(array $photo): array {

		$parts = $photo['taxReturnData']['gaps']['parts'];

		$hints = array_filter($photo['taxReturnData']['result']['hints'], fn($hint) => $hint['account'] === '6413');
		$photo['taxReturnData']['result']['hint'] = ($hints === []) ? NULL : array_diff_key(current($hints), ['account' => TRUE]);

		foreach($photo['taxReturnData']['controls'] as $key => $control) {
			if($control['code'] === 'totals') {
				unset($photo['taxReturnData']['controls'][$key]['gap']['fiscal']);
			}
		}
		$photo['taxReturnData']['gaps']['deduction'] = array_key_exists('HL', $parts) ? ['HL' => $parts['HL']['value'], 'FR' => $parts['HL']['lineValue']] : [];

		unset(
			$photo['taxReturnData']['result']['hints'],
			$photo['taxReturnData']['result']['fiscal'],
			$photo['taxReturnData']['declaration']['generalExpensesThresholds'],
			$photo['taxReturnData']['declaration']['generalExpenses'],
			$photo['taxReturnData']['declaration']['travelExpenses'],
			$photo['taxReturnData']['declaration']['isGeneralExpensesEntered'],
			$photo['taxReturnData']['gaps']['travelExpenses'],
			$photo['taxReturnData']['gaps']['disposalStartReal'],
			$photo['taxReturnData']['gaps']['parts'],
			$photo['taxReturnData']['gaps']['compensationCredit'],
			$photo['taxReturnData']['gaps']['areas'],
			$photo['taxReturnData']['declaration']['cases'][DeclarationLib::INDIVIDUAL_DEDUCTION],
			$photo['taxReturnData']['declaration']['cases'][DeclarationLib::INDIVIDUAL_NET]
		);

		return $photo;

	}

	/** Y7 : une alerte de FT déposée au format 4 mesurait sa saisie à un calcul vidé ; la reprise la mesure au résultat signé. */
	public function testPhotoResultTotals(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		$photo['taxReturnData']['result']['cases']['FS']['computed'] = 42632;
		$photo['taxReturnData']['result']['cases']['FT']['computed'] = NULL;
		$photo['taxReturnData']['controls'][] = ['code' => 'totals', 'case' => 'FT', 'key' => NULL, 'associate' => NULL, 'amount' => 100, 'gap' => ['value' => 100, 'computed' => NULL], 'level' => ControlLib::ALERT];

		$old = $this->toFormat4($photo);

		$read = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 4] + DepositLib::encodePhoto($old, TaxReturnLib::FORM_2139),
		]));

		$controls = $read['taxReturnData']['controls'];
		$control = end($controls);

		$this->assertEquals([42732, 42632], [$control['amount'], $control['gap']['fiscal']], 'le montant suit le résultat signé repris');

	}

	/**
	 * Format 5 : une photo prise quand la ligne des règles des particuliers n'avait qu'une case garde son
	 * montant, sans déduction ni net (e8), et quand le cadre C n'avait que deux noms, garde le prestataire
	 * et laisse vides les coordonnées ajoutées depuis (e5).
	 */
	public function testPhotoIndividualRules(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		$photo['taxReturnData']['declaration']['cases'][DeclarationLib::INDIVIDUAL_GAIN]['value'] = 3000;
		$photo['taxReturnData']['declaration']['cases'][DeclarationLib::PROVIDER]['value'] = 'Prestataire SARL';

		unset(
			$photo['taxReturnData']['declaration']['cases'][DeclarationLib::INDIVIDUAL_DEDUCTION],
			$photo['taxReturnData']['declaration']['cases'][DeclarationLib::INDIVIDUAL_NET]
		);

		foreach([...array_diff(DeclarationLib::CONTACTS, [DeclarationLib::PROVIDER, DeclarationLib::ADVISER]), DeclarationLib::PERIOD, DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE] as $code) {
			unset($photo['taxReturnData']['declaration']['cases'][$code]);
		}

		unset($photo['taxReturnData']['declaration']['hidden']);

		$declaration = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 5] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData']['declaration'];

		$cases = $declaration['cases'];

		$this->assertEquals(
			[3000, NULL, NULL],
			[$cases[DeclarationLib::INDIVIDUAL_GAIN]['value'], $cases[DeclarationLib::INDIVIDUAL_DEDUCTION]['value'], $cases[DeclarationLib::INDIVIDUAL_NET]['value']],
			'le montant déposé reste, la déduction et le net restent vides'
		);
		$this->assertEquals([ResultLib::ENTRY, ResultLib::COPIED], [$cases[DeclarationLib::INDIVIDUAL_DEDUCTION]['nature'], $cases[DeclarationLib::INDIVIDUAL_NET]['nature']], 'chacune avec sa nature');
		$this->assertEquals('Prestataire SARL', $cases[DeclarationLib::PROVIDER]['value'], 'e5 : le prestataire déposé reste');
		$this->assertEquals([NULL, NULL, ResultLib::ENTRY], [$cases[DeclarationLib::ACCOUNTANT]['value'], $cases[DeclarationLib::ADVISER_EMAIL]['value'], $cases[DeclarationLib::ACCOUNTANT]['nature']], 'e5 : les coordonnées ajoutées depuis restent vides');
		$this->assertEquals([[NULL, FALSE], [NULL, FALSE], [NULL, FALSE]], array_map(fn($code) => [$cases[$code]['value'], $cases[$code]['isToFill']], [DeclarationLib::PERIOD, DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE]), 'Y18 : la case de création ou de cessation, son motif et sa date restent vides, sans marque');
		$this->assertEquals([DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE], $declaration['hidden'], 'Y18 : le motif et la date y sont masqués');

	}

	/** Y15 : une photo au format 5 ne portait pas les intérêts statutaires des associés, qui se relisent vides. */
	public function testPhotoInterest(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		// Le décor ne porte pas forcément d'associé : on en ajoute un, que le calcul n'a pas vu
		$photo['taxReturnData']['cAssociate'] = new \Collection([
			1 => new Associate(['id' => 1, 'compensation' => 12000, 'interest' => 3000, 'youngFarmerAllowance' => NULL]),
		]);

		$values = json_decode(DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139)['values'], TRUE);

		foreach($values['taxReturnData']['cAssociate']['@collection'] as $key => $associate) {
			unset($values['taxReturnData']['cAssociate']['@collection'][$key]['values']['interest']);
		}

		unset($values['taxReturnData']['shares']['bases']['interests']);
		unset($values['taxReturnData']['shares']['bases']['remainder']);
		$values['taxReturnData']['shares']['bases'] = [ShareLib::RESULT => 10000, 'allowances' => 500, 'compensations' => 2000] + $values['taxReturnData']['shares']['bases'];

		$read = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 5, 'values' => json_encode($values, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)],
		]))['taxReturnData'];

		$this->assertEquals([12000, NULL], [$read['cAssociate'][1]['compensation'], $read['cAssociate'][1]['interest']], 'la rémunération déposée reste, les intérêts sont vides');
		$this->assertEquals(0, $read['shares']['bases']['interests'], 'aucun intérêt dans la base de la part');
		$this->assertEquals(8500, $read['shares']['bases']['remainder'], 'le reste à répartir se recalcule sans intérêts : 10 000 + 500 − 2 000');

	}

	/** Y17 : une photo au format 5 d'une société reçoit un capital versé vide, celle d'une entreprise individuelle aucun. */
	public function testPhotoPaidCapital(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		unset($photo['taxReturnData']['toFill'][TaxReturnLib::PAID_CAPITAL]);

		foreach([TRUE, FALSE] as $isCompany) {

			$photo['taxReturnData']['declaration']['isCompany'] = $isCompany;

			$toFill = DepositLib::getFromPhoto(new Deposit([
				'form' => TaxReturnLib::FORM_2139,
				'photo' => ['version' => 5] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
			]))['taxReturnData']['toFill'];

			if($isCompany) {
				$this->assertEquals([ResultLib::PRECOMPUTED, NULL, FALSE], [$toFill[TaxReturnLib::PAID_CAPITAL]['nature'], $toFill[TaxReturnLib::PAID_CAPITAL]['value'], $toFill[TaxReturnLib::PAID_CAPITAL]['isManual']], 'une société retrouve la case, vide');
			} else {
				$this->assertEquals(FALSE, array_key_exists(TaxReturnLib::PAID_CAPITAL, $toFill), 'une entreprise individuelle ne l\'a pas');
			}

		}

	}

	/** Y8 : une photo au format 6 ne disait pas si la case d'un calcul changé est un montant, et montrait 0 pour un calcul vide aujourd'hui. */
	public function testPhotoChangedControl(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		$photo['taxReturnData']['controls'] = [
			['code' => 'changed', 'level' => ControlLib::ALERT, 'case' => 'FM', 'key' => NULL, 'associate' => new Associate(), 'amount' => 120, 'gap' => ['code' => 'FM', 'key' => NULL, 'value' => 150, 'from' => 100, 'to' => 120]],
			['code' => 'changed', 'level' => ControlLib::ALERT, 'case' => 'FN', 'key' => NULL, 'associate' => new Associate(), 'amount' => 0, 'gap' => ['code' => 'FN', 'key' => NULL, 'value' => 150, 'from' => 100, 'to' => NULL]],
			['code' => 'changed', 'level' => ControlLib::ALERT, 'case' => ResultLib::WORKFORCE, 'key' => NULL, 'associate' => new Associate(), 'amount' => NULL, 'gap' => ['code' => ResultLib::WORKFORCE, 'key' => NULL, 'value' => 3, 'from' => 1, 'to' => 2]],
		];

		$controls = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 6] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData']['controls'];

		$this->assertEquals([TRUE, TRUE, FALSE], array_map(fn($control) => $control['gap']['isAmount'], $controls), 'un montant se reconnaît à son montant déposé');
		$this->assertEquals([120, NULL, NULL], array_column($controls, 'amount'), 'un calcul vide aujourd\'hui ne montre plus 0, les autres montants restent');

	}

	/** Audit du 14/10/2026 : une photo au format 7 ne portait pas les comptes hors de toute case d'un bilan déséquilibré, et se relit sans eux. */
	public function testPhotoBalanceAccounts(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		$photo['taxReturnData']['gaps']['balance'] = ['assets' => 100, 'liabilities' => 101, 'difference' => 1, 'isRounding' => TRUE];
		$photo['taxReturnData']['controls'] = [
			['code' => 'balanceRounding', 'level' => ControlLib::ALERT, 'case' => 'CP', 'key' => NULL, 'associate' => new Associate(), 'amount' => 1, 'gap' => $photo['taxReturnData']['gaps']['balance']],
		];

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 7] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$this->assertEquals([], $taxReturnData['gaps']['balance']['accounts'], 'l\'écart se relit sans compte');
		$this->assertEquals([], $taxReturnData['controls'][0]['gap']['accounts'], 'son contrôle aussi');
		$this->assertEquals(TRUE, str_contains(new ControlUi()->getPdf($taxReturnData['controls'], [], TRUE), 'écart d\'arrondi'), 'et se rend');

	}

	/** Audit du 14/10/2026 : une photo au format 8 comparait le seuil du cadre G à la case arrondie, et se relit sur son calcul, sans alerte de voyages ni de missions. */
	public function testPhotoGeneralExpenses(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		$photo['taxReturnData']['declaration']['cases'][DeclarationLib::GIFTS]['computed'] = 3200;
		$photo['taxReturnData']['declaration']['cases'][DeclarationLib::RECEPTIONS]['computed'] = NULL;

		unset(
			$photo['taxReturnData']['declaration']['generalExpenses'],
			$photo['taxReturnData']['declaration']['travelExpenses'],
			$photo['taxReturnData']['declaration']['isGeneralExpensesEntered'],
			$photo['taxReturnData']['gaps']['travelExpenses']
		);

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 8] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$this->assertEquals([DeclarationLib::GIFTS => 3200.0, DeclarationLib::RECEPTIONS => 0.0], $taxReturnData['declaration']['generalExpenses'], 'le calcul des cases tient lieu de solde');
		$this->assertEquals([0.0, []], [$taxReturnData['declaration']['travelExpenses'], $taxReturnData['gaps']['travelExpenses']], 'aucun voyage ni mission n\'était relevé');
		$this->assertEquals(TRUE, DeclarationLib::isGeneralExpensesDue($taxReturnData['declaration']), 'et le seuil se lit sur ce calcul');

	}

	/** Audit du 14/10/2026 : une photo au format 9 ne relevait aucune cession mise en service au réel après un achat au micro, et se relit sans cette alerte. */
	public function testPhotoDisposalStartReal(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);
		unset($photo['taxReturnData']['gaps']['disposalStartReal']);

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 9] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$this->assertEquals([], $taxReturnData['gaps']['disposalStartReal'], 'aucune mise en service au réel n\'était relevée');

	}

	/** Audit du 14/10/2026 : une photo au format 10 ne relevait pas de cession sans date, et se relit sans le bloquant undated. */
	public function testPhotoUndated(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);
		unset($photo['taxReturnData']['gaps']['undated']);

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 10] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$this->assertEquals(0, $taxReturnData['gaps']['undated'], 'aucune cession sans date n\'était relevée');

	}

	/** Bout F de l'audit du 14/10/2026 : une photo au format 11 portait l'indemnité d'un sinistre à sa sortie, et se relit sans l'alerte ni l'exercice de l'accord. */
	public function testPhotoIndemnityDeposited(): void {

		$this->insertLoss();

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);
		unset($photo['taxReturnData']['gaps']['disposalIndemnityDeposited']);

		foreach($photo['taxReturnData']['disposals'] as $key => $disposal) {
			unset($photo['taxReturnData']['disposals'][$key]['lossDate'], $photo['taxReturnData']['disposals'][$key]['isIndemnityDeposited']);
		}

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 11] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$this->assertEquals([], $taxReturnData['gaps']['disposalIndemnityDeposited'], 'aucune indemnité déposée n\'était relevée');
		$this->assertEquals([[NULL, FALSE]], array_map(fn($disposal) => [$disposal['lossDate'], $disposal['isIndemnityDeposited']], $taxReturnData['disposals']), 'le sinistre se relit à sa sortie');

	}

	/** Une photo au format 13 ne disait pas si l'écart d'un « dont » se lit en euros, et la 2139 n'en a aucun qui compte un effectif. */
	public function testPhotoPartsAmount(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		// Le décor pose l'écart sans le drapeau, comme une photo de ce format le portait
		$gap = ['value' => 5000, 'line' => 'FR', 'lineValue' => 3000];
		$photo['taxReturnData']['gaps']['parts'] = ['HL' => $gap];
		$photo['taxReturnData']['controls'][] = ['code' => 'parts', 'level' => \taxReturn\ControlLib::ALERT, 'case' => 'HL', 'key' => NULL, 'associate' => new \taxReturn\Associate(), 'amount' => 2000, 'gap' => $gap];

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 13] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$controls = array_values(array_filter($taxReturnData['controls'], fn(array $control) => $control['code'] === 'parts'));

		$this->assertEquals(TRUE, $taxReturnData['gaps']['parts']['HL']['isAmount'], 'l\'écart se lit en euros');
		$this->assertEquals([TRUE], array_map(fn(array $control) => $control['gap']['isAmount'], $controls), 'son contrôle aussi');

	}

	/**
	 * Une photo au format 14 ne minorait ni la provision de l'article 73 A ni son plafond : elle se relit sans alerte de
	 * minoration, et le plafond dépassé qu'elle portait reste celui qu'elle disait.
	 */
	public function testPhotoCowsUnreduced(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		// Le décor pose l'écart et son contrôle sans le plafond minoré, comme une photo de ce format les portait
		$gap = ['dotation' => 16000, 'ceiling' => 15000];
		unset($photo['taxReturnData']['gaps']['cowsReduction']);
		$photo['taxReturnData']['gaps']['cowsCeiling'] = $gap;
		$photo['taxReturnData']['controls'] = array_values(array_filter($photo['taxReturnData']['controls'], fn(array $control) => in_array($control['code'], ['cowsReduction', 'cowsCeiling'], TRUE) === FALSE));
		$photo['taxReturnData']['controls'][] = ['code' => 'cowsCeiling', 'level' => \taxReturn\ControlLib::ALERT, 'case' => NULL, 'key' => NULL, 'associate' => new \taxReturn\Associate(), 'amount' => 1000, 'gap' => $gap];

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 14] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]))['taxReturnData'];

		$unreduced = ['dotation' => 16000, 'ceiling' => 15000, 'reducedCeiling' => 15000, 'reduction' => 0, 'year' => NULL];
		$controls = array_values(array_filter($taxReturnData['controls'], fn(array $control) => $control['code'] === 'cowsCeiling'));

		$this->assertEquals([], $taxReturnData['gaps']['cowsReduction'], 'aucune minoration n\'était relevée');
		$this->assertEquals($unreduced, $taxReturnData['gaps']['cowsCeiling'], 'le plafond n\'était pas minoré');
		$this->assertEquals([$unreduced], array_map(fn(array $control) => $control['gap'], $controls), 'son contrôle non plus');
		$this->assertEquals([1000], array_column($controls, 'amount'), 'le dépassement reste celui de la photo');
		$this->assertDiffer('', new \taxReturn\ControlUi()->get(\structure\Structure::getConnected(), $this->financialYear(), $controls, FALSE, [], FALSE), 'le contrôle repris se rend sans clé manquante');

	}

	/**
	 * Un sinistre du 30/06/2025 indemnisé le 10/02/2026 se constate en entier en 2026 (BOI-BIC-PVMV-20-30-10 § 380).
	 * La liasse de 2025 le montre sans montant et réintègre la valeur nette, et déposée ainsi elle ne signale rien.
	 * Une liasse déposée sous une forme antérieure alerte en 2026 : l'indemnité en prix de cession, ou la valeur
	 * nette en moins-value sans prix.
	 */
	public function testIndemnityAfterExit(): void {

		$eAsset = $this->insertLoss();

		$eFinancialYear2025 = $this->financialYear();
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$disposals = fn(\financialYear\FinancialYear $eFinancialYear) => array_values(array_filter(
			FixedAssetLib::getDisposals($eFinancialYear, \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')),
			fn(array $disposal) => $disposal['type'] === 'asset' and $disposal['asset'] === $eAsset['id']
		));

		$this->assertEquals([['2025-06-30', 0.0, NULL, TRUE, 22000.0]], array_map(fn($disposal) => [$disposal['date'], $disposal['price'], $disposal['lossDate'], $disposal['isIndemnityAfter'], $disposal['lossReintegrated']], $disposals($eFinancialYear2025)), 'accord saisi en 2026, la liasse de 2025 non déposée réintègre la charge lue dans l\'écriture de sortie');
		$this->assertEquals([['2026-02-10', 64000.0, '2025-06-30', FALSE, 22000.0]], array_map(fn($disposal) => [$disposal['date'], $disposal['price'], $disposal['lossDate'], $disposal['isIndemnityDeposited'], $disposal['lossDeducted']], $disposals($eFinancialYear2026)), 'la cession entière au cadre E de 2026, la charge en déduction');

		[$fw, $eDeposit] = $this->deposit($eFinancialYear2025, '2026-04-30');
		$this->assertTrue($fw->ok(), 'la liasse de 2025 se dépose');

		$this->assertFalse($disposals($eFinancialYear2026)[0]['isIndemnityDeposited'], 'déposée sans montant, rien à signaler');

		$photo = DepositLib::getFromPhoto($eDeposit);

		$redeposit = function(array $values) use ($photo, $eAsset, $eDeposit): void {

			foreach($photo['taxReturnData']['disposals'] as $key => $disposal) {
				if($disposal['type'] === 'asset' and $disposal['asset'] === $eAsset['id']) {
					$photo['taxReturnData']['disposals'][$key] = $values + $disposal;
				}
			}

			// Hors Lib et hors build() : une photo ne se réécrit jamais dans le produit, le test pose celle d'une liasse déposée sous une forme antérieure
			Deposit::model()->update($eDeposit, ['photo' => ['version' => TaxReturnLib::getPhotoVersion(TaxReturnLib::FORM_2139)] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139)]);

		};

		$redeposit(['price' => 64000.0]);
		$indemnity = $disposals($eFinancialYear2026)[0];
		$this->assertEquals([TRUE, 64000.0], [$indemnity['isIndemnityDeposited'], $indemnity['price']], 'déposée avec l\'indemnité, l\'alerte, et 2026 la porte quand même');

		$redeposit(['price' => 0.0, 'isClassified' => TRUE, 'cases' => ['shortGain' => 0, 'longGain' => 0, 'shortLoss' => 22000, 'longLoss' => 0]]);
		$this->assertTrue($disposals($eFinancialYear2026)[0]['isIndemnityDeposited'], 'déposée avec la valeur nette en moins-value, l\'alerte aussi');

	}

	/**
	 * La valeur nette d'une sortie d'avant 2025 se lit au 675. Une sortie qui n'a écrit aucune valeur nette, celle d'un
	 * bien entièrement amorti, a une charge nulle, comme une sortie au livre des recettes. Seule une sortie sans aucune
	 * écriture rattachée laisse les deux exercices à classer.
	 */
	public function testLossCharge(): void {

		$eFinancialYear2025 = $this->financialYear();
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$disposal = fn(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear) => array_values(array_filter(
			FixedAssetLib::getDisposals($eFinancialYear, \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')),
			fn(array $disposal) => $disposal['type'] === 'asset' and $disposal['asset'] === $eAsset['id']
		))[0];

		$eAssetClosed = $this->insertLoss('675');

		$this->assertEquals([22000.0, FALSE], [$disposal($eAssetClosed, $eFinancialYear2025)['lossReintegrated'], $disposal($eAssetClosed, $eFinancialYear2025)['isLossChargeMissing']], 'la charge se lit au 675');
		$this->assertEquals(22000.0, $disposal($eAssetClosed, $eFinancialYear2026)['lossDeducted'], 'et se déduit à l\'accord');

		$eAssetAmortized = $this->insertLoss('28154');

		$this->assertEquals([0.0, FALSE, TRUE], [$disposal($eAssetAmortized, $eFinancialYear2025)['lossReintegrated'], $disposal($eAssetAmortized, $eFinancialYear2025)['isLossChargeMissing'], $disposal($eAssetAmortized, $eFinancialYear2025)['isClassified']], 'sans valeur nette écrite, rien à réintégrer');
		$this->assertEquals([0.0, TRUE], [$disposal($eAssetAmortized, $eFinancialYear2026)['lossDeducted'], $disposal($eAssetAmortized, $eFinancialYear2026)['isClassified']], 'ni à déduire, et la plus-value reste classée');

		$eAssetWithout = $this->insertLoss(NULL);

		$this->assertEquals([TRUE, FALSE], [$disposal($eAssetWithout, $eFinancialYear2025)['isLossChargeMissing'], $disposal($eAssetWithout, $eFinancialYear2025)['isClassified']], 'sans écriture de charge, la sortie reste à classer');
		$this->assertEquals([TRUE, FALSE], [$disposal($eAssetWithout, $eFinancialYear2026)['isLossChargeMissing'], $disposal($eAssetWithout, $eFinancialYear2026)['isClassified']], 'et l\'accord aussi');

		// Hors Lib et hors build() : un exercice clos ne change pas de tenue dans le produit, le test pose une sortie tenue au livre des recettes
		\financialYear\FinancialYear::model()->update($eFinancialYear2025, ['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);

		$this->assertEquals([0.0, FALSE, TRUE], [$disposal($eAssetWithout, $eFinancialYear2026)['lossDeducted'], $disposal($eAssetWithout, $eFinancialYear2026)['isLossChargeMissing'], $disposal($eAssetWithout, $eFinancialYear2026)['isClassified']], 'une sortie au livre des recettes n\'a rien déduit');

	}

	/** Le sinistre des cas du bout F : un tracteur de 60 000 € entré le 15/03/2019, sorti le 30/06/2025 avec 22 000 € de valeur nette passés au compte `$chargeClass` (aucune écriture de sortie sans compte), indemnisé 64 000 € le 10/02/2026. */
	private function insertLoss(?string $chargeClass = '657'): \asset\Asset {

		$eAsset = new \asset\Asset([
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'description' => 'Tracteur sinistré',
			'value' => 60000.0,
			'residualValue' => 0.0,
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 120,
			'economicAmortization' => 0.0,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 120,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'resumeDate' => NULL,
			'acquisitionDate' => '2019-03-15',
			'startDate' => '2019-03-15',
			'endedDate' => '2025-06-30',
			'status' => \asset\Asset::SCRAPPED,
			'disposalReason' => \asset\Asset::LOSS,
			'amountSold' => 64000.0,
			'indemnityDate' => '2026-02-10',
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'createdBy' => $this->getAdministrator(),
		]);

		// Hors Lib et hors build() : une fiche sortie ne se crée pas par AssetLib::create(), elle se céderait par AssetLib::dispose(), dont les écritures supposent les dotations des exercices antérieurs. Le cadre E ne lit que la fiche.
		\asset\Asset::model()->insert($eAsset);

		if($chargeClass === NULL) {
			return $eAsset;
		}

		$operation = [
			'financialYear' => $this->financialYear(),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'date' => '2025-06-30',
			'description' => 'Sortie du tracteur sinistré',
			'amount' => 22000.0,
		];

		$eOperation = new \journal\Operation([
			'accountNumber' => $chargeClass,
			'accountLabel' => \account\AccountLabelLib::pad($chargeClass),
			'type' => \journal\Operation::DEBIT,
		] + $operation);

		$eOperationCounterpart = new \journal\Operation([
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'type' => \journal\Operation::CREDIT,
		] + $operation);

		// Hors Lib et hors build() : l'exercice 2025 du décor est clos, et OperationLib refuse d'y écrire. Le cadre E ne lit de la sortie que la valeur nette passée en charge et rattachée à la fiche, et la contrepartie garde le bilan équilibré, sans quoi le dépôt serait refusé.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);
		$eOperationCounterpart['occurredAt'] ??= $eOperationCounterpart['date'];
		\journal\Operation::model()->insert($eOperationCounterpart);

		$eOperationAsset = new \journal\OperationAsset([
			'operation' => $eOperation,
			'asset' => $eAsset,
			'amount' => 22000.0,
			'mode' => \journal\OperationAsset::DISPOSAL,
		]);

		// Hors Lib, pour la même raison que l'écriture qu'il rattache
		\journal\OperationAsset::model()->insert($eOperationAsset);

		return $eAsset;

	}

	/** e7 : une photo prise avant les sous-colonnes bénéfice et déficit du cadre F les retrouve à la lecture. */
	public function testPhotoShareResultTotals(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);
		$expected = $photo['taxReturnData']['shares']['resultColumns'];

		unset($photo['taxReturnData']['shares']['resultColumns']);

		$read = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139),
		]));

		$this->assertEquals($expected, $read['taxReturnData']['shares']['resultColumns'], 'les sous-colonnes sont celles du calcul');

	}

	/**
	 * Les clés d'une photo triées à tous les niveaux : une reprise d'ancien format ajoute ses clés à la fin.
	 */
	private function sorted(array $values): array {

		ksort($values);

		return array_map(fn($value) => is_array($value) ? $this->sorted($value) : $value, $values);

	}

	/** R119 : la liasse relue depuis le dépôt est celle du calcul, cases à renseigner mises à part. */
	public function testPhoto(): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->financialYear();

		$photo = DepositLib::getPhoto($eStructure, $eFinancialYear, TaxReturnLib::FORM_2139);

		$this->assertEquals(FALSE, array_key_exists('balances', $photo['taxReturnData']), 'les soldes du détail d\'une case ne sont pas gardés');
		$this->assertEquals(FALSE, array_key_exists('operatorDebit', $photo['taxReturnData']), 'le calcul du compte de l\'exploitant ne sert qu\'au détail de sa ligne');
		$this->assertEquals(TRUE, str_contains($this->encoded($photo), '"@element"'), 'la photo porte des éléments, que le codage doit garder');

		[$fw, $eDeposit] = $this->deposit($eFinancialYear, \Clock::date());

		$this->assertEquals(TRUE, $fw->ok(), 'le dépôt part');

		$eDepositRead = DepositLib::getByIdForFinancialYear($eDeposit['id'], $eFinancialYear);

		$this->assertEquals(TaxReturnLib::getPhotoVersion(TaxReturnLib::FORM_2139), $eDepositRead['photo']['version'], 'la photo porte sa version');
		$this->assertEquals(TaxReturnLib::FORM_2139, $eDepositRead['photo']['form'], 'la photo porte son formulaire');

		$read = DepositLib::getFromPhoto($eDepositRead);

		$toFill = 0;

		foreach(['result', 'declaration'] as $part) {

			foreach($photo['taxReturnData'][$part]['cases'] as $code => $case) {
				$toFill += $case['isToFill'] ? 1 : 0;
				$photo['taxReturnData'][$part]['cases'][$code]['isToFill'] = FALSE;
			}

		}

		// Les marques « à renseigner » des cases de détail (EO, DH, CO…) viennent de toFill, pas des cases
		$toFillDetail = 0;

		foreach($photo['taxReturnData']['toFill'] as $code => $case) {
			$toFillDetail += $case['isToFill'] ? 1 : 0;
			$photo['taxReturnData']['toFill'][$code]['isToFill'] = FALSE;
		}

		foreach($photo['taxReturnData']['shares']['associates'] as $associate => $cases) {

			foreach($cases as $code => $case) {
				$photo['taxReturnData']['shares']['associates'][$associate][$code]['isToFill'] = FALSE;
			}

		}

		$this->assertEquals(TRUE, $toFill > 0, 'le calcul porte des cases à renseigner, que la lecture doit éteindre');
		$this->assertEquals(TRUE, $toFillDetail > 0, 'le calcul porte des cases de détail à renseigner, que la lecture doit éteindre');
		$this->assertEquals($this->encoded($photo), $this->encoded($read), 'la photo relue est le calcul, aucune case n\'y reste à renseigner');

	}

	/**
	 * Une photo d'un ancien format est complétée à la lecture de ce que les formats suivants ont ajouté :
	 * relue, elle porte les mêmes clés que le calcul d'aujourd'hui.
	 */
	public function testPhotoFormat(): void {

		$eFinancialYear = $this->financialYear();

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $eFinancialYear, TaxReturnLib::FORM_2139);
		$old = $this->toFormat4($photo);

		foreach($old['taxReturnData']['disposals'] as $key => $disposal) {
			unset($old['taxReturnData']['disposals'][$key]['deferred']);
		}

		unset(
			$old['taxReturnData']['provisions']['lines'][ProvisionLib::COWS]['entries'],
			$old['taxReturnData']['gaps']['cows'],
			$old['taxReturnData']['gaps']['cowsCeiling'],
			$old['taxReturnData']['result']['cases'][ResultLib::VAT_LIABILITY],
			$old['taxReturnData']['result']['lines'][ResultLib::SOCIAL_ADDITIONS]
		);

		foreach(['Associate', 'Subsidiary'] as $module) {
			$old['taxReturnData']['cTaxReturn'.$module] = $old['taxReturnData']['c'.$module];
			unset($old['taxReturnData']['c'.$module]);
		}

		$old['taxReturnData']['capital']['cTaxReturnAssociateListed'] = $old['taxReturnData']['capital']['cAssociateListed'];
		unset($old['taxReturnData']['capital']['cAssociateListed']);

		$this->assertEquals(FALSE, $this->encoded($old) === $this->encoded($photo), 'le décor retire bien des clés');

		$read = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2139,
			'photo' => ['version' => 2] + DepositLib::encodePhoto($old, TaxReturnLib::FORM_2139),
		]));

		$paths = function(array $values, string $prefix = '') use(&$paths): array {

			$result = [];

			foreach($values as $key => $value) {

				$result[] = $prefix.$key;

				if(is_array($value)) {
					$result = array_merge($result, $paths($value, $prefix.$key.'.'));
				}

			}

			return $result;

		};

		// Rien ne dit dans un ancien format si la structure était assujettie, et rien ne le relit
		$expected = array_diff($paths(json_decode($this->encoded($photo), TRUE)), ['taxReturnData.hasVat']);
		$found = array_diff($paths(json_decode($this->encoded($read), TRUE)), ['taxReturnData.hasVat']);

		$this->assertEquals([], array_values(array_diff($expected, $found)), 'clés du format 3 absentes d\'une photo au format 2 relue : '.implode(', ', array_diff($expected, $found)));
		$this->assertEquals([], array_values(array_diff($found, $expected)), 'clés en trop dans une photo au format 2 relue : '.implode(', ', array_diff($found, $expected)));

		$this->assertEquals(
			$photo['taxReturnData']['provisions']['lines'][ProvisionLib::REGULATED]['cases'],
			$read['taxReturnData']['provisions']['lines'][ProvisionLib::REGULATED]['cases'],
			'les autres provisions réglementées ne bougent pas'
		);

	}

	/**
	 * Une photo au format 3, déposée quand la liasse vivait dans overview, nomme ses classes et ses
	 * collections d'alors, et se relit comme la photo d'aujourd'hui.
	 */
	public function testPhotoOverviewClasses(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);
		$encoded = DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2139);

		$encodedOverview = ['version' => 3] + DepositLib::encodePhoto($this->toFormat4($photo), TaxReturnLib::FORM_2139);
		$encodedOverview['values'] = str_replace(
			['"cAssociate":', '"cSubsidiary":', '"cAssociateListed":'],
			['"cTaxReturnAssociate":', '"cTaxReturnSubsidiary":', '"cTaxReturnAssociateListed":'],
			$encodedOverview['values'],
			$count
		);

		$this->assertEquals(3, $count, 'le décor sait trouver : la photo porte les associés, les filiales et les associés du capital');

		$count = 0;

		foreach(DepositLib::PHOTO_CLASSES_OVERVIEW as $classOverview => $class) {
			$encodedOverview['values'] = str_replace(json_encode($class), json_encode($classOverview), $encodedOverview['values'], $replaced);
			$count += $replaced;
		}

		$this->assertEquals(TRUE, $count > 0, 'le décor sait trouver : la photo nomme au moins une classe du paquet');

		$read = DepositLib::getFromPhoto(new Deposit(['form' => TaxReturnLib::FORM_2139, 'photo' => $encoded]));
		$readOverview = DepositLib::getFromPhoto(new Deposit(['form' => TaxReturnLib::FORM_2139, 'photo' => $encodedOverview]));

		$this->assertEquals(
			$this->sorted(json_decode($this->encoded($read), TRUE)),
			$this->sorted(json_decode($this->encoded($readOverview), TRUE)),
			'la photo aux classes d\'overview se relit comme celle d\'aujourd\'hui'
		);

	}

	/** R116, R118, CL-157 : un bloquant refuse, une alerte se confirme, une liasse déposée ne se redépose pas. */
	public function testRefusal(): void {

		$eFinancialYear = $this->financialYear();

		$blocking = ['level' => ControlLib::BLOCKING, 'code' => 'uncomputed'];
		$alert = ['level' => ControlLib::ALERT, 'code' => 'balanceRounding'];

		$this->assertEquals('blocking', DepositLib::getRefusal($eFinancialYear, [$alert, $blocking], TRUE), 'un bloquant refuse même confirmé');
		$this->assertEquals('confirm', DepositLib::getRefusal($eFinancialYear, [$alert], FALSE), 'une alerte non confirmée refuse');
		$this->assertEquals(NULL, DepositLib::getRefusal($eFinancialYear, [$alert], TRUE), 'une alerte confirmée passe');
		$this->assertEquals(NULL, DepositLib::getRefusal($eFinancialYear, [], FALSE), 'sans contrôle, rien à confirmer');

		$controls = DepositLib::getPhoto(\structure\Structure::getConnected(), $eFinancialYear, TaxReturnLib::FORM_2139)['taxReturnData']['controls'];
		$levels = array_column($controls, 'level');

		$this->assertEquals(FALSE, in_array(ControlLib::BLOCKING, $levels, TRUE), 'l\'exercice 2025 de F5 n\'a aucun bloquant');
		$this->assertEquals(TRUE, in_array(ControlLib::ALERT, $levels, TRUE), 'et porte des alertes');

		$logs = $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT);

		$this->assertEquals('taxReturn\\Deposit::confirm', $this->refused($eFinancialYear, FALSE), 'les alertes non confirmées refusent le dépôt');
		$this->assertEquals(TRUE, DepositLib::getCurrent($eFinancialYear)->empty(), 'rien n\'est déposé');
		$this->assertEquals($logs, $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT), 'ni journalisé');

	}

	/** CL-157 : une liasse déposée ne se redépose pas, même par un second envoi du même geste. */
	public function testDepositedOnce(): void {

		$eFinancialYear = $this->financialYear();

		$logs = $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT);

		[$fw] = $this->deposit($eFinancialYear, \Clock::date());

		$this->assertEquals(TRUE, $fw->ok(), 'confirmé, le dépôt part');
		$this->assertEquals($logs + 1, $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT), 'et se journalise');
		$this->assertEquals(1, DepositLib::getByFinancialYear($eFinancialYear, TaxReturnLib::FORM_2139)->count(), 'un dépôt');

		$this->assertEquals('taxReturn\\Deposit::deposited', $this->refused($eFinancialYear, TRUE), 'une liasse déposée ne se redépose pas');

	}

	/**
	 * R118 : le refus d'un bloquant tient au serveur, pas à l'écran qui masque le bouton. Le SIRET faux
	 * n'est posé qu'en mémoire sur la structure connectée, que le dépôt relit pour calculer sa photo. Il garde
	 * le SIREN de la structure, pour que la liasse déclare la structure du jour et non l'identité figée de
	 * l'exercice (FinancialYearLib::getDeclarant()) : seule sa clé est fausse.
	 */
	public function testBlockingRefusedByServer(): void {

		$eFinancialYear = $this->financialYear();

		$siret = \structure\Structure::getConnected()['siret'];
		\structure\Structure::getConnected()['siret'] = substr($siret, 0, 13).(((int)substr($siret, 13) + 1) % 10);

		$controls = DepositLib::getPhoto(\structure\Structure::getConnected(), $eFinancialYear, TaxReturnLib::FORM_2139)['taxReturnData']['controls'];

		$this->assertEquals(TRUE, in_array('siret', array_column($controls, 'code'), TRUE), 'le SIRET faux lève son bloquant');
		$this->assertEquals('taxReturn\\Deposit::blocking', $this->refused($eFinancialYear, TRUE), 'un envoi direct, confirmé, est refusé');
		$this->assertEquals(TRUE, DepositLib::getCurrent($eFinancialYear)->empty(), 'rien n\'est déposé');

	}

	/** R117 : la date du dépôt se situe entre la fin de l'exercice et aujourd'hui, bornes comprises. */
	public function testDepositedOn(): void {

		$eFinancialYear = $this->financialYear();

		foreach([
			[date('Y-m-d', strtotime($eFinancialYear['endDate'].' -1 day')), 'Deposit::depositedOn.period', 'la veille de la fin de l\'exercice'],
			[date('Y-m-d', strtotime(\Clock::date().' +1 day')), 'Deposit::depositedOn.period', 'demain'],
			['2026-02-30', 'Deposit::depositedOn.check', 'une date qui n\'existe pas'],
		] as [$depositedOn, $fail, $case]) {

			[$fw] = $this->deposit($eFinancialYear, $depositedOn);

			$this->assertEquals(TRUE, $fw->has($fail), $case.' est refusée');

		}

		$this->assertEquals(TRUE, DepositLib::getCurrent($eFinancialYear)->empty(), 'aucune date refusée n\'a déposé');

		[$fw] = $this->deposit($eFinancialYear, $eFinancialYear['endDate']);

		$this->assertEquals(TRUE, $fw->ok(), 'la fin de l\'exercice est admise');

	}

	/** R124, R125, R131 : la date se corrige, le retour au brouillon garde le dépôt, la rectificative le remplace. */
	public function testCorrectionAndDraft(): void {

		$eFinancialYear = $this->financialYear();
		$endDate = $eFinancialYear['endDate'];

		[, $eDeposit] = $this->deposit($eFinancialYear, $endDate);

		$logsDate = $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT_DATE);

		$eDeposit['depositedOn'] = $endDate;
		DepositLib::update($eDeposit, ['depositedOn']);

		$this->assertEquals($logsDate, $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT_DATE), 'la même date ne se journalise pas');

		$eDeposit['depositedOn'] = \Clock::date();
		DepositLib::update($eDeposit, ['depositedOn']);

		$this->assertEquals(\Clock::date(), DepositLib::getCurrent($eFinancialYear)['depositedOn'], 'la date est corrigée');
		$this->assertEquals($logsDate + 1, $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT_DATE), 'et journalisée');

		$eLog = \securing\Log::model()
			->select('data')
			->whereEvent(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT_DATE)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals([$endDate, \Clock::date()], [$eLog['data']['old'], $eLog['data']['new']], 'le journal garde l\'ancienne date et la nouvelle');

		$logsDraft = $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DRAFT);

		DepositLib::withdraw($eDeposit);

		$this->assertEquals(TRUE, DepositLib::getCurrent($eFinancialYear)->empty(), 'la liasse est revenue au brouillon');
		$this->assertEquals($logsDraft + 1, $this->countLogs(\securing\LogSetting::EVENT_TAX_RETURN_DRAFT), 'le retour se journalise');

		$cDeposit = DepositLib::getByFinancialYear($eFinancialYear, TaxReturnLib::FORM_2139);
		$eDepositWithdrawn = $cDeposit[$eDeposit['id']];

		$this->assertEquals(TRUE, $eDepositWithdrawn->isWithdrawn(), 'le dépôt reste lisible, marqué retiré');
		$this->assertEquals(FALSE, $eDepositWithdrawn->acceptUpdate(), 'et ne se corrige plus');
		$this->assertEquals(TRUE, $eDepositWithdrawn['eDepositNext']->empty(), 'aucun dépôt ne le remplace encore');

		[$fw, $eDepositRectification] = $this->deposit($eFinancialYear, \Clock::date());

		$this->assertEquals(TRUE, $fw->ok(), 'la rectificative part depuis le brouillon');

		$cDeposit = DepositLib::getByFinancialYear($eFinancialYear, TaxReturnLib::FORM_2139);

		$this->assertEquals([$eDepositRectification['id'], $eDeposit['id']], $cDeposit->getIds(), 'le plus récent d\'abord');
		$this->assertEquals($eDepositRectification['id'], $cDeposit[$eDeposit['id']]['eDepositNext']['id'], 'le premier dépôt est remplacé par la rectificative');
		$this->assertEquals([TRUE, FALSE], [$cDeposit[$eDepositRectification['id']]['isRectification'], $cDeposit[$eDeposit['id']]['isRectification']], 'seul le second est une rectificative');
		$this->assertEquals($eDepositRectification['id'], DepositLib::getCurrent($eFinancialYear)['id'], 'la rectificative est en vigueur');

	}

	/** R121 : une liasse déposée ne se saisit plus, ni case, ni associé, ni filiale. */
	public function testDepositedRefusesWrite(): void {

		foreach([Entry::class, Associate::class, Subsidiary::class] as $class) {

			$this->assertEquals(FALSE, new $class(['isDeposited' => TRUE])->acceptWrite(), $class.' refuse la saisie sur une liasse déposée');
			$this->assertEquals(TRUE, new $class(['isDeposited' => FALSE])->acceptWrite(), $class.' l\'accepte sur un brouillon');

		}

	}

	/** R127 : seul le dépôt en vigueur sort sans filigrane, un dépôt retiré dit sur chaque page ce qu'il est devenu (audit du 28/09/2026, I15). */
	public function testPdfWatermark(): void {

		$eDeposit = new Deposit(['id' => 1, 'depositedOn' => '2026-05-12', 'withdrawnAt' => NULL, 'eDepositNext' => new Deposit()]);
		$this->assertEquals(PdfLib::DEPOSITED, PdfLib::getState($eDeposit));

		$eDeposit['withdrawnAt'] = '2026-06-01 10:00:00';
		$this->assertEquals(PdfLib::WITHDRAWN, PdfLib::getState($eDeposit), 'revenu au brouillon');

		$eDeposit['eDepositNext'] = new Deposit(['id' => 2]);
		$this->assertEquals(PdfLib::REPLACED, PdfLib::getState($eDeposit), 'remplacé par une rectificative');

		$uiPdf = new PdfUi();

		$this->assertEquals(NULL, $uiPdf->getWatermark(PdfLib::DEPOSITED));
		$this->assertEquals(s("Brouillon"), $uiPdf->getWatermark(PdfLib::DRAFT));
		$this->assertEquals(s("Brouillon"), $uiPdf->getWatermark(PdfLib::WITHDRAWN));
		$this->assertEquals(s("Remplacée"), $uiPdf->getWatermark(PdfLib::REPLACED));

	}

	/**
	 * Une ligne de la carte nomme sa case par son libellé : une case de l'actif se lit avec sa colonne, à la 2139 comme
	 * au 2033-A, qui partagent le tableau de l'actif. Restent partagés les libellés qu'aucune colonne ne sépare.
	 */
	public function testCaseLabels(): void {

		$photo = DepositLib::getPhoto(\structure\Structure::getConnected(), $this->financialYear(), TaxReturnLib::FORM_2139);

		$labels = [];

		foreach(array_keys(TaxReturnLib::getCaseValues($photo['taxReturnData'])) as $code) {
			$labels[new ControlUi()->getCaseLabel((string)$code, NULL)][] = (string)$code;
		}

		$expected = [
			// « Autres » des immobilisations incorporelles et des créances, deux sections de l'actif
			['AC', 'BE'], ['AD', 'BF'],
			// « Divers » des réintégrations et des déductions de la section B
			['FP', 'FR'],
		];

		$this->assertEquals($expected, $this->getShared($labels), 'à la 2139, les cases à libellé partagé sont celles qu\'aucune colonne ne sépare');

		$labels = [];

		foreach(Form2033_2026Lib::DEPRECIATIONS as $gross => $depreciation) {
			foreach([$gross, $depreciation] as $code) {
				$labels[new Form2033ControlUi()->getCaseLabel((string)$code, NULL)][] = (string)$code;
			}
		}

		// « Autres » des immobilisations incorporelles et des créances, comme à la 2139
		$this->assertEquals([['014', '072'], ['016', '074']], $this->getShared($labels), 'à l\'actif du 2033-A, les cases à libellé partagé sont celles qu\'aucune colonne ne sépare');

		// Une colonne retirée laisserait sa case sous le libellé nu de sa ligne, que l'autre case de la ligne ne partage plus
		foreach([[new TaxReturnUi(), Form2139_2026Lib::DEPRECIATIONS], [new Form2033Ui(), Form2033_2026Lib::DEPRECIATIONS]] as [$ui, $depreciations]) {

			$codes = array_merge(array_keys($depreciations), array_values($depreciations));
			$codesBare = array_values(array_filter($codes, fn(string $code) => $ui->getCaseLabel($code) === $ui->getLineLabel($code)));

			$this->assertEquals([], $codesBare, 'chaque case de l\'actif porte sa colonne');

		}

	}

	/**
	 * Les groupes de codes qui partagent un libellé, triés.
	 *
	 * @param array<string, list<string>> $labels
	 * @return list<list<string>>
	 */
	private function getShared(array $labels): array {

		$shared = [];

		foreach($labels as $codes) {
			if(count($codes) > 1) {
				sort($codes);
				$shared[] = $codes;
			}
		}

		sort($shared);

		return $shared;

	}

	/** R127 : chaque page du PDF dit quand il a été produit, en plus de la date du dépôt sur une liasse déposée. */
	public function testPdfHeaderSaysWhenItWasGenerated(): void {

		$eFinancialYear = $this->financialYear();
		$eStructure = \structure\Structure::getConnected();
		$uiPdf = new PdfUi();

		// L'état de son envoi aux impôts, que la page pose sur la liasse affichée (`$getDepositShown`, page index)
		$eDeposit = new Deposit(['id' => 1, 'financialYear' => $eFinancialYear, 'depositedOn' => '2026-05-12', 'withdrawnAt' => NULL, 'hasTransmissionPending' => FALSE, 'transmissionSentAt' => NULL, 'transmissionAnsweredAt' => NULL, 'isSentTransmissionRejected' => FALSE]);
		$header = $uiPdf->getHeader($eStructure, $eFinancialYear, TaxReturnLib::FORM_2139, $eDeposit, new \Collection(), '2026-09-28 01:30:00');

		$this->assertEquals(TRUE, str_contains($header, s("Déposée le {value}", \util\DateUi::numeric('2026-05-12'))), 'la date du dépôt reste');
		$this->assertEquals(TRUE, str_contains($header, s("Généré le {value}", \util\DateUi::numeric('2026-09-28 01:30:00', \util\DateUi::DATE_HOUR_MINUTE))), 'l\'instant du PDF s\'y ajoute');

		$header = $uiPdf->getHeader($eStructure, $eFinancialYear, TaxReturnLib::FORM_2139, new Deposit(), new \Collection(), '2026-09-28 01:30:00');

		$this->assertEquals(TRUE, str_contains($header, s("Généré le {value}", \util\DateUi::numeric('2026-09-28 01:30:00', \util\DateUi::DATE_HOUR_MINUTE))), 'un brouillon le dit aussi');

	}

}
?>
