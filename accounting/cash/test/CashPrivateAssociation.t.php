<?php
namespace cash;

/**
 * Le compte d'un apport ou d'un prélèvement au cahier quand ni le 108 de l'exploitant ni le compte courant d'associé ne
 * conviennent. Au plan des associations, l'apport d'un membre entre dans les fonds propres, sans droit de reprise (102)
 * ou avec (103), au choix de la structure dans ces deux comptes seulement (ANC 2018-06, art. 131-2), et aucun prélèvement
 * ne se saisit. Une sortie vers un membre saisie avant reste sans compte jusqu'à ce que la structure le choisisse, et
 * l'export la signale d'ici là comme une ligne sans compte. Une date sans exercice suit le plan de l'exercice le plus
 * proche ; sans aucun exercice, seules l'entreprise individuelle et les sociétés reçoivent un compte, la forme 9999 ou
 * non renseignée n'en reçoit aucun. L'entreprise individuelle, la société et la société créée de fait (catégorie 2200,
 * une société pour le code civil), témoins, gardent le 108 et le 455. Dans un exercice qui n'est pas au plan des
 * associations, la forme de l'exercice suit la même règle : le 455 pour les sociétés de la liste, la société en
 * participation comprise, aucun compte pour une autre forme (9999). Au plan des associations, le cahier nomme un membre,
 * et non l'exploitant.
 *
 * Chaque cas parcourt les quatre régimes et les deux sortes de cahier, à numéros ou non.
 *
 * Lancement : dev/test package=cash file=CashPrivateAssociation
 */
class CashPrivateAssociationTest extends RegisterFixtureTest {

	// Le décor tient l'exercice 2026 ouvert : la date du jour doit y tomber, quelle que soit l'année où le test tourne
	const NOW = '2026-11-10 10:00:00';

	// Le déplacement d'un exercice dans le suivant : le décor tient 2026 et 2027 ouverts
	const NOW_DATE_CHANGE = '2027-01-10 10:00:00';
	const DATE_BEFORE = '2026-12-31';
	const DATE_AFTER = '2027-01-05';

	const ASSOCIATION = 'association';
	const DE_FACTO = 'société créée de fait';
	const INDIVIDUAL = 'entreprise individuelle';
	const COMPANY = 'société';
	const PARTICIPATION = 'société en participation';
	const OTHER = 'autre forme';

