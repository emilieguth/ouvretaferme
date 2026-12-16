<?php
namespace proof;

/**
 * Les deux traitements d'une dépense sans justificatif (lot 6, L6b du chantier pieces-justificatives,
 * R-63, R-64, R-88, R-93) :
 * - la catégorie juridique décide du compte qui reçoit une dépense hors des charges, le 108 en
 *   entreprise individuelle, un compte d'associé en société, les deux quand elle ne tranche pas ;
 * - le cumul passe en orange à la moitié du seuil, en rouge aux trois quarts, et un seuil à zéro est
 *   toujours rouge ;
 * - la ligne de caisse refuse un traitement inconnu, un compte qui ne va pas avec le traitement, et
 *   une TVA déduite sur une charge sans justificatif ;
 * - une ligne marquée sur un compte 4 autre que le 455 se modifie sans traitement et garde son motif,
 *   et le choix se rouvre dès que le compte posté est une charge (R-100b) ;
 * - la marque d'un groupe d'écritures ne pose la trace que sur la charge sans TVA, et le cumul la lit.
 *
 * Lancement : dev/test package=proof file=WithoutProof
 */
class WithoutProofTest extends ProofFixtureTest {

	const ACCOUNT_SUPPLIER = '401';

	public function testKindFollowsTheLegalCategory(): void {

		foreach([
			[\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, WithoutProofLib::INDIVIDUAL],
			[\structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL, WithoutProofLib::COMPANY],
			[6533, WithoutProofLib::COMPANY],
			[2200, WithoutProofLib::COMPANY],
			[\structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION, WithoutProofLib::COMPANY],
			[\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE, WithoutProofLib::UNKNOWN],
			[9220, WithoutProofLib::UNKNOWN],
			[NULL, WithoutProofLib::UNKNOWN],
		] as [$category, $kind]) {
			$this->assertEquals($kind, WithoutProofLib::getKind(new \structure\Structure(['legalCategory' => $category])), 'catégorie '.json_encode($category));
		}

	}

	public function testNotChargeAccounts(): void {

		foreach([
			'108' => TRUE,
			'10800000' => TRUE,
			'45512' => TRUE,
			'45512000' => TRUE,
			'4553' => TRUE,
			'45530000' => TRUE,
			'4552' => TRUE,
			'4558' => TRUE,
			'455' => FALSE,
			'45500000' => FALSE,
			'4551' => FALSE,
			'45510000' => FALSE,
			'607' => FALSE,
			'512' => FALSE,
		] as $accountNumber => $expected) {
			$this->assertEquals($expected, WithoutProofLib::isNotChargeAccount((string)$accountNumber), 'compte '.$accountNumber);
		}

	}

	/** Un compte courant ouvert à l'associé hors du 4551 (`AccountLib::getAssociate()`) n'est pas une charge : la ligne marquée ne demande pas de TVA. */
	public function testAssociateAccountOutsideThePrincipalAsksNoVat(): void {

		$this->connectAs(\structure\Role::FULL);

		if($this->requireAccount(self::ACCOUNT_PURCHASE) === FALSE) {
			return;
		}

		$eCash = $this->createMissingCash(15.0);

		$eCash['accountNumber'] = self::ACCOUNT_PURCHASE;

		if($this->assertDecorPresent($eCash->requireVat(), 'un achat marqué sans justificatif demande sa TVA sur une charge') === FALSE) {
			return;
		}

		$eCash['accountNumber'] = '4553';

		$this->assertFalse($eCash->requireVat(), 'sur un 4553, pas de TVA');

	}

	public function testLevel(): void {

		$this->assertEquals('normal', WithoutProofLib::getLevel(999.99, 2000), 'sous la moitié du seuil');
		$this->assertEquals('warning', WithoutProofLib::getLevel(1000.0, 2000), 'à la moitié');
		$this->assertEquals('warning', WithoutProofLib::getLevel(1499.99, 2000), 'sous les trois quarts');
		$this->assertEquals('danger', WithoutProofLib::getLevel(1500.0, 2000), 'aux trois quarts');
		$this->assertEquals('normal', WithoutProofLib::getLevel(0.0, 0), 'un seuil à zéro ne signale rien');
		$this->assertEquals('normal', WithoutProofLib::getLevel(5000.0, 0), 'même avec des dépenses');

	}

