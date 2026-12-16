<?php
namespace preaccounting;

/**
 * Le décor commun de la source bancaire : le régime de l'exercice, l'historique d'un libellé, l'opération du
 * mois qui le porte, ses justificatifs et son tiers, et la lecture de la source. La trésorerie et le livre des
 * recettes (`BankHistoryTest`) comme l'engagement (`BankAccrualTest`) le montent sur F1, celui de
 * `BankFixtureTest`.
 */
abstract class BankSourceFixtureTest extends \bank\BankFixtureTest {

	protected const AMOUNT = 42.0;
	protected const VAT_RATE_HISTORY = 20.0;

	/**
	 * L'exercice du décor dans le régime du scénario, le temps de la transaction. L'engagement se demande à part,
	 * `eachRegime()` ne parcourant que la tenue et la TVA.
	 */
	protected function setRegime(string $accountingMode, bool $hasVat, string $accountingType = \financialYear\FinancialYear::CASH): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		// La configuration se mémorise pour le processus : sans l'oublier, la redevabilité du premier régime vaudrait pour tous
		\structure\ConfigurationLib::forget($this->eStructure);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'action de la case, jouée comme le navigateur sous l'auteur du décor ; `$data` reçoit ce que la page y pose. */
	protected function runDecline(\bank\Cashflow $eCashflow, string $from, bool $declined, \stdClass $data): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = ['id' => (string)$eCashflow['id'], 'from' => $from, 'declined' => $declined ? '1' : '0'];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		// L'exercice du décor, que le navigateur passe par la vue de l'utilisateur ; sans lui, la page lit le dernier
		[$_GET, $_POST, $_REQUEST] = [['financialYear' => (string)$this->getFinancialYear()['id']], $input, $input + ['structure' => (string)static::STRUCTURE]];

