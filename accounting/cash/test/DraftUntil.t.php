<?php
namespace cash;

/**
 * Le brouillard compté dans ce que la caisse doit contenir à la fin d'un exercice.
 *
 * Signalé le 10/10/2026 par une recette à froid sur une structure : un cahier ouvert à 200 € portait au
 * brouillard une dépense de 12 €, et l'écran de clôture annonçait « doit contenir 200,00 € », le
 * solde de la seule dernière ligne validée. Une ligne du brouillard n'a pas de solde tant qu'elle
 * n'est pas validée : `getDraftUntil()` en resomme le mouvement, que la clôture ajoute au solde.
 *
 * F1 n'a aucun cahier : chaque test pose le sien dans la transaction de la méthode.
 *
 * Lancement : dev/test package=cash file=DraftUntil
 */
class DraftUntilTest extends \account\AccountingTest {

	private const END_DATE = '2025-12-31';

	public function testDraftIsSignedAndBoundedByDate(): void {

		$eRegister = $this->createRegister();

		$this->createCash($eRegister, '2025-01-01', Cash::CREDIT, 200.0, Cash::VALID);
		$this->createCash($eRegister, '2025-06-14', Cash::DEBIT, 12.0, Cash::DRAFT);
		$this->createCash($eRegister, '2025-08-02', Cash::CREDIT, 5.0, Cash::DRAFT);
		$this->createCash($eRegister, '2025-09-01', Cash::DEBIT, 40.0, Cash::DELETED);
		$this->createCash($eRegister, '2026-01-05', Cash::DEBIT, 30.0, Cash::DRAFT);

		$drafts = CashLib::getDraftUntil(new \Collection([$eRegister['id'] => $eRegister]), self::END_DATE);

		$this->assertEquals(-7.0, $drafts[$eRegister['id']], 'une dépense compte en moins, une recette en plus, ni une ligne supprimée ni une ligne datée après la fin d\'exercice');

	}

	public function testRegisterWithoutDraftCountsZero(): void {

		$eRegister = $this->createRegister();

		$this->createCash($eRegister, '2025-01-01', Cash::CREDIT, 200.0, Cash::VALID);

		$drafts = CashLib::getDraftUntil(new \Collection([$eRegister['id'] => $eRegister]), self::END_DATE);

		$this->assertEquals(0.0, $drafts[$eRegister['id']], 'un cahier sans brouillard a sa clé, à zéro');

	}

	/** La phrase ne parle du brouillard que lorsqu'il change le montant. */
	public function testCountSaysWhenDraftIsCounted(): void {

		$eRegister = $this->createRegister();

		$withDraft = $this->renderCount($eRegister, 188.0, -12.0);
		$withoutDraft = $this->renderCount($eRegister, 188.0, 0.0);

		$this->assertTrue($withDraft !== $withoutDraft, 'au même montant, la phrase change selon que le brouillard compte ou non');

	}

	/**
	 * `RegisterLib::create()` pose le cahier comme le formulaire, sans son `build()`, qui demanderait
	 * des comptes de trésorerie au plan de F1 que ce test ne lit pas.
	 */
	private function createRegister(): Register {

		$eRegister = new Register([
			'paymentMethod' => \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CASH),
			'color' => '#2E7D32',
			'balance' => 200.0,
			'hasAccounts' => FALSE
		]);

		RegisterLib::create($eRegister);

		return $eRegister;

	}

	/**
	 * Une ligne posée directement : `CashLib::create()` demanderait un compte et une date ouverte, et
	 * refuserait le statut voulu, alors que `getDraftUntil()` ne lit que la date, le sens, le montant
	 * et le statut.
	 */
	private function createCash(Register $eRegister, string $date, string $type, float $amount, string $status): void {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => Cash::OTHER,
			'amountIncludingVat' => $amount,
			'description' => 'Opération Ai',
			'status' => $status
		]);

		Cash::model()->insert($eCash);

	}

	private function renderCount(Register $eRegister, float $closingBalance, float $closingDraft): string {

		$eRegister['closingBalance'] = $closingBalance;
		$eRegister['closingDraft'] = $closingDraft;
		$eRegister['canCountCash'] = TRUE;
		$eRegister['paymentMethod'] = \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CASH);

		$method = new \ReflectionMethod(\financialYear\FinancialYearUi::class, 'getCashCount');

		return $method->invoke(
			new \financialYear\FinancialYearUi(),
			\structure\Structure::getConnected(),
			new \financialYear\FinancialYear(['endDate' => self::END_DATE]),
			new \Collection([$eRegister['id'] => $eRegister])
		);

	}

}
?>
