<?php
namespace financialYear;

/**
 * Le régime et la fréquence d'un exercice se gèlent au premier dépôt, et l'option mensuelle au simplifié
 * agricole porte sa récapitulative.
 *
 * Deux règles, tirées du BOFiP (BOI-TVA-SECT-80-30-60-20) :
 * - **règle A** : une option et une renonciation prennent effet au 1er janvier (§ 130, 170). Un exercice
 *   qui a ses réglages ne les change donc plus dès qu'une déclaration déposée tombe dans ses dates. Un
 *   exercice qui ne les a pas encore se paramètre une fois, même touché par un trimestre civil à cheval
 *   déposé depuis l'exercice précédent, mais seulement à une fréquence qui ne découpe pas ce dépôt ;
 * - **la récapitulative** : l'option pour le mensuel notifiée en cours d'année se déclare d'abord sur
 *   une période qui va du 1er janvier de l'année de l'option (ou de l'ouverture du premier exercice) à la
 *   fin du mois de la notification (§ 130). `vatOptionDate` la porte, pour le simplifié agricole mensuel
 *   seulement, dans une année que l'exercice gouverne, et jamais au-delà du 4 mai.
 *
 * Ces deux règles remplacent un découpage qui « reprenait » après le dernier dépôt, et qui produisait
 * des morceaux de période que rien d'autre ne savait traiter : l'ADAR annoncée deux fois, un annuel de
 * trois mois servi en CA12A, une date limite héritée, un bouton caché à tort, un « à compter du » faux.
 * Chacun est rejoué ici sous la règle A.
 *
 * Données : l'exercice 2026 de F1, cloné en mémoire ; les déclarations insérées le sont dans une
 * transaction annulée.
 *
 * Lancement : dev/test package=financialYear file=VatSettingsFreeze
 */
class VatSettingsFreezeTest extends \account\AccountingTest {

	private FinancialYear $eFinancialYear;

	/**
	 * Qui était en ligne avant ce fichier. `panel()` et `renderPanel()` posent l'utilisateur que
	 * `main\UtilObserverUi::isAsteriskInfoVisible()` interroge, et cette variable est portée par le
	 * processus : sans cette restitution, l'ancienneté de l'utilisateur connecté suivait jusqu'aux
	 * fichiers des paquets suivants, où elle taisait la légende des champs obligatoires
	 * (`quotation\Response`, vert seul et rouge dans la passe complète, mesuré le 18/09/2026).
	 */
	private ?\user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \main\MainSetting::$onlineUser;

		parent::init();

		// Le décor d'AccountingTest ne charge que id et version ; les dates limites lisent le code postal et
		// la raison sociale
		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		// Les dates limites ne lisent le code postal que pour la région
		// parisienne, et la raison sociale que là : une adresse de province, posée sur l'élément en mémoire
		// sans rien écrire, les fait tomber sur le calendrier commun quelles que soient les données légales du décor.
		$this->eStructure['legalPostcode'] = '35000';
		$this->eStructure['legalName'] = $this->eStructure['name'];

