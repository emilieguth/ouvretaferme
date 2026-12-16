<?php
namespace financialYear;

/**
 * Le bouton de clôture de la synthèse d'un exercice terminé que la clôture refuse encore.
 *
 * Signalé le 10/10/2026 par une recette à froid sur une structure : un exercice terminé et déséquilibré
 * n'avait aucun bouton, ni « Réaliser » (`acceptClose()` le refuse) ni « Simuler » (réservé à un
 * exercice en cours), et rien ne disait pourquoi. Le bouton suit désormais `acceptCloseView()`,
 * l'écran de clôture portant le point bloquant, et le geste final reste refusé.
 *
 * Sur F7 : 2026, premier exercice, dont `acceptCloseView()` ne demande pas d'à-nouveau.
 *
 * Lancement : dev/test package=financialYear file=CloseActionUnbalanced
 */
class CloseActionUnbalancedTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	public function testEndedUnbalancedShowsClose(): void {

		$this->setClock('2027-01-15 10:00:00');

		$eFinancialYear = $this->stageUnbalanced();

		$this->assertTrue($eFinancialYear->acceptCloseView(), 'l\'écran de clôture s\'ouvre');
		$this->assertFalse($eFinancialYear->acceptClose(), 'doClose refuse toujours un exercice déséquilibré');

		[, $nOperationUnbalanced] = \journal\OperationLib::getUnbalanced(new \Search(['financialYear' => $eFinancialYear]));
		$this->assertTrue($nOperationUnbalanced > 0, 'l\'écran de clôture porte le groupe déséquilibré en point bloquant');

		$actions = $this->renderActions($eFinancialYear);

		$this->assertTrue(str_contains($actions, '/financialYear/:close'), 'exercice terminé et déséquilibré : bouton de clôture présent');

	}

	/** En cours d'exercice, rien ne change : la simulation seule. */
	public function testOngoingShowsSimulation(): void {

		$this->setClock('2026-06-15 10:00:00');

		$eFinancialYear = $this->stageUnbalanced();
		$actions = $this->renderActions($eFinancialYear);

		$this->assertTrue(str_contains($actions, '/financialYear/:close'), 'exercice en cours : simulation');

		$this->setClock('2027-01-15 10:00:00');

		$this->assertDiffer($this->closeLink($this->renderActions($eFinancialYear)), $this->closeLink($actions), 'la simulation ne se présente pas comme la clôture d\'un exercice terminé');

	}

	/** Le lien vers l'écran de clôture, seul : simulation et clôture partagent son adresse. */
	private function closeLink(string $actions): ?string {

		return preg_match('#<a href="[^"]*/financialYear/:close[^"]*"[^>]*>.*?</a>#s', $actions, $match) ? $match[0] : NULL;

	}

	/**
	 * Le livre des recettes ne passe pas par la branche d'un exercice terminé et déséquilibré : il garde sa clôture de
	 * l'année, offerte quand rien ne la refuse, jamais le bilan de clôture ni sa simulation. Jusqu'au 29/11/2026, ce
	 * cas ne passait que parce que `closeChecks` manquait au décor, ce qui retirait aussi la clôture de l'année.
	 */
	public function testCashReceiptsShowsNothing(): void {

		$this->setClock('2027-01-15 10:00:00');

		$eFinancialYear = $this->stageUnbalanced();
		$eFinancialYear['accountingMode'] = FinancialYear::CASH_RECEIPTS;

		$actions = $this->renderActions($eFinancialYear);

		$this->assertFalse(str_contains($actions, s("Réaliser le bilan de clôture")), 'livre des recettes : pas de bilan de clôture');
		$this->assertFalse(str_contains($actions, s("Simuler le bilan de clôture")), 'livre des recettes : pas de simulation');

	}

	/**
	 * 2026 ouvert, avec un groupe d'écritures qui n'a qu'un débit.
	 *
	 * Sans build() ni les gestes d'ouverture et de saisie : l'ouverture écrirait un à-nouveau dont un
	 * premier exercice n'a pas besoin, et la saisie refuserait le groupe déséquilibré que le cas éprouve.
	 */
	private function stageUnbalanced(): FinancialYear {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		FinancialYear::model()->update($eFinancialYear, ['openDate' => $eFinancialYear['startDate']]);

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => '616',
			'accountLabel' => '61600000',
			'date' => '2026-03-15',
			'description' => 'Assurance',
			'document' => 'ASS-2026',
			'documentDate' => '2026-03-15',
			'amount' => 120.00,
			'type' => \journal\Operation::DEBIT,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'createdBy' => \user\ConnectionLib::getOnline(),
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		// Les exercices sont mémoïsés par structure : sans ce vidage, la relecture rendrait l'élément
		// d'avant l'écriture
		FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		return $eFinancialYear;

	}

	private function renderActions(FinancialYear $eFinancialYear): string {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		// Les refus de clôture, que la synthèse calcule au livre des recettes seulement (overview/page/index.p.php)
		$eFinancialYear['closeChecks'] = $eFinancialYear->isCashReceipts() ?
			ClosingLib::getCashReceiptsCloseChecks($eStructure, $eFinancialYear, ClosingLib::getCashReceiptsRefusalChecks($eFinancialYear), ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS) :
			[];

		// Chaque cas porte des écritures : l'exercice n'est jamais au démarrage. Le disque de clôture est dans le
		// groupe de ceux qui tiennent les comptes
		return new \ReflectionMethod(FinancialYearUi::class, 'getDiscsManage')->invoke(new FinancialYearUi(), $eFinancialYear, FALSE, FALSE);

	}

	/** Un administrateur en poste de la structure de référence : isRole() lui ouvre tous les rôles. */
	private function getAdministrator(): \user\User {

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		if($eMember->empty()) {
			throw new \Exception('Aucun administrateur en poste sur la structure de référence #'.static::STRUCTURE);
		}

		return $eMember['user'];

	}

}
?>
