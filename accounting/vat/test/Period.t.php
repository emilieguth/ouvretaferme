<?php
namespace vat;

/**
 * Découpage d'un exercice en périodes de déclaration.
 *
 * Les périodes de TVA suivent le calendrier civil (mois ou trimestre), pas les bornes de l'exercice :
 * un exercice ouvert le 1er septembre est couvert par le trimestre juillet-septembre entier. Le
 * découpage doit donc balayer l'exercice de bout en bout, et non compter un nombre fixe de périodes
 * depuis sa date de début — sans quoi la dernière période d'un exercice décalé reste inaccessible.
 *
 * Lancement : dev/test package=vat file=Period
 */
class PeriodTest extends \Test {

	// Identifiant fictif : ce test ne lit ni n'écrit aucune donnée de structure. Les exercices qu'il
	// éprouve sont montés à la main, et aucun n'existe en base — la lecture des déclarations déposées
	// que fait getAllPeriodForFinancialYear() rend donc toujours vide pour eux.
	const STRUCTURE = 999999;

	// La base d'une structure réelle est tout de même connectée : le découpage lit les déclarations
	// déposées, et le model `vat` doit être enregistré. Sans cette connexion, le fichier passerait
	// quand le paquet entier tourne — un autre test l'aurait connectée avant — et échouerait lancé
	// seul.
	const STRUCTURE_DATABASE = \structure\FixtureLib::F1;

	private ?\structure\Structure $eStructure = NULL;

	public function init(): void {

		$eStructureDatabase = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(self::STRUCTURE_DATABASE)->get();

		if($eStructureDatabase->notEmpty()) {
			\structure\StructureLib::connectDatabase($eStructureDatabase, migrate: TRUE);
		}

	}

	// Les déclarations déposées se lisent par leurs dates : celles de la base connectée croiseraient
	// les exercices fictifs éprouvés ici et les découperaient. Chaque cas part donc d'une table vide,
	// dans une transaction annulée.
	public function setUp(): void {
		Declaration::model()->beginTransaction();
		// Écriture de masse hors Lib : le cas part d'une table vide le temps de sa transaction, que le rollback rend intacte.
		Declaration::model()->whereId('!=', NULL)->delete();
		// La structure fictive n'a pas encore répondu à la question de l'assujettissement, comme une structure
		// productrice à sa création : ses périodes ne retranchent rien
		\structure\ConfigurationLib::createForStructure($this->structure());
	}

	public function tearDown(): void {
		Declaration::model()->rollBack();
	}

	/**
	 * Structure minimale : le calcul des périodes n'a besoin d'elle que pour la date limite, qui
	 * dépend de son département et de sa catégorie juridique.
	 */
	private function structure(): \structure\Structure {

		if($this->eStructure === NULL) {

			$this->eStructure = new \structure\Structure([
				'id' => self::STRUCTURE,
				'type' => \structure\Structure::PRODUCER,
				'legalCountry' => \user\UserSetting::FR,
				'legalName' => 'Test',
				'legalPostcode' => '35000',
				'siret' => '12345678900010',
			]);

		}

		return $this->eStructure;

	}