	public function testCashRefusesWhatDoesNotMatchTheTreatment(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCash = $this->createMissingCash(15.0);

		$this->assertTrue($this->buildWithoutProof($eCash, 'autre', '607', 0.0)->has('Cash::isWithoutProof.cast'), 'un traitement inconnu est refusé');
		$this->assertTrue($this->buildWithoutProof($eCash, WithoutProofLib::CHARGE, '108', 0.0)->has('Cash::isWithoutProof.account'), 'une charge au 108 est refusée');
		$this->assertTrue($this->buildWithoutProof($eCash, WithoutProofLib::NOT_CHARGE, '607', 0.0)->has('Cash::isWithoutProof.account'), 'une dépense hors charges en classe 6 est refusée');
		$this->assertTrue($this->buildWithoutProof($eCash, WithoutProofLib::CHARGE, '607', 20.0)->has('Cash::vatRate.withoutProof'), 'une charge sans justificatif avec TVA déduite est refusée');

		$fw = $this->buildWithoutProof($eCash, WithoutProofLib::CHARGE, '607', 0.0);
		$this->assertTrue($fw->has('Cash::isWithoutProof.account') === FALSE and $fw->has('Cash::vatRate.withoutProof') === FALSE, 'une charge à 0 % passe : '.json_encode($fw->get()));

		$fw = $this->buildWithoutProof($eCash, WithoutProofLib::NOT_CHARGE, '108', NULL);
		$this->assertTrue($fw->has('Cash::isWithoutProof.account') === FALSE, 'le 108 passe hors des charges : '.json_encode($fw->get()));

		foreach(['Cash::isWithoutProof.cast', 'Cash::isWithoutProof.account', 'Cash::vatRate.withoutProof'] as $fail) {
			$this->assertTrue(\cash\AlertUi::getError($fail) !== NULL, $fail.' a son message');
		}

	}

	public function testMarkedLineOutsideTheTreatmentKeepsItsReason(): void {

		$this->connectAs(\structure\Role::FULL);

		if($this->requireAccount(self::ACCOUNT_SUPPLIER) === FALSE) {
			return;
		}

		$eCash = $this->createMissingCash(15.0);
		$eCash['accountNumber'] = self::ACCOUNT_SUPPLIER;

		\cash\CashLib::update($eCash, ['accountNumber']); // Sans build() : il demanderait le traitement que la ligne marquée reçoit encore sur un compte vide

		$eCash = \cash\CashLib::getById($eCash['id']);
		$properties = \cash\CashLib::getPropertiesUpdate()($eCash);

		$fw = new \FailWatch();

		$eCash->build($properties, [
			'date' => $eCash['date'],
			'amountIncludingVat' => '15',
			'accountNumber' => self::ACCOUNT_SUPPLIER,
			'amountExcludingVat' => '15',
			'vatRate' => '0',
			'vat' => '0',
			'description' => 'Avance au fournisseur',
		]);

		$this->assertTrue($fw->ok(), 'elle s\'enregistre sans traitement : '.json_encode($fw->get()));

		\cash\CashLib::update($eCash, $properties);

		$eCash = \cash\CashLib::getById($eCash['id']);

		$this->assertEquals(\cash\Cash::MISSING, $eCash['proofStatus'], 'elle garde sa marque');
		$this->assertEquals(\cash\Cash::LOST, $eCash['proofReason'], 'et son motif');
		$this->assertFalse($eCash['isWithoutProof'], 'sans être passée en charge');

	}

