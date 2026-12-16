<?php
namespace bank;

/**
 * Repartir d'une opération similaire : les opérations déjà affectées qu'on propose dans le champ des
 * trames, le rejeu de leur affectation sur l'opération en cours, et le compte de charge que le même
 * champ propose d'après l'empreinte du libellé (`CashflowLib::suggestChargeAccount()`).
 *
 * La règle de détection est celle validée le 17/10/2026 : même sens, rang d'abord (libellé
 * identique aux chiffres près, même empreinte, même IBAN, même tiers détecté, empreinte voisine),
 * la plus récente ensuite, et la seconde n'est proposée que si ses comptes diffèrent de la première.
 *
 * Toutes les opérations du décor sont datées du même jour : la récence se lit alors à l'ordre de
 * création, ce qui évite qu'une date posée quelques jours plus tôt tombe hors de l'exercice ouvert.
 *
 * Lancement : dev/test package=bank file=CashflowSimilar
 */
class CashflowSimilarTest extends BankFixtureTest {

	/** Un compte de charge du plan agricole, autre que le salaire du décor, pour distinguer deux affectations. */
	private const ACCOUNT_OTHER = '6226';

	/** Un compte de produit qu'une affectation bancaire accepte sans ventilation de vente, contrairement au 701. */
	private const ACCOUNT_PRODUCT = \account\AccountSetting::PRODUCT_OTHER_CLASS;

	private const ACCOUNT_VAT = \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT;

	private const MEMO = 'PRLV SEPA EDF FACTURE 20261017';

	private function requireSimilarDecor(): bool {

		return (
			$this->requireAllocationDecor(-1.0) and
			$this->requireAccount(self::ACCOUNT_OTHER) and
			$this->requireAccount(self::ACCOUNT_PURCHASE)
		);

	}

