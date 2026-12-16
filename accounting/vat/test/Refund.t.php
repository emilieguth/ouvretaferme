<?php
namespace vat;

/**
 * La demande de remboursement de crédit de TVA : les refus que le panneau affiche et que « Sauvegarder »
 * oppose, tous rendus par build().
 *
 * Les éléments ne sont jamais écrits, sauf le compte bancaire à créditer, qui doit exister pour être choisi :
 * la transaction du test le retire.
 *
 * Lancement : dev/test package=vat file=Refund
 */
class RefundTest extends \account\AccountingTest {

	private function getDeclaration(string $cerfa, string $to, float $maximum, ?string $event = NULL): Declaration {

		$field = match($cerfa) {
			Declaration::CA12, Declaration::CA12A => '0020',
			Declaration::CA3 => '0705',
		};

		return new Declaration([
			'cerfa' => $cerfa,
			'cerfaYear' => NULL,
			'from' => mb_substr($to, 0, 4).'-01-01',
			'to' => $to,
			'data' => [$field => $maximum],
			'refundEvent' => $event,
		]);

	}

	/**
	 * Une déclaration annuelle dont le maximum remboursable, le solde excédentaire (ligne 35 du 3517-S, ligne 30
	 * du 3517-AGR), additionne le crédit et l'excédent de versement, cases a, b et c du cadre VII du 3517-S,
	 * lignes 42, 43 et 44 du 3517-AGR.
	 */
	private function getDeclarationWithExcess(string $cerfa, float $credit, float $excess, ?string $event = NULL): Declaration {

		return new Declaration([
			'cerfa' => $cerfa,
			'cerfaYear' => NULL,
			'from' => '2025-01-01',
			'to' => '2025-12-31',
			'data' => ['0020' => $credit + $excess, 'reimburse-a' => $credit, 'reimburse-b' => $excess, 'reimburse-c' => $credit + $excess],
			'refundEvent' => $event,
		]);

	}

	private function buildAmount(Declaration $eDeclaration, int $amount, string $property = 'refundAmount'): \FailWatch {

		$fw = new \FailWatch();

		$eDeclaration->build([$property], [$property => $amount]);

		return $fw;

	}