		try {
			\Page::execute([['preaccounting/bank', 'doDecline', [], NULL]], $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** Un libellé que seul ce scénario porte, en lettres : les chiffres ne comptent pas dans la comparaison. */
	protected function getMemo(): string {

		return 'Prlv decor '.strtr(substr(md5(uniqid('', TRUE)), 0, 12), '0123456789', 'ghijklmnop');

	}

	protected function getPeriod(): array {

		return [\Clock::month().'-01', date('Y-m-t', strtotime(\Clock::date()))];

	}

	/**
	 * Une opération attribuée au panneau, sous le libellé suivi d'un numéro qui change à chaque fois, comme
	 * un prélèvement d'un mois sur l'autre.
	 */
	protected function createHistory(string $memo, string $class, float $vatRate = 0.0): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, $memo.' '.mt_rand(10000, 99999));
		$amountExcludingVat = round(self::AMOUNT / (1 + $vatRate / 100), 2);

		$fw = new \FailWatch();

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'journalCode' => $this->getJournalCode(-1 * self::AMOUNT)['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => $class],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($class)],
			'description' => [0 => $memo],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => \journal\Operation::DEBIT],
			'amount' => [0 => $amountExcludingVat],
			'vatRate' => [0 => $vatRate],
			'vatValue' => [0 => round(self::AMOUNT - $amountExcludingVat, 2)],
			'vatRule' => [0 => ($vatRate > 0) ? \journal\Operation::VAT_STD_DEDUCTIBLE : NULL],
		], 'create', $eCashflow);

		$this->assertTrue($cOperation->notEmpty(), 'l\'attribution de l\'historique s\'écrit : '.$fw);

		return $eCashflow;

	}

	/** Une opération du mois, en attente, sous le libellé de l'historique avec un autre numéro. */
	protected function createCandidate(string $memo, bool $hasMethod = TRUE, string $date = ''): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, $memo.' '.mt_rand(10000, 99999), $date);

		if($hasMethod) {

			$eCashflow['suggestedMethod'] = $this->getMethod();

			// Par le modèle : le moyen se déduit à l'import du relevé, qu'aucun geste ne rejoue sur une opération posée
			\bank\Cashflow::model()->select('suggestedMethod')->update($eCashflow);

		}

		return $eCashflow;

	}

	/**
	 * Un justificatif lu qui confirme l'opération de 42 € du décor : une facture d'achat, son tiers reconnu, un
	 * seul taux dont la base et la TVA font le TTC. Chaque cas en change ce qu'il éprouve.
	 */
	protected function createProof(array $properties = []): \proof\Proof {

		$eProof = new \proof\Proof($properties + [
			'fileName' => 'ticket-decor-'.uniqid().'.pdf',
			'type' => \proof\Proof::PDF,
			'size' => 1000,
			'files' => 1,
			'status' => \proof\Proof::ACTIVE,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \proof\ProofLib::getExpiresAt(\structure\Structure::getConnected(), \Clock::date()),
			'reading' => \proof\Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => \proof\Proof::IN,
			'nature' => \proof\Proof::INVOICE,
			'thirdPartyName' => NULL,
			'number' => '0412',
			'date' => \Clock::date(),
			'amount' => self::AMOUNT,
			'vatByRate' => [['rate' => self::VAT_RATE_HISTORY, 'base' => 35.0, 'amount' => 7.0]],
			'currency' => 'EUR',
			'thirdParty' => $this->createThirdParty(),
			'invoicing' => new \invoicing\Invoicing(),
			'createdAt' => \Clock::datetime(),
		]);

		// Sans `ProofLib::create()` ni `build()` : le dépôt exige ses fichiers et pousse la lecture dans la file,
		// et `build()` refuserait des taux qui ne retombent pas sur le TTC ou une devise hors du code reconnu,
		// quand le cas veut un justificatif déjà lu avec exactement ces valeurs, celles qu'il écarte comprises
		\proof\Proof::model()->insert($eProof);

		return $eProof;

	}

	protected function attachProof(\proof\Proof $eProof, \bank\Cashflow $eCashflow): void {

		$fw = new \FailWatch();

		$eProofCashflow = $this->buildProofCashflow($eProof, $eCashflow);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Rattachement refusé : '.json_encode($fw->get())));

		\proof\CashflowLib::create($eProofCashflow);

	}

	protected function buildProofCashflow(\proof\Proof $eProof, \bank\Cashflow $eCashflow): \proof\Cashflow {

		$eProofCashflow = new \proof\Cashflow();
		$eProofCashflow->build(['proof', 'cashflow'], ['proof' => $eProof['id'], 'cashflow' => $eCashflow['id']], new \PropertyList('create'));

		return $eProofCashflow;

	}

	protected function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur du décor '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique

		return $eThirdParty;

	}

	protected function setSuggestedThirdParty(\bank\Cashflow $eCashflow, \thirdParty\ThirdParty $eThirdParty): void {

		$eCashflow['suggestedThirdParty'] = $eThirdParty;

		// Par le modèle : le tiers se suggère à l'import du relevé, qu'aucun geste ne rejoue sur une opération posée
		\bank\Cashflow::model()->select('suggestedThirdParty')->update($eCashflow);

	}

	protected function getCandidates(string $from, string $to): \Collection {

		return BankLib::getCandidates($this->eStructure, $from, $to, BankLib::getHistory());

	}

	protected function getCandidate(\bank\Cashflow $eCashflow): \bank\Cashflow {

		[$from, $to] = $this->getPeriod();

		$cCashflow = $this->getCandidates($from, $to);

		if($this->assertTrue($cCashflow->offsetExists($eCashflow['id']), 'l\'opération est de la source') === FALSE) {
			return new \bank\Cashflow(['reason' => NULL, 'proposal' => NULL]);
		}

		return $cCashflow[$eCashflow['id']];

	}

	/**
	 * Ce que la source compte pour le mois. La structure hôte peut porter d'autres opérations ce mois-ci, que le
	 * test n'a pas posées : les cas comparent donc le compte avant et après leur geste. Les identifiants des non
	 * proposées en sont retirés, BankHistory les éprouve à part.
	 */
	protected function getCount(string $from, string $to): array {

		$count = BankLib::countByMonth($this->eStructure, $from, $to)[\Clock::month()] ?? ['ready' => 0, 'declined' => 0, 'unproposed' => 0, 'imported' => 0];
		unset($count['unproposedIds']);

		return $count;

	}

	protected function addCount(array $count, int $ready = 0, int $declined = 0, int $unproposed = 0, int $imported = 0): array {

		return [
			'ready' => $count['ready'] + $ready,
			'declined' => $count['declined'] + $declined,
			'unproposed' => $count['unproposed'] + $unproposed,
			'imported' => $count['imported'] + $imported,
		];

	}

	/**
	 * L'import du mois, sur la seule opération du scénario : la structure hôte peut porter d'autres opérations
	 * prêtes ce mois-ci, que le test n'a pas posées. Les autres sont décochées le temps de l'appel.
	 */
	protected function importOnly(\bank\Cashflow $eCashflow, string $from, string $to): int {

		$cCashflowOther = $this->getCandidates($from, $to)->find(fn($e) => $e->is($eCashflow) === FALSE and $e['reason'] === NULL);

		foreach($cCashflowOther as $eCashflowOther) {
			$eCashflowOther['declined'] = TRUE;
			\bank\CashflowLib::update($eCashflowOther, ['declined']);
		}

		return BankLib::import($this->eStructure, $from, $to);

	}

}
?>
