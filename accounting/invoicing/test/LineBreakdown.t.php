<?php
namespace invoicing;

/**
 * Le compte d'une ligne de facture électronique suit la règle du compte de vente (correctif 701,
 * C8 tranchée le 24/09/2026) : au plan agricole et au réel, 701 et ses subdivisions hors 7011 à 7014
 * sont refusés, comme sur la ligne de vente.
 *
 * La liste de la précomptabilité masquait déjà 701, mais un POST direct passait : le refus vit donc
 * dans `build()`, que les quatre chemins de correction du compte empruntent.
 *
 * Le régime se pose sur le dernier exercice ouvert de la structure de référence, celui que la règle
 * lit pour un compte sans date. La transaction de `AccountingTest` le défait.
 *
 * Lancement : dev/test package=invoicing file=LineBreakdown
 */
class LineBreakdownTest extends \account\AccountingTest {

	/** Au réel agricole, 701 et une subdivision hors 7011 à 7014 sont refusés, 7011 et 706 passent. */
	public function testRefusedAtRealRegime(): void {

		$this->setRegime(\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

		$this->assertTrue($this->isRefused('701'), '701 est refusé');
		$this->assertTrue($this->isRefused('70100000'), '701 sur huit chiffres est refusé');
		$this->assertTrue($this->isRefused('701001'), 'une subdivision hors 7011 à 7014 est refusée');
		$this->assertFalse($this->isRefused('7011'), '7011 est accepté');
		$this->assertFalse($this->isRefused('70110100'), 'une subdivision de 7011 est acceptée');
		$this->assertFalse($this->isRefused('706'), 'un autre compte de vente est accepté');

	}

	/** Au micro-BA comme au plan général, rien n'est refusé : la liasse ne ventile pas les ventes. */
	public function testAcceptedOutsideRealAgricultural(): void {

		$this->setRegime(\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::MICRO_BA);

		$this->assertFalse($this->isRefused('701'), '701 est accepté au micro-BA');

		$this->setRegime(\financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

		$this->assertFalse($this->isRefused('701'), '701 est accepté au plan général');

	}

	private function setRegime(string $plan, string $taxSystem): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($eFinancialYear->empty()) {
			throw new \Exception('La structure de référence n\'a aucun exercice ouvert');
		}

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'plan' => $plan,
			'taxSystem' => $taxSystem,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le refus levé est bien celui de la ventilation : c'est lui qui choisit le message affiché. */
	private function isRefused(string $accountNumber): bool {

		$fw = new \FailWatch();

		new Line()->build(['accountNumber'], ['accountNumber' => $accountNumber], new \PropertyList('update'));

		return $fw->has('Line::accountNumber.breakdown');

	}

}
?>
