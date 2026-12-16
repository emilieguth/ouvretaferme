<?php
namespace proof;

/**
 * Un groupe d'écritures sans pièce dont chaque ligne est liée à beaucoup d'opérations bancaires, comme
 * celui qu'un rapprochement laisse quand il lie chaque opération à toutes les lignes du groupe : 73
 * lignes et 1 045 liens vers 19 opérations bancaires à l'exercice 4 d'une structure, que le point
 * de clôture ne lisait plus (de 164 à 192 s pour `countMissingDocuments()`, au-delà de ce qu'attend le serveur).
 *
 * `OperationLib::getGroupSql()` juge chaque opération bancaire pour chaque lien de chaque ligne du
 * groupe, et `CashflowLib::getNumberedSql()`, corrélée, relisait alors par `hash` le groupe entier de
 * chaque lien de l'opération. Citée sans corrélation, la liste des groupes numérotés se lit une fois.
 *
 * Le coût se borne par le plan et non par une mesure. Sur les quelques lignes d'un décor, l'optimiseur
 * passe d'un lancement à l'autre entre des plans dont les lignes lues varient du simple au trentuple,
 * sous l'ancienne forme comme sous la nouvelle (`production/planning/test/HarvestExplain.t.php` le dit
 * de tout `EXPLAIN` sur un décor). Le plan montre en revanche toujours si une sous-requête est
 * corrélée, et une citation par `EXISTS` sur l'opération bancaire l'est quel que soit le volume.
 *
 * Lancement : dev/test package=proof file=MissingDocumentLinks
 */
class MissingDocumentLinksTest extends ProofFixtureTest {

	const AMOUNT = 42.17;

	/** Les opérations bancaires liées à chaque ligne d'un groupe, une vingtaine comme au cas mesuré. */
	const CASHFLOWS = 20;

	/** Les lignes du petit groupe ; le grand en porte le double. */
	const LINES = 12;

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testGroupLinkedToManyCashflows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->assertEquals(0, \journal\OperationLib::countMissingDocuments($this->eStructure, $eFinancialYear), 'l\'exercice du décor ne porte aucune écriture sans pièce avant le cas');

		[, $cCashflowSmall] = $this->createGroupLinked(self::LINES);
		[$hashLarge] = $this->createGroupLinked(2 * self::LINES);

		$this->assertEquals(3 * self::LINES, \journal\OperationLib::countMissingDocuments($this->eStructure, $eFinancialYear), 'aucune des opérations bancaires ne justifie les deux groupes, dont toutes les lignes manquent de pièce');

		// Une écriture numérotée d'un autre groupe, issue de la première opération bancaire du petit, la
		// justifie, et avec elle tous les groupes qui en sont issus (`CashflowLib::getNumberedSql()`)
		$hashNumbered = $this->createOperationGroup(self::AMOUNT, 'Écriture numérotée issue de la même opération bancaire');
		$this->linkCashflow($cCashflowSmall->first(), $hashNumbered);

		// Sans OperationLib : la référence se saisit avec l'écriture, et seule compte ici la valeur posée
		// sur une ligne du groupe
		\journal\Operation::model()
			->whereHash($hashNumbered)
			->whereType(\journal\Operation::DEBIT)
			->update(['document' => 'FA-DECOR']);

		$this->assertEquals(2 * self::LINES, \journal\OperationLib::countMissingDocuments($this->eStructure, $eFinancialYear), 'le petit groupe est justifié par le numéro, le grand reste à justifier, et le groupe numéroté ne manque de rien');

		$cOperationGroup = \journal\OperationLib::getMissingDocumentGroups($this->eStructure, $eFinancialYear, 10);

		$this->assertEquals([$hashLarge], array_values($cOperationGroup->getColumn('hash')), 'seul le grand groupe est rendu au point de clôture');
		$this->assertEquals(2 * self::LINES, $cOperationGroup->first()['nMissing'], 'avec toutes ses lignes');

