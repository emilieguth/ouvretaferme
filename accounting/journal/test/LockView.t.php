<?php
namespace journal;

/**
 * Les deux gardes du verrouillage : Operation::acceptLockView() et OperationLib::validateLockUntil().
 *
 * Elles répondent à deux questions différentes, et les confondre a coûté cher. `acceptLockView()`
 * dit si l'écran propose d'ouvrir le panneau ; `validateLockUntil()` dit si les écritures peuvent
 * réellement être verrouillées, ce qui exige en plus leur pièce comptable ou leur justificatif, et
 * s'éprouve dans `MissingDocument`. Le panneau est précisément l'endroit où
 * l'utilisateur apprend que la pièce manque, avec le lien pour retrouver les écritures concernées :
 * fermer la vue sur le critère de l'action supprimait ce message à 13 201 écritures réparties sur
 * 87 structures, dont 17 le perdaient en totalité.
 *
 * Fonction pure, aucune requête : les écritures sont construites en mémoire.
 *
 * Lancement : dev/test package=journal file=LockView
 */
class LockViewTest extends \Test {

	private function operation(string $accountingMode, ?string $document, ?int $number): Operation {

		return new Operation([
			'financialYear' => new \financialYear\FinancialYear([
				'id' => 1,
				'accountingMode' => $accountingMode,
			]),
			'document' => $document,
			'number' => $number,
		]);

	}

	/**
	 * Le cœur de la régression : sans pièce comptable, l'écran propose toujours le panneau, qui dira
	 * ce qui manque. Seule l'action refuse, par `validateLockUntil()`.
	 */
	public function testViewAcceptsOperationWithoutDocument(): void {

		$eOperation = $this->operation(\financialYear\FinancialYear::ACCOUNTING, NULL, NULL);

		$this->assertTrue($eOperation->acceptLockView(), 'le panneau reste proposé sans pièce');

	}

	public function testViewAcceptsOperationWithDocument(): void {

		$eOperation = $this->operation(\financialYear\FinancialYear::ACCOUNTING, 'FA17', NULL);

		$this->assertTrue($eOperation->acceptLockView(), 'panneau proposé');

	}

	/**
	 * Au livre des recettes, le geste n'existe pas : il n'y a ni partie double ni FEC à préparer.
	 */
	public function testViewRefusesCashReceipts(): void {

		$eOperation = $this->operation(\financialYear\FinancialYear::CASH_RECEIPTS, 'FA17', NULL);

		$this->assertFalse($eOperation->acceptLockView(), 'aucun panneau au livre des recettes');

	}

	/**
	 * La numérotation elle-même, gardée à la source.
	 *
	 * `lockUntilDate()` est le seul point du dépôt qui écrit `number`, et le panneau du journal n'est
	 * pas son seul appelant : le « J'ai déclaré sur le site des impôts » de la TVA y mène aussi, sans passer par aucune
	 * des gardes d'écran. Deux structures au livre des recettes y ont vu leurs écritures numérotées
	 * sans jamais avoir demandé de validation.
	 *
	 * La garde est en tête de la méthode, donc ce test n'atteint aucune requête.
	 */
	public function testLockUntilDateRefusesCashReceipts(): void {

		$eFinancialYear = new \financialYear\FinancialYear([
			'id' => 1,
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
		]);

		$this->assertEquals(0, OperationLib::lockUntilDate($eFinancialYear, '2026-12-31', NULL), 'aucune écriture numérotée');

	}

	/**
	 * Une écriture déjà numérotée ne se revalide pas, quel que soit le mode.
	 */
	public function testViewRefusesLockedOperation(): void {

		$eOperation = $this->operation(\financialYear\FinancialYear::ACCOUNTING, 'FA17', 42);

		$this->assertFalse($eOperation->acceptLockView(), 'déjà verrouillée');

	}

}
