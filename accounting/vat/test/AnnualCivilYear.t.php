<?php
namespace vat;

/**
 * L'annuelle au simplifié agricole suit l'année civile par défaut, et l'exercice sur option
 * (BOI-TVA-SECT-80-30-60-20 § 30, 40, 140, 150, 170, 180). Règle de priorité de VatLib::getPeriods() :
 * - un exercice sous option produit sa période, aux dates de l'exercice (CA 12 AE) ;
 * - sur le temps restant, l'année civile suit la fréquence de l'exercice qui contient son 1er janvier,
 *   l'année où commence le premier exercice étant gouvernée par lui, sans période avant son ouverture ;
 * - le reste d'une année coupée par une option est intercalaire (CA 12 AE).
 *
 * Les exercices sont montés en mémoire et passés en collection : les périodes d'un exercice dépendent de
 * ses voisins, et ceux de la base de la structure de référence les chevaucheraient. Les déclarations sont insérées
 * dans une transaction annulée, sur une table vidée d'abord, parce qu'elles se lisent par leurs dates.
 *
 * La déclaration d'une structure, seul cas réel de production (mesuré le 13/09/2026) d'une
 * annuelle déposée hors année civile, est posée telle quelle : le cas tient à ses dates.
 *
 * Lancement : dev/test package=vat file=AnnualCivilYear
 */
class AnnualCivilYearTest extends \account\AccountingTest {

	private \user\User $eUser;

	public function init(): void {

		parent::init();

		// Le décor d'AccountingTest ne charge que id et version ; les dates limites trimestrielles lisent le
		// code postal et la raison sociale
		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		// Le dépôt écrit qui l'a fait
		\user\ConnectionLib::setOnline($this->user());

	}

	public function setUp(): void {
		parent::setUp();
		// Écriture de masse hors Lib : le cas part d'une table vide le temps de sa transaction, que le rollback rend intacte.
		Declaration::model()->whereId('!=', NULL)->delete();
	}

