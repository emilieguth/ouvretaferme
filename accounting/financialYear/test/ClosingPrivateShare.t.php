<?php
namespace financialYear;

/**
 * La part privée des charges mixtes : les contreparties, les pourcentages saisis ou relus, et les
 * groupes d'écritures qui la sortent, un par charge.
 *
 * Aucune base : la balance, la TVA déduite, les groupes passés et le plan arrivent en argument, comme
 * `ClosingLib::getChecksData()` les donne au point. Les montants attendus sont posés à la main : la
 * part est le pourcentage du solde de la charge (BOI-BIC-CHG-10-10-30-20120912, § 1), et la TVA de la
 * part le même pourcentage de la TVA déduite sur cette charge (CGI, annexe II, art. 206, II), chaque
 * montant arrondi au centime.
 *
 * Le livre des recettes n'a pas de point de part privée : `getChecksData()` le laisse à NULL, et
 * `ClosingChecks` éprouve ce cas.
 *
 * Lancement : dev/test package=financialYear file=ClosingPrivateShare
 */
class ClosingPrivateShareTest extends \Test {

	/** En entreprise individuelle, le 108 seul, sans nom : l'écriture n'a pas d'associé à nommer. */
	public function testPartnersIndividual(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(TRUE), $this->plan());

		$this->assertEquals(['10800000'], array_map(strval(...), array_keys($partners)), 'le compte de l\'exploitant');
		$this->assertEquals('', $partners['10800000']['name'], 'sans nom');

