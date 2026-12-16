<?php
namespace vat;

/**
 * Le lien d'une déclaration dans l'onglet « Historique » ouvre sa propre période.
 *
 * La page de la déclaration calcule le contrôle, les cases verrouillées, les valeurs comptables et les écritures
 * changées sur la période que désigne `from`, et ne se réaligne sur la déclaration qu'ensuite (vat.p.php, onglet
 * cerfa). Un lien sans `from` ouvrait donc une déclaration passée avec les calculs de la période courante. Le
 * test lit le seul paramètre `from` du lien, attribut dont dépend ce calcul, puis vérifie que la page le
 * retrouve parmi ses périodes.
 *
 * Test unitaire, sans base de données : périodes et déclarations sont montées en mémoire.
 *
 * Lancement : dev/test package=vat file=HistoryLink
 */
class HistoryLinkTest extends \Test {

	private function period(string $from, string $to, string $limit): array {
		return ['from' => $from, 'to' => $to, 'limit' => $limit];
	}

	private function declaration(int $id, array $period, ?string $declaredAt): Declaration {

		$eUser = new \user\User(['id' => 1, 'firstName' => 'Test', 'lastName' => 'Historique']);

		return new Declaration([
			'id' => $id,
			'from' => $period['from'],
			'to' => $period['to'],
			'limit' => $period['limit'],
			'status' => ($declaredAt === NULL) ? Declaration::DRAFT : Declaration::DECLARED,
			'data' => [],
			'createdAt' => $period['to'].' 12:00:00',
			'createdBy' => $eUser,
			'declaredAt' => $declaredAt,
			'declaredBy' => ($declaredAt === NULL) ? new \user\User() : $eUser,
			'accountedAt' => NULL,
			'accountedBy' => new \user\User(),
			'financialYear' => new \financialYear\FinancialYear(['id' => 1, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]),
		]);

	}

	public function testHistoryLinkCarriesThePeriod(): void {

		$this->setClock('2026-11-08 10:00:00');

		$periodPast = $this->period('2026-07-01', '2026-09-30', '2026-10-24');
		$periodCurrent = $this->period('2026-10-01', '2026-12-31', '2027-01-24');

		$allPeriods = [
			$periodPast['from'].'|'.$periodPast['to'] => $periodPast,
			$periodCurrent['from'].'|'.$periodCurrent['to'] => $periodCurrent,
		];

		$cDeclaration = new \Collection([
			1 => $this->declaration(1, $periodPast, '2026-10-20 09:00:00'),
		]);

		$html = new DeclarationUi()->getHistory(new \structure\Structure(['id' => 1]), $cDeclaration, $allPeriods, withAccounted: TRUE);

		$this->assertTrue((bool)preg_match_all('/href="([^"]*tab=cerfa[^"]*)"/', $html, $matches), 'l\'Historique porte un lien vers la déclaration');
		$this->assertEquals(1, count($matches[1]), 'un seul lien, celui de la seule déclaration');

		parse_str((string)parse_url(html_entity_decode($matches[1][0]), PHP_URL_QUERY), $query);

		$this->assertEquals($periodPast['from'], $query['from'] ?? NULL, 'le lien désigne la période de la déclaration');
		$this->assertEquals('1', $query['id'] ?? NULL, 'et la déclaration elle-même');
		$this->assertEquals($periodPast, VatLib::extractCurrentPeriod($allPeriods, $query['from']), 'la page ouvre la période de la déclaration, et non la période courante');

	}

}
?>