		// L'administratrice du décor, qui gère la comptabilité
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR, ['id']));

		$this->eFinancialYear = new FinancialYear();

		foreach(FinancialYearLib::getAll() as $e) {
			if($e['startDate'] === '2026-01-01' and $e['endDate'] === '2026-12-31') {
				$this->eFinancialYear = $e;
			}
		}

	}

	public function tearDown(): void {
		\main\MainSetting::$onlineUser = $this->eUserInitial;
		parent::tearDown();
	}

	private function premise(): bool {

		$this->assertTrue($this->eFinancialYear->notEmpty(), 'prémisse : la structure '.static::STRUCTURE.' porte un exercice calendaire 2026');

		return $this->eFinancialYear->notEmpty();

	}

	/**
	 * L'exercice 2026, cloné, avec les réglages et les dates que le cas veut lui donner.
	 */
	private function financialYear(?string $vatSystem, ?string $vatFrequency, string $startDate = '2026-01-01', string $endDate = '2026-12-31'): FinancialYear {

		$eFinancialYear = clone $this->eFinancialYear;
		$eFinancialYear['vatSystem'] = $vatSystem;
		$eFinancialYear['vatFrequency'] = $vatFrequency;
		$eFinancialYear['vatOptionDate'] = NULL;
		$eFinancialYear['startDate'] = $startDate;
		$eFinancialYear['endDate'] = $endDate;

		return $eFinancialYear;

	}

	private function prepare(FinancialYear $eFinancialYear): FinancialYear {
		return FinancialYearLib::prepareForVatSettings($this->eStructure, $eFinancialYear);
	}

	private function insertDeclaration(FinancialYear $eFinancialYear, string $from, string $to, string $status = \vat\Declaration::DECLARED): void {

		\vat\DeclarationLib::create(new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => $to,
			'status' => $status,
			'cerfa' => \vat\Declaration::CA3,
			'financialYear' => $eFinancialYear,
			'data' => [],
		]));

	}

	/**
	 * Un exercice de travail monté à la main, jamais écrit, pour éprouver les étapes de build() : il
	 * porte ce que la page pose avant le build.
	 */
	private function working(string $startDate = '2026-01-01'): FinancialYear {

		return $this->withOptionDateWindows(new FinancialYear([
			'id' => 1,
			'taxSystem' => FinancialYear::MICRO_BA,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 1 year - 1 day')),
			'plan' => FinancialYear::AGRICULTURAL,
			'vatSystem' => NULL,
			'vatFrequency' => NULL,
			'vatOptionDate' => NULL,
			'vatOptionFinancialYear' => NULL,
			'status' => FinancialYear::OPEN,
			'closeDate' => NULL,
			// Aucune déclaration rouverte ne garde la fréquence : l'étape `reopened` l'exige
			'eDeclarationVatReopened' => new \vat\Declaration(),
			'vatFrequencyLocked' => NULL,
			'vatFrequenciesUncut' => [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY],
			'vatOptionsFinancialYearUncut' => [FALSE, TRUE],
			'eFinancialYearPrevious' => new FinancialYear(),
			'eFinancialYearVatGoverning' => new FinancialYear(),
		]));

	}

	/**
	 * Les années où la date d'option se pose, calculées comme la page les prépare, l'exercice seul dans sa
	 * structure : il est donc le premier.
	 */
	private function withOptionDateWindows(FinancialYear $eFinancialYear): FinancialYear {

		$eFinancialYear['vatOptionDateWindows'] = \vat\VatLib::getVatOptionDateWindows(new \Collection([$eFinancialYear['id'] => $eFinancialYear]), $eFinancialYear);

		return $eFinancialYear;

	}

	/**
	 * Un exercice court, du 1er janvier au 31 mars : il clôt avant le 5 mai.
	 */
	private function shortWorking(): FinancialYear {

		$eFinancialYear = $this->working();
		$eFinancialYear['endDate'] = '2026-03-31';

		return $this->withOptionDateWindows($eFinancialYear);

	}

	private function build(FinancialYear $eFinancialYear, array $input): \FailWatch {

		$fw = new \FailWatch();

		$eFinancialYear->build(array_keys($input), $input, new \PropertyList('update'));

		return $fw;

	}

	private function periods(FinancialYear $eFinancialYear): array {

		return array_map(
			fn(array $period) => $period['from'].'>'.$period['to'],
			array_values(\vat\VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear))
		);

	}

	// ------------------------------------------------------------------------------------------
	// Règle A
	// ------------------------------------------------------------------------------------------

	/**
	 * Un exercice qui a ses réglages se gèle au premier dépôt dans ses dates.
	 */
	public function testAConfiguredYearFreezesOnItsFirstFiling(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::QUARTERLY);

		$this->assertTrue($this->prepare(clone $eFinancialYear)->acceptUpdateVat(), 'sans dépôt, le changement est ouvert');

		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-03-31');

		$this->assertFalse($this->prepare(clone $eFinancialYear)->acceptUpdateVat(), 'un trimestre déposé : régime et fréquence gelés');

	}

	/**
	 * Un brouillon ne gèle rien.
	 */
	public function testADraftDoesNotFreeze(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::QUARTERLY);

		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-03-31', \vat\Declaration::DRAFT);

		$this->assertTrue($this->prepare(clone $eFinancialYear)->acceptUpdateVat(), 'un brouillon laisse le changement ouvert');

	}

	/**
	 * Le gel se lit par les dates : un trimestre déposé rattaché à l'exercice voisin gèle quand même
	 * celui dont il couvre les dates.
	 */
	public function testAFilingAttachedToTheNeighbourStillFreezes(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::QUARTERLY);

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($this->eFinancialYear);
		$this->assertTrue($eFinancialYearPrevious->notEmpty(), 'prémisse : un exercice précédent existe');

		$this->insertDeclaration($eFinancialYearPrevious, '2026-01-01', '2026-03-31');

		$this->assertFalse($this->prepare(clone $eFinancialYear)->acceptUpdateVat(), 'rattaché ailleurs, le dépôt tombe dans ses dates et le gèle');

	}

	/**
	 * Le blocage relevé par l'architecte : un exercice décalé, pas encore paramétré, qu'un trimestre
	 * civil à cheval déposé depuis l'exercice précédent touche déjà. Il doit pouvoir se paramétrer une
	 * fois, au trimestriel ou au mensuel, et pas à l'annuel, qui découperait ce trimestre.
	 */
	public function testAShiftedYearCanStillBeConfiguredOnceAroundAStraddlingQuarter(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(NULL, NULL, '2026-02-01', '2027-01-31');

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($this->eFinancialYear);

		$this->insertDeclaration($eFinancialYearPrevious, '2026-01-01', '2026-03-31');

		$eFinancialYearPrepared = $this->prepare(clone $eFinancialYear);

		$this->assertTrue($eFinancialYearPrepared['hasDeclared'], 'prémisse : le trimestre à cheval tombe dans ses dates');
		$this->assertTrue($eFinancialYearPrepared->acceptUpdateVat(), 'sans réglages, le premier paramétrage reste ouvert malgré le dépôt');

		$this->assertEquals(
			[FinancialYear::MONTHLY, FinancialYear::QUARTERLY],
			$eFinancialYearPrepared['vatFrequenciesUncut'],
			'le mensuel et le trimestriel s\'alignent sur le trimestre déposé, l\'annuel le découperait'
		);

		$fw = $this->build(clone $eFinancialYearPrepared, ['vatFrequency' => FinancialYear::ANNUALLY]);
		$this->assertTrue($fw->has('FinancialYear::vatFrequency.covered'), 'l\'annuel est refusé par l\'étape covered');

		$fw = $this->build(clone $eFinancialYearPrepared, ['vatFrequency' => FinancialYear::QUARTERLY]);
		$this->assertTrue($fw->ok(), 'le trimestriel est accepté');

	}

	/**
	 * Le gel dit qui refuse : la loi au simplifié agricole, une limite d'OTF ailleurs. L'écran en a
	 * besoin, les deux n'appelant pas la même réponse : la seconde invite à contacter l'équipe.
	 */
	public function testTheFreezeSaysWhoRefuses(): void {

		$eFinancialYear = $this->working();
		$eFinancialYear['hasDeclared'] = TRUE;

		$eFinancialYear['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = FinancialYear::QUARTERLY;
		$this->assertEquals(FinancialYear::VAT_FROZEN_BY_LAW, $eFinancialYear->getVatSettingsFrozenBy(), 'simplifié agricole déposé : c\'est la loi');

		$eFinancialYear['vatSystem'] = FinancialYear::REEL_NORMAL;
		$this->assertEquals(FinancialYear::VAT_FROZEN_BY_OTF, $eFinancialYear->getVatSettingsFrozenBy(), 'réel normal déposé : c\'est une limite d\'OTF');

		$eFinancialYear['vatSystem'] = FinancialYear::REEL_SIMPLIFIE;
		$eFinancialYear['vatFrequency'] = FinancialYear::ANNUALLY;
		$this->assertEquals(FinancialYear::VAT_FROZEN_BY_OTF, $eFinancialYear->getVatSettingsFrozenBy(), 'réel simplifié déposé : aucun texte lu, limite d\'OTF');

		$eFinancialYear['hasDeclared'] = FALSE;
		$this->assertEquals(NULL, $eFinancialYear->getVatSettingsFrozenBy(), 'sans dépôt, rien n\'est gelé');

		$eFinancialYear['hasDeclared'] = TRUE;
		$eFinancialYear['vatSystem'] = NULL;
		$eFinancialYear['vatFrequency'] = NULL;
		$this->assertEquals(NULL, $eFinancialYear->getVatSettingsFrozenBy(), 'sans réglages, le premier paramétrage n\'est pas gelé');

	}

	// ------------------------------------------------------------------------------------------
	// Les cinq défauts, rejoués sous la règle A
	// ------------------------------------------------------------------------------------------

	/**
	 * L'ADAR annoncée deux fois, l'annuel de trois mois servi en CA12A et la date limite héritée
	 * exigeaient tous un annuel coupé par un dépôt. Sous la règle A, un annuel paramétré qui a un dépôt
	 * est gelé, et un annuel pas encore paramétré ne peut pas être choisi quand un dépôt le couperait.
	 */
	public function testAnAnnualYearCanNoLongerBeCut(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYearAnnual = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY);

		$this->insertDeclaration($eFinancialYearAnnual, '2026-01-01', '2026-12-31');

		$this->assertFalse($this->prepare(clone $eFinancialYearAnnual)->acceptUpdateVat(), 'un annuel déposé ne change plus : il ne sera jamais coupé');

		$eFinancialYearNotConfigured = $this->financialYear(NULL, NULL);

		\vat\Declaration::model()->rollBack();
		\vat\Declaration::model()->beginTransaction();

		$this->insertDeclaration($eFinancialYearNotConfigured, '2026-01-01', '2026-03-31');

		$this->assertFalse(
			in_array(FinancialYear::ANNUALLY, $this->prepare(clone $eFinancialYearNotConfigured)['vatFrequenciesUncut'], TRUE),
			'un premier trimestre déposé écarte l\'annuel du premier paramétrage : aucun annuel coupé possible'
		);

	}

	// ------------------------------------------------------------------------------------------
	// vatOptionDate
	// ------------------------------------------------------------------------------------------

	/**
	 * La récapitulative va de l'ouverture à la fin du mois de l'option, puis les mois ordinaires.
	 */
	public function testTheRecapRunsFromOpeningToTheEndOfTheOptionMonth(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::MONTHLY);
		$eFinancialYear['vatOptionDate'] = '2026-05-12';

		$periods = $this->periods($eFinancialYear);

		$this->assertEquals('2026-01-01>2026-05-31', $periods[0], 'la récapitulative, de l\'ouverture à la fin de mai');
		$this->assertEquals('2026-06-01>2026-06-30', $periods[1], 'puis juin, mois ordinaire');
		$this->assertEquals(8, count($periods), 'une récapitulative et sept mois');

		$eFinancialYear['vatOptionDate'] = NULL;
		$this->assertEquals(12, count($this->periods($eFinancialYear)), 'sans date, douze mois : pas de récapitulative');

	}

	/**
	 * L'ADAR tombe une seule fois sur une année mensuelle coupée par une récapitulative : sur celle qui contient
	 * mars, ou sur le mois de mars quand elle s'arrête avant.
	 */
	public function testTheAdarFallsOnlyOnce(): void {

		if($this->premise() === FALSE) { return; }

		$taxYears = function(string $vatOptionDate): array {

			$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::MONTHLY);
			$eFinancialYear['vatOptionDate'] = $vatOptionDate;

			return \vat\AdarLib::getTaxYears(array_values(\vat\VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear)));

		};

		$this->assertEquals(2026, $taxYears('2026-05-12')['2026-01-01|2026-05-31'] ?? NULL, 'option en mai : la récapitulative contient mars et porte la taxe');
		$this->assertFalse(isset($taxYears('2026-05-12')['2026-06-01|2026-06-30']), 'le mois suivant ne la porte pas');

		$this->assertFalse(isset($taxYears('2026-02-12')['2026-01-01|2026-02-28']), 'option en février : la récapitulative s\'arrête avant mars');
		$this->assertEquals(2026, $taxYears('2026-02-12')['2026-03-01|2026-03-31'] ?? NULL, 'c\'est le mois de mars qui la porte');

	}

	/**
	 * Hors du couple simplifié agricole + mensuel, la date est effacée, pas refusée.
	 */
	public function testTheOptionDateIsClearedOutsideItsScope(): void {

		$eFinancialYear = $this->working();
		$eFinancialYear['vatOptionDate'] = '2026-03-10';

		$fw = $this->build($eFinancialYear, ['vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => FinancialYear::QUARTERLY, 'vatOptionDate' => '2026-03-10']);

		$this->assertTrue($fw->ok(), 'passer au trimestriel n\'est pas refusé à cause de la date');
		$this->assertEquals(NULL, $eFinancialYear['vatOptionDate'], 'la date est effacée hors du mensuel');

		$eFinancialYear = $this->working();
		$fw = $this->build($eFinancialYear, ['vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => FinancialYear::MONTHLY, 'vatOptionDate' => '2026-03-10']);

		$this->assertTrue($fw->ok(), 'au simplifié agricole mensuel, la date est acceptée');
		$this->assertEquals('2026-03-10', $eFinancialYear['vatOptionDate'], 'et gardée');

	}

	/**
	 * Les quatre refus, chacun sous son nom, et chacun avec son message : un refus sans entrée dans
	 * Alert.u.php remonte un message NULL qui ne s'affiche pas.
	 */
	public function testTheOptionDateRefusals(): void {

		$couple = ['vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => FinancialYear::MONTHLY];

		// Un exercice court sans 1er janvier, après un autre exercice : il ne gouverne aucune année
		$eFinancialYearUngoverned = $this->working('2026-02-01');
		$eFinancialYearUngoverned['endDate'] = '2026-11-30';
		$eFinancialYearUngoverned['vatOptionDateWindows'] = [];
		$eFinancialYearUngoverned['eFinancialYearVatGoverning'] = new FinancialYear(['startDate' => '2025-02-01', 'endDate' => '2026-01-31']);

		$cases = [
			'FinancialYear::vatOptionDate.governed' => [$eFinancialYearUngoverned, '2026-03-10', 'un exercice qui ne gouverne aucune année'],
			'FinancialYear::vatOptionDate.early' => [$this->working(), '2025-11-10', 'une date antérieure à l\'ouverture'],
			'FinancialYear::vatOptionDate.late' => [$this->working(), '2026-05-05', 'une option notifiée le 5 mai, hors délai'],
			'FinancialYear::vatOptionDate.ended' => [$this->shortWorking(), '2026-04-20', 'une option postérieure à la clôture d\'un exercice court'],
		];

		foreach($cases as $fail => [$eFinancialYear, $vatOptionDate, $label]) {

			$fw = $this->build($eFinancialYear, $couple + ['vatOptionDate' => $vatOptionDate]);

			$this->assertTrue($fw->has($fail), $label.' : refusé sous le nom '.$fail);
			// Les mêmes options que build() passe au message : l'exercice construit et la date refusée
			$this->assertTrue(AlertUi::getError($fail, [$eFinancialYear, $vatOptionDate]) !== NULL, $fail.' : un message lui répond dans Alert.u.php');

		}

		$this->assertEquals(
			"La date d'option se pose sur l'exercice 2025 \u{2011} 2026, qui porte les déclarations de 2026.",
			str_replace("\u{00A0}", ' ', AlertUi::getError('FinancialYear::vatOptionDate.governed', [$eFinancialYearUngoverned, '2026-03-10'])),
			'le refus nomme l\'exercice qui porte l\'année'
		);

		$this->assertTrue(AlertUi::getError('FinancialYear::vatFrequency.covered') !== NULL, 'le refus covered a son message');

		$fw = $this->build($this->working(), $couple + ['vatOptionDate' => '2026-05-04']);
		$this->assertTrue($fw->ok(), 'le 4 mai, dernier jour avant le 5 mai, est accepté');

	}

	/**
	 * La plage annoncée par le message est celle que build() accepte, bornes comprises : l'ouverture, puis le
	 * 4 mai ou la clôture si elle vient avant. Veille, jour même et lendemain de chaque borne.
	 */
	public function testTheOptionDateRangeIsTheOneAnnounced(): void {

		$couple = ['vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => FinancialYear::MONTHLY];

		$year = 'Choisissez une date comprise entre le 01/01/2026 et le 04/05/2026.';
		$short = 'Choisissez une date comprise entre le 01/01/2026 et le 31/03/2026.';
		$late = ' Une option notifiée à partir du 5 mai ne prend effet qu\'au 1er janvier suivant : choisissez le mensuel au début du prochain exercice.';

		$cases = [
			// exercice calendaire : du 1er janvier au 4 mai, le 5 mai étant hors délai
			[$this->working(), '2025-12-31', 'FinancialYear::vatOptionDate.early', $year],
			[$this->working(), '2026-01-01', NULL, NULL],
			[$this->working(), '2026-01-02', NULL, NULL],
			[$this->working(), '2026-05-03', NULL, NULL],
			[$this->working(), '2026-05-04', NULL, NULL],
			[$this->working(), '2026-05-05', 'FinancialYear::vatOptionDate.late', $year.$late],
			// exercice court clos au 31 mars : la clôture vient avant le 5 mai
			[$this->shortWorking(), '2025-12-31', 'FinancialYear::vatOptionDate.early', $short],
			[$this->shortWorking(), '2026-03-30', NULL, NULL],
			[$this->shortWorking(), '2026-03-31', NULL, NULL],
			[$this->shortWorking(), '2026-04-01', 'FinancialYear::vatOptionDate.ended', $short],
			// exercice décalé ouvert le 1er octobre 2025 : il gouverne 2026, la récapitulative part du 1er janvier
			[$this->working('2025-10-01'), '2025-12-31', 'FinancialYear::vatOptionDate.early', $year],
			[$this->working('2025-10-01'), '2026-01-01', NULL, NULL],
			[$this->working('2025-10-01'), '2026-05-04', NULL, NULL],
			[$this->working('2025-10-01'), '2026-05-05', 'FinancialYear::vatOptionDate.late', $year.$late],
		];

		foreach($cases as [$eFinancialYear, $vatOptionDate, $fail, $message]) {

			$fw = $this->build(clone $eFinancialYear, $couple + ['vatOptionDate' => $vatOptionDate]);

			if($fail === NULL) {
				$this->assertTrue($fw->ok(), $eFinancialYear['endDate'].' : le '.$vatOptionDate.' est accepté');
				continue;
			}

			$this->assertTrue($fw->has($fail), $eFinancialYear['endDate'].' : le '.$vatOptionDate.' est refusé par '.$fail);

			// Les mêmes options que build() passe au message : l'exercice construit et la date refusée
			$text = str_replace("\u{00A0}", ' ', AlertUi::getError($fail, [$eFinancialYear, $vatOptionDate]));
			$this->assertEquals($message, $text, $eFinancialYear['endDate'].' : le refus du '.$vatOptionDate.' annonce la plage acceptée');

		}

	}

	/**
	 * Un premier exercice ouvert le 1er octobre 2025 au mensuel (cas relevé en dev) : 2025 s'ouvre après le
	 * 4 mai, la date d'option ne se pose qu'en 2026. Une date de mars 2025 est refusée, celle de février 2026
	 * acceptée.
	 */
	public function testTheOptionDateOfAFirstShiftedYearLandsInItsGovernedYear(): void {

		$couple = ['vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => FinancialYear::MONTHLY];

		$this->assertEquals([2026 => ['2026-01-01', '2026-05-04']], $this->working('2025-10-01')['vatOptionDateWindows'], 'seule 2026 porte une date d\'option');

		$fw = $this->build($this->working('2025-10-01'), $couple + ['vatOptionDate' => '2025-03-10']);
		$this->assertTrue($fw->has('FinancialYear::vatOptionDate.early'), 'mars 2025, avant l\'ouverture : refusée');

		$fw = $this->build($this->working('2025-10-01'), $couple + ['vatOptionDate' => '2026-02-10']);
		$this->assertTrue($fw->ok(), 'février 2026 : acceptée');

	}

	// ------------------------------------------------------------------------------------------
	// Le panneau
	// ------------------------------------------------------------------------------------------

	/**
	 * Le panneau dit toujours quel exercice il règle, sous son titre : il s'ouvre depuis la carte d'un exercice
	 * sans réglage (« Ouvrir ma première déclaration »), depuis le disque d'un exercice réglé (« Régime et
	 * fréquence de TVA de l'exercice … ») et depuis l'étape de l'exercice précédent, qui ouvre le panneau de celui-ci.
	 */
	public function testThePanelNamesItsFinancialYear(): void {

		if($this->premise() === FALSE) { return; }

		$subTitle = 'Exercice 2025'."\u{00A0}\u{2011}\u{00A0}".'2026';

		$eFinancialYearUnset = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY, '2025-10-01', '2026-09-30');
		$eFinancialYearUnset['eOld'] = new FinancialYear(['vatSystem' => NULL, 'vatFrequency' => NULL]);

		$ePanel = $this->panel($eFinancialYearUnset);

		$this->assertEquals('Ouvrir ma première déclaration', $ePanel->title, 'prémisse : porte de la carte ou de l\'étape');
		$this->assertEquals($subTitle, $ePanel->subTitle, 'le sous-titre nomme l\'exercice réglé');

		$eFinancialYearSet = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY, '2025-10-01', '2026-09-30');
		$eFinancialYearSet['vatOptionFinancialYear'] = FALSE;

		$ePanel = $this->panel($eFinancialYearSet);

		$this->assertEquals('Modifier le régime et la fréquence de TVA', $ePanel->title, 'prémisse : porte du menu');
		$this->assertEquals($subTitle, $ePanel->subTitle, 'le même sous-titre');

	}

	/**
	 * Le panneau lui-même, préparé comme la page le prépare. `eOld` dit la porte : sans réglage, la carte ou
	 * l'étape ; réglé, le disque de la déclaration de TVA.
	 */
	private function panel(FinancialYear $eFinancialYear): \Panel {

		\main\MainSetting::$onlineUser = \user\User::model()->select(['id', 'seniority'])->sort(['id' => SORT_ASC])->get();

		$eFinancialYear['vatSystemPrevious'] = NULL;
		$eFinancialYear['vatFrequenciesUncut'] ??= [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY];
		$eFinancialYear['vatOptionFinancialYear'] ??= NULL;
		$eFinancialYear['vatOptionsFinancialYearUncut'] ??= [FALSE, TRUE];
		$eFinancialYear['eFinancialYearPrevious'] ??= new FinancialYear();
		$eFinancialYear['hasVat'] = TRUE;
		$eFinancialYear['hasDeclared'] = FALSE;
		$eFinancialYear['cDeclarationDraft'] = new \Collection();
		$eFinancialYear['eDeclarationVatReopened'] ??= new \vat\Declaration();
		$eFinancialYear['vatFrequencyLocked'] ??= NULL;
		$eFinancialYear['eOld'] ??= clone $eFinancialYear;

		return new FinancialYearUi()->updateVat($this->eStructure, $eFinancialYear);

	}

	/**
	 * Le panneau tel que la page le prépare, rendu : fréquences, date d'option, ligne vers l'équipe.
	 */
	private function renderPanel(FinancialYear $eFinancialYear): string {

		\main\MainSetting::$onlineUser = \user\User::model()->select(['id', 'seniority'])->sort(['id' => SORT_ASC])->get();

		$eFinancialYear['vatSystemPrevious'] = NULL;
		$eFinancialYear['vatFrequenciesUncut'] ??= [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY];
		$eFinancialYear['vatOptionFinancialYear'] ??= NULL;
		$eFinancialYear['vatOptionsFinancialYearUncut'] ??= [FALSE, TRUE];
		$eFinancialYear['eFinancialYearPrevious'] ??= new FinancialYear();
		$eFinancialYear['hasVat'] = TRUE;
		$eFinancialYear['hasDeclared'] = FALSE;
		$eFinancialYear['cDeclarationDraft'] = new \Collection();
		$eFinancialYear['eDeclarationVatReopened'] ??= new \vat\Declaration();
		$eFinancialYear['vatFrequencyLocked'] ??= NULL;
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		// s() pose des espaces insécables autour du tiret d'un libellé d'exercice (« 2025 - 2026 ») : on les
		// ramène à des espaces ordinaires pour chercher le texte, sans rien changer d'autre au rendu
		return str_replace("\u{00A0}", ' ', new FinancialYearUi()->updateVat($this->eStructure, $eFinancialYear)->body);

	}

	private function isFrequencyClosed(string $html, string $vatFrequency): bool {

		preg_match('/<input[^>]*name="vatFrequency"[^>]*value="'.$vatFrequency.'"[^>]*>/', $html, $match);

		return str_contains($match[0] ?? '', 'disabled');

	}

	private function isOptionFinancialYearClosed(string $html): bool {

		preg_match('/<input[^>]*name="vatOptionFinancialYear"[^>]*value="1"[^>]*>/', $html, $match);

		return str_contains($match[0] ?? '', 'disabled');

	}

	/**
	 * Une déclaration déposée ferme l'annuel au premier réglage ; la date d'option est rendue sur un
	 * exercice qui commence le 1er janvier.
	 */
	public function testThePanelClosesACoveredFrequency(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::QUARTERLY);
		$eFinancialYear['vatFrequenciesUncut'] = [FinancialYear::MONTHLY, FinancialYear::QUARTERLY];

		$html = $this->renderPanel($eFinancialYear);

		$this->assertTrue($this->isFrequencyClosed($html, FinancialYear::ANNUALLY), 'l\'annuel est fermé');
		$this->assertTrue(str_contains($html, 'name="vatOptionDate"'), 'la date d\'option est rendue sur un exercice au 1er janvier');

	}

	/**
	 * Sur un exercice décalé, la date d'option se pose comme ailleurs : la récapitulative part du 1er janvier
	 * de l'année que l'exercice gouverne.
	 */
	public function testThePanelShowsTheOptionDateOnAShiftedYear(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::MONTHLY, '2026-11-01', '2027-10-31');
		$eFinancialYear['vatFrequenciesUncut'] = [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY];

		$html = $this->renderPanel($eFinancialYear);

		$this->assertTrue(str_contains($html, 'name="vatOptionDate"'), 'le champ de date est rendu sur un exercice décalé');

	}

	/**
	 * L'option de l'annuelle : rendue sur un exercice décalé, fermée par une déclaration déposée, fermée
	 * après un exercice trimestriel quand l'exercice s'ouvre en cours de trimestre (avec la ligne vers l'équipe).
	 */
	public function testThePanelAsksForTheAnnualPeriod(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY, '2025-10-01', '2026-09-30');

		$html = $this->renderPanel(clone $eFinancialYear);

		$this->assertTrue(str_contains($html, 'data-vat-option-financial-year="1"'), 'le formulaire dit que l\'exercice ne tient pas dans une année civile');
		$this->assertTrue(str_contains($html, 'name="vatOptionFinancialYear"'), 'le champ est rendu');
		$this->assertFalse($this->isOptionFinancialYearClosed($html), 'et l\'exercice comptable se choisit');

		$eCovered = clone $eFinancialYear;
		$eCovered['vatOptionsFinancialYearUncut'] = [FALSE];

		$html = $this->renderPanel($eCovered);

		$this->assertTrue($this->isOptionFinancialYearClosed($html), 'une déposée ferme l\'exercice comptable');

		$eQuarter = clone $eFinancialYear;
		$eQuarter['startDate'] = '2025-11-01';
		$eQuarter['endDate'] = '2026-10-31';
		$eQuarter['eFinancialYearPrevious'] = new FinancialYear(['startDate' => '2024-11-01', 'endDate' => '2025-10-31', 'vatFrequency' => FinancialYear::QUARTERLY]);

		$html = $this->renderPanel($eQuarter);

		$this->assertTrue($this->isOptionFinancialYearClosed($html), 'après un trimestriel, l\'exercice comptable est fermé');
		$this->assertEquals(1, substr_count($html, \main\MainSetting::URL_DISCORD_INVITE), 'et la ligne vers l\'équipe remplace l\'aide');

		$html = $this->renderPanel($this->financialYear(FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY));

		$this->assertTrue(str_contains($html, 'data-vat-option-financial-year="0"'), 'un exercice calendaire ne pose pas la question');

	}

	/**
	 * Les disques de la déclaration de TVA, sur l'exercice de la période affichée : le disque de l'exercice quand il
	 * accepte, sa raison sous le régime de la fiche quand un dépôt le gèle, ni l'un ni l'autre sur un exercice clos ou
	 * sans TVA.
	 */
	public function testTheDiscsLeaveOutAFrozenExercise(): void {

		if($this->premise() === FALSE) { return; }

		$exercise = function(int $id, string $year, ?string $vatSystem, bool $hasDeclared, bool $hasVat = TRUE, bool $closed = FALSE): FinancialYear {

			$eFinancialYear = $this->financialYear($vatSystem, $vatSystem === NULL ? NULL : FinancialYear::QUARTERLY, $year.'-01-01', $year.'-12-31');
			$eFinancialYear['id'] = $id;
			$eFinancialYear['hasVat'] = $hasVat;
			$eFinancialYear['hasDeclared'] = $hasDeclared;
			$eFinancialYear['status'] = $closed ? FinancialYear::CLOSE : FinancialYear::OPEN;
			$eFinancialYear['closeDate'] = $closed ? $year.'-12-31' : NULL;
			$eFinancialYear['cDeclarationDraft'] = new \Collection();

			return $eFinancialYear;

		};

		$eFinancialYearOpen = $exercise(901, '2030', FinancialYear::SIMPLIFIE_AGRICOLE, FALSE);

		$this->assertTrue($eFinancialYearOpen->canUpdate(), 'prémisse : la personne connectée gère la comptabilité');

		$ui = new \vat\VatUi();

		$html = $ui->getDiscs($this->eStructure, $eFinancialYearOpen);
		$this->assertEquals(1, substr_count($html, '&amp;id=901'), 'l\'exercice qui accepte a son disque');
		$this->assertEquals(NULL, $ui->getVatSettingsFrozen($eFinancialYearOpen), 'et aucune raison de gel');

		$eFinancialYearLaw = $exercise(902, '2031', FinancialYear::SIMPLIFIE_AGRICOLE, TRUE);
		$html = $ui->getDiscs($this->eStructure, $eFinancialYearLaw);
		$this->assertEquals(FinancialYear::VAT_FROZEN_BY_LAW, $eFinancialYearLaw->getVatSettingsFrozenBy(), 'l\'exercice est gelé par la loi');
		$this->assertEquals(0, substr_count($html, '&amp;id=902'), 'sans disque');
		$this->assertTrue($ui->getVatSettingsFrozen($eFinancialYearLaw) !== NULL, 'la fiche dit pourquoi');

		$eFinancialYearOtf = $exercise(903, '2032', FinancialYear::REEL_NORMAL, TRUE);
		$html = $ui->getDiscs($this->eStructure, $eFinancialYearOtf);
		$this->assertEquals(FinancialYear::VAT_FROZEN_BY_OTF, $eFinancialYearOtf->getVatSettingsFrozenBy(), 'le gel d\'OTF');
		$this->assertEquals(0, substr_count($html.$ui->getVatSettingsFrozen($eFinancialYearOtf), \main\MainSetting::URL_DISCORD_INVITE), 'sans lien vers Discord');
		$this->assertTrue($ui->getVatSettingsFrozen($eFinancialYearOtf) !== $ui->getVatSettingsFrozen($eFinancialYearLaw), 'une raison à lui');

		$eFinancialYearClosed = $exercise(904, '2033', FinancialYear::SIMPLIFIE_AGRICOLE, TRUE, closed: TRUE);
		$html = $ui->getDiscs($this->eStructure, $eFinancialYearClosed);
		$this->assertEquals([0, NULL], [substr_count($html, '&amp;id=904'), $ui->getVatSettingsFrozen($eFinancialYearClosed)], 'un exercice clos n\'a ni disque ni raison');

		$eFinancialYearWithoutVat = $exercise(905, '2034', NULL, FALSE, hasVat: FALSE);
		$html = $ui->getDiscs($this->eStructure, $eFinancialYearWithoutVat);
		$this->assertEquals([0, NULL], [substr_count($html, '&amp;id=905'), $ui->getVatSettingsFrozen($eFinancialYearWithoutVat)], 'un exercice sans TVA n\'a ni disque ni raison');
		$this->assertTrue(str_contains($html, '/structure/configuration:updateVat?id='.$this->eStructure['id']), 'la structure garde la sienne');

	}

}
?>