		$this->assertEquals([], ClosingPrivateShareLib::getPartners($this->financialYear(TRUE), new \Collection()), 'sans 108 au plan, aucune colonne');

	}

	/** En société, un compte courant par associé quand le plan les distingue, le 4551 seul sinon. */
	public function testPartnersCompany(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $this->plan());

		$this->assertEquals(['45511000', '45512000'], array_map(strval(...), array_keys($partners)), 'un compte par associé, le 4551 écarté');
		$this->assertEquals(['Compte courant PYD', 'Compte courant KF'], array_column($partners, 'name'), 'nommés par leur compte');

		$cAccount = $this->plan();
		$cAccount['455111'] = new \account\Account(['id' => 455111, 'class' => '455111', 'description' => 'Compte courant PYD bloqué', 'status' => \account\Account::ACTIVE]);
		$cAccount['455112'] = new \account\Account(['id' => 455112, 'class' => '455112', 'description' => 'Compte courant PYD libre', 'status' => \account\Account::ACTIVE]);

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $cAccount);

		$this->assertEquals(['45511100', '45511200', '45512000'], array_map(strval(...), array_keys($partners)), 'un compte qui a des sous-comptes n\'a pas de colonne');

		$cAccount = $this->plan();
		$cAccount->offsetUnset('45511');
		$cAccount->offsetUnset('45512');

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $cAccount);

		$this->assertEquals(['45510000'], array_map(strval(...), array_keys($partners)), 'le 4551 quand le plan ne distingue personne');

	}

	/** Une ligne par sous-compte des charges mixtes, avec sa TVA déduite ; une charge au solde nul ou créditeur n'en a pas. */
	public function testBalances(): void {

		$balances = $this->balances();

		$this->assertEquals(['60613000', '60614000', '61600000'], array_map(strval(...), array_keys($balances)), 'les charges mixtes débitrices, ni le 6063 qui n\'en est pas une, ni le 60615 créditeur');
		$this->assertEquals([50.42, 1389.25, 246.98], array_column($balances, 'total'), 'le solde de chacune');
		$this->assertEquals(['44566000' => 277.81], $balances['60614000']['vat'], 'la TVA déduite sur le carburant');
		$this->assertEquals('61600000', ClosingPrivateShareLib::getInsuranceLine($balances), 'la phrase Madelin sur le 616 faute de 6168');

	}

	/** Un pourcentage hors de l'écran n'entre pas ; la virgule décimale est lue, un champ vide ou nul ne compte pas. */
	public function testPostedRates(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $this->plan());

		$rates = ClosingPrivateShareLib::getPostedRates($this->balances(), $partners, [
			'60613000' => ['45512000' => '20', '45511000' => ''],
			'60614000' => ['45511000' => '12,5', '45512000' => '0', '45519000' => '30'],
			'62600000' => ['45511000' => '50'],
			'61600000' => '10',
		]);

		$this->assertEquals([
			'60613000' => ['45512000' => 20.0],
			'60614000' => ['45511000' => 12.5],
		], $rates);

	}

	/**
	 * Entreprise individuelle : le 108 débité du TTC de la part, la charge créditée du hors taxe, la TVA
	 * créditée de sa part. 1 389,25 × 20 % = 277,85 ; 277,81 × 20 % = 55,562, soit 55,56 ; 246,98 × 10 %
	 * = 24,698, soit 24,70, sans TVA sur une assurance.
	 */
	public function testEntryIndividual(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(TRUE), $this->plan());
		$groups = ClosingPrivateShareLib::getEntryLines($this->balances(), $partners, ['60614000' => ['10800000' => 20.0], '61600000' => ['10800000' => 10.0]], $this->plan());

		$this->assertEquals([
			'60614000' => [
				['10800000', \journal\Operation::DEBIT, 333.41],
				['60614000', \journal\Operation::CREDIT, 277.85],
				['44566000', \journal\Operation::CREDIT, 55.56],
			],
			'61600000' => [
				['10800000', \journal\Operation::DEBIT, 24.70],
				['61600000', \journal\Operation::CREDIT, 24.70],
			],
		], $this->summarize($groups), 'un groupe par charge');

	}

	/**
	 * Société, deux associés sur la même charge : chacun débité du TTC de sa part, la charge et la TVA
	 * créditées de la somme. 1 389,25 × 30 % = 416,775, soit 416,78 ; 277,81 × 30 % = 83,343, soit
	 * 83,34 ; KF débité de 500,12. Le groupe s'équilibre : 333,41 + 500,12 = 694,63 + 138,90.
	 */
	public function testEntryCompany(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $this->plan());
		$groups = ClosingPrivateShareLib::getEntryLines($this->balances(), $partners, ['60614000' => ['45511000' => 20.0, '45512000' => 30.0]], $this->plan());

		$this->assertEquals([
			'60614000' => [
				['45511000', \journal\Operation::DEBIT, 333.41],
				['45512000', \journal\Operation::DEBIT, 500.12],
				['60614000', \journal\Operation::CREDIT, 694.63],
				['44566000', \journal\Operation::CREDIT, 138.90],
			],
		], $this->summarize($groups));

		$this->assertEquals(['Compte courant PYD', 'Compte courant KF', '', ''], array_column($groups['60614000'], 'name'), 'l\'associé nommé sur sa ligne');

	}

	/** Plus de 100 % à toutes les contreparties, ou un pourcentage négatif : la charge est signalée et n'écrit rien. */
	public function testRatesOver(): void {

		$rates = ['60614000' => ['45511000' => 60.0, '45512000' => 50.0], '60613000' => ['45512000' => -5.0], '61600000' => ['45511000' => 100.0]];

		$this->assertEquals(['60614000', '60613000'], ClosingPrivateShareLib::getRatesOver($rates), 'les deux charges refusées, pas celle à 100 %');

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $this->plan());
		$groups = ClosingPrivateShareLib::getEntryLines($this->balances(), $partners, $rates, $this->plan());

		$this->assertEquals(['61600000'], array_map(strval(...), array_keys($groups)), 'seule la charge à 100 % écrit');

	}

	/**
	 * Le groupe passé est la mémoire du pourcentage : 10,08 € crédités sur un solde de 50,42 € avant lui
	 * se relisent 20 %, et non 19,99 %, le rapport exact de deux montants arrondis. Une charge saisie
	 * depuis rouvre le point.
	 */
	public function testReadBackFromWrittenGroup(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $this->plan());

		$cOperationWritten = new \Collection([
			$this->operation('45512000', \journal\Operation::DEBIT, 12.10),
			$this->operation('60613000', \journal\Operation::CREDIT, 10.08),
			$this->operation('44566000', \journal\Operation::CREDIT, 2.02),
		]);

		$trialBalance = $this->trialBalance();
		$trialBalance['60613000']['credit'] = 10.08;

		$balances = ClosingPrivateShareLib::getBalances($trialBalance, $this->vat(), ['60613000' => $cOperationWritten], $this->plan());

		$this->assertEquals(50.42, $balances['60613000']['total'], 'le solde avant la part, reconstitué');

		$writtenRates = ['60613000' => ClosingPrivateShareLib::getWrittenRates($cOperationWritten, '60613000', $balances['60613000']['total'], $partners)];

		$this->assertEquals(['60613000' => ['45512000' => 20.0]], $writtenRates, 'le pourcentage saisi, relu');

		$data = ClosingPrivateShareLib::getEntryData($balances, $partners, $writtenRates, $writtenRates, ['60613000' => $cOperationWritten], $this->plan());

		$this->assertFalse($data['isDiverging'], 'le groupe est à jour');

		// Une facture d'électricité arrivée après la part
		$trialBalance['60613000']['debit'] += 10.00;

		$balances = ClosingPrivateShareLib::getBalances($trialBalance, $this->vat(), ['60613000' => $cOperationWritten], $this->plan());
		$data = ClosingPrivateShareLib::getEntryData($balances, $partners, $writtenRates, $writtenRates, ['60613000' => $cOperationWritten], $this->plan());

		$this->assertTrue($data['isDiverging'], 'la charge arrivée après rouvre le point');

	}

	/** Une charge ramenée à 0 % ne propose plus rien : l'enregistrement retire alors son groupe. */
	public function testChargeBackToZero(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(FALSE), $this->plan());

		$data = ClosingPrivateShareLib::getEntryData($this->balances(), $partners, [], ['60613000' => ['45512000' => 20.0]], [], $this->plan());

		$this->assertEquals([[], []], [$data['entryGroups'], $data['entry']], 'aucun groupe à passer');

	}

	/**
	 * L'exercice précédent prête ses pourcentages : 20 € crédités sur une charge restée à 80 € après la
	 * part valent 20 % ; une charge qui n'est plus mixte cette année n'en reçoit pas.
	 */
	public function testPreviousRates(): void {

		$partners = ClosingPrivateShareLib::getPartners($this->financialYear(TRUE), $this->plan());

		$cOperationPrevious = new \Collection([
			$this->operation('10800000', \journal\Operation::DEBIT, 24.00),
			$this->operation('60614000', \journal\Operation::CREDIT, 20.00),
			$this->operation('44566000', \journal\Operation::CREDIT, 4.00),
		]);

		$rates = ClosingPrivateShareLib::getPreviousRates(
			['60614000' => $cOperationPrevious, '62600000' => $cOperationPrevious],
			['60614000' => 80.0, '62600000' => 80.0],
			$this->balances(),
			$partners
		);

		$this->assertEquals(['60614000' => ['10800000' => 20.0]], $rates);

		$this->assertEquals([], ClosingPrivateShareLib::getPreviousRates([], [], $this->balances(), $partners), 'sans exercice précédent, aucun pourcentage');

	}

	private function financialYear(bool $isIndividual): FinancialYear {

		return new FinancialYear([
			'id' => 1,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => $isIndividual ? \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL : 6533,
		]);

	}

	private function balances(): array {

		return ClosingPrivateShareLib::getBalances($this->trialBalance(), $this->vat(), [], $this->plan());

	}

	private function plan(): \Collection {

		$cAccount = new \Collection();

		foreach([
			'108' => 'Compte de l\'exploitant',
			'4551' => 'Associés - Comptes courants',
			'45511' => 'Compte courant PYD',
			'45512' => 'Compte courant KF',
			'44566' => 'TVA sur autres biens et services',
			'606' => 'Fournitures non stockables',
			'6061' => 'Fournitures non stockables - eau, énergie',
			'6063' => 'Fournitures d\'entretien et petit équipement',
			'616' => 'Primes d\'assurance',
			'626' => 'Frais postaux et de télécommunications',
		] as $class => $description) {
			$cAccount[$class] = new \account\Account(['id' => (int)$class, 'class' => (string)$class, 'description' => $description, 'status' => \account\Account::ACTIVE]);
		}

		return $cAccount;

	}

	private function trialBalance(): array {

		return [
			'60613000' => ['accountLabel' => 'Électricité', 'debit' => 50.42, 'credit' => 0.0],
			'60614000' => ['accountLabel' => 'Carburant non stocké', 'debit' => 1389.25, 'credit' => 0.0],
			'60630000' => ['accountLabel' => 'Petit équipement', 'debit' => 500.00, 'credit' => 0.0],
			'60615000' => ['accountLabel' => 'Eau d\'irrigation', 'debit' => 0.0, 'credit' => 12.00],
			'61600000' => ['accountLabel' => 'Primes d\'assurance', 'debit' => 246.98, 'credit' => 0.0],
		];

	}

	private function vat(): array {

		return [
			'60613000' => ['44566000' => 10.08],
			'60614000' => ['44566000' => 277.81],
		];

	}

	private function summarize(array $groups): array {

		return array_map(fn($lines) => array_map(fn($line) => [(string)$line['accountLabel'], $line['type'], $line['amount']], $lines), $groups);

	}

	private function operation(string $accountLabel, string $type, float $amount): \journal\Operation {

		return new \journal\Operation(['accountLabel' => $accountLabel, 'type' => $type, 'amount' => $amount]);

	}

}
?>