		$this->assertNumberedReadOnce($eFinancialYear);

	}

	/**
	 * Chaque sous-requête du compte qui lit les groupes numérotés (préfixe `n`,
	 * `OperationLib::getNumberedHashesSql()`) au chemin de l'opération bancaire est lue une fois pour
	 * toute la requête. Celle de `CashLib::getNumberedSql()` reste corrélée, par l'écriture de caisse
	 * (`accountingHash`), et ne relit qu'un groupe par opération de caisse.
	 *
	 * Le plan se lit sans matérialisation laissée au choix de l'optimiseur (`materialization=off`) : seul
	 * l'indice de `CashflowLib::getNumberedSql()` la demande encore, et le plan ne dépend plus des
	 * statistiques du décor. Le réglage de la session est rendu tel qu'il a été lu.
	 */
	private function assertNumberedReadOnce(\financialYear\FinancialYear $eFinancialYear): void {

		$sql = \journal\Operation::model()
			->select(['count' => new \Sql('COUNT(*)', 'int')])
			->where(\journal\OperationLib::getMissingDocumentSql($this->eStructure))
			->whereFinancialYear($eFinancialYear)
			->getSql('m');

		$pdo = \journal\Operation::model()->pdo();
		$optimizerSwitch = $pdo->query('SELECT @@SESSION.optimizer_switch')->fetchColumn();

		try {
			$pdo->exec('SET SESSION optimizer_switch = \'materialization=off\'');
			$plan = $pdo->query('EXPLAIN FORMAT=TREE '.substr($sql, 1, -1))->fetchAll(\PDO::FETCH_COLUMN);
		} finally {
			$pdo->exec('SET SESSION optimizer_switch = '.$pdo->quote($optimizerSwitch));
		}

		$lines = explode("\n", implode("\n", $plan));

		$indent = fn(string $line): int => strlen($line) - strlen(ltrim($line));

		$modes = [];

		foreach($lines as $position => $line) {

			if(str_contains($line, ' on n1 ') === FALSE) {
				continue;
			}

			// Le bloc qui enferme la lecture au plus près : le premier au-dessus d'elle, moins indenté
			for($above = $position - 1; $above >= 0; $above--) {

				if(
					preg_match('/Select #([0-9]+) \(subquery in condition; ([^)]+)\)/', $lines[$above], $match) and
					$indent($lines[$above]) < $indent($line)
				) {

					$isCash = str_contains(implode("\n", array_slice($lines, $above, $position - $above + 1)), 'accountingHash');

					if($isCash === FALSE) {
						$modes[$match[1]] = $match[2];
					}

					break;

				}

			}

		}

		$this->assertTrue(count($modes) >= 2, 'le plan cite les groupes numérotés aux deux chemins de l\'opération bancaire, lien direct et rapprochement');
		$this->assertEquals([], array_filter($modes, fn(string $mode) => $mode !== 'run only once'), 'chaque sous-requête des groupes numérotés est lue une fois, et non pour chaque opération bancaire jugée');

	}

	/**
	 * Un groupe de `$lines` lignes, chacune liée à `CASHFLOWS` opérations bancaires sans justificatif, et
	 * chaque opération à toutes les lignes du groupe.
	 */
	private function createGroupLinked(int $lines): array {

		$hash = $this->createOperationGroup(self::AMOUNT, 'Écriture rapprochée de plusieurs opérations bancaires', lines: array_map(
			fn(int $position) => ($position % 2 === 0) ?
				[self::ACCOUNT_SALARY, \journal\Operation::DEBIT] :
				[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
			range(0, $lines - 1)
		));

		$cCashflow = new \Collection();

		for($position = 0; $position < self::CASHFLOWS; $position++) {

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération bancaire du décor sans justificatif');
			$this->linkCashflow($eCashflow, $hash);

			$cCashflow[$eCashflow['id']] = $eCashflow;

		}

		return [$hash, $cCashflow];

	}

}
?>
