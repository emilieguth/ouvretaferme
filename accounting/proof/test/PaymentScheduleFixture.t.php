<?php
namespace proof;

/**
 * Le décor commun des tests d'un échéancier rattaché à ses prélèvements (`PaymentScheduleWriting.t.php`,
 * `PaymentScheduleRejection.t.php`) : le régime de l'exercice, un échéancier lu et ses prélèvements, le
 * panneau d'attribution et la saisie depuis la fiche, tels que les pages les préparent. Le décor vit dans
 * la transaction de chaque test. Abstraite, l'exécuteur la saute.
 */
abstract class PaymentScheduleFixtureTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	const SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;

	public function setUp(): void {
		parent::setUp();
		$this->setClock(self::DATE);
	}

	protected function requireDecor(): bool {

		return (
			$this->requireAllocationDecor(-1.0, self::ACCOUNT_PURCHASE) and
			$this->requireAccount(self::SUPPLIER) and
			$this->assertDecorPresent($this->getMethod()->notEmpty(), 'un moyen de paiement pour l\'attribution')
		);

	}

	/**
	 * Le régime de l'exercice du décor, pour la durée de la transaction. Sans build() : l'écran de l'exercice refuserait
	 * de changer la tenue d'un exercice qui porte des écritures, et le décor passe d'un régime à l'autre.
	 */
	protected function setRegime(string $accountingMode, string $accountingType, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

	/** Un montant par cas, qu'aucune opération de la structure ne porte, pour qu'aucun cas ne se reconnaisse dans un autre. */
	protected function getAmount(): float {

		do {
			$amount = random_int(10000, 99999) / 100;
		} while(\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists());

		return $amount;

	}

	/**
	 * Un échéancier lu, ses valeurs écrites par `ProofLib::update()`, comme la lecture. Sans `build()` : les
	 * échéances ne se saisissent pas, seule la lecture les écrit, et le cas pose exactement celles qu'il éprouve.
	 *
	 * @return array{Proof, \thirdParty\ThirdParty}
	 */
	protected function createSchedule(array $installments, bool $withThirdParty = TRUE, string $nature = Proof::PAYMENT_SCHEDULE, string $date = '2026-07-01'): array {

		$eThirdParty = $withThirdParty
			? $this->createThirdPartyByName('Fournisseur à échéancier '.uniqid())
			: new \thirdParty\ThirdParty();

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $nature;
		$eProof['direction'] = Proof::IN;
		$eProof['number'] = 'ECH-'.mt_rand(1000, 9999);
		$eProof['date'] = $date;
		$eProof['amount'] = round(array_sum(array_column($installments, 'amount')), 2);
		$eProof['currency'] = 'EUR';
		$eProof['installments'] = $installments;
		$eProof['thirdParty'] = $eThirdParty;

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'number', 'date', 'amount', 'currency', 'installments', 'thirdParty']);

		return [$eProof, $eThirdParty];

	}

	/** Le prélèvement d'une échéance, que la banque suggère au fournisseur, rattaché à l'échéancier. */
	protected function createInstallmentCashflow(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $date, float $amount, bool $withMethod = TRUE): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV ECHEANCE '.uniqid(), $date);

		// Par le modèle : le tiers et le moyen de paiement suggérés viennent de l'import du relevé, que le décor ne joue pas
		\bank\Cashflow::model()->update($eCashflow, [
			'suggestedThirdParty' => $eThirdParty,
			'suggestedMethod' => $withMethod ? $this->getMethod() : new \payment\Method(),
		]);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le prélèvement du '.$date.' se rattache à l\'échéancier');

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	/** Le panneau d'attribution tel que la page le prépare, ouvert depuis `$origin` (`bank-history` : la liste de l'import automatique de la banque). */
	protected function getAllocate(\bank\Cashflow $eCashflow, ?string $origin = NULL): array {

		$action = $this->runPage('allocate', 'GET', ['id' => (string)$eCashflow['id']] + (($origin === NULL) ? [] : ['origin' => $origin]), 'bank/cashflow');

		if(($action instanceof \ViewAction) === FALSE) {
			return ['refusal' => get_class($action), 'isWritable' => NULL, 'isInstallmentTaken' => NULL, 'isInstallmentRejected' => NULL, 'lines' => [], 'vat' => []];
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$lines = [];

		foreach($data->cPatternOperation as $eOperation) {
			$lines[] = [$eOperation['accountLabel'] ?? NULL, $eOperation['type'], $eOperation['amount']];
		}

		return [
			'refusal' => $data->proofWriting['refusal'] ?? NULL,
			'isWritable' => $data->proofWriting['isWritable'] ?? NULL,
			'isInstallmentTaken' => $data->proofWriting['isInstallmentTaken'] ?? NULL,
			'isInstallmentRejected' => $data->proofWriting['isInstallmentRejected'] ?? NULL,
			'lines' => $lines,
			'vat' => $this->getVat($data->cPatternOperation),
		];

	}

	/** Le taux, la TVA et le taux gardé de chaque écriture. */
	protected function getVat(\Collection $cOperation): array {

		$vat = [];

		foreach($cOperation as $eOperation) {
			$vat[] = [(float)$eOperation['vatRate'], (float)$eOperation['vatAmount'], $eOperation['vatKept'] ?? NULL];
		}

		return $vat;

	}

	/**
	 * La grille que poste la fiche : la charge au 601 contre le 401 du fournisseur, à la date et au montant donnés,
	 * et la TVA saisie à 20 % sur la charge, au besoin.
	 */
	protected function getJournalInput(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $date, float $amount, string $paidBy, float $vat = 0.0): array {

		return [
			'proof' => (string)$eProof['id'],
			'paidBy' => $paidBy,
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-1.0)['id'],
			'date' => [0 => $date, 1 => $date],
			'accountNumber' => [0 => self::ACCOUNT_PURCHASE, 1 => self::SUPPLIER],
			'accountLabel' => [0 => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), 1 => $eThirdParty->getSupplierAccountLabel()],
			'description' => [0 => 'Échéance', 1 => 'Échéance'],
			'document' => [0 => '', 1 => ''],
			'thirdParty' => [0 => '', 1 => (string)$eThirdParty['id']],
			'type' => [0 => \journal\Operation::DEBIT, 1 => \journal\Operation::CREDIT],
			'amount' => [0 => (string)round($amount - $vat, 2), 1 => (string)$amount],
			'vatRate' => [0 => ($vat === 0.0) ? '0' : '20', 1 => '0'],
			'vatValue' => [0 => (string)$vat, 1 => '0'],
		];

	}

	/** La saisie depuis la fiche, par l'action de la page : les refus, vide quand elle passe. */
	protected function createJournal(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $date, float $amount, float $vat = 0.0): array {

		return $this->getFails($this->runPage('doCreate', 'POST', $this->getJournalInput($eProof, $eThirdParty, $date, $amount, WritingLib::CASHFLOW, $vat)));

	}

	protected function getFails(\Action $action): array {

		if(($action instanceof \FailAction) === FALSE) {
			return [];
		}

		return $this->getFailNames(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action));

	}

	protected function getFailNames(\FailWatch $fw): array {

		return array_values(array_unique(array_map(fn(array $fail) => preg_replace('/^.*\\\\/', '', $fail[1]), $fw->get())));

	}

	/** Les classes et sens des lignes, triés. */
	protected function getLines(\Collection $cOperation): array {

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = [substr($eOperation['accountLabel'], 0, 3), $eOperation['type']];
		}

		sort($lines);

		return $lines;

	}

}
?>
