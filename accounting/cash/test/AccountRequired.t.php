<?php
namespace cash;

/**
 * Une opération de caisse dont la source réclame un numéro de compte ne peut pas être créée sans lui,
 * et le refus se voit.
 *
 * Sans compte, FecCashLib ne produit aucune écriture importable pour BUY_MANUAL / SELL_MANUAL / OTHER,
 * et pour BANK_MANUAL hors livre des recettes : l'opération est saisie, puis silencieusement laissée
 * de côté par l'import des mois plus tard. La garde vit dans Cash::build() ; ce test vérifie qu'elle
 * se déclenche et que le message correspondant existe, la clé du match ayant longtemps été
 * `Cash::account.empty` alors que le fail s'appelle `Cash::accountNumber.empty` (refus muet).
 *
 * Lancement : dev/test package=cash file=AccountRequired
 */
class AccountRequiredTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/** Un cahier à comptes, posé dans la transaction : c'est sur lui que la saisie réclame un compte, et un cahier de la structure aurait ses propres lignes. */
	private function getRegister(): Register {
		return $this->once('register', fn() => $this->createRegister(hasAccounts: TRUE));
	}

	/**
	 * Rejoue le POST du panneau de création, date déjà choisie (le formulaire est en deux temps).
	 *
	 * @return \FailWatch de quoi lire le refus
	 */
	private function buildCash(string $source, ?string $accountNumber): \FailWatch {

		$eCash = new Cash([
			'register' => $this->getRegister(),
			'source' => $source,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		$input = [
			'type' => Cash::DEBIT,
			'amountIncludingVat' => 12.34,
			'description' => 'Test',
		];

		if($accountNumber !== NULL) {
			$input['accountNumber'] = $accountNumber;
		}

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $input);

		return $fw;

	}

	public function testBankManualWithoutAccountIsRefused(): void {

		$fw = $this->buildCash(Cash::BANK_MANUAL, NULL);

		$this->assertTrue($fw->ko(), 'un bank-manual sans numéro de compte doit être refusé');
		$this->assertTrue($fw->has('Cash::accountNumber.empty'), 'le refus doit porter le fail accountNumber.empty, lu : '.json_encode($fw->get()));

	}

	/**
	 * Un message peut être une closure, que le cadriciel déballe avec l'élément et la valeur
	 * fautive (Fail::format()). La déballer ici aussi : sans cela l'assertion serait vraie pour
	 * une closure qui ne rend aucun texte, et le test passerait au vert sans message à afficher.
	 */
	public function testRefusalHasAMessage(): void {

		$elements = [
			'Cash::accountNumber.empty' => new Cash(),
			'Cash::accountNumber.account' => new Cash(),
			'Register::accountNumber.accounts' => new Register(),
			'Register::bankAccountNumber.accounts' => new Register(),
			'Register::feeAccountNumber.class' => new Register(['isCashReceipts' => FALSE]),
		];

		foreach($elements as $fqn => $e) {

			$message = AlertUi::getError($fqn);

			if($message instanceof \Closure) {
				$message = $message($e, NULL);
			}

			$this->assertTrue(is_string($message) and $message !== '', 'le fail '.$fqn.' doit avoir un message texte dans cash\AlertUi, lu : '.json_encode($message));

		}

	}

	/**
	 * Le message du refus cite les classes en direct, la validation et l'autocomplétion passent
	 * par CashSetting : rien ne les relie, sinon ce test. Une divergence entre les deux ferait
	 * refuser un compte que l'écran vient de proposer, en citant l'autre.
	 *
	 * Le croisement couvre au passage l'inversion des deux branches de la méthode, qu'une
	 * comparaison de celle-ci à ses propres constantes attraperait aussi mais sans rien dire du
	 * texte affiché.
	 *
	 * Les nombres cités sont extraits puis comparés entiers : une recherche de sous-chaîne
	 * confondrait 62 avec 627, deux classes de charges que le plan porte toutes les deux
	 * (account\AccountSetting).
	 */
	public function testFeeMessageCitesTheClassTheCheckAccepts(): void {

		$message = AlertUi::getError('Register::feeAccountNumber.class');

		foreach([TRUE, FALSE] as $isCashReceipts) {

			$text = $message(new Register(['isCashReceipts' => $isCashReceipts]), NULL);

			$cited = (string)CashSetting::getFeeAccountClass($isCashReceipts);
			$other = (string)CashSetting::getFeeAccountClass($isCashReceipts === FALSE);

			preg_match_all('/\d+/', $text, $matches);

			$this->assertTrue(in_array($cited, $matches[0], TRUE), 'le message doit citer la classe '.$cited.' que le check accepte, lu : '.$text);
			$this->assertFalse(in_array($other, $matches[0], TRUE), 'le message ne doit pas citer la classe '.$other.' de l\'autre tenue, lu : '.$text);

		}

	}

	/**
	 * Les deux tenues ne disent pas la même chose : un message unique retomberait dans le défaut
	 * que la fournée corrige.
	 */
	public function testFeeRefusalMessageFollowsRegime(): void {

		$message = AlertUi::getError('Register::feeAccountNumber.class');

		$cashReceipts = $message(new Register(['isCashReceipts' => TRUE]), NULL);
		$accounting = $message(new Register(['isCashReceipts' => FALSE]), NULL);

		$this->assertDiffer($cashReceipts, $accounting, 'les deux tenues ne doivent pas rendre le même message');

	}

	public function testBankManualWithAccountIsAccepted(): void {

		$fw = $this->buildCash(Cash::BANK_MANUAL, \account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertTrue($fw->ok(), 'un bank-manual avec numéro de compte doit être accepté, lu : '.json_encode($fw->get()));

	}

	/**
	 * Une structure sans exercice comptable n'a pas de plan de comptes : lui réclamer un numéro
	 * rendrait sa saisie de caisse impossible. hasAccounts vaut TRUE par défaut sur tout cahier
	 * (cash.yml), il ne suffit donc pas à dire que la structure tient une comptabilité.
	 *
	 * Le champ lui reste proposé et enregistré : l'autocomplete retombe sur les comptes génériques
	 * du plan par défaut (account/index.p.php, branche $eFinancialYear->empty()).
	 */
	public function testWithoutAccountingNoAccountIsRequired(): void {

		$eStructureConnected = \structure\Structure::getConnected();

		$eStructureWithoutAccounting = clone $eStructureConnected;
		$eStructureWithoutAccounting->conf(\structure\Feature::class)['hasFinancialYears'] = FALSE;

		\structure\Structure::setConnected($eStructureWithoutAccounting);

		try {

			$this->assertTrue($eStructureWithoutAccounting->usesAccounting() === FALSE, 'la structure de test ne doit pas tenir de comptabilité');

			foreach([Cash::BANK_MANUAL, Cash::BUY_MANUAL, Cash::SELL_MANUAL, Cash::OTHER] as $source) {

				$eCash = new Cash([
					'register' => $this->getRegister(),
					'source' => $source,
					'type' => Cash::DEBIT,
					'date' => \Clock::date(),
				]);

				$this->assertTrue($eCash->requireAccount() === FALSE, 'aucun compte ne doit être exigé sur un '.$source.' sans comptabilité');
				$this->assertTrue($eCash->acceptAccount(), 'le champ doit rester proposé sur un '.$source.' sans comptabilité');
				$this->assertTrue(in_array('accountNumber', CashLib::getPropertiesCreate()($eCash)), 'un compte saisi sur un '.$source.' sans comptabilité doit être enregistré');

			}

			$fw = $this->buildCash(Cash::BANK_MANUAL, NULL);
			$this->assertTrue($fw->ok(), 'un bank-manual sans compte doit être accepté sans comptabilité, lu : '.json_encode($fw->get()));

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			\structure\FeatureLib::forget($eStructureConnected);
		}

	}

	/**
	 * Le compte de frais Stripe suit la tenue (arbitrage du 2026-09-01) : classe 60
	 * (achats) au livre des recettes, 627 (frais bancaires) en comptabilité complète. La
	 * validation est stricte par tenue : le compte de l'autre tenue est refusé, y compris un
	 * 627 déjà en base reposté après une bascule au livre. Le check lit la tenue des exercices
	 * (RegisterLib::isCashReceipts()), que FinancialYearLib garde en mémoire : le scénario la pose
	 * en base et vide ce mémo ; hasVat ne joue pas sur ce check mais la boucle le parcourt (règle
	 * du skill compta).
	 */
	public function testFeeAccountFollowsRegime(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());
		$this->assertTrue($eFinancialYear->notEmpty(), 'la structure du décor a un exercice courant');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode]);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$accepted = $isCashReceipts ? '60700000' : '62700000';
			$refused = $isCashReceipts ? '62700000' : '60700000';

			$fw = new \FailWatch();
			$eRegister = new Register();
			$eRegister->build(['feeAccountNumber'], ['feeAccountNumber' => $accepted]);
			$this->assertTrue($fw->ok(), $accountingMode.' : le compte '.$accepted.' doit être accepté, lu : '.json_encode($fw->get()));
			$this->assertEquals($isCashReceipts, $eRegister['isCashReceipts'], $accountingMode.' : le check pose la tenue sur l\'élément pour le message');

			$fw = new \FailWatch();
			new Register()->build(['feeAccountNumber'], ['feeAccountNumber' => $refused]);
			$this->assertTrue($fw->has('Register::feeAccountNumber.class'), $accountingMode.' : le compte '.$refused.' doit être refusé');

		});

	}

	/**
	 * Le préremplissage de CashLib::fill() est ce qui rend la contrainte indolore : le champ arrive
	 * déjà rempli avec le compte de banque du cahier.
	 */
	public function testFillPrefillsBankManual(): void {

		$eCash = new Cash([
			'register' => $this->getRegister(),
			'source' => Cash::BANK_MANUAL,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		$this->assertTrue($eCash['accountNumber'] !== NULL, 'fill() doit proposer un compte par défaut pour un bank-manual');

	}

}
?>
