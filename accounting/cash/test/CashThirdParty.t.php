<?php
namespace cash;

/**
 * Le tiers d'une opération saisie à la main au cahier (`cash.thirdParty`) : le fournisseur d'un achat, le client
 * d'une vente, le tiers d'une autre opération. Il se choisit à la création et sur un brouillon, jamais sur une
 * ligne validée, ni sur une nature qui n'a personne en face (apport, banque, écart). L'import le pose sur
 * chaque écriture de l'opération (`preaccounting\ImportLib::importCash()`), au livre journal comme au livre des
 * recettes, et le FEC de l'exercice se génère avec lui.
 *
 * Un tiers se cherche dans la base de la structure : l'identifiant d'un tiers d'une autre structure n'y désigne
 * rien, et le build le refuse (`Cash::thirdParty.unknown`).
 *
 * L'API lit le tiers sans l'écrire : une modification par l'API exige chaque propriété de la liste dans son corps
 * (`Api::convertProperties()`).
 *
 * Lancement : dev/test package=cash file=CashThirdParty
 */
class CashThirdPartyTest extends RegisterFixtureTest {

	private const ACCOUNT_PURCHASE = '607';

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	private function getRegister(): Register {
		return $this->once('register', fn() => $this->createRegisterOpen(500.0, hasAccounts: TRUE));
	}

	/** Sans comptes : l'apport de l'exploitant n'y demande pas le compte d'associé d'une société. */
	private function getRegisterWithoutAccounts(): Register {
		return $this->once('registerWithoutAccounts', fn() => $this->createRegisterOpen(500.0, $this->createMethod()));
	}

	/** Les trois saisies qui ont quelqu'un en face construisent le tiers, les autres non. */
	public function testSourcesWithThirdParty(): void {

		$eThirdParty = $this->getThirdParty();

		foreach([
			Cash::BUY_MANUAL => TRUE,
			Cash::SELL_MANUAL => TRUE,
			Cash::OTHER => TRUE,
			Cash::PRIVATE => FALSE,
			Cash::BANK_MANUAL => FALSE,
			Cash::BALANCE => FALSE,
		] as $source => $expected) {

			$eCash = $this->newCash($source, Cash::DEBIT, ($source === Cash::PRIVATE) ? $this->getRegisterWithoutAccounts() : new Register());

			$this->assertEquals($expected, in_array('thirdParty', CashLib::getPropertiesCreate()($eCash), TRUE), $source.' : le tiers '.($expected ? 'se construit' : 'ne se construit pas'));
			$this->assertFalse(in_array('thirdParty', CashLib::getPropertiesCreate('api')($eCash), TRUE), $source.' : l\'API ne le construit pas');

		}

		// Un achat, une vente et une autre opération : le tiers posté s'enregistre
		foreach([Cash::BUY_MANUAL => Cash::DEBIT, Cash::SELL_MANUAL => Cash::CREDIT, Cash::OTHER => Cash::CREDIT] as $source => $type) {

			[$eCash, $fw] = $this->buildCash($source, $type, ['thirdParty' => $eThirdParty['id']]);

			$this->assertTrue($fw->ok(), $source.' : la saisie avec tiers est acceptée, lu : '.json_encode($fw->get()));
			$this->assertTrue($eCash['thirdParty']->is($eThirdParty), $source.' : le tiers est celui choisi');

			CashLib::create($eCash);

			$this->assertEquals($eThirdParty['id'], $this->readThirdParty($eCash)['id'] ?? NULL, $source.' : la ligne écrite porte le tiers');

		}

		// Sans tiers, la saisie reste acceptée
		[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, Cash::DEBIT, ['thirdParty' => '']);

		$this->assertTrue($fw->ok(), 'le tiers est facultatif, lu : '.json_encode($fw->get()));
		$this->assertTrue($eCash['thirdParty']->empty(), 'l\'achat sans tiers n\'en porte pas');

		// Un apport posté avec un tiers l'ignore
		$eCash = $this->newCash(Cash::PRIVATE, Cash::CREDIT, $this->getRegisterWithoutAccounts());
		$fw = new \FailWatch();
		$eCash->build(CashLib::getPropertiesCreate()($eCash), ['type' => Cash::CREDIT, 'amountIncludingVat' => 10.0, 'thirdParty' => $eThirdParty['id']]);

		$this->assertFalse($eCash->offsetExists('thirdParty') and $eCash['thirdParty']->notEmpty(), 'un apport de l\'exploitant ne prend pas le tiers posté');

	}