	public function testMarkedLineMovingToAChargeReopensTheChoice(): void {

		$this->connectAs(\structure\Role::FULL);

		if(
			$this->requireAccount(self::ACCOUNT_SUPPLIER) === FALSE or
			$this->requireAccount(self::ACCOUNT_PURCHASE) === FALSE
		) {
			return;
		}

		$eCash = $this->createMissingCash(15.0);
		$eCash['accountNumber'] = self::ACCOUNT_SUPPLIER;

		\cash\CashLib::update($eCash, ['accountNumber']); // Sans build() : il demanderait le traitement que la ligne marquée reçoit encore sur un compte vide

		$input = [
			'accountNumber' => self::ACCOUNT_PURCHASE,
			'amountExcludingVat' => '12.5',
			'vatRate' => '20',
			'vat' => '2.5',
		];

		$fw = $this->buildUpdate(\cash\CashLib::getById($eCash['id']), $input);
		$this->assertTrue($fw->has('Cash::isWithoutProof.cast'), 'du '.self::ACCOUNT_SUPPLIER.' au '.self::ACCOUNT_PURCHASE.', le traitement devient obligatoire : '.json_encode($fw->get()));

		$fw = $this->buildUpdate(\cash\CashLib::getById($eCash['id']), $input + ['isWithoutProof' => WithoutProofLib::CHARGE]);
		$this->assertTrue($fw->has('Cash::vatRate.withoutProof'), 'passée en charge, elle ne déduit pas la TVA');

		$input = ['isWithoutProof' => WithoutProofLib::CHARGE, 'amountExcludingVat' => '15', 'vatRate' => '0', 'vat' => '0'] + $input;

		$eCash = \cash\CashLib::getById($eCash['id']);
		$properties = \cash\CashLib::getPropertiesUpdate()($eCash);

		$fw = $this->buildUpdate($eCash, $input);
		$this->assertTrue($fw->ok(), 'en charge sans TVA, elle s\'enregistre : '.json_encode($fw->get()));

		\cash\CashLib::update($eCash, $properties);

		$eCash = \cash\CashLib::getById($eCash['id']);

		$this->assertEquals(self::ACCOUNT_PURCHASE, $eCash['accountNumber'], 'au compte de charge');
		$this->assertTrue($eCash['isWithoutProof'], 'passée en charge sans justificatif');
		$this->assertEquals(\cash\Cash::LOST, $eCash['proofReason'], 'avec son motif');

	}

