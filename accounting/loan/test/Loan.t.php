<?php
namespace loan;

/**
 * Les emprunts sur F1 du décor (lot 2 du prévisionnel, bout 1) : la saisie telle que le formulaire la poste,
 * ses refus, la création et la suppression, le contrat signé, et qui voit ou écrit un emprunt. Le calcul du
 * tableau est éprouvé à part, sans base, par Schedule.
 *
 * Lancement : dev/test package=loan file=Loan
 */
class LoanTest extends \account\AccountingTest {

	private \structure\Structure $eStructureInitial;
	private \user\User $eUserInitial;
	private array $cMemberInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureInitial = \structure\Structure::getConnected();
		$this->cMemberInitial = self::getMemberCache()->getValue();

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());
		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));

		$this->setClock('2026-10-22 12:00:00');

		// Le régime de F1 se change en dev par les essais : chaque cas part de la comptabilité et pose lui-même le livre des recettes
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);

	}

	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberInitial);
		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		parent::tearDown();

	}

	private function setAccountingMode(string $accountingMode): void {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			// Sans build() : le régime d'un exercice ne se change pas par un formulaire, le test pose le cas qu'il éprouve
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode]);
		}

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/** Le prêt principal de la planche, posté comme le formulaire le poste. */
	private function input(array $input = []): array {

		return $input + [
			'name' => 'Prêt principal',
			'status' => Loan::SIGNED,
			'accountLabel' => '164',
			'capital' => '20000',
			'releasedAt' => '2024-03-01',
			'firstDueAt' => '2024-04-15',
			'frequency' => Loan::MONTHLY,
			'dues' => '96',
			'rate' => '4.5',
			'method' => Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		];

	}

	private function build(array $input, Loan $eLoan = new Loan()): \FailWatch {

		$fw = new \FailWatch();

		$eLoan['eFinancialYear'] = LoanLib::getFinancialYear(\structure\Structure::getConnected());

		$properties = $eLoan->exists() ?
			LoanLib::getPropertiesUpdate()($eLoan) :
			LoanLib::getPropertiesCreate()($eLoan);

		$eLoan->build($properties, $input);

		return $fw;

	}

	private function create(array $input = []): Loan {

		$eLoan = new Loan();

		$fw = $this->build($this->input($input), $eLoan);

		$this->assertTrue($fw->ok(), 'l\'emprunt se crée sans refus ('.implode(', ', array_column($fw->get(), 1)).')');

		LoanLib::create($eLoan);

		return $eLoan;

	}

	/** Un recalage posté comme le formulaire le poste, sur l'emprunt relu comme la page le relit. */
	private function buildRealignment(Loan $eLoan, array $input, Realignment $eRealignment = new Realignment(['id' => NULL])): \FailWatch {

		$fw = new \FailWatch();

		$eRealignment['loan'] = LoanLib::getById($eLoan['id']);

		$eRealignment->build(RealignmentLib::getPropertiesCreate(), $input + ['date' => '', 'capital' => '', 'rate' => '', 'dues' => '']);

		return $fw;

	}

	private function realign(Loan $eLoan, array $input): Realignment {

		$eRealignment = new Realignment(['id' => NULL]);

		$fw = $this->buildRealignment($eLoan, $input, $eRealignment);

		$this->assertTrue($fw->ok(), 'le recalage s\'enregistre sans refus ('.implode(', ', array_column($fw->get(), 1)).')');

		RealignmentLib::create($eRealignment);

		return $eRealignment;

	}

	private function buildSettlement(Loan $eLoan, string $endedAt): \FailWatch {

		$fw = new \FailWatch();

		LoanLib::getById($eLoan['id'])->build(['endedAt'], ['endedAt' => $endedAt]);

		return $fw;

	}

	/**
	 * CL-07 et CL-09 : un recalage repart du capital restant dû lu sur le tableau de la banque, et au besoin
	 * d'un nouveau taux. Le taux de ce jour-là, reposté tel quel, ne s'enregistre pas : il suit le contrat.
	 */
	public function testTheRealignment(): void {

		$eLoan = $this->create();

		$eRealignment = $this->realign($eLoan, ['date' => '2025-06-15', 'capital' => '14000', 'rate' => '4.5']);

		$this->assertEquals(NULL, RealignmentLib::getById($eRealignment['id'])['rate'], 'le taux inchangé ne s\'enregistre pas');

		$eRealignmentRevised = $this->realign($eLoan, ['date' => '2025-12-15', 'capital' => '13000', 'rate' => '3', 'dues' => '60']);

		$this->assertEquals(3.0, RealignmentLib::getById($eRealignmentRevised['id'])['rate'], 'le nouveau taux s\'enregistre');

		$eLoanRead = LoanLib::getById($eLoan['id']);
		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		$this->assertEquals(2, $eLoanRead['cRealignment']->count(), 'les deux recalages');
		// F1 ne mouvemente pas le compte 164 : l'emprunt a une carte d'écart, et le tableau s'ouvre sur l'année comparée au compte
		$this->assertEquals([2025, 2026], $eLoanRead['openYears'], 'l\'année des recalages s\'ouvre avec celle de l\'écart au compte');
		$this->assertEquals('2030-12-15', $eLoanRead['lastDueAt'], 'soixante échéances après le second');
		$this->assertEquals(3.0, ScheduleLib::getRateAt($eLoanRead, $eLoanRead['cRealignment'], '2026-01-01'), 'le taux qui court');
		$this->assertEquals(3.0, $eLoanRead['currentRate'], 'la fiche montre le taux qui court, et non les 4,5 % du contrat');

		// La modification relit les autres recalages, sans se compter elle-même parmi eux
		$eRealignmentRevised = RealignmentLib::getById($eRealignmentRevised['id']);
		$fw = $this->buildRealignment($eLoan, ['date' => '2025-12-15', 'capital' => '12500', 'rate' => '3', 'dues' => '60'], $eRealignmentRevised);
		$this->assertTrue($fw->ok(), 'la modification garde sa date');
		RealignmentLib::update($eRealignmentRevised, RealignmentLib::getPropertiesUpdate());
		$this->assertEquals(12500.0, RealignmentLib::getById($eRealignmentRevised['id'])['capital'], 'le capital est modifié');

		// Le contrat modifié garde ses recalages dans ses échéances
		$eLoanContract = LoanLib::getById($eLoan['id']);
		$this->assertTrue($this->build($this->input(['dues' => '12']), $eLoanContract)->has('Loan::dues.realignment'), 'un contrat qui finirait avant son premier recalage');
		$this->assertEquals('2025-06-15', $eLoanContract['outsideRealignedAt'], 'le refus donne le recalage qui tombe hors du contrat');

		// Les deux recalages encadrent le déblocage : le refus donne le premier, que l'étape du différé ne récrit pas
		$eLoanContract = LoanLib::getById($eLoan['id']);
		$this->assertTrue($this->build($this->input(['releasedAt' => '2025-07-01', 'firstDueAt' => '2025-08-15']), $eLoanContract)->has('Loan::releasedAt.realignment'), 'un déblocage après un recalage');
		$this->assertEquals('2025-06-15', $eLoanContract['firstRealignedAt'], 'le refus donne le premier recalage, et non le dernier du 15/12/2025');
		$this->assertTrue($this->build($this->input(['dues' => '24']), LoanLib::getById($eLoan['id']))->ok(), 'un contrat qui court encore au premier recalage, le second partant de lui');

		// Seul le dernier recalage se modifie ou se supprime : le suivant repartirait d'un tableau qui n'existe plus
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('GET', 'loan/realignment:update', ['id' => $eRealignment['id']]), 'le premier recalage ne se modifie pas');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/realignment:doUpdate', ['id' => $eRealignment['id'], 'date' => '2025-06-15', 'capital' => '14000', 'rate' => '', 'dues' => '12']), 'ni par un envoi forgé');
		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/realignment:doUpdate', ['id' => $eRealignmentRevised['id'], 'date' => '2025-12-15', 'capital' => '12500', 'rate' => '3', 'dues' => '60']), 'le dernier se modifie');

		$eLoanRead = LoanLib::getById($eLoan['id']);
		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));
		$this->assertEquals([$eRealignmentRevised['id']], $eLoanRead['cRealignment']->find(fn(Realignment $e) => $e->assertUpdate())->getIds(), 'la fiche ne propose de modifier que le dernier');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/realignment:doDelete', ['id' => $eRealignment['id']]), 'le premier recalage ne se supprime pas');
		$this->assertEquals(2, Realignment::model()->whereLoan($eLoan)->count(), 'il reste en place');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/realignment:doDelete', ['id' => $eRealignmentRevised['id']]), 'le dernier se supprime');
		$this->assertEquals(1, Realignment::model()->whereLoan($eLoan)->count(), 'un recalage supprimé');

		$eRealignmentFirst = RealignmentLib::getById($eRealignment['id']);
		$eRealignmentFirst['loan'] = LoanLib::getById($eLoan['id']);
		$this->assertTrue($eRealignmentFirst->acceptDelete(), 'le premier, devenu le dernier, se supprime');

	}

	/** Les refus du recalage, chacun sur son champ. */
	public function testTheRealignmentRefusals(): void {

		$eLoan = $this->create();

		$this->realign($eLoan, ['date' => '2025-06-15', 'capital' => '14000']);

		$cases = [
			['Realignment::date.check', ['date' => '', 'capital' => '14000']],
			['Realignment::date.withinDues', ['date' => '2024-02-01', 'capital' => '14000']],
			['Realignment::date.withinDues', ['date' => '2032-03-15', 'capital' => '14000']],
			['Realignment::date.taken', ['date' => '2025-06-15', 'capital' => '13000']],
			['Realignment::date.afterLast', ['date' => '2025-05-15', 'capital' => '14500']],
			['Realignment::capital.check', ['date' => '2025-07-15', 'capital' => '']],
			['Realignment::capital.settled', ['date' => '2025-07-15', 'capital' => '0']],
			['Realignment::rate.check', ['date' => '2025-07-15', 'capital' => '14000', 'rate' => '21']],
			['Realignment::dues.check', ['date' => '2025-07-15', 'capital' => '14000', 'dues' => '0']],
			['Realignment::dues.withinBounds', ['date' => '2025-07-15', 'capital' => '14000', 'dues' => '590']],
		];

		foreach($cases as [$fail, $input]) {
			$this->assertTrue($this->buildRealignment($eLoan, $input)->has($fail), $fail.' pour '.json_encode($input));
		}

		// Un différé allongé après coup sous un recalage de quatre échéances le laisserait sur un capital dû
		$eLoanShort = $this->create();
		$this->realign($eLoanShort, ['date' => '2024-05-15', 'capital' => '19800', 'dues' => '4']);
		$this->assertTrue($this->build($this->input(['deferral' => '10', 'deferralType' => Loan::TOTAL]), LoanLib::getById($eLoanShort['id']))->has('Loan::deferralType.realignment'), 'un différé total de dix échéances sous un recalage de quatre');
		$this->assertTrue($this->build($this->input(['deferral' => '1', 'deferralType' => Loan::PARTIAL]), LoanLib::getById($eLoanShort['id']))->ok(), 'un différé qui finit avant le recalage');

		// Recalé pendant un différé de douze échéances, deux échéances ne rembourseraient rien du capital
		$eLoanDeferral = $this->create(['deferral' => '12', 'deferralType' => Loan::PARTIAL]);
		$this->assertTrue($this->buildRealignment($eLoanDeferral, ['date' => '2024-05-15', 'capital' => '20000', 'dues' => '2'])->has('Realignment::dues.amortized'), 'trop peu d\'échéances pour amortir le capital');
		$this->assertTrue($this->buildRealignment($eLoanDeferral, ['date' => '2024-05-15', 'capital' => '20000', 'dues' => '60'])->ok(), 'assez d\'échéances après le différé');

	}

	/**
	 * CL-08 : un emprunt se solde à une date, entre son déblocage et sa dernière échéance, après son dernier
	 * recalage. Soldé, il est remboursé, ne se recale plus et ne garde que le geste qui change la date du solde.
	 */
	public function testTheSettlement(): void {

		$eLoan = $this->create();

		$this->realign($eLoan, ['date' => '2025-06-15', 'capital' => '14000']);

		foreach([
			['Loan::endedAt.required', ''],
			['Loan::endedAt.check', '2026-13-45'],
			['Loan::endedAt.withinDues', '2024-02-01'],
			['Loan::endedAt.withinDues', '2032-03-15'],
			['Loan::endedAt.afterRealignment', '2025-05-01'],
		] as [$fail, $endedAt]) {
			$this->assertTrue($this->buildSettlement($eLoan, $endedAt)->has($fail), $fail.' pour '.$endedAt);
		}

		$eLoanSettled = LoanLib::getById($eLoan['id']);

		$this->assertTrue($eLoanSettled->acceptSettle() and $eLoanSettled->acceptRealign(), 'un emprunt qui court se solde et se recale');

		$fw = new \FailWatch();
		$eLoanSettled->build(['endedAt'], ['endedAt' => '2026-06-20']);
		$this->assertTrue($fw->ok(), 'le solde au 20/06/2026');
		LoanLib::update($eLoanSettled, ['endedAt']);

		$eLoanRead = LoanLib::getById($eLoan['id']);
		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		$this->assertEquals(LoanSetting::STATE_REPAID, $eLoanRead['state'], 'l\'emprunt soldé est remboursé');
		$this->assertEquals('2026-06-20', $eLoanRead['lastDueAt'], 'à la date du solde');
		$this->assertEquals(0.0, $eLoanRead['remaining'], 'il ne doit plus rien');
		$this->assertFalse($eLoanRead->acceptRealign(), 'il ne se recale plus');
		$this->assertTrue($eLoanRead->acceptSettle(), 'la date du solde se change');
		$this->assertEquals([27, '2024-04-15', '2026-06-15'], [$eLoanRead['scheduledDues'], $eLoanRead['scheduledFirstAt'], $eLoanRead['scheduledLastAt']], 'la fiche compte les échéances du tableau soldé, et non les 96 du contrat');

		// Le contrat modifié garde le solde dans ses échéances
		$this->assertTrue($this->build($this->input(['dues' => '24']), LoanLib::getById($eLoan['id']))->has('Loan::dues.settlement'), 'un contrat qui finirait avant son solde');
		$this->assertTrue($this->build($this->input(['releasedAt' => '2026-07-01', 'firstDueAt' => '2026-08-15']), LoanLib::getById($eLoan['id']))->has('Loan::releasedAt.settlement'), 'un déblocage après le solde');
		$this->assertTrue($this->build($this->input(['dues' => '48']), LoanLib::getById($eLoan['id']))->ok(), 'un contrat qui court encore à la date du solde');
		$this->assertFalse(new Realignment(['loan' => $eLoanRead])->acceptWrite(), 'ses recalages ne se modifient plus');

		$eLoanPlanned = $this->create(['status' => Loan::PLANNED]);
		$this->assertFalse($eLoanPlanned->acceptRealign() or $eLoanPlanned->acceptSettle(), 'un envisagé ne se recale ni ne se solde');

	}

	/** Les tables que pose do250 sur une base de structure. */
	public function testTheMigrationCreatesTheTables(): void {

		// Une table absente lève une exception, qui interrompt le cas
		$this->assertTrue(Loan::model()->count() >= 0, 'la table '.Loan::model()->getTable().' existe');
		$this->assertTrue(Reading::model()->count() >= 0, 'la table '.Reading::model()->getTable().' existe');
		$this->assertTrue(Realignment::model()->count() >= 0, 'la table '.Realignment::model()->getTable().' existe');

	}

	public function testCreateReadDelete(): void {

		$eLoan = $this->create();

		$eLoanRead = LoanLib::getById($eLoan['id']);

		$this->assertEquals('Prêt principal', $eLoanRead['name'], 'le libellé');
		$this->assertEquals('16400000', $eLoanRead['accountLabel'], 'le compte se complète au format du plan');
		$this->assertEquals(20000.0, $eLoanRead['capital'], 'le capital');
		$this->assertEquals(NULL, $eLoanRead['deferralType'], 'sans différé, pas de type de différé');
		$this->assertEquals(0, $eLoanRead['cRealignment']->count(), 'aucun recalage');

		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		$this->assertEquals(LoanSetting::STATE_RUNNING, $eLoanRead['state'], 'l\'emprunt court');
		$this->assertEquals('2032-03-15', $eLoanRead['lastDueAt'], 'la dernière échéance');
		// F1 ne mouvemente pas le compte 164 : l'emprunt a une carte d'écart, et le tableau s'ouvre sur l'année comparée au compte
		$this->assertEquals([2025], $eLoanRead['openYears'], 'l\'année de l\'écart au compte est ouverte');

		// Un recalage part avec son emprunt
		$this->realign($eLoan, ['date' => '2025-06-15', 'capital' => '15000', 'dues' => '60']);

		LoanLib::delete($eLoan);

		$this->assertTrue(LoanLib::getById($eLoan['id'])->empty(), 'l\'emprunt est supprimé');
		$this->assertEquals(0, Realignment::model()->whereLoan($eLoan)->count(), 'et son recalage avec lui');

	}

	/** CL-23 : les refus de la saisie, chacun sur son champ. */
	public function testTheRefusals(): void {

		$cases = [
			['Loan::name.check', ['name' => '']],
			['Loan::capital.check', ['capital' => '0']],
			['Loan::dues.check', ['dues' => '0']],
			['Loan::rate.check', ['rate' => '100']],
			['Loan::rate.check', ['rate' => '20.001']],
			['Loan::dues.check', ['dues' => '601']],
			['Loan::deferral.check', ['dues' => '120', 'deferral' => '61', 'deferralType' => Loan::TOTAL]],
			['Loan::accountLabel.loan', ['accountLabel' => '512']],
			['Loan::accountLabel.loan', ['accountLabel' => '169']],
			['Loan::accountLabel.loan', ['accountLabel' => '1688']],
			['Loan::firstDueAt.afterRelease', ['firstDueAt' => '2024-03-01']],
			['Loan::deferral.belowDues', ['dues' => '12', 'deferral' => '12', 'deferralType' => Loan::PARTIAL]],
			['Loan::deferralType.required', ['deferral' => '6']],
			['Loan::knownCapital.knownBoth', ['knownCapital' => '14000']],
			['Loan::knownCapital.knownBoth', ['knownAt' => '2025-12-15']],
			['Loan::knownCapital.aboveCapital', ['knownAt' => '2025-12-15', 'knownCapital' => '25000']],
			['Loan::knownAt.withinDues', ['knownAt' => '2024-04-01', 'knownCapital' => '14000']],
			['Loan::knownAt.withinDues', ['knownAt' => '2032-04-15', 'knownCapital' => '14000']],
			['Loan::accountLabel.check', ['accountLabel' => str_repeat('1', 300)]],
			['Loan::insurance.check', ['insurance' => '-1']],
			['Loan::fees.check', ['fees' => '-1']],
			['Loan::knownCapital.check', ['knownAt' => '2025-12-15', 'knownCapital' => '-1']],
			['Loan::knownAt.check', ['knownAt' => '2025-13-45', 'knownCapital' => '14000']],
		];

		foreach($cases as [$fail, $input]) {

			$fw = $this->build($this->input($input));

			$this->assertTrue($fw->has($fail), $fail.' pour '.json_encode($input));

		}

	}

	/** Un formulaire envoyé vide refuse chaque champ une fois, et non une fois par liste qui le nomme. */
	public function testTheEmptyEntry(): void {

		$fw = $this->build(array_map(fn() => '', $this->input()));

		$names = array_column($fw->get(), 1);

		$this->assertEquals(1, count(array_keys($names, 'Loan::name.check')), 'le libellé est refusé une seule fois');
		$this->assertEquals(count($names), count(array_unique($names)), 'aucun refus en double');

	}

	/** CL-23 : aux bornes du schéma, le tableau le plus lourd se calcule, en centimes et dans le calendrier. */
	public function testTheSchemaBounds(): void {

		$eLoan = new Loan();

		$this->assertTrue($this->build($this->input([
			'capital' => '99999999.99', 'rate' => '20', 'dues' => '600', 'frequency' => Loan::YEARLY,
			'releasedAt' => '2026-01-15', 'firstDueAt' => '2027-01-15', 'deferral' => '60', 'deferralType' => Loan::TOTAL,
		]), $eLoan)->ok(), 'les bornes sont acceptées');

		// Le contrat se saisit sans solde : le formulaire de création ne porte pas la date du remboursement
		$eLoan['endedAt'] = NULL;

		$table = \loan\ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(600, count($table), 'toutes les échéances');
		$this->assertEquals('2626-01-15', $table[599]['date'], 'la dernière échéance reste dans le calendrier');
		$this->assertEquals(0.0, $table[599]['remaining'], 'et solde l\'emprunt');

	}

	public function testWhatTheEntryAccepts(): void {

		$eLoan = new Loan();
		$this->assertTrue($this->build($this->input(['accountLabel' => '']), $eLoan)->ok(), 'le compte est facultatif');
		$this->assertEquals(NULL, $eLoan['accountLabel'], 'et reste vide');

		$this->assertTrue($this->build($this->input(['rate' => '0']))->ok(), 'un prêt à taux zéro');

		$eLoan = new Loan();
		$this->assertTrue($this->build($this->input(['deferral' => '6', 'deferralType' => Loan::PARTIAL]), $eLoan)->ok(), 'un différé partiel');
		$this->assertEquals(Loan::PARTIAL, $eLoan['deferralType'], 'garde son type');

		$eLoan = new Loan();
		$this->assertTrue($this->build($this->input(['deferral' => '0', 'deferralType' => Loan::TOTAL]), $eLoan)->ok(), 'un type posté sans différé');
		$this->assertEquals(NULL, $eLoan['deferralType'], 'est effacé');

		$this->assertTrue($this->build($this->input(['knownAt' => '2025-12-15', 'knownCapital' => '14000']))->ok(), 'un emprunt déjà commencé');

		// Un différé total capitalise les intérêts : le capital restant dû peut dépasser le capital emprunté
		$this->assertTrue($this->build($this->input(['deferral' => '12', 'deferralType' => Loan::TOTAL, 'knownAt' => '2025-01-15', 'knownCapital' => '20500']))->ok(), 'au-dessus du capital après un différé total');

	}

	/** Un envisagé devient signé par son propre geste, une seule fois ; la modification ne change pas le statut. */
	public function testTheSignedContract(): void {

		$eLoan = $this->create(['status' => Loan::PLANNED]);

		$this->assertTrue($eLoan->acceptSign(), 'un envisagé se signe');
		$this->assertFalse(in_array('status', LoanLib::getPropertiesUpdate()($eLoan)), 'la modification ne touche pas au statut');

		LoanLib::sign($eLoan);

		$eLoanRead = LoanLib::getById($eLoan['id']);

		$this->assertEquals(Loan::SIGNED, $eLoanRead['status'], 'le contrat est signé');
		$this->assertFalse($eLoanRead->acceptSign(), 'et ne se signe plus');
		$this->assertTrue($eLoanRead['updatedAt'] !== NULL, 'la modification est datée');

	}

	/**
	 * Le compte d'emprunt ne se choisit qu'en comptabilité : au livre des recettes, il ne fait pas partie des
	 * propriétés construites, et un compte posté est ignoré.
	 */
	public function testTheAccountByRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');

			$this->setAccountingMode($accountingMode);

			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->assertEquals($isAccounting, LoanLib::acceptAccount(LoanLib::getFinancialYear(\structure\Structure::getConnected())), $label.' : le compte se choisit');

			$eLoan = new Loan();
			$fw = $this->build($this->input(), $eLoan);

			$this->assertTrue($fw->ok(), $label.' : la saisie passe');
			$this->assertEquals($isAccounting ? '16400000' : NULL, $eLoan->offsetExists('accountLabel') ? $eLoan['accountLabel'] : NULL, $label.' : le compte posté');

		});

	}

	/**
	 * C5 : le compte des prélèvements et la banque suivent le compte d'emprunt, absents au livre des recettes
	 * comme sans comptabilité.
	 */
	public function testTheBankFieldsByRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');

			$this->setAccountingMode($accountingMode);

			$properties = LoanLib::getPropertiesCreate()(new Loan(['eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected())]));
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->assertEquals($isAccounting, in_array('bankAccount', $properties), $label.' : le compte des prélèvements se choisit');
			$this->assertEquals($isAccounting, in_array('thirdParty', $properties), $label.' : la banque se choisit');

		});

		\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

		try {
			$properties = LoanLib::getPropertiesCreate()(new Loan(['eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected())]));
			$this->assertEquals([], array_intersect(['bankAccount', 'thirdParty'], $properties), 'sans comptabilité, ni l\'un ni l\'autre');
		} finally {
			\structure\FeatureLib::forget(\structure\Structure::getConnected());
		}

	}

	/** Un compte actif et un tiers de la structure ; un compte désactivé reste sur l'emprunt qui le porte déjà. */
	public function testTheBankAccountAndTheBank(): void {

		$eBankAccount = $this->createBankAccount('Compte des prélèvements', \bank\BankAccount::ACTIVE);
		$eBankAccountInactive = $this->createBankAccount('Compte fermé', \bank\BankAccount::INACTIVE);
		$eThirdParty = $this->createThirdParty('Banque des emprunts');

		$eLoan = $this->create(['bankAccount' => $eBankAccount['id'], 'thirdParty' => $eThirdParty['id']]);

		$eLoanRead = LoanLib::getById($eLoan['id']);
		$this->assertEquals($eBankAccount['id'], $eLoanRead['bankAccount']['id'], 'le compte des prélèvements est enregistré');
		$this->assertEquals('Banque des emprunts', $eLoanRead['thirdParty']['name'], 'la banque aussi, avec son nom');

		$this->assertTrue($this->build($this->input(['bankAccount' => '999999']))->has('Loan::bankAccount.unknown'), 'un compte inconnu est refusé');
		$this->assertTrue($this->build($this->input(['bankAccount' => (string)$eBankAccountInactive['id']]))->has('Loan::bankAccount.unknown'), 'un compte désactivé ne se choisit pas');
		$this->assertTrue($this->build($this->input(['thirdParty' => '999999']))->has('Loan::thirdParty.unknown'), 'un tiers inconnu est refusé');
		$this->assertTrue($this->build($this->input(['bankAccount' => '', 'thirdParty' => '']))->ok(), 'l\'un et l\'autre sont facultatifs');

		$eLoanRead['bankAccount'] = $eBankAccountInactive;
		// Sans build() : le compte vient d'être désactivé, ce qu'aucun formulaire ne pose sur un emprunt
		Loan::model()->update($eLoanRead, ['bankAccount' => $eBankAccountInactive]);

		$eLoanKept = LoanLib::getById($eLoan['id']);
		$this->assertTrue($this->build($this->input(['bankAccount' => (string)$eBankAccountInactive['id']]), $eLoanKept)->ok(), 'l\'emprunt garde le compte désactivé qu\'il porte déjà');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/index:update', ['id' => $eLoan['id']], $dataView), 'le formulaire de modification');
		$this->assertTrue($dataView->e['cBankAccount']->offsetExists($eBankAccountInactive['id']), 'propose ce compte désactivé, que l\'emprunt porte');
		$this->assertTrue($dataView->e['cBankAccount']->offsetExists($eBankAccount['id']), 'avec les comptes actifs');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/index:create', [], $dataView), 'le formulaire de création');
		$this->assertFalse($dataView->e['cBankAccount']->offsetExists($eBankAccountInactive['id']), 'ne propose pas un compte désactivé');

	}

	/** C4 : le compte des prélèvements se propose quand la structure n'en a qu'un actif. */
	public function testTheOnlyBankAccountIsProposed(): void {

		// La transaction du test l'annule : chaque cas part de la structure sans compte bancaire
		\bank\BankAccount::model()->whereId('!=', NULL)->delete();

		$eBankAccount = $this->createBankAccount('Compte courant', \bank\BankAccount::ACTIVE);
		$this->createBankAccount('Compte fermé', \bank\BankAccount::INACTIVE);

		$dataView = new \stdClass();
		$this->executePage('GET', 'loan/index:create', [], $dataView);
		$this->assertEquals($eBankAccount['id'], $dataView->e['bankAccount']['id'], 'le seul compte actif est proposé');
		$this->assertFalse($dataView->e['bankAccountRead'], 'sans se dire lu sur un document');

		$this->createBankAccount('Compte épargne', \bank\BankAccount::ACTIVE);

		$this->executePage('GET', 'loan/index:create', [], $dataView);
		$this->assertTrue($dataView->e['bankAccount']->empty(), 'avec deux comptes actifs, aucun n\'est proposé');

		$eLoan = $this->create(['bankAccount' => '']);
		$this->executePage('GET', 'loan/index:update', ['id' => $eLoan['id']], $dataView);
		$this->assertTrue($dataView->e['bankAccount']->empty(), 'un emprunt existant sans compte n\'en reçoit pas à la modification');

	}

	/**
	 * Un envisagé n'a pas encore de prélèvements : rien ne lui propose de compte, le compte posté avec lui ne
	 * s'écrit pas, et il se choisit une fois le contrat signé.
	 */
	public function testThePlannedLoanHasNoBankAccount(): void {

		// La transaction du test l'annule : la structure n'a que ce compte, que la création proposerait d'office
		\bank\BankAccount::model()->whereId('!=', NULL)->delete();

		$eBankAccount = $this->createBankAccount('Compte courant', \bank\BankAccount::ACTIVE);

		$eLoanNew = new Loan([
			'id' => NULL,
			'status' => Loan::PLANNED,
			'eReading' => new Reading(),
			'bankAccount' => new \bank\BankAccount(),
			'thirdParty' => new \thirdParty\ThirdParty(),
		]);
		LoanLib::prepareForm($eLoanNew, TRUE);
		$this->assertTrue($eLoanNew['bankAccount']->empty(), 'le seul compte actif ne se propose pas à un envisagé');

		$eLoan = $this->create(['status' => Loan::PLANNED, 'bankAccount' => (string)$eBankAccount['id']]);
		$this->assertTrue(LoanLib::getById($eLoan['id'])['bankAccount']->empty(), 'le compte posté à la création d\'un envisagé ne s\'écrit pas');

		$eLoanPlanned = LoanLib::getById($eLoan['id']);
		$fw = $this->build($this->input(['bankAccount' => (string)$eBankAccount['id']]), $eLoanPlanned);
		$this->assertTrue($fw->ok(), 'la modification d\'un envisagé ne se refuse pas pour autant');
		LoanLib::update($eLoanPlanned, LoanLib::getPropertiesUpdate()($eLoanPlanned));
		$this->assertTrue(LoanLib::getById($eLoan['id'])['bankAccount']->empty(), 'ni le compte posté à sa modification, même forgé');

		$dataView = new \stdClass();
		$this->executePage('GET', 'loan/index:update', ['id' => $eLoan['id']], $dataView);
		$this->assertTrue($dataView->e['bankAccount']->empty(), 'la modification d\'un envisagé ne lui propose pas de compte');

		LoanLib::sign(LoanLib::getById($eLoan['id']));

		$eLoanSigned = LoanLib::getById($eLoan['id']);
		$this->assertTrue($eLoanSigned['bankAccount']->empty(), 'signé, il n\'a pas encore de compte');

		$this->build($this->input(['bankAccount' => (string)$eBankAccount['id']]), $eLoanSigned);
		LoanLib::update($eLoanSigned, LoanLib::getPropertiesUpdate()($eLoanSigned));
		$this->assertEquals($eBankAccount['id'], LoanLib::getById($eLoan['id'])['bankAccount']['id'], 'et le choisit après la signature');

	}

	/**
	 * Un compte bancaire supprimé, un tiers supprimé et la remise à zéro de la comptabilité, qui efface tous les
	 * comptes bancaires : l'emprunt reste, sans eux.
	 */
	public function testTheDetachments(): void {

		$eBankAccount = $this->createBankAccount('Compte des prélèvements', \bank\BankAccount::ACTIVE);
		$eThirdParty = $this->createThirdParty('Banque des emprunts');

		$eLoan = $this->create(['bankAccount' => $eBankAccount['id'], 'thirdParty' => $eThirdParty['id']]);
		$eLoanOther = $this->create(['bankAccount' => $eBankAccount['id']]);

		\bank\BankAccountLib::delete($eBankAccount);

		$this->assertTrue(LoanLib::getById($eLoan['id'])['bankAccount']->empty(), 'le compte supprimé quitte l\'emprunt');
		$this->assertTrue(LoanLib::getById($eLoanOther['id'])['bankAccount']->empty(), 'et chaque emprunt qui le portait');

		\thirdParty\ThirdPartyLib::delete($eThirdParty);

		$this->assertTrue(LoanLib::getById($eLoan['id'])['thirdParty']->empty(), 'le tiers supprimé quitte l\'emprunt');

		$eBankAccountReset = $this->createBankAccount('Compte remis à zéro', \bank\BankAccount::ACTIVE);
		$eLoanReset = $this->create(['bankAccount' => $eBankAccountReset['id']]);

		LoanLib::detachBankAccounts();

		$eLoanRead = LoanLib::getById($eLoanReset['id']);
		$this->assertTrue($eLoanRead->notEmpty() and $eLoanRead['bankAccount']->empty(), 'la remise à zéro garde l\'emprunt, sans compte bancaire');

	}

	/** La fiche montre le compte des prélèvements avec son IBAN, qu'elle lit à part de la sélection commune. */
	public function testTheReadShowsTheBankAccount(): void {

		$eBankAccount = $this->createBankAccount('Compte des prélèvements', \bank\BankAccount::ACTIVE, 'FR7630006000011234567890189');

		$eLoan = LoanLib::getById($this->create(['bankAccount' => $eBankAccount['id']])['id']);

		LoanLib::prepareRead($eLoan, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		$this->assertEquals(['Compte des prélèvements', 'FR7630006000011234567890189'], [$eLoan['bankAccount']['description'], $eLoan['bankAccount']['iban']], 'le compte et son IBAN');

	}

	private function createBankAccount(string $description, string $status, ?string $iban = NULL): \bank\BankAccount {

		$eBankAccount = new \bank\BankAccount([
			'description' => $description,
			'status' => $status,
			'iban' => $iban,
		]);

		// Sans build() : le compte n'est que le décor du cas, et un compte désactivé ne se crée pas par un formulaire
		\bank\BankAccountLib::create($eBankAccount);

		return $eBankAccount;

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);

		// Sans build() : il ne vérifierait que le nom, requis et unique, que le cas choisit hors du décor
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/** Q5 : les administrateurs et les comptables ; un comptable en lecture voit sans écrire. */
	public function testTheRights(): void {

		$this->assertTrue(new Loan()->canRead(), 'l\'administrateur lit');
		$this->assertTrue(new Loan()->canWrite(), 'l\'administrateur écrit');

		$this->connectAs(\structure\Role::FULL);
		$this->assertTrue(new Loan()->canRead(), 'le comptable lit');
		$this->assertTrue(new Loan()->canWrite(), 'le comptable écrit');

		$this->connectAs(\structure\Role::LIMITED);
		$this->assertTrue(new Loan()->canRead(), 'le comptable en lecture lit');
		$this->assertFalse(new Loan()->canWrite(), 'sans écrire');
		$this->assertFalse(new Realignment(['loan' => new Loan()])->canWrite(), 'ni recaler');

		$this->connectAs(\structure\Role::DENIED);
		$this->assertFalse(new Loan()->canRead(), 'un membre sans la comptabilité ne lit pas');
		$this->assertFalse(new Loan()->canWrite(), 'ni n\'écrit');

	}

	/**
	 * Les routes de la page, jouées comme une requête : le droit vérifié en tête de page, la phrase sous le
	 * nombre d'échéances, la création, la modification, la signature et la suppression. `ModulePage` lie les
	 * closures de propriétés à la page, ce qu'aucun appel direct au Lib n'éprouve.
	 */
	public function testThePage(): void {

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/index:calculate', $this->input(), $dataView), 'la phrase se calcule');
		$this->assertEquals(248.46, $dataView->payment, 'l\'échéance du contrat, 20 000 € à 4,5 % sur 96 mois');
		$this->assertEquals('2032-03-15', $dataView->lastDueAt, 'et sa dernière date');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/index:calculate', $this->input(['dues' => '']), $dataView), 'un contrat incomplet ne se refuse pas');
		$this->assertEquals(NULL, $dataView->payment, 'la phrase disparaît');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/index:create', []), 'le formulaire de création');

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['status' => Loan::PLANNED])), 'la création');

		$eLoan = Loan::model()
			->select(Loan::getSelection())
			->whereName('Prêt principal')
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertTrue($eLoan->isPlanned(), 'l\'emprunt est créé envisagé');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/index:update', ['id' => $eLoan['id']]), 'le formulaire de modification');
		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/index:doUpdate', $this->input(['id' => $eLoan['id'], 'name' => 'Prêt modifié'])), 'la modification');
		$this->assertEquals('Prêt modifié', LoanLib::getById($eLoan['id'])['name'], 'le libellé est modifié');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/index:doSign', ['id' => $eLoan['id']]), 'la signature');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/index:doSign', ['id' => $eLoan['id']]), 'un contrat signé ne se signe plus');

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doDelete', ['id' => $eLoan['id']]), 'la suppression');
		$this->assertTrue(LoanLib::getById($eLoan['id'])->empty(), 'l\'emprunt est supprimé');

		$this->connectAs(\structure\Role::LIMITED);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', 'loan/index:calculate', $this->input()), 'un comptable en lecture ne calcule pas');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $this->create()['id']]), 'ni ne recale');

		$this->connectAs(\structure\Role::DENIED);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('GET', 'loan/index:create', []), 'un membre sans la comptabilité n\'atteint pas la page');

	}

	/** Le recalage et le solde par leurs routes, jusqu'au refus d'un emprunt soldé. */
	public function testTheRealignmentAndSettlementPages(): void {

		$eLoan = $this->create();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoan['id']], $dataView), 'le formulaire du recalage');
		$this->assertEquals(4.5, $dataView->e['rate'], 'propose le taux qui court');
		$this->assertEquals(['2026-10-22', 65], [$dataView->e['date'], $dataView->e['dues']], 'au jour même, avec les échéances qui restent ce jour-là');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/realignment:calculate', ['loan' => $eLoan['id'], 'date' => '2025-06-15'], $dataView), 'une autre date');
		$this->assertEquals(['rate' => 4.5, 'dues' => 81, 'remaining' => ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($eLoan, new \Collection()), '2025-06-15')], $dataView->proposal, 'change ce que le formulaire propose, avec ce que le tableau actuel donne à cette date');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/realignment:calculate', ['loan' => $eLoan['id'], 'date' => '2025-06-15', 'propose' => '1', 'rate' => '5', 'dues' => '12'], $dataView), 'une autre date proposée');
		$this->assertEquals(['rate', 'dues'], array_values($dataView->proposed), 'propose le taux et les échéances');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/realignment:calculate', ['loan' => $eLoan['id'], 'date' => '2025-06-15', 'propose' => '1', 'capital' => '14000', 'rate' => '5', 'dues' => '12', 'keep' => ['rate']], $dataView), 'un taux changé depuis la date');
		$this->assertEquals(['dues'], array_values($dataView->proposed), 'ne propose que les échéances');
		$this->assertTrue($dataView->payment !== [], 'avec un recalage complet');
		$this->assertEquals(RealignmentLib::getPayment(new Realignment(['id' => NULL, 'loan' => LoanLib::getById($eLoan['id']), 'date' => '2025-06-15', 'capital' => 14000.0, 'rate' => 5.0, 'dues' => 81])), $dataView->payment, 'et calcule l\'échéance au taux de l\'utilisateur');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/realignment:calculate', ['loan' => $eLoan['id'], 'date' => '2025-06-15', 'propose' => '1', 'keep' => ['rate', ['dues']]], $dataView), 'une liste forgée');
		$this->assertEquals(['dues'], array_values($dataView->proposed), 'ne garde que ses noms de champ');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/realignment:calculate', ['loan' => $eLoan['id'], 'date' => '2040-01-01'], $dataView), 'une date refusée');
		$this->assertEquals([], $dataView->proposal, 'ne propose rien');
		$this->assertTrue($dataView->fwDate instanceof \FailWatch, 'et se dit sous la date, comme à l\'envoi');
		$this->assertTrue($dataView->fwDate->has('Realignment::date.withinDues'), 'par le même refus');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/realignment:calculate', ['loan' => $eLoan['id'], 'date' => '2025-06-15'], $dataView), 'une date acceptée de nouveau');
		$this->assertEquals(NULL, $dataView->fwDate, 'ne garde aucun refus');

		$eLoanToday = $this->create();
		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/realignment:doCreate', ['loan' => $eLoanToday['id'], 'date' => '2026-10-22', 'capital' => '10000', 'rate' => '4', 'dues' => '']), 'un recalage au jour même');
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoanToday['id']], $dataView), 'le recalage suivant');
		$this->assertEquals([NULL, NULL], [$dataView->e['date'], $dataView->e['dues']], 'laisse la date à saisir, le jour même étant déjà pris');

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/realignment:doCreate', ['loan' => $eLoan['id'], 'date' => '2025-06-15', 'capital' => '14000', 'rate' => '4.5', 'dues' => '']), 'le recalage');

		$eRealignment = Realignment::model()->select(Realignment::getSelection())->whereLoan($eLoan)->get();
		$this->assertEquals(14000.0, $eRealignment['capital'], 'est enregistré');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/realignment:update', ['id' => $eRealignment['id']], $dataView), 'le formulaire de modification');
		$this->assertEquals([4.5, 81], [$dataView->e['rate'], $dataView->e['dues']], 'montre le taux et les échéances qui courent quand ils sont inchangés');
		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/realignment:doUpdate', ['id' => $eRealignment['id'], 'date' => '2025-06-15', 'capital' => '13500', 'rate' => '5', 'dues' => '']), 'la modification');
		$this->assertEquals(5.0, RealignmentLib::getById($eRealignment['id'])['rate'], 'le taux est modifié');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/index:settle', ['id' => $eLoan['id']], $dataView), 'le formulaire du solde');
		$this->assertEquals('2026-10-22', $dataView->e['settlementAt'], 'propose le jour même');
		$this->assertEquals(NULL, $dataView->e['endedAt'], 'sur un emprunt qui n\'est pas encore soldé');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/index:calculateSettlement', ['id' => $eLoan['id'], 'endedAt' => '2025-06-15'], $dataView), 'ce qui reste dû à la date du solde');
		$this->assertEquals(13500.0, $dataView->settlement, 'le capital recalé ce jour-là');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/index:calculateSettlement', ['id' => $eLoan['id'], 'endedAt' => ''], $dataView), 'une date vide ne se refuse pas');
		$this->assertEquals(NULL, $dataView->settlement, 'la phrase disparaît');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/index:doSettle', ['id' => $eLoan['id'], 'endedAt' => '2026-06-20']), 'le solde');
		$this->assertEquals('2026-06-20', LoanLib::getById($eLoan['id'])['endedAt'], 'est enregistré');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoan['id']]), 'un emprunt soldé ne se recale plus');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/realignment:doDelete', ['id' => $eRealignment['id']]), 'ni ne perd un recalage');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/index:doSettle', ['id' => $eLoan['id'], 'endedAt' => '2026-05-20']), 'la date du solde se change');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/index:doUnsettle', ['id' => $eLoan['id'], 'endedAt' => '2026-06-20']), 'le solde s\'annule');
		$this->assertEquals(NULL, LoanLib::getById($eLoan['id'])['endedAt'], 'l\'emprunt n\'est plus soldé, la date postée avec l\'annulation n\'y fait rien');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/index:doUnsettle', ['id' => $eLoan['id']]), 'un emprunt qui n\'est pas soldé n\'a pas de solde à annuler');
		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'loan/index:doSettle', ['id' => $eLoan['id'], 'endedAt' => '']), 'le solde garde sa date requise');

		$eLoanPlanned = $this->create(['status' => Loan::PLANNED]);
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/index:doSettle', ['id' => $eLoanPlanned['id'], 'endedAt' => '2026-06-20']), 'un envisagé ne se solde pas');

	}

	/** La requête jouée par `\\Page::execute()`, comme `projection\\ProjectionTest::executePage()`. */
	private function executePage(string $method, string $path, array $input, \stdClass &$dataView = new \stdClass()): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		// Comme un formulaire les poste : des chaînes, et des listes de chaînes à toute profondeur pour un champ en `[]`, qu'un POST forgé peut imbriquer
		$cast = function(mixed $value) use (&$cast): array|string {
			return is_array($value) ? array_map($cast, $value) : (string)$value;
		};
		$input = array_map($cast, $input);
		$request = $input + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$request, []];
		} else {
			[$_GET, $_POST] = [[], $request];
		}
		$_REQUEST = $request;

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * Un membre au rôle donné, posé dans le cache de `MemberLib` comme le fait `town\AssetsTest` : les droits se
	 * lisent par la chaîne du produit, sans rôle écrit en base.
	 */
	private function connectAs(string $accounting): void {

		$eUser = new \user\User(['id' => 910600]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => $accounting,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember])] + $property->getValue());

	}

}
?>