	/** Un identifiant qui ne désigne aucun tiers de la base, celui d'un tiers d'une autre structure, est refusé. */
	public function testUnknownThirdPartyRefused(): void {

		$idUnknown = (int)\thirdParty\ThirdParty::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'] + 1000;

		[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, Cash::DEBIT, ['thirdParty' => $idUnknown]);

		$this->assertTrue($fw->has('Cash::thirdParty.unknown'), 'le tiers inconnu de la base est refusé, lu : '.json_encode($fw->get()));
		$this->assertTrue(is_string(AlertUi::getError('Cash::thirdParty.unknown')), 'le refus a un message');
		$this->assertTrue(is_string(AlertUi::getError('Cash::thirdParty.check')), 'le refus du schéma aussi');

	}

	/** Un tiers que nomme une ligne du cahier ne se supprime pas : la ligne l'afficherait, et l'import le poserait sur ses écritures. */
	public function testThirdPartyOnCashNotDeleted(): void {

		// acceptDelete() lit la facturation de la structure connectée, que le décor ne charge pas en entier
		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($eStructure['id'])
			->get($eStructure);

		$eThirdParty = \thirdParty\ThirdPartyLib::getById($this->getThirdParty()['id']);

		$this->assertTrue($eThirdParty->acceptDelete(), 'le tiers du décor que rien ne nomme se supprime');

		[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, Cash::DEBIT, ['thirdParty' => $eThirdParty['id']]);
		$fw->validate();

		CashLib::create($eCash);

		$this->assertFalse($eThirdParty->acceptDelete(), 'le tiers d\'une ligne du cahier ne se supprime plus');

	}

	/** Un brouillon reçoit ou change son tiers, une ligne validée non, et l'API ne l'écrit sur aucune. */
	public function testUpdateDraftOnly(): void {

		$eThirdParty = $this->getThirdParty();

		[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, Cash::DEBIT, ['thirdParty' => '']);
		$fw->validate();

		CashLib::create($eCash);

		$eCash = CashLib::getById($eCash['id']);
		CashLib::fill($eCash);

		$this->assertEquals(Cash::DRAFT, $eCash['status'], 'la ligne neuve est un brouillon');
		$this->assertTrue(in_array('thirdParty', CashLib::getPropertiesUpdate()($eCash), TRUE), 'le brouillon ouvre son tiers');
		$this->assertFalse(in_array('thirdParty', CashLib::getPropertiesUpdate('api')($eCash), TRUE), 'pas par l\'API');

		$properties = CashLib::getPropertiesUpdate()($eCash);

		$fw = new \FailWatch();
		$eCash->build($properties, [
			'date' => $eCash['date'],
			'description' => $eCash['description'],
			'amountIncludingVat' => $eCash['amountIncludingVat'],
			'amountExcludingVat' => $eCash['amountExcludingVat'],
			'vatRate' => $eCash['vatRate'],
			'vat' => $eCash['vat'],
			'accountNumber' => $eCash['accountNumber'],
			'thirdParty' => $eThirdParty['id'],
		]);

		$this->assertTrue($fw->ok(), 'la modification du brouillon est acceptée, lu : '.json_encode($fw->get()));

		CashLib::update($eCash, $properties);

		$this->assertEquals($eThirdParty['id'], $this->readThirdParty($eCash)['id'] ?? NULL, 'le brouillon modifié porte le tiers');

		CashLib::validateUntilDate($this->getRegister(), $eCash['date']);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals(Cash::VALID, $eCash['status'], 'la ligne est validée');
		$this->assertFalse(in_array('thirdParty', CashLib::getPropertiesUpdate()($eCash), TRUE), 'une ligne validée ne rouvre pas son tiers');

	}