	private function financialYear(int $id, string $startDate, string $endDate, ?string $vatFrequency, ?bool $vatOptionFinancialYear = NULL, string $vatSystem = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, string $status = \financialYear\FinancialYear::OPEN): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			// Sans identité figée : l'exercice est tenu par la structure du jour
			'siret' => NULL,
			'id' => $id,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => $status,
			'closeDate' => ($status === \financialYear\FinancialYear::CLOSE) ? $endDate : NULL,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'vatSystem' => ($vatFrequency === NULL) ? NULL : $vatSystem,
			'vatFrequency' => $vatFrequency,
			'vatOptionDate' => NULL,
			'vatOptionFinancialYear' => $vatOptionFinancialYear,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

	}

	private function collection(\financialYear\FinancialYear ...$financialYears): \Collection {

		$cFinancialYear = new \Collection();

		foreach($financialYears as $eFinancialYear) {
			$cFinancialYear[$eFinancialYear['id']] = $eFinancialYear;
		}

		return $cFinancialYear;

	}

	/**
	 * Les périodes d'un exercice, « from>to », avec leur date limite et leur nature quand on les demande.
	 */
	private function periods(\financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear, bool $details = FALSE): array {

		return array_map(
			fn(array $period) => $period['from'].'>'.$period['to'].($details ? ' '.$period['limit'].' '.($period['intercalaire'] ?? ($period['isVatFinancialYear'] ? 'exercice' : 'civile')) : ''),
			array_values(VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear, $cFinancialYear))
		);

	}

	/**
	 * L'auteur des dépôts, et celui que le test met en ligne : un administrateur de la structure hôte, et
	 * non le premier utilisateur du parc, qui n'a aucun lien avec elle. Administrateur parce que
	 * `assertUpdateVat()` pèse le droit d'écrire sur l'exercice.
	 */
	private function user(): \user\User {

		if(isset($this->eUser) === FALSE) {

			$eMember = \structure\Member::model()
				->select(['user'])
				->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
				->where('m1.structure', $this->eStructure['id'])
				->where('m1.status', \structure\Member::IN)
				->sort(['m1.id' => SORT_ASC])
				->get();

			$this->eUser = $eMember->notEmpty() ? $eMember['user'] : new \user\User();

		}

		return $this->eUser;

	}

	private function insertDeclaration(\financialYear\FinancialYear $eFinancialYear, string $from, string $to, string $limit, string $cerfa, string $status): void {

		$eDeclaration = new Declaration([
			'financialYear' => $eFinancialYear,
			'from' => $from,
			'to' => $to,
			'limit' => $limit,
			'cerfa' => $cerfa,
			'cerfaYear' => (int)mb_substr($from, 0, 4),
			'data' => ['0010' => 0],
			'status' => $status,
			'createdBy' => $this->user(),
			'updatedBy' => $this->user(),
		]);

		// Hors build() : `DeclarationLib::saveCerfa()` tire le formulaire et son millésime de l'exercice et enregistre un
		// brouillon, quand le cas fixe le formulaire, le millésime et le statut déposé. La transaction de la méthode l'emporte.
		Declaration::model()->insert($eDeclaration);

	}

	// ------------------------------------------------------------------------------------------
	// Un premier exercice ouvert en cours d'année, sur une déclaration réelle
	// ------------------------------------------------------------------------------------------

	/**
	 * Premier exercice du 2025-05-01 au 2025-12-31, clos, micro-BA, simplifié agricole annuel, avec une CA12
	 * payée sur ces dates ; exercice 2026 calendaire. La grille civile ne commençant pas avant le premier
	 * exercice, 2025 a une seule période, celle de la déclaration stockée, et aucun morceau de janvier à
	 * avril ne reste sans donnée.
	 */
	public function testFirstFinancialYearOpenedInMayKeepsItsDeclaredPeriod(): void {

		// La CA12 qu'une structure a déposée en production, posée ici telle quelle : le cas tient à ses dates, pas à la
		// structure qui les porte.
		$declaration = ['from' => '2025-05-01', 'to' => '2025-12-31', 'limit' => '2026-05-05', 'cerfa' => Declaration::CA12, 'status' => Declaration::DECLARED];

		$eFinancialYearFirst = $this->financialYear(1, '2025-05-01', '2025-12-31', \financialYear\FinancialYear::ANNUALLY, status: \financialYear\FinancialYear::CLOSE);
		$eFinancialYearNext = $this->financialYear(2, '2026-01-01', '2026-12-31', \financialYear\FinancialYear::ANNUALLY);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearNext);

		$this->insertDeclaration($eFinancialYearFirst, $declaration['from'], $declaration['to'], $declaration['limit'], $declaration['cerfa'], $declaration['status']);

		$this->assertTrue($eFinancialYearFirst->isWithinCivilYear(), 'le premier exercice tient dans 2025 et se clôt au 31/12 : aucune question');
		$this->assertEquals(['2025-05-01>2025-12-31 '.$declaration['limit'].' civile'], $this->periods($eFinancialYearFirst, $cFinancialYear, TRUE), '2025 : la période de la déclaration stockée, date limite relue, sans morceau de janvier à avril');
		$this->assertEquals(['2026-01-01>2026-12-31'], $this->periods($eFinancialYearNext, $cFinancialYear), '2026 découpé normalement');

	}

	// ------------------------------------------------------------------------------------------
	// Les exemples de la planche : exercices du 1er octobre au 30 septembre
	// ------------------------------------------------------------------------------------------

	/**
	 * A, sans option : l'année 2025 se rattache à 2024 - 2025, qui contient son 1er janvier.
	 */
	public function testExampleAWithoutOption(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2024-10-01', '2025-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$eFinancialYearSecond = $this->financialYear(2, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearSecond);

		$this->assertEquals(['2024-10-01>2024-12-31 2025-05-05 civile', '2025-01-01>2025-12-31 2026-05-05 civile'], $this->periods($eFinancialYearFirst, $cFinancialYear, TRUE), '2024 bornée au premier exercice, puis 2025 qu\'il gouverne');
		$this->assertEquals(['2026-01-01>2026-12-31 2027-05-04 civile'], $this->periods($eFinancialYearSecond, $cFinancialYear, TRUE), '2026, gouvernée par 2025 - 2026');

		$period2025 = VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYearFirst, $cFinancialYear)['2025-01-01|2025-12-31'];
		$this->assertEquals([1, 2], $period2025['cFinancialYearCrossed']->getColumn('id'), '2025 traverse les deux exercices, que la carte nomme');

	}

	/**
	 * B, option prise sur 2025 - 2026 : intercalaire de janvier à septembre 2025, puis la période de
	 * l'exercice.
	 */
	public function testExampleBWithOption(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2024-10-01', '2025-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$eFinancialYearSecond = $this->financialYear(2, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, TRUE);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearSecond);

		$this->assertEquals(['2024-10-01>2024-12-31 2025-05-05 civile', '2025-01-01>2025-09-30 2026-02-05 before'], $this->periods($eFinancialYearFirst, $cFinancialYear, TRUE), 'le reste de 2025 avant l\'option est intercalaire, dû le 5 du 5e mois qui le suit');
		$this->assertEquals(['2025-10-01>2026-09-30 2027-02-05 exercice'], $this->periods($eFinancialYearSecond, $cFinancialYear, TRUE), 'la période de l\'exercice sous option');

	}

	/**
	 * C, renonciation sur 2026 - 2027 : la période de l'exercice sous option, l'intercalaire d'octobre à
	 * décembre 2026, puis 2027 sur l'année civile.
	 */
	public function testExampleCWithRenunciation(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, TRUE);
		$eFinancialYearSecond = $this->financialYear(2, '2026-10-01', '2027-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearSecond);

		$this->assertEquals(['2025-10-01>2026-09-30 2027-02-05 exercice'], $this->periods($eFinancialYearFirst, $cFinancialYear, TRUE), 'la période de l\'exercice sous option');
		$this->assertEquals(['2026-10-01>2026-12-31 2027-05-05 after', '2027-01-01>2027-12-31 2028-05-03 civile'], $this->periods($eFinancialYearSecond, $cFinancialYear, TRUE), 'l\'intercalaire après l\'option, puis 2027');

	}

	/**
	 * Un trimestriel clos le 30 septembre gouverne son année : octobre à décembre est un trimestre, en CA3,
	 * sur l'exercice annuel qui suit, dont il contient le premier jour. Ni annuelle partielle, ni trou.
	 */
	public function testAQuarterlyYearGovernsItsLastQuarter(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::QUARTERLY);
		$eFinancialYearSecond = $this->financialYear(2, '2026-10-01', '2027-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearSecond);

		$this->assertEquals(['2025-10-01>2025-12-31', '2026-01-01>2026-03-31', '2026-04-01>2026-06-30', '2026-07-01>2026-09-30'], $this->periods($eFinancialYearFirst, $cFinancialYear), 'les trimestres de l\'exercice trimestriel');
		$this->assertEquals(['2026-10-01>2026-12-31', '2027-01-01>2027-12-31'], $this->periods($eFinancialYearSecond, $cFinancialYear), 'le dernier trimestre de 2026, puis 2027 sur l\'année civile');

	}

	/**
	 * Un exercice court sans 1er janvier, après un autre exercice, ne gouverne aucune année : il n'a pas de
	 * période propre, la période de l'exercice précédent le couvre, et la date d'option ne s'y pose pas.
	 */
	public function testAShortYearWithoutJanuaryGovernsNothing(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2025-02-01', '2026-01-31', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$eFinancialYearSecond = $this->financialYear(2, '2026-02-01', '2026-11-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$eFinancialYearThird = $this->financialYear(3, '2026-12-01', '2027-11-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearSecond, $eFinancialYearThird);

		$this->assertEquals(['2025-02-01>2025-12-31', '2026-01-01>2026-12-31'], $this->periods($eFinancialYearFirst, $cFinancialYear), '2026 se range sous l\'exercice qui contient son 1er janvier');
		$this->assertEquals([], $this->periods($eFinancialYearSecond, $cFinancialYear), 'l\'exercice court n\'a pas de période propre');
		$this->assertEquals([], VatLib::getVatOptionDateWindows($cFinancialYear, $eFinancialYearSecond), 'et aucune date d\'option ne s\'y pose');
		$this->assertEquals([2027 => ['2027-01-01', '2027-05-04']], VatLib::getVatOptionDateWindows($cFinancialYear, $eFinancialYearThird), 'le suivant porte celle de 2027');
		$this->assertEquals([2025 => ['2025-02-01', '2025-05-04'], 2026 => ['2026-01-01', '2026-01-31']], VatLib::getVatOptionDateWindows($cFinancialYear, $eFinancialYearFirst), 'le premier porte l\'année où il s\'ouvre, bornée à l\'ouverture, et 2026 jusqu\'à sa clôture');

	}

	/**
	 * Un premier exercice ouvert en cours d'année au mensuel : l'année de son ouverture commence après le
	 * 4 mai, aucune date d'option ne s'y pose ; la récapitulative de 2026 va du 1er janvier à la fin du mois
	 * de l'option, jamais avant l'ouverture. Cas de trois structures en dev.
	 */
	public function testTheRecapOfAFirstShiftedYearNeverInverts(): void {

		$eFinancialYear = $this->financialYear(1, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::MONTHLY);
		$eFinancialYear['vatOptionDate'] = '2026-02-10';
		$cFinancialYear = $this->collection($eFinancialYear);

		$this->assertEquals([2026 => ['2026-01-01', '2026-05-04']], VatLib::getVatOptionDateWindows($cFinancialYear, $eFinancialYear), 'seule 2026 porte une date d\'option');

		$periods = $this->periods($eFinancialYear, $cFinancialYear);

		$this->assertEquals(['2025-10-01>2025-10-31', '2025-11-01>2025-11-30', '2025-12-01>2025-12-31', '2026-01-01>2026-02-28', '2026-03-01>2026-03-31'], array_slice($periods, 0, 5), 'mois de 2025, puis la récapitulative de janvier à février 2026, puis les mois');

		foreach($periods as $period) {
			[$from, $to] = explode('>', $period);
			$this->assertTrue($from <= $to, 'aucune période inversée : '.$period);
		}

	}

	/**
	 * Une déclaration ouverte depuis l'historique garde la période que la règle lui donne, et donc la
	 * fréquence de l'exercice qui la gouverne : le 4e trimestre 2030 d'un exercice trimestriel reste un
	 * trimestre quand l'exercice suivant est annuel. Première déclaration échue en 2031, sans CA3 de mars ni
	 * annuelle échue cette année-là, c'est lui qui porte l'ADAR 2031 (AdarLib::getTaxYears()).
	 */
	public function testADeclarationFromHistoryKeepsItsGoverningYear(): void {

		$financialYears = $this->insertFinancialYears([
			['2030-01-01', '2030-12-31', \financialYear\FinancialYear::QUARTERLY, NULL],
			['2031-01-01', '2031-12-31', \financialYear\FinancialYear::ANNUALLY, NULL],
		]);

		// Rattachée par erreur à l'exercice suivant, comme dans un cas réel : c'est la période qui fait foi
		$this->insertDeclaration($financialYears[1], '2030-10-01', '2030-12-31', '2031-01-21', Declaration::CA3, Declaration::DECLARED);

		$eDeclaration = Declaration::model()->select(Declaration::getSelection())->whereFrom('2030-10-01')->whereTo('2030-12-31')->get();

		$period = VatLib::getPeriodForDeclaration($this->eStructure, $eDeclaration);
		$eFinancialYearCerfa = VatLib::getFinancialYearForCerfa($period);

		$this->assertEquals(\financialYear\FinancialYear::QUARTERLY, $eFinancialYearCerfa['vatFrequency'], 'la période se lit sur l\'exercice trimestriel qui la gouverne');
		$this->assertEquals('2031-01-21', $period['limit'], 'avec la date limite enregistrée');
		$this->assertEquals(2031, AdarLib::getTaxYear($period, VatLib::getAllPeriodForStructure($this->eStructure)), 'le 4e trimestre porte l\'ADAR 2031, faute de CA3 de mars et d\'annuelle échue en 2031');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * L'onglet général d'une déclaration déposée, ouverte par sa période : l'écran remplace son exercice par celui de
	 * la déclaration, que les disques lisent ensuite. Sans les valeurs que la préparation pose, la roue crantée qui les
	 * précédait levait et la page rendait une erreur 500 (défaut du lot 2, trouvé au lot 5).
	 *
	 * Deux contrôles : l'onglet rend ses disques sur l'exercice de la déclaration une fois préparé, le régime gelé par le
	 * dépôt sans son disque et les paramètres de la structure toujours atteignables, et la route prépare l'exercice
	 * qu'elle a retenu en dernier, juste avant sa vue, quel que soit le chemin qui l'a réaffecté.
	 */
	public function testTheGeneralTabOfAFiledDeclarationRendersItsDiscs(): void {

		[$eFinancialYear] = $this->insertFinancialYears([
			['2096-01-01', '2096-12-31', \financialYear\FinancialYear::ANNUALLY, NULL],
		]);

		$this->insertDeclaration($eFinancialYear, '2096-01-01', '2096-12-31', '2097-05-05', Declaration::CA12A, Declaration::DECLARED);

		// Chargée comme la page la charge, avec son exercice, puis préparée comme la page la prépare avant sa vue
		$eDeclaration = Declaration::model()->select(Declaration::getSelection())->whereFrom('2096-01-01')->whereTo('2096-12-31')->get();
		$eDeclaration['cDeclarationHistory'] = new \Collection();
		$eDeclaration['eDeclarationHistoryLast'] = new DeclarationHistory();
		$eDeclaration['eDeclarationHistoryDeclare'] = new DeclarationHistory();

		$period = VatLib::getPeriodForDeclaration($this->eStructure, $eDeclaration);

		$eFinancialYearScreen = \financialYear\FinancialYearLib::prepareForVatSettings($this->eStructure, $period['financialYear']);
		$eFinancialYearScreen['vatOnDebits'] = FALSE;

		try {
			$html = new VatUi()->getGeneralTab($this->eStructure, $this->eStructure, $eFinancialYearScreen, VatLib::getFinancialYearForCerfa($period), $period, Declaration::CA12A, $eDeclaration, ['2096-01-01' => \structure\Configuration::CASH]);
			$error = NULL;
		} catch(\Exception $exception) {
			$html = '';
			$error = $exception->getMessage();
		}

		$this->assertEquals(NULL, $error, 'l\'onglet général d\'une déclaration déposée ouverte par sa période se rend');
		$this->assertTrue($eFinancialYearScreen['hasDeclared'], 'prémisse : la déclaration déposée gèle le régime de son exercice');
		$this->assertFalse(str_contains($html, '/financialYear/:updateVat'), 'le régime gelé n\'a pas de disque');
		$this->assertTrue(str_contains($html, '/structure/configuration:updateVat?id='.$this->eStructure['id'].'"'), 'les paramètres de TVA de la structure restent atteignables par leur disque');

		// La route `/declaration-de-tva` prépare l'exercice qui atteint son unique vue : l'appel est une ligne de
		// code, pas un commentaire, et rien ne réaffecte l'exercice entre lui et la vue. Une ligne sans rapport
		// posée entre les deux ne change rien au rendu, le test la tolère.
		$source = file_get_contents(__DIR__.'/../page/vat.p.php');
		$route = mb_substr($source, mb_strpos($source, "->get('/declaration-de-tva'"));
		$route = mb_substr($route, 0, mb_strpos($route, 'throw new ViewAction($data);'));

		$lines = array_values(array_filter(
			array_map(trim(...), explode("\n", $route)),
			fn(string $line) => ($line !== '' and preg_match('/^(\/\/|\/\*|\*|#)/', $line) === 0)
		));

		$prepared = array_keys($lines, '\\financialYear\\FinancialYearLib::prepareForVatSettings($data->eStructure, $data->eFinancialYear);', TRUE);
		$reassigned = ($prepared === [])
			? []
			: preg_grep('/\$data->eFinancialYear\s*=[^=]/', array_slice($lines, end($prepared) + 1));

		$this->assertTrue(
			($prepared !== [] and $reassigned === []),
			'l\'onglet formulaire d\'une déclaration déposée ouverte par sa période : la route prépare l\'exercice retenu juste avant sa vue'
		);

	}

	/**
	 * L'ADAR d'une année est portée par une seule déclaration (BOI-TCA-CAEA § 110), sans trou quand la fréquence
	 * change ou qu'une option découpe l'année : la CA3 qui couvre mars, sinon l'annuelle échue dans l'année (la
	 * CA12A de N - 1 porte N, une CA12AE l'année où elle se dépose), sinon la première déclaration échue dans
	 * l'année (AdarLib::getTaxYears()).
	 */
	public function testTheAdarFallsOncePerYearAcrossFrequencies(): void {

		$annually = \financialYear\FinancialYear::ANNUALLY;
		$quarterly = \financialYear\FinancialYear::QUARTERLY;
		$monthly = \financialYear\FinancialYear::MONTHLY;

		$scenarios = [
			'annuel sur l\'année civile : la CA12A de N - 1 porte N' => [
				[$this->financialYear(1, '2024-01-01', '2024-12-31', $annually), $this->financialYear(2, '2025-01-01', '2025-12-31', $annually), $this->financialYear(3, '2026-01-01', '2026-12-31', $annually)],
				['2024-01-01|2024-12-31' => 2025, '2025-01-01|2025-12-31' => 2026, '2026-01-01|2026-12-31' => 2027],
			],
			'annuel puis trimestriel : le premier trimestre porte N, pas la CA12A de N - 1' => [
				[$this->financialYear(1, '2024-01-01', '2024-12-31', $annually), $this->financialYear(2, '2025-01-01', '2025-12-31', $annually), $this->financialYear(3, '2026-01-01', '2026-12-31', $quarterly)],
				['2024-01-01|2024-12-31' => 2025, '2026-01-01|2026-03-31' => 2026],
			],
			'trimestriel puis annuel : le dernier trimestre de N - 1 porte N' => [
				[$this->financialYear(1, '2024-01-01', '2024-12-31', $quarterly), $this->financialYear(2, '2025-01-01', '2025-12-31', $quarterly), $this->financialYear(3, '2026-01-01', '2026-12-31', $annually)],
				['2024-01-01|2024-03-31' => 2024, '2025-01-01|2025-03-31' => 2025, '2025-10-01|2025-12-31' => 2026, '2026-01-01|2026-12-31' => 2027],
			],
			'mensuel puis annuel sur l\'année civile' => [
				[$this->financialYear(1, '2024-02-01', '2025-01-31', $monthly), $this->financialYear(2, '2025-02-01', '2026-01-31', $annually, FALSE)],
				['2024-03-01|2024-03-31' => 2024, '2025-03-01|2025-03-31' => 2025, '2025-12-01|2025-12-31' => 2026, '2026-01-01|2026-12-31' => 2027],
			],
			'sur l\'exercice : la CA12AE porte l\'année où elle se dépose' => [
				[$this->financialYear(1, '2023-10-01', '2024-09-30', $annually, TRUE), $this->financialYear(2, '2024-10-01', '2025-09-30', $annually, TRUE), $this->financialYear(3, '2025-10-01', '2026-09-30', $annually, TRUE)],
				['2023-10-01|2024-09-30' => 2025, '2024-10-01|2025-09-30' => 2026, '2025-10-01|2026-09-30' => 2027],
			],
			'option prise, intercalaire avant' => [
				[$this->financialYear(1, '2024-10-01', '2025-09-30', $annually, FALSE), $this->financialYear(2, '2025-10-01', '2026-09-30', $annually, TRUE)],
				['2024-10-01|2024-12-31' => 2025, '2025-01-01|2025-09-30' => 2026, '2025-10-01|2026-09-30' => 2027],
			],
			'renonciation puis annuel civil : la première annuelle échue, pas l\'intercalaire' => [
				[$this->financialYear(1, '2024-10-01', '2025-09-30', $annually, TRUE), $this->financialYear(2, '2025-10-01', '2026-09-30', $annually, FALSE), $this->financialYear(3, '2026-10-01', '2027-09-30', $annually, FALSE)],
				['2024-10-01|2025-09-30' => 2026, '2026-01-01|2026-12-31' => 2027, '2027-01-01|2027-12-31' => 2028],
			],
			'renonciation puis trimestriel' => [
				[$this->financialYear(1, '2025-10-01', '2026-09-30', $annually, TRUE), $this->financialYear(2, '2026-10-01', '2027-09-30', $quarterly)],
				['2027-01-01|2027-03-31' => 2027],
			],
		];

		foreach($scenarios as $label => [$financialYears, $taxYearsExpected]) {

			$taxYears = AdarLib::getTaxYears(VatLib::getAllPeriodForStructure($this->eStructure, $this->collection(...$financialYears)));
			ksort($taxYears);

			$this->assertEquals($taxYearsExpected, $taxYears, $label);

		}

	}

	/**
	 * L'assiette de l'ADAR : le dernier exercice clos avant le 1er janvier de l'année au titre de laquelle la
	 * taxe est due. Deux années ont deux exercices différents dès qu'un exercice se clôt entre elles, même
	 * décalé ; seul un exercice long les rassemble.
	 */
	public function testTheAdarBaseIsTheLastYearClosedBeforeTheTaxYear(): void {

		$ids = [];

		foreach([['2030-02-01', '2031-01-31'], ['2031-02-01', '2032-01-31'], ['2032-02-01', '2034-01-31']] as [$startDate, $endDate]) {
			$ids[$startDate] = $this->insertFinancialYear($startDate, $endDate, \financialYear\FinancialYear::ANNUALLY)['id'];
		}

		$eFinancialYearDefault = new \financialYear\FinancialYear(['id' => 0]);

		$this->assertEquals($ids['2030-02-01'], AdarLib::getTaxableFinancialYear(2032, $eFinancialYearDefault)['id'], '2032 : l\'exercice clos le 31/01/2031');
		$this->assertEquals($ids['2031-02-01'], AdarLib::getTaxableFinancialYear(2033, $eFinancialYearDefault)['id'], '2033 : l\'exercice clos le 31/01/2032, un autre que pour 2032');
		$this->assertEquals($ids['2031-02-01'], AdarLib::getTaxableFinancialYear(2034, $eFinancialYearDefault)['id'], '2034 : l\'exercice long ne se clôt qu\'en 2034, 2033 et 2034 partagent leur assiette (limite nommée)');

	}

	/**
	 * Une année coupée en deux morceaux par un exercice sous option : la récapitulative du mensuel n'appartient
	 * qu'au morceau qui contient la date d'option, et aucune période ne s'inverse sur l'autre.
	 */
	public function testTheRecapStaysInTheRangeOfItsOptionDate(): void {

		$eFinancialYearMonthly = $this->financialYear(1, '2025-01-01', '2025-03-31', \financialYear\FinancialYear::MONTHLY);
		$eFinancialYearMonthly['vatOptionDate'] = '2025-01-15';
		$eFinancialYearOption = $this->financialYear(2, '2025-04-01', '2025-09-30', \financialYear\FinancialYear::ANNUALLY, TRUE);
		$eFinancialYearAnnual = $this->financialYear(3, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$cFinancialYear = $this->collection($eFinancialYearMonthly, $eFinancialYearOption, $eFinancialYearAnnual);

		$this->assertEquals(['2025-01-01>2025-01-31', '2025-02-01>2025-02-28', '2025-03-01>2025-03-31'], $this->periods($eFinancialYearMonthly, $cFinancialYear), 'la récapitulative de janvier, puis février et mars');
		$this->assertEquals(['2025-10-01>2025-10-31', '2025-11-01>2025-11-30', '2025-12-01>2025-12-31', '2026-01-01>2026-12-31'], $this->periods($eFinancialYearAnnual, $cFinancialYear), 'après l\'option, octobre à décembre en mois, sans récapitulative, puis 2026 sur l\'année civile');

		foreach([$eFinancialYearMonthly, $eFinancialYearOption, $eFinancialYearAnnual] as $eFinancialYear) {
			foreach($this->periods($eFinancialYear, $cFinancialYear) as $period) {
				[$from, $to] = explode('>', $period);
				$this->assertTrue($from <= $to, 'aucune période inversée : '.$period);
			}
		}

	}

	/**
	 * Une période rangée sous un exercice qu'elle ne gouverne pas prend le formulaire de celui qui la gouverne :
	 * le trimestre d'octobre à décembre après un trimestriel reste en CA3 sous l'exercice annuel qui suit, et
	 * l'intercalaire après une option reste en CA12A sous l'exercice trimestriel qui suit.
	 */
	public function testABorrowedPeriodKeepsTheFormOfItsGoverningYear(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::QUARTERLY);
		$eFinancialYearSecond = $this->financialYear(2, '2026-10-01', '2027-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);

		$period = VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYearSecond, $this->collection($eFinancialYearFirst, $eFinancialYearSecond))['2026-10-01|2026-12-31'];

		$this->assertEquals(2, $period['financialYear']['id'], 'le trimestre se range sous l\'exercice annuel');
		$this->assertEquals(Declaration::CA3, DeclarationLib::getCerfa(VatLib::getFinancialYearForCerfa($period)), 'et se déclare en CA3');

		$eFinancialYearFirst = $this->financialYear(1, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, TRUE);
		$eFinancialYearSecond = $this->financialYear(2, '2026-10-01', '2027-09-30', \financialYear\FinancialYear::QUARTERLY);

		$period = VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYearSecond, $this->collection($eFinancialYearFirst, $eFinancialYearSecond))['2026-10-01|2026-12-31'];

		$this->assertEquals('after', $period['intercalaire'], 'l\'intercalaire se range sous l\'exercice trimestriel');
		$this->assertEquals(Declaration::CA12A, DeclarationLib::getCerfa(VatLib::getFinancialYearForCerfa($period)), 'et se déclare en CA12A');

	}

	/**
	 * Une option qui borde une année au 31 décembre ou au 1er janvier ne la coupe pas : l'année voisine reste
	 * une annuelle civile, pas une intercalaire.
	 */
	public function testAnOptionOnAYearBorderCutsNothing(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2023-07-01', '2024-12-31', \financialYear\FinancialYear::ANNUALLY, TRUE);
		$eFinancialYearSecond = $this->financialYear(2, '2025-01-01', '2025-12-31', \financialYear\FinancialYear::ANNUALLY);

		$this->assertEquals(['2025-01-01>2025-12-31 2026-05-05 civile'], $this->periods($eFinancialYearSecond, $this->collection($eFinancialYearFirst, $eFinancialYearSecond), TRUE), 'après une option close au 31/12');

		$eFinancialYearThird = $this->financialYear(3, '2026-01-01', '2027-06-30', \financialYear\FinancialYear::ANNUALLY, TRUE);

		$this->assertEquals(['2025-01-01>2025-12-31 2026-05-05 civile'], $this->periods($eFinancialYearSecond, $this->collection($eFinancialYearSecond, $eFinancialYearThird), TRUE), 'avant une option ouverte au 1er janvier');

	}

	// ------------------------------------------------------------------------------------------
	// Les fuites de premier affichage
	// ------------------------------------------------------------------------------------------

	/**
	 * Montage exécuté le 13/09 : un exercice décalé dont l'option n'est pas confirmée ne gouverne rien.
	 * Aucune période ne lui est servie, ni à l'exercice qui suit pour l'année qu'il gouverne, et donc aucune
	 * date limite du 3517-S.
	 */
	public function testAnUnconfirmedYearServesNoPeriod(): void {

		$eFinancialYearFirst = $this->financialYear(1, '2027-02-01', '2028-01-31', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYearSecond = $this->financialYear(2, '2028-02-01', '2029-01-31', \financialYear\FinancialYear::QUARTERLY);
		$cFinancialYear = $this->collection($eFinancialYearFirst, $eFinancialYearSecond);

		$this->assertFalse($eFinancialYearFirst->hasVatSettings(), 'prémisse : l\'option manque, les réglages ne sont pas complets');
		$this->assertEquals([], $this->periods($eFinancialYearFirst, $cFinancialYear), 'aucune période pour l\'exercice non confirmé');
		$this->assertEquals(['2029-01-01>2029-03-31'], $this->periods($eFinancialYearSecond, $cFinancialYear), 'l\'exercice suivant ne reçoit rien de 2028, que le non confirmé gouverne');

		// Le contrôle sait trouver : confirmée, l'option rend les périodes
		$eFinancialYearFirst['vatOptionFinancialYear'] = FALSE;

		$this->assertEquals(['2027-02-01>2027-12-31 2028-05-03 civile', '2028-01-01>2028-12-31 2029-05-03 civile'], $this->periods($eFinancialYearFirst, $cFinancialYear, TRUE), 'confirmée sur l\'année civile, les périodes reviennent, avec la date limite du 3517-AGR');

	}

	/**
	 * Un exercice clos resté sans réponse vaut l'année civile, défaut légal (§ 30) : il ne se confirme plus.
	 */
	public function testAClosedYearWithoutAnswerFollowsTheCivilYear(): void {

		$eFinancialYearClosed = $this->financialYear(1, '2024-10-01', '2025-09-30', \financialYear\FinancialYear::ANNUALLY, NULL, status: \financialYear\FinancialYear::CLOSE);
		$cFinancialYear = $this->collection($eFinancialYearClosed);

		$this->assertTrue($eFinancialYearClosed->hasVatSettings(), 'clos et NULL : réglages complets');
		$this->assertFalse($eFinancialYearClosed->getVatOptionFinancialYear(), 'lu comme FALSE');
		$this->assertEquals(['2024-10-01>2024-12-31', '2025-01-01>2025-12-31'], $this->periods($eFinancialYearClosed, $cFinancialYear), 'ses périodes sont civiles');

		$eFinancialYearOpen = $this->financialYear(2, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, NULL);
		$this->assertEquals(NULL, $eFinancialYearOpen->getVatOptionFinancialYear(), 'ouvert et NULL : non confirmé');

	}

	// ------------------------------------------------------------------------------------------
	// Les réglages qui découperaient un dépôt
	// ------------------------------------------------------------------------------------------

	/**
	 * Une déclaration trimestrielle déposée d'octobre à décembre 2025 sur un exercice décalé : l'année civile
	 * la garde entière, l'option la découperait.
	 */
	public function testCoveredJudgesTheCoupleFrequencyAndOption(): void {

		$eFinancialYear = $this->financialYear(1, '2025-10-01', '2026-09-30', NULL);
		$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::MICRO_BA;

		$cDeclaration = new \Collection([new Declaration(['from' => '2025-10-01', 'to' => '2025-12-31'])]);

		$settings = VatLib::getVatSettingsUncut($this->eStructure, $eFinancialYear, $this->collection($eFinancialYear), $cDeclaration);

		$this->assertEquals([\financialYear\FinancialYear::MONTHLY, \financialYear\FinancialYear::QUARTERLY, \financialYear\FinancialYear::ANNUALLY], $settings['frequencies'], 'toutes les fréquences restent possibles');
		$this->assertEquals([FALSE], $settings['options'], 'seule l\'année civile ne découpe pas le dépôt');

		$settings = VatLib::getVatSettingsUncut($this->eStructure, $eFinancialYear, $this->collection($eFinancialYear), new \Collection());
		$this->assertEquals([FALSE, TRUE], $settings['options'], 'le contrôle sait laisser passer : sans dépôt, les deux options');

	}

	// ------------------------------------------------------------------------------------------
	// Le dépôt
	// ------------------------------------------------------------------------------------------

	/**
	 * Une année civile qui traverse deux exercices ouverts les valide tous les deux, chacun jusqu'à la fin de
	 * la période ou sa clôture si elle vient avant.
	 */
	public function testADeclarationLocksEveryOpenYearItCrosses(): void {

		[$eFinancialYearFirst, $eFinancialYearSecond] = $this->insertFinancialYears([
			['2030-07-01', '2031-06-30', \financialYear\FinancialYear::ANNUALLY, NULL],
			['2031-07-01', '2032-06-30', \financialYear\FinancialYear::ANNUALLY, NULL],
		]);

		$this->insertDeclaration($eFinancialYearFirst, '2031-01-01', '2031-12-31', '2032-05-05', Declaration::CA12A, Declaration::DRAFT);

		$eDeclaration = Declaration::model()->select(Declaration::getSelection())->whereFrom('2031-01-01')->whereTo('2031-12-31')->get();

		$logs = \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK)->count();

		DeclarationLib::declare($eDeclaration);

		$cLog = \securing\Log::model()
			->select(['data'])
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK)
			->sort(['id' => SORT_DESC])
			->getCollection(0, 2);

		$locks = [];

		foreach($cLog as $eLog) {
			$locks[] = $eLog['data']['financialYear']['id'].'>'.$eLog['data']['to'];
		}

		sort($locks);

		$this->assertEquals($logs + 2, \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK)->count(), 'deux exercices validés');
		$this->assertEquals([$eFinancialYearFirst['id'].'>2031-06-30', $eFinancialYearSecond['id'].'>2031-12-31'], $locks, 'le premier jusqu\'à sa clôture, le second jusqu\'à la fin de la période');
		$this->assertEquals(Declaration::DECLARED, Declaration::model()->select(['status'])->whereId($eDeclaration['id'])->get()['status'], 'la déclaration est déposée');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}


	// ------------------------------------------------------------------------------------------
	// Les périodes reprises et leur carte (passe groupée après la recette d'un cas réel)
	// ------------------------------------------------------------------------------------------

	/**
	 * Des exercices en base, construits en toutes lettres et posés sur des années que la structure hôte
	 * n'occupe pas : `getAllPeriodForDeclaration()` lit les exercices de la base, et deux exercices qui se
	 * chevaucheraient ne rendraient pas les périodes que le cas décrit.
	 *
	 * @param array $financialYears [startDate, endDate, vatFrequency, vatOptionFinancialYear]
	 * @return \financialYear\FinancialYear[]
	 */
	private function insertFinancialYears(array $financialYears): array {

		$ids = [];

		foreach($financialYears as [$startDate, $endDate, $vatFrequency, $vatOptionFinancialYear]) {
			$ids[] = $this->insertFinancialYear($startDate, $endDate, $vatFrequency, $vatOptionFinancialYear)['id'];
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return array_map(fn(int $id) => \financialYear\FinancialYear::model()->select(\financialYear\FinancialYear::getSelection())->whereId($id)->get(), $ids);

	}

	/**
	 * Un exercice en base, aux propriétés du décor et non à celles de la structure hôte, dont l'exercice le
	 * plus récent servait jusqu'ici de gabarit : son régime, sa fréquence et sa catégorie juridique
	 * gouvernent les périodes que ce fichier mesure.
	 *
	 * `accountingType` n'est pas dans le décor en mémoire, où rien ne le lit, mais la colonne n'accepte pas
	 * NULL.
	 */
	private function insertFinancialYear(string $startDate, string $endDate, ?string $vatFrequency, ?bool $vatOptionFinancialYear = NULL, string $status = \financialYear\FinancialYear::OPEN): \financialYear\FinancialYear {

		$eFinancialYear = $this->financialYear(0, $startDate, $endDate, $vatFrequency, $vatOptionFinancialYear, status: $status);

		unset($eFinancialYear['id']);
		$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

		// Hors build() et hors Lib : le cas veut l'exercice tel que le décor en mémoire le décrit, sans le contrôle de
		// chevauchement de `build()` ni ce que `FinancialYearLib::create()` y ajoute (fonctionnalité de la structure,
		// plan comptable). La transaction de la méthode l'emporte.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		return $eFinancialYear;

	}

	/**
	 * Deux exercices décalés au 1er mars sur l'année civile, comme ceux d'un cas réel.
	 *
	 * @return \financialYear\FinancialYear[]
	 */
	private function insertShiftedFinancialYears(): array {

		return $this->insertFinancialYears([
			['2021-03-01', '2022-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE],
			['2022-03-01', '2023-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE],
		]);

	}

	/**
	 * Le cas réel des exercices décalés, sur l'année civile : l'exercice ouvert au 1er mars reprend les deux périodes
	 * de l'exercice précédent dont l'échéance tombe après son ouverture, mars à décembre et l'année entière qui
	 * suit, et pas seulement la dernière.
	 */
	public function testAPeriodDueDuringTheFinancialYearIsOffered(): void {

		[$eFinancialYearBefore, $eFinancialYear] = $this->insertShiftedFinancialYears();

		$this->assertTrue($eFinancialYearBefore->notEmpty() and $eFinancialYear->notEmpty(), 'prémisse : les deux exercices sont en base');

		$periods = VatLib::getAllPeriodForDeclaration($this->eStructure, $eFinancialYear);

		$this->assertEquals(['2021-03-01|2021-12-31', '2022-01-01|2022-12-31', '2023-01-01|2023-12-31'], array_keys($periods), 'mars à décembre 2021 (échéance au 03/05/2022) et 2022 remontent sur l\'exercice ouvert le 01/03/2022, avec 2023 qu\'il gouverne');
		$this->assertEquals(['2022-05-03', '2023-05-03', '2024-05-03'], array_column($periods, 'limit'), 'prémisse : les échéances de l\'année civile');
		$this->assertEquals([$eFinancialYearBefore['id'], $eFinancialYearBefore['id'], $eFinancialYear['id']], array_map(fn(array $period) => $period['financialYear']['id'], array_values($periods)), 'chaque période garde son exercice de rattachement');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le deck de la période en cours annonce son échéance sans attendre qu'une déclaration existe ; une
	 * déclaration déposée ne la porte plus.
	 */
	public function testTheCurrentPeriodShowsItsDeadlineWithoutDeclaration(): void {

		[$eFinancialYearBefore, $eFinancialYear] = $this->insertShiftedFinancialYears();

		$periods = VatLib::getAllPeriodForDeclaration($this->eStructure, $eFinancialYear);

		$html = new VatUi()->list($this->eStructure, $periods, new \Collection());

		$this->assertTrue(str_contains($html, \util\DateUi::numeric('2024-05-03')), 'sans déclaration, la date limite calculée paraît');

		$this->insertDeclaration($eFinancialYear, '2023-01-01', '2023-12-31', '2024-05-03', Declaration::CA12A, Declaration::DECLARED);
		// Hors Lib : `declaredAt` n'est posé que par `DeclarationLib::update()` au statut déposé, que `insertDeclaration()` contourne déjà.
		Declaration::model()->whereFrom('2023-01-01')->update(['declaredAt' => new \Sql('NOW()')]);

		$html = new VatUi()->list($this->eStructure, $periods, DeclarationLib::getAll(array_column($periods, 'from')));

		$this->assertFalse(str_contains($html, \util\DateUi::numeric('2024-05-03')), 'déposée, la période ne porte plus de date limite');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * L'apparence de la date limite suit le jour : elle change une fois l'échéance passée.
	 */
	public function testTheDeadlineChangesOnlyOnceItHasPassed(): void {

		$eFinancialYear = $this->financialYear(1, '2029-01-01', '2029-12-31', \financialYear\FinancialYear::ANNUALLY);

		$period = [
			'from' => '2029-01-01',
			'to' => '2029-12-31',
			'limit' => '2030-05-05',
			'financialYear' => $eFinancialYear,
			'eFinancialYearGoverning' => $eFinancialYear,
			'isVatFinancialYear' => FALSE,
			'intercalaire' => NULL,
			'eFinancialYearOption' => new \financialYear\FinancialYear(),
			'cFinancialYearCrossed' => $this->collection($eFinancialYear),
			'isBeyondLastFinancialYear' => FALSE,
		];

		$this->setClock('2030-05-04 10:00:00');
		$htmlBefore = new VatUi()->list($this->eStructure, [$period['from'].'|'.$period['to'] => $period], new \Collection());

		$this->setClock('2030-05-06 10:00:00');
		$htmlAfter = new VatUi()->list($this->eStructure, [$period['from'].'|'.$period['to'] => $period], new \Collection());

		$this->assertDiffer($htmlBefore, $htmlAfter, 'la même date limite se rend autrement une fois l\'échéance passée');

	}

	/**
	 * Une période qui dépasse la clôture du dernier exercice existant nomme aussi le suivant, qu'il soit créé
	 * ou non : les exercices se lisent sur les dates (cas réel : « 2026 - 2027 et le suivant »).
	 */
	public function testAPeriodBeyondTheLastFinancialYearNamesTheNextOne(): void {

		$eFinancialYear = $this->financialYear(1, '2096-03-01', '2097-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE);

		$periods = VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear, $this->collection($eFinancialYear));

		$this->assertEquals(['2096-03-01|2096-12-31' => FALSE, '2097-01-01|2097-12-31' => TRUE], array_map(fn(array $period) => $period['isBeyondLastFinancialYear'], $periods), '2097 dépasse la clôture du 28/02/2097, 2096 non');

	}

	/**
	 * La fiche de l'onglet Général nomme le formulaire de la période, comme l'onglet : CA12AE sur l'exercice.
	 */
	public function testTheTimelineNamesTheFormOfThePeriod(): void {

		$eFinancialYear = $this->financialYear(1, '2096-03-01', '2097-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE);

		// L'exigibilité sur l'exercice, que la page pose avant l'onglet (vat.p.php)
		$eFinancialYear['vatOnDebits'] = FALSE;

		// Ce que les disques et la fiche lisent de l'exercice : assujetti, sans déclaration déposée qui gèlerait son régime ni
		// brouillon que son changement supprimerait
		$eFinancialYear['hasVat'] = TRUE;
		$eFinancialYear['hasDeclared'] = FALSE;
		$eFinancialYear['cDeclarationDraft'] = new \Collection();

		// Les clés d'une période, telles que `VatLib::getPeriod()` les pose toutes : l'exercice sous option
		// fait lire `intercalaire` à la description du régime, que la fiche rend dans sa rangée du régime de TVA.
		$vatParameters = [
			'from' => '2096-03-01',
			'to' => '2097-02-28',
			'limit' => '2097-07-05',
			'financialYear' => $eFinancialYear,
			'isVatFinancialYear' => TRUE,
			'intercalaire' => NULL,
		];

		$htmlFinancialYear = new VatUi()->getGeneralTab($this->eStructure, $this->eStructure, $eFinancialYear, $eFinancialYear, $vatParameters, Declaration::CA12A, new Declaration(), ['2096-03-01' => \structure\Configuration::CASH]);

		$vatParameters['isVatFinancialYear'] = FALSE;

		$htmlCivilYear = new VatUi()->getGeneralTab($this->eStructure, $this->eStructure, $eFinancialYear, $eFinancialYear, $vatParameters, Declaration::CA12A, new Declaration(), ['2096-03-01' => \structure\Configuration::CASH]);

		$this->assertDiffer($htmlFinancialYear, $htmlCivilYear, 'une période sur l\'exercice et une période sur l\'année civile ne nomment pas le même formulaire');

	}


	/**
	 * Un exercice court confirmé qui ne contient aucun 1er janvier ne gouverne aucune année et ne porte aucune
	 * période : la remontée continue derrière lui. La période 2011, rattachée à l'exercice ouvert en mars 2010 et
	 * due le 03/05/2012, se déclare pendant l'exercice ouvert le 01/11/2011.
	 */
	public function testTheLookBackCrossesAShortYearWithoutPeriod(): void {

		[, $eFinancialYearShort, $eFinancialYear] = $this->insertFinancialYears([
			['2010-03-01', '2011-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE],
			['2011-03-01', '2011-10-31', \financialYear\FinancialYear::ANNUALLY, FALSE],
			['2011-11-01', '2012-10-31', \financialYear\FinancialYear::ANNUALLY, FALSE],
		]);

		$this->assertTrue($eFinancialYearShort->hasVatSettings(), 'prémisse : l\'exercice court est confirmé sur l\'année civile');
		$this->assertEquals([], VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYearShort), 'prémisse : l\'exercice court ne porte aucune période');

		$periods = VatLib::getAllPeriodForDeclaration($this->eStructure, $eFinancialYear);

		$this->assertEquals(['2011-01-01|2011-12-31', '2012-01-01|2012-12-31'], array_keys($periods), '2011, due le 03/05/2012, remonte par-dessus l\'exercice court de mars à octobre 2011');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un exercice dont l'option n'est pas confirmée ne porte aucune période, et n'arrête rien : 2015, gouvernée
	 * par l'exercice d'avant et due le 03/05/2016, remonte jusqu'à l'exercice ouvert le 01/03/2016, et 2016, que
	 * gouverne l'exercice non confirmé, n'apparaît nulle part.
	 */
	public function testTheLookBackCrossesAnUnconfirmedYear(): void {

		[, $eFinancialYearUnconfirmed, $eFinancialYear] = $this->insertFinancialYears([
			['2014-03-01', '2015-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE],
			['2015-03-01', '2016-02-29', \financialYear\FinancialYear::ANNUALLY, NULL],
			['2016-03-01', '2017-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE],
		]);

		$this->assertFalse($eFinancialYearUnconfirmed->hasVatSettings(), 'prémisse : l\'exercice du milieu n\'est pas confirmé');

		$periods = VatLib::getAllPeriodForDeclaration($this->eStructure, $eFinancialYear);

		$this->assertEquals(['2015-01-01|2015-12-31', '2017-01-01|2017-12-31'], array_keys($periods), '2015 remonte par-dessus l\'exercice non confirmé, 2016 reste sans période');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Trois exercices antérieurs : le précédent apporte une période due, celui d'avant aucune, le plus ancien
	 * une. La remontée les lit tous.
	 */
	public function testTheLookBackReadsEveryPreviousYear(): void {

		[, , , $eFinancialYear] = $this->insertFinancialYears([
			['2018-01-01', '2018-12-31', \financialYear\FinancialYear::ANNUALLY, NULL],
			['2019-01-01', '2019-02-28', \financialYear\FinancialYear::MONTHLY, NULL],
			['2019-03-01', '2019-03-31', \financialYear\FinancialYear::MONTHLY, NULL],
			['2019-04-01', '2019-12-31', \financialYear\FinancialYear::MONTHLY, NULL],
		]);

		$periods = VatLib::getAllPeriodForDeclaration($this->eStructure, $eFinancialYear);
		$keys = array_keys($periods);

		$this->assertTrue(in_array('2019-04-01|2019-04-30', $keys, TRUE), 'prémisse : l\'exercice vu porte avril 2019');
		$this->assertTrue(in_array('2019-03-01|2019-03-31', $keys, TRUE), 'mars 2019, de l\'exercice précédent, due en avril');
		$this->assertFalse(in_array('2019-02-01|2019-02-28', $keys, TRUE), 'février 2019, due en mars, avant l\'ouverture');
		$this->assertTrue(in_array('2018-01-01|2018-12-31', $keys, TRUE), '2018, trois exercices plus tôt, due le 03/05/2019');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Sans déclaration, une carte seule d'une période passée ne porte pas de date limite : seule la période en
	 * cours l'annonce.
	 */
	public function testAPastPeriodCardShowsNoDeadline(): void {

		$eFinancialYear = $this->financialYear(1, date('Y-m-d', strtotime('-3 years')), date('Y-m-d', strtotime('-1 day')), \financialYear\FinancialYear::ANNUALLY);

		$periods = [];

		foreach([['-3 years', '-2 years'], ['-2 years + 1 day', '-1 year']] as [$from, $to]) {

			$period = [
				'from' => date('Y-m-d', strtotime($from)),
				'to' => date('Y-m-d', strtotime($to)),
				'limit' => date('Y-m-d', strtotime($to.' + 4 months')),
				'financialYear' => $eFinancialYear,
				'eFinancialYearGoverning' => $eFinancialYear,
				'isVatFinancialYear' => FALSE,
				'intercalaire' => NULL,
				'eFinancialYearOption' => new \financialYear\FinancialYear(),
				'cFinancialYearCrossed' => $this->collection($eFinancialYear),
				'isBeyondLastFinancialYear' => FALSE,
			];

			$periods[$period['from'].'|'.$period['to']] = $period;

		}

		$html = new VatUi()->list($this->eStructure, $periods, new \Collection());
		[$limitPast, $limitCurrent] = array_column($periods, 'limit');

		$this->assertFalse(str_contains($html, \util\DateUi::numeric($limitPast)), 'la période passée ne porte pas sa date limite');
		$this->assertTrue(str_contains($html, \util\DateUi::numeric($limitCurrent)), 'la période en cours porte la sienne');

	}

	/**
	 * Un libellé d'exercice posé dans une phrase d'écran ne se coupe pas au tiret : l'intercalaire sur sa
	 * carte et dans une pile, et l'étape qui confirme l'annuelle de l'exercice précédent, passent par
	 * FinancialYearUi::getUnbreakableLabel() (U+2011 entre les espaces insécables).
	 */
	public function testFinancialYearLabelsInScreenTextsDoNotBreak(): void {

		$unbreakable = "2095\u{00A0}\u{2011}\u{00A0}2096";

		// Renonciation : l'intercalaire d'octobre à décembre 2096 suit l'exercice 2095 - 2096 sous option
		$eFinancialYearOption = $this->financialYear(1, '2095-10-01', '2096-09-30', \financialYear\FinancialYear::ANNUALLY, TRUE);
		$eFinancialYear = $this->financialYear(2, '2096-10-01', '2097-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);

		$periods = VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear, $this->collection($eFinancialYearOption, $eFinancialYear));

		$this->assertEquals(['2096-10-01|2096-12-31', '2097-01-01|2097-12-31'], array_keys($periods), 'prémisse : l\'intercalaire, puis 2097');

		$html = new VatUi()->list($this->eStructure, array_slice($periods, 0, 1, preserve_keys: TRUE), new \Collection());
		$this->assertTrue(str_contains($html, $unbreakable), 'carte de l\'intercalaire : libellé insécable');

		$html = new VatUi()->list($this->eStructure, $periods, new \Collection());
		$this->assertTrue(str_contains($html, $unbreakable), 'pile : libellé insécable');

		// Option prise : l'intercalaire de janvier à septembre 2095 précède l'exercice 2095 - 2096 sous option
		$eFinancialYearCivil = $this->financialYear(4, '2094-10-01', '2095-09-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$periodsBefore = VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYearCivil, $this->collection($eFinancialYearCivil, $eFinancialYearOption));

		$this->assertEquals(['2094-10-01|2094-12-31', '2095-01-01|2095-09-30'], array_keys($periodsBefore), 'prémisse : 2094 depuis l\'ouverture, puis l\'intercalaire avant l\'option');

		$html = new VatUi()->list($this->eStructure, array_slice($periodsBefore, 1, 1, preserve_keys: TRUE), new \Collection());
		$this->assertTrue(str_contains($html, $unbreakable), 'carte de l\'intercalaire avant l\'option : libellé insécable');

		$html = new VatUi()->list($this->eStructure, $periodsBefore, new \Collection());
		$this->assertTrue(str_contains($html, $unbreakable), 'pile, intercalaire avant l\'option : libellé insécable');

		$eFinancialYearPrevious = $this->financialYear(3, '2095-03-01', '2096-02-29', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYearPrevious['vatYearCoveringNext'] = 2096;

		$html = new VatUi()->list($this->eStructure, array_slice($periods, 1, 1, preserve_keys: TRUE), new \Collection(), $eFinancialYearPrevious);
		$this->assertTrue(str_contains($html, $unbreakable), 'étape : libellé insécable de l\'exercice qui la règle');

	}


	/**
	 * Les trois portes ouvrent le panneau de l'exercice qu'elles règlent : la carte et le disque celui qu'on
	 * regarde, l'étape celui de l'exercice précédent.
	 */
	public function testEveryDoorOpensThePanelOfItsFinancialYear(): void {

		// Un exercice posé par le test ne se règlerait pas : `acceptUpdateVat()` lit `hasVat`, que
		// `getHasVatByFinancialYear()` tire de la configuration de la structure aux dates de l'exercice.
		// C'est un réglage de la structure hôte, que le cas déclare plutôt que de le poser.
		$eFinancialYearOpen = \financialYear\FinancialYear::model()->select(\financialYear\FinancialYear::getSelection())->whereStatus(\financialYear\FinancialYear::OPEN)->sort(['startDate' => SORT_DESC])->get();

		$this->assertTrue($eFinancialYearOpen->notEmpty(), 'prémisse : la structure '.static::STRUCTURE.' porte un exercice ouvert');

		if($eFinancialYearOpen->empty()) {
			return;
		}

		$eFinancialYearOpen = \financialYear\FinancialYearLib::prepareForVatSettings($this->eStructure, $eFinancialYearOpen);
		$door = '/financialYear/:updateVat?structure='.$this->eStructure['id'].'&id=';

		$this->assertTrue($eFinancialYearOpen->assertUpdateVat(), 'prémisse : l\'exercice ouvert se règle');
		$this->assertTrue(str_contains(new VatUi()->getVatSettingsStep($this->eStructure, $eFinancialYearOpen), $door.$eFinancialYearOpen['id'].'"'), 'la carte ouvre le panneau de son exercice');
		$this->assertTrue(str_contains(new VatUi()->getDiscs($this->eStructure, $eFinancialYearOpen), str_replace('&', '&amp;', $door).$eFinancialYearOpen['id'].'"'), 'le disque ouvre le panneau de son exercice');

		$eFinancialYearPrevious = $this->financialYear(3, '2095-03-01', '2096-02-29', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYearPrevious['vatYearCoveringNext'] = 2096;
		$eFinancialYear = $this->financialYear(4, '2096-03-01', '2097-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$periods = array_filter(VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear, $this->collection($eFinancialYearPrevious, $eFinancialYear)), fn(array $period) => $period['from'] === '2097-01-01');

		$this->assertTrue(str_contains(new VatUi()->list($this->eStructure, $periods, new \Collection(), $eFinancialYearPrevious), $door.'3"'), 'l\'étape ouvre le panneau de l\'exercice précédent');

	}


	/**
	 * L'étape ne paraît que si l'option de l'exercice précédent change une période qui touche l'exercice
	 * regardé. Exercice long clos au 31/12/2025 puis exercice ouvert le 01/01/2026 : celui-ci gouverne 2026 seul,
	 * et la réponse du précédent ne change rien ici. Le cas réel des exercices décalés (précédent clos au 28/02/2026)
	 * en dépend. Un exercice regardé lui-même déclaré sur ses dates n'en dépend pas non plus : la condition
	 * n'est donc pas « s'ouvre un 1er janvier », mesuré sur 70 cas (24 écarts, tous de cette sorte).
	 */
	public function testTheStepOnlyShowsWhenThePreviousSettingChangesAPeriod(): void {

		$eFinancialYearPrevious = $this->financialYear(1, '2024-07-01', '2025-12-31', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYear = $this->financialYear(2, '2026-01-01', '2026-12-31', \financialYear\FinancialYear::ANNUALLY);

		$this->assertTrue($eFinancialYearPrevious->isVatOptionFinancialYearAsked(), 'prémisse : l\'exercice long clos au 31/12 pose la question');
		$this->assertFalse(VatLib::hasPeriodsDependingOnVatOption($this->eStructure, $eFinancialYear, $eFinancialYearPrevious, $this->collection($eFinancialYearPrevious, $eFinancialYear)), 'précédent clos au 31/12 : aucune période de 2026 ne dépend de sa réponse, pas d\'étape');

		$eFinancialYearPrevious = $this->financialYear(1, '2025-03-01', '2026-02-28', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYear = $this->financialYear(2, '2026-03-01', '2027-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE);

		$this->assertTrue(VatLib::hasPeriodsDependingOnVatOption($this->eStructure, $eFinancialYear, $eFinancialYearPrevious, $this->collection($eFinancialYearPrevious, $eFinancialYear)), 'précédent clos au 28/02 (cas réel) : 2026 en dépend, l\'étape paraît');

		$eFinancialYear['vatOptionFinancialYear'] = TRUE;

		$this->assertFalse(VatLib::hasPeriodsDependingOnVatOption($this->eStructure, $eFinancialYear, $eFinancialYearPrevious, $this->collection($eFinancialYearPrevious, $eFinancialYear)), 'exercice regardé lui-même sous option : rien n\'en dépend, pas d\'étape');

	}

	/**
	 * L'année que l'étape nomme : celle des déclarations que la réponse du précédent change sur l'exercice
	 * regardé. 2026 sur le cas réel des exercices décalés ; 2025 derrière un exercice court sans 1er janvier (février à novembre
	 * 2025), où l'exercice regardé s'ouvre le 01/12/2025.
	 */
	public function testTheStepYearIsTheYearTheAnswerChanges(): void {

		$eFinancialYearPrevious = $this->financialYear(1, '2025-03-01', '2026-02-28', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYear = $this->financialYear(2, '2026-03-01', '2027-02-28', \financialYear\FinancialYear::ANNUALLY, FALSE);

		$this->assertEquals(2026, VatLib::getYearDependingOnVatOption($this->eStructure, $eFinancialYear, $eFinancialYearPrevious, $this->collection($eFinancialYearPrevious, $eFinancialYear)), 'exercices décalés au 1er mars : 2026');

		$eFinancialYearOlder = $this->financialYear(3, '2024-02-01', '2025-01-31', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$eFinancialYearPrevious = $this->financialYear(1, '2025-02-01', '2025-11-30', \financialYear\FinancialYear::ANNUALLY);
		$eFinancialYear = $this->financialYear(2, '2025-12-01', '2026-11-30', \financialYear\FinancialYear::ANNUALLY, FALSE);
		$cFinancialYear = $this->collection($eFinancialYearOlder, $eFinancialYearPrevious, $eFinancialYear);

		$this->assertTrue(VatLib::hasPeriodsDependingOnVatOption($this->eStructure, $eFinancialYear, $eFinancialYearPrevious, $cFinancialYear), 'prémisse : l\'étape paraît derrière l\'exercice court');
		$this->assertEquals(2025, VatLib::getYearDependingOnVatOption($this->eStructure, $eFinancialYear, $eFinancialYearPrevious, $cFinancialYear), 'précédent court sans 1er janvier : 2025');

	}

}
?>