	/**
	 * Une opération affectée par le formulaire de la banque, comme le produit le fait : c'est
	 * `prepareOperations()` qui pose la contrepartie de banque et les liaisons que la détection lit.
	 *
	 * L'empreinte se pose par le modèle : l'import la calcule (`CashflowLib::getFingerprint()`), le
	 * décor de caisse crée ses opérations sans passer par lui.
	 */
	private function createSimilar(string $memo, float $amount, string $class, float $vatRate = 0.0, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), ?string $fingerprint = NULL): Cashflow {

		$eCashflow = $this->createBankCashflow(($amount < 0) ? Cashflow::DEBIT : Cashflow::CREDIT, $amount, $memo);
		$eCashflow['fingerprint'] = $fingerprint ?? CashflowLib::getFingerprint($eCashflow);

		Cashflow::model()->select('fingerprint')->update($eCashflow);

		$eMethod = $this->getMethod();

		$amountExcludingVat = round(abs($amount) / (1 + $vatRate / 100), 2);

		$_POST = [
			'journalCode' => $this->getJournalCode($amount)['id'],
			'paymentMethod' => $eMethod['id'],
		];

		\journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => $class],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($class)],
			'description' => [0 => $memo],
			'document' => [0 => 'FA-'.uniqid()],
			'thirdParty' => [0 => $eThirdParty->empty() ? '' : $eThirdParty['id']],
			'type' => [0 => ($amount < 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT],
			'amount' => [0 => $amountExcludingVat],
			'vatRate' => [0 => (string)$vatRate],
			'vatValue' => [0 => (string)round(abs($amount) - $amountExcludingVat, 2)],
		], 'create', $eCashflow);

		$_POST = [];

		return CashflowLib::getById($eCashflow['id']);

	}

	/** L'opération en cours, en attente : celle dont on ouvre le panneau d'affectation. */
	private function createWaiting(string $memo, float $amount, ?string $fingerprint = NULL): Cashflow {

		$eCashflow = $this->createBankCashflow(($amount < 0) ? Cashflow::DEBIT : Cashflow::CREDIT, $amount, $memo);
		$eCashflow['fingerprint'] = $fingerprint ?? CashflowLib::getFingerprint($eCashflow);

		Cashflow::model()->select('fingerprint')->update($eCashflow);

		return CashflowLib::getById($eCashflow['id']);

	}

	private function getSimilarIds(Cashflow $eCashflow): array {

		return array_values(CashflowLib::getSimilar($eCashflow, $this->getFinancialYear())->getIds());

	}

	/** Le libellé identique aux chiffres près passe devant une empreinte identique, même plus récente. */
	public function testLabelRankBeatsRecency(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eCashflowLabel = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', -80.00, self::ACCOUNT_SALARY);
		$eCashflowFingerprint = $this->createSimilar('Abonnement energie', -75.00, self::ACCOUNT_OTHER, fingerprint: 'decor similaire');

		$eCashflow = $this->createWaiting(self::MEMO, -82.00, 'decor similaire');

		$this->assertEquals(
			[$eCashflowLabel['id'], $eCashflowFingerprint['id']],
			$this->getSimilarIds($eCashflow),
			'le libellé d\'abord, l\'empreinte ensuite, quel que soit l\'ordre des dates'
		);

	}

	/** À rang égal, la plus récente est proposée la première. */
	public function testRecencyWithinARank(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eCashflowOlder = $this->createSimilar('PRLV SEPA EDF FACTURE 20260817', -80.00, self::ACCOUNT_SALARY);
		$eCashflowNewer = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', -75.00, self::ACCOUNT_OTHER);

		$eCashflow = $this->createWaiting(self::MEMO, -82.00);

		$this->assertEquals(
			[$eCashflowNewer['id'], $eCashflowOlder['id']],
			$this->getSimilarIds($eCashflow),
			'la plus récente d\'abord'
		);

	}

	/** La seconde opération proposée a d'autres comptes que la première, sinon elle la répéterait. */
	public function testSecondHasOtherAccounts(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eCashflowOther = $this->createSimilar('PRLV SEPA EDF FACTURE 20260717', -70.00, self::ACCOUNT_OTHER);
		$this->createSimilar('PRLV SEPA EDF FACTURE 20260817', -80.00, self::ACCOUNT_SALARY);
		$eCashflowNewest = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', -75.00, self::ACCOUNT_SALARY);

		$eCashflow = $this->createWaiting(self::MEMO, -82.00);

		$this->assertEquals(
			[$eCashflowNewest['id'], $eCashflowOther['id']],
			$this->getSimilarIds($eCashflow),
			'la seconde de même compte que la première est sautée au profit de la suivante'
		);

	}

	/** Un encaissement au même libellé n'est pas proposé pour un décaissement. */
	public function testOppositeDirectionIsIgnored(): void {

		if($this->requireSimilarDecor() === FALSE or $this->requireAccount((string)self::ACCOUNT_PRODUCT) === FALSE) {
			return;
		}

		$this->createSimilar('PRLV SEPA EDF FACTURE 20260917', 80.00, (string)self::ACCOUNT_PRODUCT);

		$eCashflow = $this->createWaiting(self::MEMO, -82.00);

		$this->assertEquals([], $this->getSimilarIds($eCashflow), 'l\'autre sens n\'est jamais proposé');

	}

	/**
	 * Une opération dont les écritures ne se rejouent pas cède sa place à la suivante : ici une
	 * affectation ouverte en à-nouveau, que le brouillon refuse (`PatternDraftLib::OPENING`).
	 */
	public function testRefusedDraftIsSkipped(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eCashflowValid = $this->createSimilar('PRLV SEPA EDF FACTURE 20260817', -80.00, self::ACCOUNT_SALARY);
		$eCashflowRefused = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', -75.00, self::ACCOUNT_OTHER);

		// Aucun geste du produit ne marque à-nouveau une écriture d'affectation bancaire : le refus
		// du brouillon se provoque par le modèle, sur le groupe de l'opération la plus récente
		\journal\Operation::model()
			->whereHash($this->getAllocationHash($eCashflowRefused))
			->update(['isOpening' => TRUE]);

		$eCashflow = $this->createWaiting(self::MEMO, -82.00);

		$this->assertEquals([$eCashflowValid['id']], $this->getSimilarIds($eCashflow), 'la plus récente est refusée, la suivante prend sa place');

		$this->assertTrue(
			CashflowLib::getSimilarById($eCashflow, $eCashflowRefused['id'], $this->getFinancialYear())->empty(),
			'choisie quand même, elle est refusée à l\'application'
		);

	}

	/**
	 * Pose sur une opération ce que l'import relève de la banque : l'IBAN de la contrepartie et le tiers
	 * détecté. Aucun geste du produit ne les écrit sur une opération existante, d'où le modèle.
	 */
	private function setBankDetails(Cashflow $eCashflow, ?string $iban, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): Cashflow {

		$eCashflow['thirdPartyIban'] = $iban;
		$eCashflow['suggestedThirdParty'] = $eThirdParty;

		Cashflow::model()->select(['thirdPartyIban', 'suggestedThirdParty'])->update($eCashflow);

		return CashflowLib::getById($eCashflow['id']);

	}

	/**
	 * Des mots d'empreinte propres au cas, pour qu'aucune opération de la base ne devienne voisine
	 * par hasard.
	 */
	private function getWords(int $count): array {

		$suffix = uniqid();

		return array_map(fn(int $index) => 'mot'.$index.$suffix, range(1, $count));

	}

	/** Le même IBAN passe devant le même tiers détecté, même plus ancien. */
	public function testIbanBeatsThirdParty(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'TEST Détecté '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$iban = 'FR76'.uniqid();

		$eCashflowIban = $this->setBankDetails($this->createSimilar('Virement alpha', -80.00, self::ACCOUNT_SALARY, fingerprint: implode(' ', $this->getWords(1))), $iban);
		$eCashflowThirdParty = $this->setBankDetails($this->createSimilar('Virement bravo', -75.00, self::ACCOUNT_OTHER, fingerprint: implode(' ', $this->getWords(1))), NULL, $eThirdParty);

		$eCashflow = $this->setBankDetails($this->createWaiting('Virement charlie', -82.00, implode(' ', $this->getWords(1))), $iban, $eThirdParty);

		$this->assertEquals(
			[$eCashflowIban['id'], $eCashflowThirdParty['id']],
			$this->getSimilarIds($eCashflow),
			'l\'IBAN d\'abord, le tiers détecté ensuite, quel que soit l\'ordre des dates'
		);

	}

	/** Le même tiers détecté passe devant une empreinte voisine, même plus ancien. */
	public function testThirdPartyBeatsNeighbour(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'TEST Détecté '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$words = $this->getWords(4);

		$eCashflowThirdParty = $this->setBankDetails($this->createSimilar('Virement alpha', -80.00, self::ACCOUNT_SALARY, fingerprint: implode(' ', $this->getWords(1))), NULL, $eThirdParty);
		$eCashflowNeighbour = $this->createSimilar('Virement bravo', -75.00, self::ACCOUNT_OTHER, fingerprint: implode(' ', array_slice($words, 0, 3)));

		$eCashflow = $this->setBankDetails($this->createWaiting('Virement charlie', -82.00, implode(' ', $words)), NULL, $eThirdParty);

		$this->assertEquals(
			[$eCashflowThirdParty['id'], $eCashflowNeighbour['id']],
			$this->getSimilarIds($eCashflow),
			'le tiers détecté d\'abord, l\'empreinte voisine ensuite, quel que soit l\'ordre des dates'
		);

	}

	/**
	 * Entre deux empreintes voisines, la plus proche passe devant la plus récente : quatre mots sur cinq
	 * en commun (0,8) contre trois sur cinq (0,6).
	 */
	public function testCloserNeighbourFirst(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$words = $this->getWords(4);
		[$other] = $this->getWords(1);

		$eCashflowCloser = $this->createSimilar('Virement alpha', -80.00, self::ACCOUNT_SALARY, fingerprint: implode(' ', [...$words, $other]));
		$eCashflowFarther = $this->createSimilar('Virement bravo', -75.00, self::ACCOUNT_OTHER, fingerprint: implode(' ', [...array_slice($words, 0, 3), $other]));

		$eCashflow = $this->createWaiting('Virement charlie', -82.00, implode(' ', $words));

		$this->assertEquals(
			[$eCashflowCloser['id'], $eCashflowFarther['id']],
			$this->getSimilarIds($eCashflow),
			'la plus proche d\'abord'
		);

	}

	/** Deux mots sur six en commun (0,33) restent sous le seuil : seule candidate, l'opération n'est pas proposée. */
	public function testNeighbourBelowThreshold(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$words = $this->getWords(4);
		[$other1, $other2] = $this->getWords(2);

		$this->createSimilar('Virement alpha', -80.00, self::ACCOUNT_SALARY, fingerprint: implode(' ', [$words[0], $words[1], $other1, $other2]));

		$eCashflow = $this->createWaiting('Virement bravo', -82.00, implode(' ', $words));

		$this->assertEquals([], $this->getSimilarIds($eCashflow), 'sous le seuil, aucune opération n\'est proposée');

	}

	/** Le choix se revérifie : une opération en attente ou de l'autre sens n'est pas un point de départ. */
	public function testSimilarByIdIsRechecked(): void {

		if($this->requireSimilarDecor() === FALSE or $this->requireAccount((string)self::ACCOUNT_PRODUCT) === FALSE) {
			return;
		}

		$eCashflowValid = $this->createSimilar('PRLV SEPA EDF FACTURE 20260817', -80.00, self::ACCOUNT_SALARY);
		$eCashflowCredit = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', 80.00, (string)self::ACCOUNT_PRODUCT);
		$eCashflowWaiting = $this->createWaiting('PRLV SEPA EDF FACTURE 20260717', -70.00);

		$eCashflow = $this->createWaiting(self::MEMO, -82.00);

		$this->assertEquals($eCashflowValid['id'], CashflowLib::getSimilarById($eCashflow, $eCashflowValid['id'], $this->getFinancialYear())['id'], 'une opération affectée du même sens est acceptée');
		$this->assertTrue(CashflowLib::getSimilarById($eCashflow, $eCashflowCredit['id'], $this->getFinancialYear())->empty(), 'l\'autre sens est refusé');
		$this->assertTrue(CashflowLib::getSimilarById($eCashflow, $eCashflowWaiting['id'], $this->getFinancialYear())->empty(), 'une opération en attente est refusée');
		$this->assertTrue(CashflowLib::getSimilarById($eCashflow, $eCashflow['id'], $this->getFinancialYear())->empty(), 'l\'opération en cours ne se propose pas à elle-même');

	}

	/**
	 * La ventilation rejouée est rapportée au montant de l'opération en cours, dans chacun des quatre
	 * régimes : la jumelle a payé 120 € dont 20 € de TVA à 20 %, l'opération en cours paie 60 €.
	 * Assujettie, la ligne de charge reçoit 50 € et porte 10 € de TVA ; non assujettie, elle reçoit les 60 €.
	 * Le journal de la jumelle est repris, sa pièce comptable ne l'est pas.
	 *
	 * L'assujettissement se passe à `toOperations()`, comme dans `journal/test/Pattern.t.php` :
	 * `replay()` le lit à la date dans l'historique de la configuration, qu'aucune écriture de modèle
	 * ne peut basculer pour la durée d'une transaction sans fausser les dates d'effet de la structure.
	 */
	public function testReplayFollowsTheCurrentAmount(): void {

		if($this->requireSimilarDecor() === FALSE or $this->requireAccount(self::ACCOUNT_VAT) === FALSE) {
			return;
		}

		$eCashflowSimilar = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', -120.00, self::ACCOUNT_PURCHASE, 20.0);
		$eCashflow = $this->createWaiting(self::MEMO, -60.00);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eCashflow, $eCashflowSimilar) {

			$label = '('.$accountingMode.', '.($hasVat ? 'TVA' : 'sans TVA').')';

			\financialYear\FinancialYear::model()
				->whereId($this->getFinancialYear())
				->update(['accountingMode' => $accountingMode]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$eCashflowChosen = CashflowLib::getSimilarById($eCashflow, $eCashflowSimilar['id'], $this->getFinancialYear());

			if($this->assertDecorPresent($eCashflowChosen->notEmpty(), 'l\'affectation à 20 % se rejoue '.$label) === FALSE) {
				return;
			}

			$this->assertEquals(NULL, $eCashflowChosen['ePattern']['document'], 'la pièce de la jumelle n\'est pas recopiée '.$label);
			$this->assertEquals($this->getJournalCode(-1.0)['id'], $eCashflowChosen['ePattern']['eJournalCode']['id'], 'le journal de la jumelle est repris '.$label);

			$cOperation = \journal\PatternLib::toOperations($eCashflowChosen['ePattern'], 60.00, $eCashflow->getMemo(), $eCashflow['date'], $this->getFinancialYear(), $hasVat);

			$this->assertEquals(1, $cOperation->count(), 'une seule ligne de charge, la TVA y est portée '.$label);

			$eOperation = $cOperation->first();

			$this->assertEquals($hasVat ? 50.00 : 60.00, $eOperation['amount'], 'le montant est rapporté aux 60 € de l\'opération en cours '.$label);
			$this->assertEquals($hasVat ? 10.00 : 0.00, $eOperation['vatAmount'], 'la TVA aussi '.$label);
			$this->assertEquals(NULL, $eOperation['document'], 'la pièce de la jumelle n\'est pas recopiée sur l\'écriture '.$label);
			$this->assertEquals($eCashflow->getMemo(), $eOperation['description'], 'le libellé est celui de l\'opération en cours '.$label);

		});

	}

	/** Le tiers de la jumelle est repris ; sans tiers chez elle, celui que la banque a détecté reste. */
	public function testReplayThirdParty(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$eThirdPartySimilar = new \thirdParty\ThirdParty(['name' => 'TEST Similaire '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdPartySimilar);

		$eThirdPartySuggested = new \thirdParty\ThirdParty(['name' => 'TEST Détecté '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdPartySuggested);

		$eCashflowWith = $this->createSimilar('PRLV SEPA EDF FACTURE 20260817', -80.00, self::ACCOUNT_SALARY, eThirdParty: $eThirdPartySimilar);
		$eCashflowWithout = $this->createSimilar('PRLV SEPA EDF FACTURE 20260917', -75.00, self::ACCOUNT_OTHER);

		$eCashflow = $this->createWaiting(self::MEMO, -82.00);

		$replay = function(Cashflow $eCashflowSimilar) use ($eCashflow, $eThirdPartySuggested): \thirdParty\ThirdParty {

			$ePattern = CashflowLib::getSimilarById($eCashflow, $eCashflowSimilar['id'], $this->getFinancialYear())['ePattern'];

			return \journal\PatternLib::replay($ePattern, 82.00, $eCashflow->getMemo(), $eCashflow['date'], $this->getFinancialYear(), eThirdPartySuggested: $eThirdPartySuggested)->first()['thirdParty'];

		};

		$this->assertEquals($eThirdPartySimilar['id'], $replay($eCashflowWith)['id'], 'le tiers de la jumelle passe devant celui que la banque a détecté');
		$this->assertEquals($eThirdPartySuggested['id'], $replay($eCashflowWithout)['id'], 'sans tiers chez la jumelle, celui de la banque reste');

	}

	/**
	 * Le compte proposé par l'empreinte : au moins `SUGGESTION_FINGERPRINT_MIN` lignes de charge, toutes
	 * au même compte. Chaque cas a son empreinte, et l'opération en attente n'a pas de tiers détecté :
	 * le tiers ne peut pas répondre à la place de l'empreinte.
	 */
	public function testChargeAccountByFingerprint(): void {

		if($this->requireSimilarDecor() === FALSE) {
			return;
		}

		$minimum = BankSetting::SUGGESTION_FINGERPRINT_MIN;

		$suggest = function(string $fingerprint, array $accounts): array {

			foreach($accounts as $account) {
				$this->createSimilar('Abonnement energie', -75.00, $account, fingerprint: $fingerprint);
			}

			return CashflowLib::suggestChargeAccount($this->createWaiting(self::MEMO, -82.00, $fingerprint));

		};

		$silence = ['accountLabel' => NULL, 'reason' => NULL];

		$this->assertEquals($silence, $suggest(implode(' ', $this->getWords(2)), array_fill(0, $minimum - 1, self::ACCOUNT_SALARY)), 'sous le nombre de lignes requis, pas de compte');
		$this->assertEquals($silence, $suggest(implode(' ', $this->getWords(2)), [...array_fill(0, $minimum - 1, self::ACCOUNT_SALARY), self::ACCOUNT_OTHER]), 'autant de lignes que le seuil, dont une sur un autre compte, pas de compte');
		$this->assertEquals($silence, $suggest(implode(' ', $this->getWords(2)), [...array_fill(0, $minimum, self::ACCOUNT_SALARY), self::ACCOUNT_OTHER]), 'une ligne sur un autre compte, pas de compte');

		$fingerprint = implode(' ', $this->getWords(2));

		$this->assertEquals(
			['accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_SALARY), 'reason' => $fingerprint],
			$suggest($fingerprint, array_fill(0, $minimum, self::ACCOUNT_SALARY)),
			'toutes les lignes de l\'empreinte au même compte, l\'empreinte pour motif'
		);

	}

}
?>