	public function testAmountAboveCreditIsRefused(): void {

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA12, '2025-12-31', 10519), 20000);

		$this->assertEquals(TRUE, $fw->has('Declaration::refundAmount.tooHigh'), 'au-delà du crédit remboursable');
		$this->assertEquals('Maximum 10 519 €, le crédit remboursable', $this->getMessage($fw), 'le message dit le crédit');

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA12, '2025-12-31', 10519), 10519);
		$this->assertEquals(TRUE, $fw->ok(), 'le crédit entier se rembourse');

	}

	public function testAnnualMinimumIsLiftedByAnEvent(): void {

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA12A, '2025-12-31', 10519), 100);

		$this->assertEquals(TRUE, $fw->has('Declaration::refundAmount.tooLow'), 'sous 150 € sans situation');
		$this->assertEquals('Minimum 150 €, sauf en cas de cession, cessation, décès ou entrée dans un groupe TVA', $this->getMessage($fw), 'le message dit l\'exception');

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA12A, '2025-12-31', 10519, Declaration::CESSATION), 100);
		$this->assertEquals(TRUE, $fw->ok(), 'une cessation lève le minimum');

	}

	/**
	 * Le minimum ne vise que le crédit : le 3517-AGR le pose sur la ligne 42 et non sur la ligne 43, le
	 * 3517-S sur la case a et non sur la case b, et la notice 3517-AGR-NOT-SD dit l'excédent de versement
	 * remboursable sans condition de montant.
	 */
	public function testExcessIsRefundedWithoutMinimum(): void {

		foreach([Declaration::CA12, Declaration::CA12A] as $cerfa) {

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 0, 100), 100);
			$this->assertEquals(TRUE, $fw->ok(), $cerfa.' : un excédent de 100 € se rembourse seul');

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 100, 300), 400);
			$this->assertEquals(TRUE, $fw->has('Declaration::refundAmount.tooLow'), $cerfa.' : un crédit de 100 € ne se rembourse pas avec l\'excédent');
			$this->assertEquals('Maximum 300 €, l\'excédent de versement, le crédit ne se remboursant qu\'à partir de 150 € sauf en cas de cession, cessation, décès ou entrée dans un groupe TVA', $this->getMessage($fw), $cerfa.' : le message dit l\'excédent');

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 100, 300), 300);
			$this->assertEquals(TRUE, $fw->ok(), $cerfa.' : l\'excédent de 300 € se rembourse sans le crédit');

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 100, 300, Declaration::TRANSFER), 400);
			$this->assertEquals(TRUE, $fw->ok(), $cerfa.' : une cession lève le minimum du crédit');

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 1000, 300), 350);
			$this->assertEquals(TRUE, $fw->has('Declaration::refundAmount.tooLow'), $cerfa.' : 50 € de crédit au-delà de l\'excédent');
			$this->assertEquals('Au plus 300 €, l\'excédent de versement, ou au moins 450 €, le crédit ne se remboursant qu\'à partir de 150 € sauf en cas de cession, cessation, décès ou entrée dans un groupe TVA', $this->getMessage($fw), $cerfa.' : le message dit les deux bornes');

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 1000, 300), 350, 'refundRequested');
			$this->assertEquals('Au plus 300 € ou au moins 450 €', $this->getMessage($fw), $cerfa.' : la case garde un message court');

			$fw = $this->buildAmount($this->getDeclarationWithExcess($cerfa, 1000, 300), 450);
			$this->assertEquals(TRUE, $fw->ok(), $cerfa.' : 150 € de crédit au-delà de l\'excédent');

		}

	}

	public function testPeriodicMinimumOnCa3(): void {

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA3, '2026-03-31', 6435), 500);
		$this->assertEquals(TRUE, $fw->has('Declaration::refundAmount.tooLow'), 'sous 760 € en cours d\'année');

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA3, '2026-12-31', 6435), 500);
		$this->assertEquals(TRUE, $fw->ok(), 'la CA3 de décembre porte le crédit de l\'année, à partir de 150 €');

	}

	public function testRequestedAmountKeepsTheShortMessage(): void {

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA3, '2026-03-31', 6435), 7000, 'refundRequested');

		$this->assertEquals(TRUE, $fw->has('Declaration::refundRequested.tooHigh'), 'la case refuse au-delà du crédit');
		$this->assertEquals('Maximum 6 435 €', $this->getMessage($fw), 'le message tient dans la case');

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA3, '2026-03-31', 6435), 0, 'refundRequested');
		$this->assertEquals(TRUE, $fw->ok(), 'aucun remboursement n\'est toujours permis dans la case');

		$fw = $this->buildAmount($this->getDeclaration(Declaration::CA3, '2026-03-31', 6435), 0);
		$this->assertEquals(TRUE, $fw->has('Declaration::refundAmount.empty'), 'le panneau demande un montant');

	}

	public function testApplicantAndEventDate(): void {

		$eDeclaration = $this->getDeclaration(Declaration::CA12, '2025-12-31', 10519);

		$fw = new \FailWatch();
		$eDeclaration->build(['refundEvent', 'refundEventDate', 'refundApplicant', 'refundQuality'], ['refundEvent' => Declaration::DEATH, 'refundEventDate' => '', 'refundApplicant' => '', 'refundQuality' => 'Gérante']);

		$this->assertEquals(TRUE, $fw->has('Declaration::refundEventDate.empty'), 'une situation demande sa date');
		$this->assertEquals(TRUE, $fw->has('Declaration::refundApplicant.empty'), 'le demandeur est demandé');
		$this->assertEquals(FALSE, $fw->has('Declaration::refundQuality.empty'), 'la qualité est remplie');

		$eDeclaration = $this->getDeclaration(Declaration::CA12, '2025-12-31', 10519);

		$fw = new \FailWatch();
		$eDeclaration->build(['refundEvent', 'refundEventDate'], ['refundEvent' => '', 'refundEventDate' => '2025-06-30']);

		$this->assertEquals(TRUE, $fw->ok(), 'sans situation, la date ne se demande pas');
		$this->assertEquals(NULL, $eDeclaration['refundEventDate'], 'et une date restée dans le formulaire n\'est pas gardée');

	}

	public function testBankAccountForATransfer(): void {

		$eDeclaration = $this->getDeclaration(Declaration::CA12, '2025-12-31', 10519);

		$fw = new \FailWatch();
		$eDeclaration->build(['refundMethod', 'refundBankAccount'], ['refundMethod' => Declaration::IMPUTATION, 'refundBankAccount' => '1']);

		$this->assertEquals(TRUE, $fw->ok(), 'une imputation ne demande pas de compte');
		$this->assertEquals(TRUE, $eDeclaration['refundBankAccount']->empty(), 'et un compte resté dans le formulaire n\'est pas gardé');

		$eDeclaration = $this->getDeclaration(Declaration::CA12, '2025-12-31', 10519);

		$fw = new \FailWatch();
		$eDeclaration->build(['refundMethod', 'refundBankAccount'], ['refundMethod' => Declaration::BANK, 'refundBankAccount' => '']);

		$this->assertEquals(TRUE, $fw->has('Declaration::refundBankAccount.empty'), 'un versement demande son compte');

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Compte du test de remboursement',
			// Un numéro posé : sans lui, la banque recevrait sa subdivision de 5121, créée au plan, hors du sujet du test
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
		]);

		\bank\BankAccountLib::create($eBankAccount);

		$eDeclaration = $this->getDeclaration(Declaration::CA12, '2025-12-31', 10519);

		$fw = new \FailWatch();
		$eDeclaration->build(['refundMethod', 'refundBankAccount'], ['refundMethod' => Declaration::BANK, 'refundBankAccount' => $eBankAccount['id']]);

		$this->assertEquals(TRUE, $fw->ok(), 'un compte actif se choisit');
		$this->assertEquals(NULL, $eDeclaration['refundBankAccount']['iban'], 'chargé avec son IBAN');

		$eBankAccountIban = DeclarationLib::buildRefundIban($eDeclaration, ['iban' => 'fr76 3000 6000 0112 3456 7890 189']);

		$this->assertEquals(TRUE, $fw->ok(), 'l\'IBAN saisi est accepté');
		$this->assertEquals('FR7630006000011234567890189', $eBankAccountIban['iban'], 'et normalisé');

	}

	/**
	 * Une déclaration 2025 au crédit de 10 519 €, entièrement demandé en remboursement, enregistrée par le
	 * Lib comme le formulaire en mode expert, qui garde les cases telles quelles. Le décor ne porte aucune
	 * déclaration, ni les réglages de TVA sans lesquels elle ne s'enregistre pas.
	 */
	private function createDeclarationWithCredit(): Declaration {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		if($eFinancialYear->empty()) {
			throw new \Exception('F1 ne porte pas d\'exercice 2025, que le décor (FixtureLib) pose : le cas ne peut pas être joué');
		}

		\journal\HistoryFixtureTest::vatSettings($eStructure, $eFinancialYear);

		// Le décor clôt 2025, et la demande ne s'enregistre que sur un exercice ouvert (Declaration::acceptRefund())
		\financialYear\FinancialYearLib::reopen($eFinancialYear);

		DeclarationLib::saveCerfa($eStructure, $eFinancialYear, '2025-01-01', '2025-12-31', ['0020' => 10519, 'reimburse-c' => 10519, 'reimburse-d' => 10519], '2026-05-05', expertMode: TRUE);

		return DeclarationLib::getByDates('2025-01-01', '2025-12-31');

	}

	/**
	 * La demande est enregistrée par le Lib, dans la transaction du test : l'IBAN du compte y est figé, et ne
	 * bouge plus quand le compte change d'IBAN puis disparaît.
	 */
	public function testIbanIsFrozenOnTheRequest(): void {

		// saveCerfa() et updateRefund() horodatent au nom de l'utilisateur connecté ; en CLI il n'y en a pas
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

		$eDeclaration = $this->createDeclarationWithCredit();

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Compte supprimé du test de remboursement',
			'accountNumber' => NULL,
			'iban' => 'FR7630006000011234567890189',
			'bic' => 'CEPAFRPP751',
		]);

		\bank\BankAccountLib::create($eBankAccount);

		$properties = ['refundAmount', 'refundApplicant', 'refundQuality', 'refundMethod', 'refundBankAccount'];

		$fw = new \FailWatch();
		$eDeclaration->build($properties, ['refundAmount' => 10519, 'refundApplicant' => 'Camille Roux', 'refundQuality' => 'Gérante', 'refundMethod' => Declaration::BANK, 'refundBankAccount' => $eBankAccount['id']]);
		$this->assertEquals(TRUE, $fw->ok(), 'la demande se construit');

		DeclarationLib::updateRefund($eDeclaration, $properties);

		$this->assertEquals('FR7630006000011234567890189', DeclarationLib::getById($eDeclaration['id'])['refundIban'], 'l\'IBAN du compte est figé sur la demande');
		$this->assertEquals('CEPAFRPP751', DeclarationLib::getById($eDeclaration['id'])['refundBic'], 'son BIC aussi (R-84)');

		$eBankAccount['iban'] = 'DE89370400440532013000';
		$eBankAccount['bic'] = 'COBADEFFXXX';
		\bank\BankAccountLib::update($eBankAccount, ['iban', 'bic']);

		$this->assertEquals('FR7630006000011234567890189', DeclarationLib::getById($eDeclaration['id'])['refundIban'], 'un IBAN corrigé sur le compte ne change pas la demande');
		$this->assertEquals('CEPAFRPP751', DeclarationLib::getById($eDeclaration['id'])['refundBic'], 'un BIC corrigé non plus');

		\bank\BankAccountLib::delete($eBankAccount);

		$eDeclaration = DeclarationLib::getById($eDeclaration['id']);

		$this->assertEquals(TRUE, $eDeclaration['refundBankAccount']->empty(), 'le compte supprimé ne figure plus sur la demande');
		$this->assertEquals('FR7630006000011234567890189', $eDeclaration['refundIban'], 'l\'IBAN déclaré reste');
		$this->assertEquals(TRUE, $eDeclaration->acceptDownloadRefund(), 'et le PDF se télécharge toujours');

	}

	public function testIban(): void {

		foreach([
			'FR76 3000 6000 0112 3456 7890 189' => NULL,
			'DE89370400440532013000' => NULL,
			'FR76 3000 6000 0112 3456 7890 188' => 'BankAccount::iban.checksum',
			'FR76 3000' => 'BankAccount::iban.check',
			'' => 'BankAccount::iban.empty',
		] as $iban => $fail) {

			$eBankAccount = new \bank\BankAccount();

			$fw = new \FailWatch();
			$eBankAccount->build(['iban'], ['iban' => $iban]);

			if($fail === NULL) {
				$this->assertEquals(TRUE, $fw->ok(), $iban.' est valide');
			} else {
				$this->assertEquals(TRUE, $fw->has($fail), $iban.' est refusé par '.$fail);
			}

		}

	}

	/**
	 * Le montant se formate avec des espaces insécables, que les attentes écrivent en espaces simples.
	 */
	private function getMessage(\FailWatch $fw): string {
		return preg_replace('/\s/u', ' ', $fw->format()[0][1]);
	}

}
?>