	// L'association n'a pas de catégorie juridique dans la liste du produit : c'est le plan de l'exercice qui décide
	const FORMS = [
		self::ASSOCIATION => [\financialYear\FinancialYear::ASSOCIATION, \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE],
		self::DE_FACTO => [\financialYear\FinancialYear::AGRICULTURAL, 2200],
		self::INDIVIDUAL => [\financialYear\FinancialYear::AGRICULTURAL, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL],
		self::COMPANY => [\financialYear\FinancialYear::AGRICULTURAL, \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL],
		self::PARTICIPATION => [\financialYear\FinancialYear::AGRICULTURAL, \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION],
		// Une forme 9999 tenue au plan agricole : ce peut être une association qui n'a pas choisi son plan, ou une autre forme
		self::OTHER => [\financialYear\FinancialYear::AGRICULTURAL, \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE],
	];

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

	}

	/**
	 * La saisie d'un apport : à l'association, le compte s'exige et ne se choisit qu'entre 102 et 103, sur tout cahier ;
	 * le 108 et l'associé des témoins ne changent pas, la société créée de fait (2200) comprise.
	 */
	public function testCreate(): void {

		$this->eachForm(function(string $label, string $form, bool $hasAccounts) {

			$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);
			$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

			$eCash = $this->newPrivate($eRegister, Cash::CREDIT);
			$properties = CashLib::getPropertiesCreate()($eCash);

			switch($form) {

				case self::ASSOCIATION :

					$this->assertEquals(NULL, $eCash->getPrivateAccount($eFinancialYear), $label.' : aucun compte ne se déduit');
					$this->assertTrue(in_array('accountNumber', $properties, TRUE), $label.' : le compte se demande');
					$this->assertFalse($eCash->acceptAssociateAccount(), $label.' : aucun associé ne se demande');

					$this->assertRefused($eRegister, Cash::CREDIT, [], 'Cash::accountNumber.empty', $label.' : sans compte');

					foreach([(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'1', '1024', '106'] as $refused) {
						$this->assertRefused($eRegister, Cash::CREDIT, ['accountNumber' => $refused], 'Cash::accountNumber.account', $label.' : '.$refused);
					}

					foreach(['102', '103'] as $accepted) {
						$eCashStored = $this->create($eRegister, Cash::CREDIT, ['accountNumber' => $accepted]);
						$this->assertEquals($accepted, $eCashStored['accountNumber'], $label.' : l\'apport passe au '.$accepted);
					}

					break;

				case self::INDIVIDUAL :

					$this->assertEquals((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, $eCash->getPrivateAccount($eFinancialYear), $label);

					$eCashStored = $this->create($eRegister, Cash::CREDIT);
					$this->assertEquals((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, $eCashStored['accountNumber'], $label.' : le 108 posé d\'office');

					break;

				case self::COMPANY :
				case self::DE_FACTO :

					$this->assertEquals(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, $eCash->getPrivateAccount($eFinancialYear), $label);
					// Au livre des recettes, le cahier tient ses numéros quoi qu'on lui demande (`RegisterLib::create()`)
					$this->assertEquals($eRegister['hasAccounts'], $eCash->acceptAssociateAccount(), $label.' : l\'associé se demande sur un cahier à numéros');

					if($eRegister['hasAccounts']) {
						$this->assertRefused($eRegister, Cash::CREDIT, [], 'Cash::accountNumber.empty', $label.' : sans associé');
						$this->assertRefused($eRegister, Cash::CREDIT, ['accountNumber' => '102'], 'Cash::accountNumber.account', $label.' : 102');
					} else {
						$eCashStored = $this->create($eRegister, Cash::CREDIT);
						$this->assertEquals(NULL, $eCashStored['accountNumber'], $label.' : l\'export déduit le 455');
					}

					break;

			}

		});

	}

	/**
	 * Dans un exercice qui n'est pas au plan des associations, la forme de l'exercice donne le 108 à l'entreprise
	 * individuelle, le 455 aux sociétés de la liste (`CashSetting::SOCIETY_LEGAL_CATEGORIES`), et aucun compte à une autre
	 * forme, qui peut être une association (ANC 2018-06, art. 333-2) : l'apport s'enregistre sans compte, sans associé
	 * demandé, l'export le signale, et la structure choisit le compte une fois la ligne validée. La structure porte
	 * aujourd'hui une forme contraire, que la décision ne lit pas. L'écart de cahier propose l'apport selon le même
	 * compte (`LedgerGapLib::getContributionClass()`).
	 */
	public function testFormOfTheFinancialYear(): void {

		$this->eachForm(function(string $label, string $form, bool $hasAccounts) {

			$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());
			$cAccount = \account\AccountLib::askAll($this->eStructure, $eFinancialYear);

			// La forme d'aujourd'hui, contraire à celle de l'exercice
			\structure\Structure::getConnected()['legalCategory'] = ($form === self::INDIVIDUAL)
				? \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL
				: \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

			$expected = match($form) {
				self::INDIVIDUAL => (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
				self::OTHER => NULL,
				default => \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
			};

			$eRegister = $this->createRegisterOpen(balance: 100.0, hasAccounts: $hasAccounts);

			$eCash = $this->newPrivate($eRegister, Cash::CREDIT);

			$this->assertEquals($expected, $eCash->getPrivateAccount($eFinancialYear), $label.' : le compte de la forme de l\'exercice');
			$this->assertEquals($expected, $eCash->getPrivateAccountByDate(), $label.' : le compte de la saisie');
			$this->assertEquals($expected, LedgerGapLib::getContributionClass($eFinancialYear), $label.' : le compte de l\'apport qui corrige un écart de cahier');

			if($form !== self::OTHER) {
				return;
			}

			$this->assertFalse($eCash->acceptAssociateAccount(), $label.' : aucun associé ne se demande');

			$eCashStored = $this->create($eRegister, Cash::CREDIT);
			$this->assertEquals(NULL, $eCashStored['accountNumber'], $label.' : l\'apport s\'enregistre sans compte');

			$eCashDebit = $this->create($eRegister, Cash::DEBIT);
			$this->assertEquals(NULL, $eCashDebit['accountNumber'], $label.' : le prélèvement s\'enregistre sans compte');

			$eCashValidated = $this->createValidated($eRegister, Cash::CREDIT);
			$this->assertEquals([\preaccounting\FecLib::MISSING_CASH_ACCOUNT], $this->getMissing($cAccount, $eRegister, $eCashValidated), $label.' : l\'export signale la ligne sans compte');

			foreach(['108', '4551', '102'] as $accountNumber) {
				$fw = new \FailWatch();
				(clone $eCashValidated)->build(CashLib::getPropertiesUpdate()($eCashValidated), ['accountNumber' => $accountNumber]);
				$this->assertTrue($fw->ok(), $label.' : la structure choisit le '.$accountNumber.', lu : '.json_encode($fw->get()));
				unset($fw);
			}

		}, [self::OTHER, self::PARTICIPATION, self::DE_FACTO, self::INDIVIDUAL, self::COMPANY]);

	}

	/**
	 * Au plan des associations, le cahier nomme un membre : la ligne, le menu et le filtre, à la date de l'opération. Une
	 * date d'un exercice qui n'y est pas garde l'exploitant.
	 */
	public function testMemberLabels(): void {

		$this->eachForm(function(string $label, string $form, bool $hasAccounts) {

			$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);
			$isAssociation = ($form === self::ASSOCIATION);

			$texts = [
				Cash::CREDIT => $isAssociation ? 'Apport d\'un membre à la caisse' : 'Apport de l\'exploitant à la caisse',
				Cash::DEBIT => $isAssociation ? 'Sortie de la caisse vers un membre' : 'Prélèvement par l\'exploitant dans la caisse',
			];

			foreach($texts as $type => $text) {

				$this->assertEquals($text, CashUi::getText(Cash::PRIVATE, $type, date: \Clock::date()), $label.', '.$type.' : le libellé à la date');
				$this->assertTrue(str_contains($this->getPlainText(CashUi::getOperation(Cash::PRIVATE, $type)), $text), $label.', '.$type.' : le menu nomme '.$text);

				$eCash = $this->createValidated($eRegister, $type);
				$this->assertTrue(str_contains($this->getPlainText(CashUi::getCashOperation($eCash, FALSE)), $text), $label.', '.$type.' : la ligne du cahier');

			}

			$this->assertEquals('Apport de l\'exploitant à la caisse', CashUi::getText(Cash::PRIVATE, Cash::CREDIT), $label.' : sans date, l\'exploitant');
			$this->assertEquals($isAssociation, CashUi::isMemberDate(\Clock::date()), $label.' : le filtre du cahier suit le plan du jour');

		}, [self::ASSOCIATION, self::INDIVIDUAL, self::COMPANY]);

	}

	/** Le prélèvement d'un membre ne se saisit pas au plan des associations ; partout ailleurs, il se saisit comme avant. */
	public function testDebit(): void {

		$this->eachForm(function(string $label, string $form, bool $hasAccounts) {

			$eRegister = $this->createRegisterOpen(balance: 100.0, hasAccounts: $hasAccounts);

			$eCash = new Cash([
				'register' => $eRegister,
				'source' => Cash::PRIVATE,
				'type' => Cash::DEBIT,
				'date' => \Clock::date(),
				'accountNumber' => NULL,
			]);

			$fw = new \FailWatch();
			$eCash->build(['date'], ['date' => $eCash['date']]);

			if($form === self::ASSOCIATION) {
				$this->assertTrue($fw->has('Cash::date.associationDebit'), $label.' : le prélèvement est refusé, lu : '.json_encode($fw->get()));
			} else {
				$this->assertTrue($fw->ok(), $label.' : le prélèvement se saisit, lu : '.json_encode($fw->get()));
			}

			unset($fw);

		});

	}

	/**
	 * Une ligne validée sans compte, celle d'un cahier sans numéros ou d'une saisie d'avant ce lot, se complète : à
	 * l'association, l'apport dans la liste bornée, la sortie vers un membre sur le compte que la structure choisit, l'article
	 * 131-2 ne faisant d'elle une reprise d'apport que « lorsque la condition n'est plus remplie ». D'ici là, l'export
	 * l'écarte comme ligne sans compte. Les témoins gardent le compte de leur forme, la société créée de fait au 455.
	 */
	public function testCompletionAndExport(): void {

		$this->eachForm(function(string $label, string $form, bool $hasAccounts) {

			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), \financialYear\FinancialYearLib::getAll());
			$cAccount = \account\AccountLib::askAll($this->eStructure, $eFinancialYear);

			$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);

			$eCashCredit = $this->createValidated($eRegister, Cash::CREDIT);
			$eCashDebit = $this->createValidated($eRegister, Cash::DEBIT);

			$missing = ($form === self::ASSOCIATION) ? [\preaccounting\FecLib::MISSING_CASH_ACCOUNT] : [];

			foreach([$eCashCredit, $eCashDebit] as $eCash) {
				$this->assertEquals($missing, $this->getMissing($cAccount, $eRegister, $eCash), $label.', '.$eCash['type'].' : l\'export');
			}

			[$creditAccepted, $creditRefused, $debitAccepted, $debitRefused] = match($form) {
				self::ASSOCIATION => [['102', '103'], ['108', '4551', '1024'], ['103', '102', '108', '4551'], []],
				self::INDIVIDUAL => [['108'], ['4551', '102'], ['108'], ['4551']],
				self::COMPANY, self::DE_FACTO => [['4551'], ['108', '102'], ['4551'], ['108']],
			};

			foreach([[$eCashCredit, $creditAccepted, $creditRefused], [$eCashDebit, $debitAccepted, $debitRefused]] as [$eCash, $accepted, $refused]) {

				$this->assertTrue(in_array('accountNumber', CashLib::getPropertiesUpdate()($eCash), TRUE), $label.', '.$eCash['type'].' : la ligne ouvre son compte');

				foreach($refused as $accountNumber) {
					$fw = new \FailWatch();
					(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), ['accountNumber' => $accountNumber]);
					$this->assertTrue($fw->has('Cash::accountNumber.account'), $label.', '.$eCash['type'].' : '.$accountNumber.' est refusé, lu : '.json_encode($fw->get()));
					unset($fw);
				}

				foreach($accepted as $accountNumber) {
					$fw = new \FailWatch();
					(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), ['accountNumber' => $accountNumber]);
					$this->assertTrue($fw->ok(), $label.', '.$eCash['type'].' : '.$accountNumber.' est reçu, lu : '.json_encode($fw->get()));
					unset($fw);
				}

			}

			// Complétée, la ligne sort de la liste des lignes sans compte
			if($form === self::ASSOCIATION) {

				foreach([[$eCashCredit, '102'], [$eCashDebit, '108']] as [$eCash, $accountNumber]) {

					$properties = CashLib::getPropertiesUpdate()($eCash);
					$fw = new \FailWatch();
					$eCash->build($properties, ['accountNumber' => $accountNumber]);
					$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('complétion refusée : '.json_encode($fw->get())));
					CashLib::update($eCash, $properties);

					$this->assertEquals([], $this->getMissing($cAccount, $eRegister, $eCash), $label.', '.$eCash['type'].' : l\'export prend la ligne complétée');

				}

			}

		});

	}

	/**
	 * Un apport en brouillon d'une association garde le compte de fonds propres choisi quand sa date change dans le même
	 * exercice, même sur un cahier sans numéros dont le changement de date vide le compte (`CashLib::update()`).
	 */
	public function testDateChangeKeepsTheChoice(): void {

		$this->eachForm(function(string $label, string $form, bool $hasAccounts) {

			$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);
			$eCash = $this->create($eRegister, Cash::CREDIT, ['accountNumber' => '103']);

			$eCash['register'] = $eRegister;

			$properties = CashLib::getPropertiesUpdate()($eCash);
			$this->assertTrue(in_array('accountNumber', $properties, TRUE), $label.' : le compte se repose avec la date');

			$date = date('Y-m-d', strtotime(\Clock::date().' - 1 day'));

			$fw = new \FailWatch();
			$eCash->build(['date'], ['date' => $date]);
			$this->assertTrue($fw->ok(), $label.' : la date seule garde le compte, lu : '.json_encode($fw->get()));
			unset($fw);

			CashLib::update($eCash, ['date']);

			$this->assertEquals('103', CashLib::getById($eCash['id'])['accountNumber'], $label.' : le 103 reste');

		}, [self::ASSOCIATION]);

	}

	/**
	 * Un apport en brouillon déplacé d'un exercice en entreprise individuelle vers un exercice au plan des
	 * associations : la modification reçoit le compte de fonds propres que le formulaire, redessiné à la date postée,
	 * demande, sur tout cahier. La liste des propriétés se lit sur la date enregistrée, qui ne le demandait pas. Un
	 * prélèvement déplacé de la même façon est refusé, par le formulaire comme par l'API.
	 */
	public function testDateChangeTowardsAssociation(): void {

		$this->setClock(self::NOW_DATE_CHANGE);

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		$eFinancialYearBefore = \financialYear\FinancialYearLib::getByDate(self::DATE_BEFORE);
		$eFinancialYearAfter = \financialYear\FinancialYearLib::getByDate(self::DATE_AFTER);

		if($this->assertDecorPresent(($eFinancialYearBefore->notEmpty() and $eFinancialYearAfter->notEmpty() and $eFinancialYearBefore->is($eFinancialYearAfter) === FALSE), 'deux exercices au '.self::DATE_BEFORE.' et au '.self::DATE_AFTER) === FALSE) {
			return;
		}

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected, $eFinancialYearBefore, $eFinancialYearAfter) {

				\structure\Structure::setConnected($eStructureConnected);

				foreach([$eFinancialYearBefore, $eFinancialYearAfter] as $eFinancialYear) {
					$this->setAccountingModeFor($eFinancialYear, $accountingMode);
				}

				$this->setHasVat($hasVat);

				foreach([self::INDIVIDUAL] as $form) {

					[$planBefore, $legalCategoryBefore] = self::FORMS[$form];
					[$planAfter, $legalCategoryAfter] = self::FORMS[self::ASSOCIATION];

					$this->setFormFor($eFinancialYearBefore, $planBefore, $legalCategoryBefore);
					$this->setFormFor($eFinancialYearAfter, $planAfter, $legalCategoryAfter);

					foreach([TRUE, FALSE] as $hasAccounts) {

						$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', '.$form.' vers association, '.($hasAccounts ? 'cahier à numéros' : 'cahier sans numéros');

						$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);
						$eCash = $this->create($eRegister, Cash::CREDIT, date: self::DATE_BEFORE);

						$properties = CashLib::getPropertiesUpdate()($eCash);

						$this->assertTrue(in_array('accountNumber', $properties, TRUE), $label.' : le compte se construit après la date');

						$fw = new \FailWatch();
						(clone $eCash)->build($properties, $this->getInput(Cash::CREDIT, ['date' => self::DATE_AFTER]));
						$this->assertTrue($fw->has('Cash::accountNumber.empty'), $label.' : sans compte, refusé, lu : '.json_encode($fw->get()));
						unset($fw);

						$fw = new \FailWatch();
						$eCash->build($properties, $this->getInput(Cash::CREDIT, ['date' => self::DATE_AFTER, 'accountNumber' => '103']));
						$this->assertTrue($fw->ok(), $label.' : le 103 est reçu, lu : '.json_encode($fw->get()));
						unset($fw);

						CashLib::update($eCash, $properties);

						$this->assertEquals('103', CashLib::getById($eCash['id'])['accountNumber'], $label.' : la ligne passe au 103');

						// Un prélèvement ne se déplace pas vers le plan des associations, où il ne se saisit pas
						$eCashDebit = $this->create($eRegister, Cash::DEBIT, date: self::DATE_BEFORE);

						foreach(['' => CashLib::getPropertiesUpdate()($eCashDebit), ', par l\'API' => CashLib::getPropertiesUpdate('api')($eCashDebit)] as $origin => $propertiesDebit) {
							$fw = new \FailWatch();
							(clone $eCashDebit)->build($propertiesDebit, $this->getInput(Cash::DEBIT, ['date' => self::DATE_AFTER]));
							$this->assertTrue($fw->has('Cash::date.associationDebit'), $label.$origin.' : le prélèvement déplacé est refusé, lu : '.json_encode($fw->get()));
							unset($fw);
						}

					}

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/**
	 * Une date qu'aucun exercice ne couvre suit le plan de l'exercice le plus proche : le dernier pour une date qui les
	 * suit tous, le premier pour une date qui les précède. Au plan des associations, l'apport ne reçoit pas le 455 de la
	 * structure, il se range dans la liste des fonds propres, et le prélèvement est refusé ; un exercice le plus proche
	 * en entreprise individuelle, témoin, laisse la structure dire le compte. Sans aucun exercice, seule la structure dit
	 * sa forme : ce dernier cas ne parcourt pas les régimes, qu'aucun exercice ne porte plus.
	 */
	public function testWithoutFinancialYearAtDate(): void {

		$this->setClock(self::NOW);

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		// Du plus récent au plus ancien
		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		if($this->assertDecorPresent($cFinancialYear->count() >= 2, 'deux exercices au moins') === FALSE) {
			return;
		}

		$eFinancialYearLast = $cFinancialYear->first();
		$eFinancialYearFirst = $cFinancialYear->last();

		// Une date qui suit le dernier exercice n'est saisissable qu'une fois passée
		$this->setClock(date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' +2 months')).' 10:00:00');

		$cases = [
			'après le dernier exercice' => [$eFinancialYearLast, date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' +1 month'))],
			'avant le premier exercice' => [$eFinancialYearFirst, date('Y-m-d', strtotime($eFinancialYearFirst['startDate'].' -1 month'))],
		];

		$eStructureCompany = clone $eStructureConnected;
		$eStructureCompany['legalCategory'] = self::FORMS[self::COMPANY][1];

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($cFinancialYear, $cases, $eStructureCompany) {

				\structure\Structure::setConnected($eStructureCompany);

				foreach($cFinancialYear as $eFinancialYear) {
					$this->setAccountingModeFor($eFinancialYear, $accountingMode);
				}

				$this->setHasVat($hasVat);

				$eRegister = $this->createRegisterOpen();

				foreach($cases as $case => [$eFinancialYearNearest, $date]) {

					foreach([self::ASSOCIATION, self::INDIVIDUAL] as $form) {

						$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', '.$case.' en '.$form.', le '.$date;

						// Les autres exercices en société, pour que seul le plus proche décide
						foreach($cFinancialYear as $eFinancialYear) {
							[$plan, $legalCategory] = self::FORMS[$eFinancialYear->is($eFinancialYearNearest) ? $form : self::COMPANY];
							$this->setFormFor($eFinancialYear, $plan, $legalCategory);
						}

						$this->assertTrue(\financialYear\FinancialYearLib::getByDate($date)->empty(), $label.' : aucun exercice ne couvre la date');

						$eCashCredit = new Cash(['source' => Cash::PRIVATE, 'type' => Cash::CREDIT, 'date' => $date]);
						$eCashDebit = new Cash(['register' => $eRegister, 'source' => Cash::PRIVATE, 'type' => Cash::DEBIT, 'date' => $date, 'accountNumber' => NULL]);
						CashLib::fill($eCashDebit);

						$fw = new \FailWatch();
						$eCashDebit->build(['date'], ['date' => $date]);
						$refused = $fw->has('Cash::date.associationDebit');
						unset($fw);

						if($form === self::ASSOCIATION) {
							$this->assertEquals(NULL, $eCashCredit->getPrivateAccountByDate(), $label.' : ni 455 ni 108');
							$this->assertTrue($eCashCredit->acceptAssociationFunds(), $label.' : l\'apport se range dans les fonds propres');
							$this->assertTrue($refused, $label.' : le prélèvement est refusé');
						} else {
							$this->assertEquals(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, $eCashCredit->getPrivateAccountByDate(), $label.' : la structure dit le compte');
							$this->assertFalse($eCashCredit->acceptAssociationFunds(), $label.' : aucune liste de fonds propres');
							$this->assertFalse($refused, $label.' : le prélèvement est reçu');
						}

					}

				}

			});

			// Sans aucun exercice. Les cahiers s'ouvrent avant, et le test retire les exercices sans `FinancialYearLib`, qui
			// n'en supprime pas un qui porte des écritures : la transaction du test les rend
			\structure\Structure::setConnected($eStructureConnected);

			// Au livre des recettes, tout cahier reçoit ses numéros (`RegisterLib::create()`)
			foreach($cFinancialYear as $eFinancialYear) {
				$this->setAccountingModeFor($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING);
			}

			$eRegisterWithAccounts = $this->createRegisterOpen(hasAccounts: TRUE);
			$eRegisterWithoutAccounts = $this->createRegisterOpen();

			foreach($cFinancialYear as $eFinancialYear) {
				\financialYear\FinancialYear::model()->delete($eFinancialYear);
			}

			\financialYear\FinancialYearLib::deleteCache($eStructureConnected);

			$owner = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;
			$associate = \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS;

			// La forme, sa catégorie, le compte attendu
			$forms = [
				[self::INDIVIDUAL, 1000, $owner],
				[self::DE_FACTO, 2200, $associate],
				[self::COMPANY, self::FORMS[self::COMPANY][1], $associate],
				['société en participation', \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION, $associate],
				['GAEC', \structure\StructureSetting::CATEGORIE_GAEC, $associate],
				['EARL', \structure\StructureSetting::CATEGORIE_EARL, $associate],
				['autre forme, peut-être une association', \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE, NULL],
				['forme non renseignée', NULL, NULL],
			];

			foreach($forms as [$form, $legalCategory, $expected]) {

				$label = 'aucun exercice, structure en '.$form;

				$eStructureForm = clone $eStructureConnected;
				$eStructureForm['legalCategory'] = $legalCategory;
				\structure\Structure::setConnected($eStructureForm);

				$eCash = new Cash(['source' => Cash::PRIVATE, 'type' => Cash::CREDIT, 'date' => \Clock::date()]);

				$this->assertFalse($eCash->isOnAssociationPlan(), $label.' : aucun plan des associations');
				$this->assertEquals($expected, $eCash->getPrivateAccountByDate(), $label.' : le compte que la forme donne');

				// Le cahier à numéros demande l'associé d'une société, et rien d'autre
				$this->assertEquals($expected === $associate, $this->newPrivate($eRegisterWithAccounts, Cash::CREDIT)->requireAssociateAccount(), $label.' : associé demandé au cahier à numéros');

				if($expected !== $associate) {
					$this->assertEquals($expected, $this->create($eRegisterWithAccounts, Cash::CREDIT)['accountNumber'], $label.' : apport au cahier à numéros');
				}

				$this->assertEquals($expected === $owner ? $owner : NULL, $this->create($eRegisterWithoutAccounts, Cash::CREDIT)['accountNumber'], $label.' : apport au cahier sans numéros, que l\'export complète pour une société');
				$this->assertEquals($expected === $owner ? $owner : NULL, $this->create($eRegisterWithoutAccounts, Cash::DEBIT)['accountNumber'], $label.' : prélèvement au cahier sans numéros');

			}

		} finally {
			\financialYear\FinancialYearLib::deleteCache($eStructureConnected);
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	private function eachForm(\Closure $scenario, array $forms = [self::ASSOCIATION, self::DE_FACTO, self::INDIVIDUAL, self::COMPANY]): void {

		$this->setClock(self::NOW);

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		if($this->assertDecorPresent(\financialYear\FinancialYearLib::getByDate(\Clock::date())->notEmpty(), 'un exercice au '.\Clock::date()) === FALSE) {
			return;
		}

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected, $scenario, $forms) {

				\structure\Structure::setConnected($eStructureConnected);

				$this->setAccountingMode($accountingMode);
				$this->setHasVat($hasVat);

				foreach($forms as $form) {

					[$plan, $legalCategory] = self::FORMS[$form];

					$this->setForm($eStructureConnected, $plan, $legalCategory);

					foreach([TRUE, FALSE] as $hasAccounts) {
						$scenario($accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', '.$form.', '.($hasAccounts ? 'cahier à numéros' : 'cahier sans numéros'), $form, $hasAccounts);
					}

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/**
	 * Le plan et la forme de l'exercice du jour, écrits en base dans la transaction, et la forme sur une copie de la
	 * structure connectée, que le `finally` rend. Le plan des associations reçoit ses deux comptes de fonds propres, que
	 * le plan agricole du décor ne tient pas tous.
	 */
	private function setForm(\structure\Structure $eStructureConnected, string $plan, int $legalCategory): void {

		$this->setFormFor(\financialYear\FinancialYearLib::getByDate(\Clock::date()), $plan, $legalCategory);

		$eStructureToday = clone $eStructureConnected;
		$eStructureToday['legalCategory'] = $legalCategory;

		\structure\Structure::setConnected($eStructureToday);

	}

	/**
	 * Le plan et la forme d'un exercice, écrits en base dans la transaction. Le plan des associations reçoit ses comptes
	 * de fonds propres, que le plan agricole du décor ne tient pas tous.
	 */
	private function setFormFor(\financialYear\FinancialYear $eFinancialYear, string $plan, int $legalCategory): void {

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'plan' => $plan,
			'legalCategory' => $legalCategory,
		]);

		if($plan === \financialYear\FinancialYear::ASSOCIATION) {

			foreach(['102' => 'Fonds propres sans droit de reprise', '103' => 'Fonds propres avec droit de reprise', '1024' => 'Autres fonds propres sans droit de reprise', '106' => 'Réserves'] as $class => $description) {

				if(\account\Account::model()->whereClass($class)->whereFinancialYear($eFinancialYear)->exists() === FALSE) {

					$eAccount = new \account\Account([
						'class' => $class,
						'description' => $description,
						'financialYear' => $eFinancialYear,
						'custom' => FALSE,
						'visible' => TRUE,
						'status' => \account\Account::ACTIVE,
					]);

					\account\Account::model()->insert($eAccount);

				}

			}

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

	}

	private function getPlainText(string $html): string {
		return html_entity_decode(strip_tags($html), ENT_QUOTES);
	}

	private function newPrivate(Register $eRegister, string $type, ?string $date = NULL): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::PRIVATE,
			'type' => $type,
			'date' => $date ?? \Clock::date(),
			'accountNumber' => NULL,
		]);

		CashLib::fill($eCash);

		// La date se construit seule, avant le reste, comme le formulaire de saisie la construit (`cash.p.php`)
		$fw = new \FailWatch();
		$eCash->build(['date'], ['date' => $eCash['date']]);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date du décor refusée : '.json_encode($fw->get())));

		return $eCash;

	}

	private function getInput(string $type, array $input = []): array {

		return $input + [
			'type' => $type,
			'amountIncludingVat' => 42.00,
			'description' => 'Apport en espèces du décor',
		];

	}

	private function assertRefused(Register $eRegister, string $type, array $input, string $fail, string $label): void {

		$eCash = $this->newPrivate($eRegister, $type);

		$fw = new \FailWatch();
		$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput($type, $input));
		$this->assertTrue($fw->has($fail), $label.' : '.$fail.' attendu, lu : '.json_encode($fw->get()));
		unset($fw);

	}

	private function create(Register $eRegister, string $type, array $input = [], ?string $date = NULL): Cash {

		$eCash = $this->newPrivate($eRegister, $type, $date);

		$fw = new \FailWatch();
		$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput($type, $input));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('apport du décor refusé : '.json_encode($fw->get())));

		CashLib::create($eCash);

		return CashLib::getById($eCash['id']);

	}

	/** Une ligne validée sans compte, sans passer par la saisie, comme celles d'avant ce lot. */
	private function createValidated(Register $eRegister, string $type): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => \Clock::date(),
			'type' => $type,
			'source' => Cash::PRIVATE,
			'description' => 'Ligne du décor',
			'amountIncludingVat' => 25.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'accountNumber' => NULL,
		]);

		CashLib::create($eCash);

		Cash::model()->update($eCash, ['accountNumber' => NULL, 'status' => Cash::VALID]);

		return CashLib::getById($eCash['id']);

	}

	private function getMissing(\Collection $cAccount, Register $eRegister, Cash $eCash): array {

		$cCash = \preaccounting\CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => $eCash['date'], 'to' => $eCash['date'], 'register' => $eRegister]), FALSE);

		$fecCashLib = new \preaccounting\FecCashLib(
			$cAccount,
			eStructure: $this->eStructure,
			search: new \Search([
				'cRegister' => RegisterLib::getAll(),
				'cMethod' => \payment\MethodLib::getByStructure($this->eStructure, NULL, FALSE),
			]),
			cCash: $cCash,
			withWaitingAccount: TRUE,
		);

		$fecCashLib->generate();

		return array_values($fecCashLib->getMissingByCash()[$eCash['id']]['reasons'] ?? []);

	}

	/** Le régime de l'exercice du jour, écrit en base comme le lit `RegisterLib::isCashReceiptsByDate()`. */
	private function setAccountingMode(string $accountingMode): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function setAccountingModeFor(\financialYear\FinancialYear $eFinancialYear, string $accountingMode): void {

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