	public function testMarkOnlyTouchesTheCharge(): void {

		$this->connectAs(\structure\Role::FULL);

		$eFinancialYear = $this->getFinancialYear();
		$cumulInitial = WithoutProofLib::getCumul($eFinancialYear);

		$hash = $this->createOperationGroup(32.0, 'Achat sans ticket', lines: [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]);

		\journal\OperationLib::markWithoutProof($hash);

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'isWithoutProof'])
			->whereHash($hash)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$isCharge = \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], self::ACCOUNT_PURCHASE);
			$this->assertEquals($isCharge, $eOperation['isWithoutProof'], 'écriture '.$eOperation['accountLabel']);
		}

		$this->assertEquals(round($cumulInitial + 32.0, 2), WithoutProofLib::getCumul($eFinancialYear), 'la charge marquée entre dans le cumul');
		$this->assertEquals($cumulInitial, WithoutProofLib::getCumul($eFinancialYear, $hash), 'le groupe en cours de modification s\'en retire');

	}

	/**
	 * G3-15 : un justificatif qui porte de la TVA, rattaché à une opération passée sans TVA déduite, mène
	 * à la charge de cette opération, avec le bouton pour la modifier tant que l'écriture se modifie.
	 */
	public function testChargeWithoutVatIsFoundFromItsCashflow(): void {

		$this->connectAs(\structure\Role::FULL);

		$hash = $this->createPurchaseGroup(24.0);
		\journal\OperationLib::markWithoutProof($hash);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -24.0, 'Achat sans ticket', $this->getFinancialYear()['startDate']);
		$this->linkCashflow($eCashflow, $hash);

		$eProof = $this->depositOk();
		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'rattaché à l\'opération');

		$eOperation = WithoutProofLib::getChargeOperation($this->reload($eProof));

		$this->assertTrue($eOperation->notEmpty(), 'la charge sans TVA est trouvée');
		$this->assertTrue(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], self::ACCOUNT_PURCHASE), 'c\'est la ligne de charge, pas la banque');

		$eProofGroup = $this->depositOk();
		$this->assertTrue($this->attachOperation($eProofGroup, $this->createPurchaseGroup(12.0))->ok(), 'rattaché à un groupe d\'écritures');
		$this->assertTrue(WithoutProofLib::getChargeOperation($this->reload($eProofGroup))->empty(), 'un groupe d\'écritures n\'a pas de traitement sans justificatif');

		$eProof['eOperationCharge'] = $eOperation;
		$eProof['vat'] = 4.0;

		$h = $this->renderVatBlock($eProof);

		$this->assertTrue(str_contains($h, '/journal/operation:update?structure='.\structure\Structure::getConnected()['id'].'&id='.$eOperation['id'].'"'), 'le bouton ouvre la modification de la charge');

		$eOperation['number'] = 'VAL-1';

		$h = $this->renderVatBlock($eProof);

		$this->assertFalse(str_contains($h, 'operation:update'), 'une écriture validée ne se modifie plus');

	}

	private function renderVatBlock(Proof $eProof): string {

		$method = new \ReflectionMethod(ProofUi::class, 'getWithoutProofVatBlock');

		return $method->invoke(new ProofUi(), $eProof);

	}

	/**
	 * Une ligne d'achat du brouillon, marquée « justificatif manquant », seule à recevoir un traitement,
	 * dans un cahier tenu avec ses comptes : sans eux, la ligne n'a pas de compte à choisir.
	 */
	/** Une ligne pas encore enregistrée se saisit sans le choix du traitement, qui ne vient qu'à la marque. */
	public function testNewCashHasNoTreatment(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCash = new \cash\Cash([
			'register' => $this->createRegisterOpen(100.0, hasAccounts: TRUE),
			'transaction' => new \cash\Transaction(),
			'source' => \cash\Cash::BUY_MANUAL,
			'type' => \cash\Cash::DEBIT,
			'date' => \cash\CashUi::getFirstDate(),
		]);

		\cash\CashLib::fill($eCash);

		$h = new \cash\CashUi()->getFields(new \util\FormUi(), $eCash);

		$this->assertTrue(str_contains($h, 'id="cash-treatment"'), 'le conteneur des comptes et des montants est là');
		$this->assertFalse(str_contains($h, 'withoutProofTreatment'), 'sans l\'adresse qui redessine le traitement');

		$eCashMissing = $this->createMissingCash(9.0);
		\cash\CashLib::fill($eCashMissing);
		\cash\CashLib::fillWithoutProof($eCashMissing, NULL);

		$this->assertTrue(str_contains(new \cash\CashUi()->getFields(new \util\FormUi(), $eCashMissing), 'withoutProofTreatment'), 'une ligne enregistrée la porte');

	}

	private function createMissingCash(float $amount): \cash\Cash {

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0, hasAccounts: TRUE), \cash\Cash::BUY_MANUAL, $amount);

		$eCash['proofStatus'] = \cash\Cash::MISSING;
		$eCash['proofReason'] = \cash\Cash::LOST;

		\cash\CashLib::update($eCash, ['proofStatus', 'proofReason']); // Sans build() : le motif s'éprouve dans ProofReason, ici seule compte la marque

		return \cash\CashLib::getById($eCash['id']);

	}

	/** La ligne construite comme son panneau d'édition la poste, par la liste de CashLib. */
	private function buildUpdate(\cash\Cash $eCash, array $input): \FailWatch {

		$fw = new \FailWatch();

		$eCash->build(\cash\CashLib::getPropertiesUpdate()($eCash), $input + [
			'date' => $eCash['date'],
			'amountIncludingVat' => (string)$eCash['amountIncludingVat'],
			'description' => $eCash['description'],
		]);

		return $fw;

	}

	/** Le compte, le traitement et le taux construits dans l'ordre où le panneau de la ligne les construit. */
	private function buildWithoutProof(\cash\Cash $eCash, string $treatment, string $accountNumber, ?float $vatRate): \FailWatch {

		$fw = new \FailWatch();

		$eCash = \cash\CashLib::getById($eCash['id']);
		$eCash->build(['accountNumber', 'isWithoutProof', 'vatRate'], [
			'isWithoutProof' => $treatment,
			'accountNumber' => $accountNumber,
			'vatRate' => ($vatRate === NULL) ? '' : (string)$vatRate,
		]);

		return $fw;

	}

}
?>
