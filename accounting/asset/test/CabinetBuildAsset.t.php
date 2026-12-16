<?php
namespace asset;

/**
 * CabinetLib::buildAsset() résout le compte d'une fiche comme l'import d'une reprise résout celui
 * de ses écritures, jusqu'à deux caractères : sans ce dernier cran, la fiche refusait le compte sur
 * lequel le FEC venait d'écrire ses à-nouveaux. Constat sur une structure, le 13/10/2026 : des parts
 * sociales en 263 et 264, que le plan agricole ne détaille pas et que l'import range en 26.
 *
 * Aucune fiche n'est écrite : buildAsset() ne fait que construire.
 *
 * Lancement : dev/test package=asset file=CabinetBuildAsset
 */
class CabinetBuildAssetTest extends \account\AccountingTest {

	private \Collection $cAccountPlan;

	public function setUp(): void {

		parent::setUp();

		$eFinancialYear = \financialYear\FinancialYearLib::getAll()->first();

		$this->eStructure['eFinancialYear'] = $eFinancialYear;
		\structure\Structure::setConnected($this->eStructure);

		$this->cAccountPlan = \account\AccountLib::deferred($this->eStructure, $eFinancialYear);

	}

	/** Une part sociale, que rien n'amortit. */
	private function build(string $account): array {

		return CabinetLib::buildAsset([
			'account' => $account,
			'accountLabel' => $account,
			'description' => 'Parts sociales',
			'value' => 250.0,
			'date' => '2024-05-07',
			'startDate' => '2024-05-07',
			'economicMode' => 'without',
			'fiscalMode' => 'without',
		], $this->cAccountPlan);

	}

	private function hasClass(string $class): bool {
		return $this->cAccountPlan->find(fn($e) => $e['class'] === $class, limit: 1, default: new \account\Account())->notEmpty();
	}

	public function testTwoDigitClassIsTheLastStep(): void {

		$this->assertTrue($this->hasClass('26') and $this->hasClass('261') and $this->hasClass('263') === FALSE, 'le plan porte 26 et 261, pas 263 : le cas ne peut pas être joué');

		[$eAsset, $fails] = $this->build('26300000');

		$this->assertTrue($eAsset !== NULL, 'le compte se résout en 26, refus : '.implode(' | ', $fails ?? []));
		$this->assertEquals('26', $eAsset['accountNumber']);
		$this->assertEquals('26300000', $eAsset['accountLabel'], 'la fiche garde le compte du FEC');

		[$eAsset] = $this->build('26100000');

		$this->assertEquals('261', $eAsset['accountNumber'], 'un compte à trois chiffres reste préféré');

	}

	public function testUnknownBranchIsStillRefused(): void {

		$this->assertTrue($this->hasClass('99') === FALSE and $this->hasClass('999') === FALSE, 'le plan ne porte pas la branche 99 : le cas ne peut pas être joué');

		[$eAsset, $fails] = $this->build('99900000');

		$this->assertTrue($eAsset === NULL);
		$this->assertEquals(['compte 99900000 introuvable dans le plan de l\'exercice'], $fails);

	}

}
?>