	/**
	 * $vatSystem décide du formulaire annuel — 3517-S au réel simplifié, 3517-AGR au simplifié
	 * agricole — et avec lui de la date limite d'une clôture en cours d'année. Par défaut le
	 * simplifié agricole, régime de la très grande majorité des structures du produit.
	 */
	private function financialYear(string $startDate, string $endDate, string $vatFrequency, ?string $vatSystem = NULL, ?bool $vatOptionFinancialYear = NULL): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			// Sans identité figée : l'exercice est tenu par la structure du jour
			'siret' => NULL,
			'id' => 1,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'vatSystem' => $vatSystem ?? \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => $vatFrequency,
			'vatOptionDate' => NULL,
			'vatOptionFinancialYear' => $vatOptionFinancialYear,
			'status' => \financialYear\FinancialYear::OPEN,
			'closeDate' => NULL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

	}

	private function periods(string $frequency, string $startDate, string $endDate, ?string $vatSystem = NULL, ?bool $vatOptionFinancialYear = NULL): array {

		$eFinancialYear = $this->financialYear($startDate, $endDate, $frequency, $vatSystem, $vatOptionFinancialYear);

		// L'exercice seul : ses périodes dépendent de ses voisins, et ceux de la base de la structure de référence le
		// chevaucheraient
		return array_values(VatLib::getAllPeriodForFinancialYear($this->structure(), $eFinancialYear, new \Collection([$eFinancialYear])));

	}

	/**
	 * Sans réglages, un exercice n'a aucune période : il n'en invente pas et ne fait pas
	 * lever le calcul.
	 *
	 * C'est ce qui protège les appelants qui assemblent les périodes de plusieurs exercices :
	 * getAllPeriodForDeclaration() ajoute celles des exercices antérieurs encore dues, et ne peut pas poser
	 * la question de son paramétrage pour un exercice qu'il ne montre pas.
	 */
	public function testAFinancialYearWithoutFrequencyHasNoPeriod(): void {

		$eStructure = $this->structure();

		$eFinancialYear = new \financialYear\FinancialYear([
			// Sans identité figée : l'exercice est tenu par la structure du jour
			'siret' => NULL,
			'id' => 1,
			'startDate' => '2026-01-01',
			'endDate' => '2026-12-31',
			'vatSystem' => NULL,
			'vatFrequency' => NULL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		$this->assertEquals([], VatLib::getAllPeriodForFinancialYear($eStructure, $eFinancialYear, new \Collection([$eFinancialYear])), 'aucune période, et aucune exception');

		// Une fréquence sans régime n'est pas un réglage : toujours rien
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::QUARTERLY;

		$this->assertEquals([], VatLib::getAllPeriodForFinancialYear($eStructure, $eFinancialYear, new \Collection([$eFinancialYear])), 'la fréquence seule ne découpe rien');

		// Le contrôle sait trouver : la même structure, le même exercice, le régime en plus
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;

		$this->assertEquals(4, count(VatLib::getAllPeriodForFinancialYear($eStructure, $eFinancialYear, new \Collection([$eFinancialYear]))), 'le régime et la fréquence de l\'exercice suffisent');

	}

	public function testCalendarYearIsSplitInFourQuarters(): void {

		$periods = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2026-01-01', '2026-12-31');

		$this->assertEquals(4, count($periods), 'exercice calendaire : quatre trimestres');
		$this->assertEquals('2026-01-01', $periods[0]['from'], 'premier trimestre');
		$this->assertEquals('2026-12-31', $periods[3]['to'], 'dernier trimestre');

	}

	/**
	 * Exercice décalé mais aligné sur un début de trimestre : quatre périodes, sans débordement.
	 */
	public function testShiftedYearAlignedOnQuarters(): void {

		$periods = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2025-04-01', '2026-03-31');

		$this->assertEquals(4, count($periods), 'quatre trimestres');
		$this->assertEquals('2025-04-01', $periods[0]['from'], 'commence avec l\'exercice');
		$this->assertEquals('2026-03-31', $periods[3]['to'], 'finit avec l\'exercice');

	}

	/**
	 * Exercice décalé et NON aligné : il chevauche cinq trimestres civils. Compter quatre périodes
	 * depuis la date de début rendait la dernière inaccessible — cas réel de deux structures.
	 */
	public function testShiftedYearNotAlignedCoversFiveQuarters(): void {

		$periods = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2025-09-01', '2026-08-31');

		$this->assertEquals(5, count($periods), 'cinq trimestres civils chevauchés');
		$this->assertEquals('2025-07-01', $periods[0]['from'], 'le trimestre d\'ouverture est couvert en entier');
		$this->assertEquals('2026-07-01', $periods[4]['from'], 'le trimestre de clôture est proposé');
		$this->assertEquals('2026-09-30', $periods[4]['to'], 'et couvert en entier');

	}

	public function testShiftedYearStartingMidQuarter(): void {

		$periods = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2026-03-01', '2027-02-28');

		$this->assertEquals(5, count($periods), 'cinq trimestres civils chevauchés');
		$this->assertEquals('2026-01-01', $periods[0]['from'], 'trimestre d\'ouverture entier');
		$this->assertEquals('2027-03-31', $periods[4]['to'], 'trimestre de clôture entier');

	}

	/**
	 * Exercice court : moins de périodes, et aucune au-delà de la clôture.
	 */
	public function testShortYearHasFewerPeriods(): void {

		$periods = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2025-05-01', '2025-12-31');

		$this->assertEquals(3, count($periods), 'trois trimestres seulement');
		$this->assertEquals('2025-04-01', $periods[0]['from'], 'trimestre d\'ouverture');
		$this->assertEquals('2025-12-31', $periods[2]['to'], 'dernier trimestre de l\'exercice');

	}

	public function testMonthlyYearIsSplitInTwelveMonths(): void {

		$periods = $this->periods(\financialYear\FinancialYear::MONTHLY, '2026-01-01', '2026-12-31');

		$this->assertEquals(12, count($periods), 'douze mois');
		$this->assertEquals('2026-01-01', $periods[0]['from'], 'janvier');
		$this->assertEquals('2026-02-28', $periods[1]['to'], 'février, fin de mois correcte');
		$this->assertEquals('2026-12-31', $periods[11]['to'], 'décembre');

	}

	public function testShortMonthlyYear(): void {

		$periods = $this->periods(\financialYear\FinancialYear::MONTHLY, '2026-08-01', '2026-12-31');

		$this->assertEquals(5, count($periods), 'cinq mois');
		$this->assertEquals('2026-08-01', $periods[0]['from'], 'août');
		$this->assertEquals('2026-12-31', $periods[4]['to'], 'décembre');

	}

	/**
	 * Un exercice ouvert un 31 ne doit pas faire sauter de mois : l'itération repart du premier jour
	 * du mois suivant la période, et non de la date de début augmentée de n mois.
	 */
	public function testYearStartingOnThe31stDoesNotSkipAMonth(): void {

		$periods = $this->periods(\financialYear\FinancialYear::MONTHLY, '2026-01-31', '2026-04-30');

		$this->assertEquals(4, count($periods), 'quatre mois, février compris');
		$this->assertEquals('2026-01-01', $periods[0]['from'], 'janvier');
		$this->assertEquals('2026-02-01', $periods[1]['from'], 'février n\'est pas sauté');
		$this->assertEquals('2026-03-01', $periods[2]['from'], 'mars');
		$this->assertEquals('2026-04-30', $periods[3]['to'], 'avril');

	}

	/**
	 * En déclaration annuelle sur l'année civile, une période par année que l'exercice gouverne : une pour
	 * l'exercice calendaire et l'exercice court clos au 31 décembre, deux pour un exercice long qui contient
	 * deux 1er janvier.
	 */
	public function testAnnualYearHasOnePeriodPerCivilYear(): void {

		$this->assertEquals(1, count($this->periods(\financialYear\FinancialYear::ANNUALLY, '2026-01-01', '2026-12-31')), 'exercice calendaire');
		$this->assertEquals(1, count($this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-05-01', '2025-12-31')), 'exercice court clos au 31/12');
		$this->assertEquals(2, count($this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-01-01', '2026-12-31', vatOptionFinancialYear: FALSE)), 'exercice long sur l\'année civile : deux années');
		$this->assertEquals(1, count($this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-01-01', '2026-12-31', vatOptionFinancialYear: TRUE)), 'exercice long sous option : une période');

	}

	/**
	 * L'annuelle au simplifié agricole suit l'année civile par défaut (BOI-TVA-SECT-80-30-60-20 § 30), et
	 * l'exercice sur option (§ 40). Tant que l'option n'est pas confirmée sur un exercice décalé, aucune
	 * période : l'écran demande. La grille civile ne commence pas avant le premier exercice.
	 */
	public function testAnnualPeriodFollowsTheCivilYearOrTheOption(): void {

		$calendaire = $this->periods(\financialYear\FinancialYear::ANNUALLY, '2026-01-01', '2026-12-31')[0];

		$this->assertEquals('2026-01-01>2026-12-31', $calendaire['from'].'>'.$calendaire['to'], 'exercice calendaire, sans question');

		$this->assertEquals([], $this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-04-01', '2026-03-31'), 'exercice décalé non confirmé : aucune période');

		$civile = $this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-04-01', '2026-03-31', vatOptionFinancialYear: FALSE);

		$this->assertEquals(
			['2025-04-01>2025-12-31', '2026-01-01>2026-12-31'],
			array_map(fn($period) => $period['from'].'>'.$period['to'], $civile),
			'exercice décalé sur l\'année civile : 2025 bornée au premier exercice, puis 2026 qu\'il gouverne'
		);
		$this->assertFalse($civile[1]['isVatFinancialYear'], 'CA 12 A');

		$option = $this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-04-01', '2026-03-31', vatOptionFinancialYear: TRUE);

		$this->assertEquals('2025-04-01>2026-03-31', $option[0]['from'].'>'.$option[0]['to'], 'exercice décalé sous option : la période suit l\'exercice');
		$this->assertTrue($option[0]['isVatFinancialYear'], 'CA 12 AE');

		$court = $this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-05-01', '2025-12-31')[0];

		$this->assertEquals('2025-05-01>2025-12-31', $court['from'].'>'.$court['to'], 'exercice court clos au 31/12, premier : grille bornée à l\'ouverture');

	}

	/**
	 * Fabrique une liste de périodes telle que getAllPeriodForDeclaration la produit : indexée par
	 * "from|to" et triée chronologiquement.
	 */
	private function periodList(array $bounds): array {

		$periods = [];

		foreach($bounds as [$from, $to]) {
			$periods[$from.'|'.$to] = ['from' => $from, 'to' => $to, 'limit' => $to];
		}

		ksort($periods);

		return $periods;

	}

	/**
	 * La période retenue par défaut est la dernière période terminée : c'est la seule sur laquelle
	 * l'utilisateur peut agir, une déclaration ne se déposant qu'après la clôture de sa période.
	 */
	public function testDefaultPeriodIsTheLastClosedOne(): void {

		$lastYear = (int)date('Y') - 1;
		$nextYear = (int)date('Y') + 1;

		// Une période close l'an dernier, une close le mois dernier, une en cours, une à venir
		$periods = $this->periodList([
			[$lastYear.'-01-01', $lastYear.'-06-30'],
			[$lastYear.'-07-01', date('Y-m-d', strtotime('first day of last month'))],
			[date('Y-m-d', strtotime('first day of this month')), $nextYear.'-06-30'],
			[$nextYear.'-07-01', $nextYear.'-12-31'],
		]);

		$period = VatLib::extractCurrentPeriod($periods, '');

		$this->assertEquals(date('Y-m-d', strtotime('first day of last month')), $period['to'], 'la dernière période échue, et non celle en cours');

	}

	/**
	 * En déclaration annuelle, la période à déclarer est celle de l'exercice clos : celle de
	 * l'exercice en cours ne le sera qu'après sa clôture. C'est le cas qui imposait d'élargir la
	 * liste des périodes à l'exercice précédent.
	 */
	public function testDefaultPeriodFallsOnThePreviousFinancialYear(): void {

		$lastYear = (int)date('Y') - 1;

		$periods = $this->periodList([
			[$lastYear.'-05-01', $lastYear.'-12-31'], // exercice clos
			[date('Y').'-01-01', date('Y').'-12-31'], // exercice en cours
		]);

		$period = VatLib::extractCurrentPeriod($periods, '');

		$this->assertEquals($lastYear.'-05-01', $period['from'], 'la déclaration porte sur l\'exercice clos');
		$this->assertEquals($lastYear.'-12-31', $period['to'], 'et non sur celui en cours');

	}

	/**
	 * Une période demandée explicitement (lien depuis la liste des déclarations) prime toujours.
	 */
	public function testRequestedPeriodWins(): void {

		$lastYear = (int)date('Y') - 1;

		$periods = $this->periodList([
			[$lastYear.'-01-01', $lastYear.'-03-31'],
			[$lastYear.'-04-01', $lastYear.'-06-30'],
		]);

		$period = VatLib::extractCurrentPeriod($periods, $lastYear.'-01-01');

		$this->assertEquals($lastYear.'-03-31', $period['to'], 'la période demandée, pas la dernière échue');

	}

	/**
	 * Aucune période échue : on ne peut rien proposer d'autre que la première de la liste.
	 */
	public function testFallsBackOnTheFirstPeriodWhenNoneIsClosed(): void {

		$nextYear = (int)date('Y') + 1;

		$periods = $this->periodList([
			[$nextYear.'-01-01', $nextYear.'-06-30'],
			[$nextYear.'-07-01', $nextYear.'-12-31'],
		]);

		$period = VatLib::extractCurrentPeriod($periods, '');

		$this->assertEquals($nextYear.'-01-01', $period['from'], 'première période de la liste');

	}

	/**
	 * Date limite de l'annuelle sur l'année civile : le deuxième jour ouvré suivant le 1er mai, au réel
	 * simplifié (article A161-28 du CIBS) comme au simplifié agricole (BOI-TVA-SECT-80-30-60-20
	 * § 10 et § 30, retenu par l'utilisatrice le 13/09/2026).
	 *
	 * L'imprimé 3517-AGR écrit « 5 mai », qui coïncide avec le deuxième jour ouvré en 2025 et 2026. Les
	 * années 2027 et 2028 le séparent du 5, et c'est sur elles que le test voit la règle.
	 */
	public function testAnnualDeadlineOnCalendarYearIsTheSecondWorkingDayOfMay(): void {

		foreach([\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE] as $vatSystem) {

			// 2026 : le 1er mai tombe un vendredi férié, lundi 4 est le premier ouvré, mardi 5 le second
			$this->assertEquals(
				'2026-05-05',
				$this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-01-01', '2025-12-31', $vatSystem)[0]['limit'],
				$vatSystem.' - année 2025 : le deuxième jour ouvré tombe le 5, la date imprimée'
			);

			// 2027 : le 2 mai tombe un dimanche, lundi 3 est le premier ouvré, mardi 4 le second
			$this->assertEquals(
				'2027-05-04',
				$this->periods(\financialYear\FinancialYear::ANNUALLY, '2026-01-01', '2026-12-31', $vatSystem)[0]['limit'],
				$vatSystem.' - année 2026 : deuxième jour ouvré, avant le 5'
			);

			// 2028 : le 1er mai est un lundi férié, mardi 2 est le premier ouvré, mercredi 3 le second
			$this->assertEquals(
				'2028-05-03',
				$this->periods(\financialYear\FinancialYear::ANNUALLY, '2027-01-01', '2027-12-31', $vatSystem)[0]['limit'],
				$vatSystem.' - année 2027 : deuxième jour ouvré, avant le 5'
			);

		}

	}

	/**
	 * Au simplifié agricole, la déclaration selon l'exercice (CA 12 AE) et l'intercalaire se déposent
	 * avant le 5 du cinquième mois qui suit leur fin (BOI-TVA-SECT-80-30-60-20 § 40), même quand cette
	 * fin est un 31 décembre : ils ne prennent pas le deuxième jour ouvré de l'année civile.
	 */
	public function testIntercalaireDeadlineIsTheFifthOfTheFifthMonth(): void {

		// Renonciation : l'exercice sous option se clôt au 30/09/2026, l'intercalaire va d'octobre à décembre
		$eFinancialYearOption = $this->financialYear('2025-10-01', '2026-09-30', \financialYear\FinancialYear::ANNUALLY, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE);
		$eFinancialYearCivil = $this->financialYear('2026-10-01', '2027-09-30', \financialYear\FinancialYear::ANNUALLY, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, FALSE);
		$eFinancialYearCivil['id'] = 2;

		$periods = array_values(VatLib::getAllPeriodForFinancialYear($this->structure(), $eFinancialYearCivil, new \Collection([$eFinancialYearOption, $eFinancialYearCivil])));

		$this->assertEquals(['2026-10-01', '2027-01-01'], array_column($periods, 'from'), 'prémisse : l\'intercalaire, puis 2027 sur l\'année civile');
		$this->assertEquals('after', $periods[0]['intercalaire'], 'prémisse : la première est intercalaire');

		$this->assertEquals('2027-05-05', $periods[0]['limit'], 'intercalaire close au 31/12/2026 : le 5 du cinquième mois, le 4 étant le deuxième jour ouvré');
		$this->assertEquals('2028-05-03', $periods[1]['limit'], 'année 2027 sur l\'année civile, dans la même liste : le deuxième jour ouvré');

	}

	/**
	 * Le deuxième jour ouvré de mai saute les week-ends et les jours fériés, l'Ascension comprise.
	 *
	 * Elle est mobile : pour une Pâques précoce elle tombe début mai et se glissait dans le décompte
	 * comme un jour ouvré, avançant l'échéance d'un jour sans que rien ne le signale. Elle est le
	 * seul férié mobile à pouvoir atteindre la fenêtre — le lundi de Pâques n'y arrive jamais
	 * (26 avril au plus tard), le lundi de Pentecôte non plus (11 mai au plus tôt).
	 */
	public function testSecondWorkingDayOfMaySkipsHolidays(): void {

		// 1er mai jeudi 2025 : vendredi 2 est le premier ouvré, lundi 5 le second
		$this->assertEquals('2025-05-05', \vat\VatLib::getSecondWorkingDayOfMay(2025));

		// 2 mai samedi 2026 : lundi 4 puis mardi 5
		$this->assertEquals('2026-05-05', \vat\VatLib::getSecondWorkingDayOfMay(2026));

		// 2 mai dimanche 2027 : lundi 3 puis mardi 4
		$this->assertEquals('2027-05-04', \vat\VatLib::getSecondWorkingDayOfMay(2027));

		// 2035 : l'Ascension tombe le jeudi 3 mai, l'échéance passe donc au vendredi 4
		$this->assertEquals('2035-05-04', \vat\VatLib::getSecondWorkingDayOfMay(2035));

		// 2024 : 1er mai mercredi, jeudi 2 puis vendredi 3, aucun férié en travers
		$this->assertEquals('2024-05-03', \vat\VatLib::getSecondWorkingDayOfMay(2024));

	}

	/**
	 * Clôture en cours d'année : le délai n'est pas le même d'un formulaire à l'autre.
	 *
	 * Le 3517-S laisse trois mois (article A161-28 du CIBS) ; le 3517-AGR va jusqu'au
	 * cinquième jour du cinquième mois qui suit la clôture (CGI, art. 298 bis-I-1°), soit cinq
	 * semaines de plus. Servir les trois mois aux deux annonçait un retard qui n'existait pas à un
	 * exploitant agricole, et refermait sa déclaration avant l'heure.
	 */
	public function testAnnualDeadlineFollowsTheForm(): void {

		// Clôture au 31/03
		$this->assertEquals(
			'2026-06-30',
			$this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-04-01', '2026-03-31', \financialYear\FinancialYear::REEL_SIMPLIFIE)[0]['limit'],
			'3517-S - trois mois après la clôture'
		);

		$this->assertEquals(
			'2026-08-05',
			$this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-04-01', '2026-03-31', \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE)[0]['limit'],
			'3517-AGR sous option - le 5 du cinquième mois suivant'
		);

		// Clôture au 30/11, sur l'année suivante
		$this->assertEquals(
			'2027-02-28',
			$this->periods(\financialYear\FinancialYear::ANNUALLY, '2026-03-01', '2026-11-30', \financialYear\FinancialYear::REEL_SIMPLIFIE)[0]['limit'],
			'3517-S - trois mois franchissant l\'année'
		);

		$this->assertEquals(
			'2027-04-05',
			$this->periods(\financialYear\FinancialYear::ANNUALLY, '2026-03-01', '2026-11-30', \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE)[0]['limit'],
			'3517-AGR - cinq mois franchissant l\'année'
		);

		// Clôture un 31 : ajouter des mois à une fin de mois déborderait sur le mois suivant
		$this->assertEquals(
			'2026-12-05',
			$this->periods(\financialYear\FinancialYear::ANNUALLY, '2025-08-01', '2026-07-31', \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE)[0]['limit'],
			'3517-AGR - clôture au 31/07 sans débordement'
		);

	}

	/**
	 * L'historique de l'assujettissement de la structure fictive. Écrit hors build() : il y vérifierait la date
	 * d'effet contre le jour, et le cas a besoin de dates d'effet fixées ; la transaction du cas l'efface.
	 */
	private function setVatHistory(array $history): void {

		foreach($history as $effectiveAt => $hasVat) {

			$eConfigurationHistory = new \structure\ConfigurationHistory([
				'structure' => $this->structure(),
				'field' => 'hasVat',
				'value' => ['hasVat' => $hasVat],
				'effectiveAt' => $effectiveAt,
			]);

			\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		}

	}

	/**
	 * Une structure assujettie en cours d'année ne déclare que ce qui suit l'assujettissement, et rien n'est dû
	 * avant. La période garde l'échéance de l'année entière.
	 */
	public function testAnAssessmentDuringTheYearStartsTheFirstPeriod(): void {

		$this->setVatHistory(['2025-01-01' => FALSE, '2026-07-01' => TRUE]);

		$periodsQuarter = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2026-01-01', '2026-12-31');

		$this->assertEquals(2, count($periodsQuarter), 'les deux premiers trimestres n\'ont rien à déclarer');
		$this->assertEquals('2026-07-01', $periodsQuarter[0]['from'], 'le troisième trimestre est le premier');

		$periodsYear = $this->periods(\financialYear\FinancialYear::ANNUALLY, '2026-01-01', '2026-12-31');
		$periodsYearFull = $this->periodsFor(\financialYear\FinancialYear::ANNUALLY, '2026-01-01', '2026-12-31', ['2025-01-01' => TRUE]);

		$this->assertEquals(1, count($periodsYear), 'une déclaration annuelle');
		$this->assertEquals('2026-07-01', $periodsYear[0]['from'], 'elle part de l\'assujettissement');
		$this->assertEquals('2026-12-31', $periodsYear[0]['to'], 'et va jusqu\'à la fin de l\'année');
		$this->assertEquals($periodsYearFull[0]['limit'], $periodsYear[0]['limit'], 'avec l\'échéance de l\'année entière');

	}

	public function testAnAssessmentInTheMiddleOfAQuarterCutsIt(): void {

		$this->setVatHistory(['2025-01-01' => FALSE, '2026-08-15' => TRUE]);

		$periods = $this->periods(\financialYear\FinancialYear::QUARTERLY, '2026-01-01', '2026-12-31');

		$this->assertEquals(2, count($periods), 'troisième et quatrième trimestres');
		$this->assertEquals('2026-08-15', $periods[0]['from'], 'le troisième part du jour de l\'assujettissement');
		$this->assertEquals('2026-09-30', $periods[0]['to'], 'et finit avec le trimestre');
		$this->assertEquals('2026-10-01', $periods[1]['from'], 'le quatrième est entier');

	}

	public function testAStructureThatAnsweredNoHasNoPeriod(): void {

		$this->setVatHistory(['2025-01-01' => FALSE]);

		$this->assertEquals([], $this->periods(\financialYear\FinancialYear::QUARTERLY, '2026-01-01', '2026-12-31'), 'aucune période');

	}

	/**
	 * Les unités qui couvrent une plage, sans exercice : le trimestre civil entier qui contient le début, le
	 * mois à partir du début (`VatLib::splitByFrequency()`, que le prévisionnel parcourt).
	 */
	public function testAPlageSplitsIntoCivilUnits(): void {

		$this->assertEquals([
			['2025-10-01', '2025-12-31'],
			['2026-01-01', '2026-03-31'],
		], VatLib::splitByFrequency(\financialYear\FinancialYear::QUARTERLY, '2025-11-01', '2026-02-28'), 'le trimestre entier qui contient le début, jusqu\'à celui qui contient la fin');

		$this->assertEquals([
			['2026-01-15', '2026-01-31'],
			['2026-02-01', '2026-02-28'],
		], VatLib::splitByFrequency(\financialYear\FinancialYear::MONTHLY, '2026-01-15', '2026-02-10'), 'le premier mois part du début');

	}

	/**
	 * Les périodes d'un autre historique, dans la transaction du cas : l'historique posé avant est remplacé.
	 */
	private function periodsFor(string $frequency, string $startDate, string $endDate, array $history): array {

		// Écriture de masse hors Lib, dans la transaction du cas que le rollback rend intacte
		\structure\ConfigurationHistory::model()
			->whereStructure($this->structure())
			->whereField('hasVat')
			->delete();

		$this->setVatHistory($history);

		return $this->periods($frequency, $startDate, $endDate);

	}

}
?>