	/** L'import pose le tiers sur chaque écriture de l'opération, dans les quatre régimes, et le FEC se génère. */
	public function testImportWritesThirdParty(): void {

		$eFinancialYear = $this->getFinancialYearCurrent();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert qui couvre le jour du test') === FALSE) {
			return;
		}

		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

				$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

				$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

				// Un cahier par régime : l'import du mois ne reprend que le sien
				$eRegister = $this->createRegisterOpen(500.0, $this->createMethod(), hasAccounts: TRUE);

				$eThirdParty = $this->getThirdParty();

				[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, Cash::DEBIT, ['thirdParty' => $eThirdParty['id']], $eRegister);

				$this->assertTrue($fw->ok(), $label.'l\'achat avec fournisseur est accepté, lu : '.json_encode($fw->get()));

				CashLib::create($eCash);
				CashLib::validateUntilDate($eRegister, $eCash['date']);

				$this->import($eCash['date'], $eRegister);

				$hash = Cash::model()
					->select(['accountingHash'])
					->whereId($eCash['id'])
					->get()['accountingHash'];

				$this->assertTrue($hash !== NULL, $label.'l\'achat est importé');

				$cOperation = \journal\Operation::model()
					->select(['accountLabel', 'thirdParty'])
					->whereHash($hash)
					->getCollection();

				$this->assertTrue($cOperation->notEmpty(), $label.'l\'import écrit les écritures de l\'achat');

				foreach($cOperation as $eOperation) {
					$this->assertTrue($eOperation['thirdParty']->is($eThirdParty), $label.'l\'écriture au '.$eOperation['accountLabel'].' porte le fournisseur');
				}

				$fec = \financialYear\FecLib::generate(\financialYear\FinancialYearLib::getById($eFinancialYear['id']));

				$this->assertTrue(count($fec) > $cOperation->count(), $label.'le FEC de l\'exercice se génère avec les écritures de l\'achat');

			});

		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	private function newCash(string $source, string $type, Register $eRegister = new Register()): Cash {

		$eCash = new Cash([
			'register' => $eRegister->notEmpty() ? $eRegister : $this->getRegister(),
			'transaction' => new Transaction(),
			'source' => $source,
			'type' => $type,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		return $eCash;

	}

	/**
	 * Rejoue le POST du panneau de création, date déjà choisie.
	 *
	 * @return array{0: Cash, 1: \FailWatch}
	 */
	private function buildCash(string $source, string $type, array $input, Register $eRegister = new Register()): array {

		$eCash = $this->newCash($source, $type, $eRegister);

		$amounts = $eCash['vatRequired']
			? ['amountIncludingVat' => 120.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0]
			: ['amountIncludingVat' => 120.00];

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $input + $amounts + [
			'type' => $type,
			'accountNumber' => match($type) {
				Cash::DEBIT => self::ACCOUNT_PURCHASE,
				Cash::CREDIT => $eCash->acceptCashReceiptsNature() ? CashSetting::CASH_RECEIPTS_ACTIVITY_CLASS : '701',
			},
			'description' => 'Opération du décor',
		]);

		return [$eCash, $fw];

	}

	private function readThirdParty(Cash $eCash): \thirdParty\ThirdParty {

		return Cash::model()
			->select(['thirdParty'])
			->whereId($eCash['id'])
			->get()['thirdParty'];

	}

	private function getFinancialYearCurrent(): \financialYear\FinancialYear {

		return \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->where('startDate', '<=', \Clock::date())
			->where('endDate', '>=', \Clock::date())
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->get();

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : le test éprouve les quatre régimes sur le même exercice, dont l'écran refuserait
		// de changer la tenue dès qu'il porte des écritures
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Comme la page d'import de la précomptabilité. */
	private function import(string $from, Register $eRegister): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getFinancialYearForDate($from, new \Collection());

		\preaccounting\ImportLib::do($eStructure, 'cash', substr($from, 0, 7).'-01', RegisterLib::getById($eRegister['id']));

	}

}
?>
