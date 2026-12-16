<?php
namespace taxReturn;

/**
 * Ce que le passage du réel au micro-BA ajoute au dernier exercice au réel (TaxSystemChangeLib::getGrantsLeft()) : la
 * fraction des subventions d'équipement non encore rapportée aux bases de l'impôt (CGI ann. III, art. 38 sexdecies
 * OD), en FP de la 2139-B et en WO de la 2151.
 *
 * Les valeurs attendues se calculent à la main : pour chaque fiche, montant − cumul repris à son entrée dans
 * Ouvretaferme − reprises des exercices jusqu'au dernier au réel, jamais sous zéro.
 *
 * Décor posé à des années lointaines sur F5, comme TaxSystemChange : la transaction du harnais est annulée après
 * chaque test, et chaque cas avance de quatre ans.
 *
 * Lancement : dev/test package=taxReturn file=TaxSystemChangeLastReal
 */
class TaxSystemChangeLastRealTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const INDIVIDUAL = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	private \user\User $eUser;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

	}

	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	private function createFinancialYear(int $year, string $taxSystem, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, int $legalCategory = self::INDIVIDUAL, string $start = '01-01', string $end = '12-31'): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $year.'-'.$start,
			'endDate' => (($start === '01-01') ? $year : $year + 1).'-'.$end,
			'taxSystem' => $taxSystem,
			'accountingMode' => $accountingMode,
			'accountingType' => match($taxSystem) {
				\financialYear\FinancialYear::MICRO_BA => \financialYear\FinancialYear::CASH,
				\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL => \financialYear\FinancialYear::ACCRUAL,
			},
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => $legalCategory,
		], origin: 'onboarding');

	}

	private function clean(\financialYear\FinancialYear ...$financialYears): void {

		\journal\Operation::model()->whereFinancialYear('IN', $financialYears)->delete();
		\asset\Amortization::model()->whereFinancialYear('IN', $financialYears)->delete();
		\asset\Allocation::model()->whereGrant('IN', new \asset\AssetModel()->select('id')->whereDescription('LIKE', 'Décor dernier réel%')->getSql())->delete();
		\asset\Asset::model()->whereDescription('LIKE', 'Décor dernier réel%')->delete();
		\financialYear\FinancialYear::model()->whereId('IN', $financialYears)->delete();
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Une fiche de subvention de 10 000, telle que le registre la tient.
	 *
	 * @param float $resumed Le cumul repris à l'entrée de la fiche dans Ouvretaferme, à sa `resumeDate`
	 */
	private function createGrant(?string $acquisitionDate, string $accountLabel = '13100000', float $resumed = 0.0, ?string $resumeDate = NULL, bool $isGrant = TRUE, string $status = \asset\Asset::ONGOING): \asset\Asset {

		// Sans build() : il contrôlerait les durées, les modes et le compte, ici fixés à des valeurs valides, une
		// subvention attribuée sous un exercice clos, que la saisie n'accepte plus, et une fiche sans date de
		// décision, que le registre importé peut porter.
		$eAsset = new \asset\Asset([
			'accountNumber' => substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'value' => 10000.0,
			'residualValue' => 0.0,
			'description' => 'Décor dernier réel '.($acquisitionDate ?? 'sans date'),
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => $resumed,
			'resumeDate' => $resumeDate,
			'isGrant' => $isGrant,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => $acquisitionDate,
			'startDate' => $isGrant ? NULL : $acquisitionDate,
			'status' => $status,
			'createdBy' => $this->eUser,
		]);

		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

	/**
	 * Une reprise telle que la clôture l'enregistre (AmortizationLib, AllocationLib), sans les écritures qu'elle passe :
	 * la ligne ne lit que la reprise.
	 */
	private function recover(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): void {

		$eAmortization = new \asset\Amortization([
			'asset' => $eAsset,
			'amount' => $amount,
			'type' => \asset\Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);

		\asset\Amortization::model()->insert($eAmortization);

	}

	/**
	 * Le solde d'un compte 13 au bilan du dernier exercice au réel, en une écriture d'OD équilibrée au 512.
	 */
	private function writeGrantBalance(\financialYear\FinancialYear $eFinancialYear, float $amount): void {

		$eJournalCodeOd = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['13100000', \journal\Operation::CREDIT], ['51200000', \journal\Operation::DEBIT]] as [$accountLabel, $type]) {

			// Le décor pose un solde sans pièce ni moyen de paiement, que la saisie refuserait : seule la balance
			// du compte compte ici.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCodeOd,
				'accountNumber' => rtrim(substr($accountLabel, 0, 5), '0'),
				'accountLabel' => $accountLabel,
				'date' => $eFinancialYear['endDate'],
				'description' => 'Décor dernier réel',
				'document' => 'D-subvention',
				'documentDate' => $eFinancialYear['endDate'],
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
				'isOpening' => FALSE,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function getData(\financialYear\FinancialYear $eFinancialYear, bool $hasVat): array {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

		return [
			TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, $ancillary),
			TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, $ancillary),
		];

	}

	/**
	 * Une fiche de 10 000 reprise de 3 000 au réel laisse 7 000. Une fiche entrée avec 2 500 déjà repris et reprise de
	 * 500 laisse 7 000, au 138 comme au 131. Une fiche sans date de décision entre entière. La reprise de l'exercice
	 * au micro-BA ne compte pas, un bien qui n'est pas une subvention n'entre pas. Le micro-BA suivant se tient en
	 * compta complète ou au livre des recettes, le dernier réel toujours en compta complète.
	 */
	public function testGrantsLeft(): void {

		$year = 2400;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.', hasVat '.(int)$hasVat;

			$this->setHasVat($hasVat);

			$eFinancialYearBefore = $this->createFinancialYear($year, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
			$eFinancialYearLast = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
			$eFinancialYearMicro = $this->createFinancialYear($year + 2, \financialYear\FinancialYear::MICRO_BA, $accountingMode);

			$eAssetRecovered = $this->createGrant($year.'-03-01');
			$eAssetResumed = $this->createGrant(($year - 5).'-03-01', '13800000', 2500.0, $year.'-01-01');
			$eAssetUndated = $this->createGrant(NULL);
			$eAssetGood = $this->createGrant($year.'-03-01', '21540000', isGrant: FALSE);

			$this->recover($eAssetRecovered, $eFinancialYearBefore, 1000.0);
			$this->recover($eAssetRecovered, $eFinancialYearLast, 2000.0);
			$this->recover($eAssetRecovered, $eFinancialYearMicro, 2000.0);
			$this->recover($eAssetResumed, $eFinancialYearLast, 500.0);
			$this->recover($eAssetGood, $eFinancialYearLast, 700.0);

			$this->assertEquals([NULL, NULL], [TaxSystemChangeLib::getGrantsLeft($eFinancialYearBefore), TaxSystemChangeLib::getGrantsLeft($eFinancialYearMicro)], $label.' : ni l\'exercice d\'avant, ni le micro-BA');

			$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast);

			$this->assertEquals(
				[[$eAssetUndated['id'], 10000.0], [$eAssetResumed['id'], 7000.0], [$eAssetRecovered['id'], 7000.0]],
				array_map(fn($grant) => [$grant['asset'], $grant['left']], $grantsLeft['grants']),
				$label.' : chaque fiche et son reste, triées par décision, la fiche sans date en tête'
			);
			$this->assertEquals([24000.0, 24000, FALSE], [$grantsLeft['total'], $grantsLeft['amount'], $grantsLeft['isUnknown']], $label.' : 7 000 + 7 000 + 10 000');

			$this->writeGrantBalance($eFinancialYearLast, 24000.0);

			[$data, $data2143] = $this->getData($eFinancialYearLast, $hasVat);

			$this->assertEquals([24000, [], TRUE], [$data['result']['cases']['FP']['value'], $data['gaps']['grantsAccounts'], $data['gaps']['depLeft']], $label.' : FP, aucun écart avec les comptes 13, le rappel des DEP');
			$this->assertEquals(['hasDetail' => TRUE, 'isUnknown' => FALSE, 'isEmpty' => FALSE, 'hasGap' => FALSE], $data['result']['grantsLeft'], $label.' : l\'origine de la ligne');
			$this->assertEquals(24000, $data2143['result']['cases']['WO']['value'], $label.' : WO de la 2151');

			$this->clean($eFinancialYearBefore, $eFinancialYearLast, $eFinancialYearMicro);
			$year += 4;

		});

	}

	/**
	 * Une fiche en cours qu'aucun bien ne cite reste à rattacher, une fiche close ne l'est plus, que le registre refuse
	 * de rattacher. Le montant n'en dépend pas : une fiche qu'aucun bien ne cite reste présumée sous l'option de
	 * l'article 42 septies (décidé le 2026-11-13).
	 */
	public function testGrantsLeftToAllocate(): void {

		$eFinancialYearLast = $this->createFinancialYear(2700, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(2701, \financialYear\FinancialYear::MICRO_BA);

		$eAssetAllocated = $this->createGrant('2700-03-01');
		$eAssetAlone = $this->createGrant('2700-04-01');
		$eAssetEnded = $this->createGrant('2700-05-01', status: \asset\Asset::ENDED);
		$eAssetGood = $this->createGrant('2700-02-01', '21540000', isGrant: FALSE);

		$getGrantsLeft = function() use($eFinancialYearLast): array {
			$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast);
			return [array_column($grantsLeft['grants'], 'toAllocate', 'asset'), $grantsLeft['hasToAllocate'], $grantsLeft['amount']];
		};

		$this->assertEquals([[$eAssetAllocated['id'] => TRUE, $eAssetAlone['id'] => TRUE, $eAssetEnded['id'] => FALSE], TRUE, 30000], $getGrantsLeft(), 'les deux fiches en cours à rattacher, pas la fiche close, et les trois comptées');

		// Les deux affectations du test, sans build() : il contrôlerait que la subvention est en cours, que le bien
		// s'amortit et que la part ne dépasse ni le reste à affecter ni la base du bien, ici 4 000 de chaque subvention
		// de 10 000 sur un bien de 10 000 en cours. Elles passent par le Lib, qui pose leur part du passé comme le
		// formulaire.
		\asset\AllocationLib::create(new \asset\Allocation([
			'grant' => $eAssetAllocated,
			'asset' => $eAssetGood,
			'amount' => 4000.0,
		]));

		$this->assertEquals([[$eAssetAllocated['id'] => FALSE, $eAssetAlone['id'] => TRUE, $eAssetEnded['id'] => FALSE], TRUE, 30000], $getGrantsLeft(), 'seule la fiche en cours sans bien reste à rattacher, le montant ne change pas');

		\asset\AllocationLib::create(new \asset\Allocation([
			'grant' => $eAssetAlone,
			'asset' => $eAssetGood,
			'amount' => 4000.0,
		]));

		$this->assertEquals([[$eAssetAllocated['id'] => FALSE, $eAssetAlone['id'] => FALSE, $eAssetEnded['id'] => FALSE], FALSE, 30000], $getGrantsLeft(), 'plus rien à rattacher');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro);

	}

	/**
	 * Une subvention attribuée sous le micro-BA n'a jamais été soumise à l'option de l'article 42 septies et n'entre
	 * pas : attribuée dans un exercice au micro-BA, ou avant le premier exercice tenu quand il y est.
	 */
	public function testMicroGrantExcluded(): void {

		// Plus tôt que tout exercice de F5, pour que le micro-BA soit le premier exercice tenu
		$eFinancialYearFirst = $this->createFinancialYear(1100, \financialYear\FinancialYear::MICRO_BA);
		$eFinancialYearLast = $this->createFinancialYear(1101, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(1102, \financialYear\FinancialYear::MICRO_BA);

		$this->createGrant('1100-06-01');
		$this->createGrant('1090-06-01');
		$eAssetReal = $this->createGrant('1101-06-01');

		$this->assertEquals([$eAssetReal['id']], array_column(TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast)['grants'], 'asset'), 'seule la subvention attribuée au réel');

		$this->clean($eFinancialYearFirst, $eFinancialYearLast, $eFinancialYearMicro);

	}

	/**
	 * Un cumul repris à l'entrée d'une fiche datée après le lendemain de l'exercice mêle des reprises du micro-BA, que
	 * rien ne sépare : il ne compte pas, la ligne le signale. Une fiche entièrement reprise ne laisse rien, jamais un reste négatif.
	 */
	public function testResumedAfter(): void {

		$eFinancialYearLast = $this->createFinancialYear(2600, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(2601, \financialYear\FinancialYear::MICRO_BA);

		$this->createGrant('2590-06-01', resumed: 4000.0, resumeDate: '2601-06-01');
		$this->createGrant('2591-06-01', resumed: 10500.0, resumeDate: '2600-01-01');

		$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast);

		$this->assertEquals([[10000.0, 0.0], 10000, TRUE], [array_column($grantsLeft['grants'], 'left'), $grantsLeft['amount'], $grantsLeft['isUnknown']], 'reprise d\'entrée après l\'exercice, qui ne compte pas, fiche reprise au-delà de son montant');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro);

	}

	/**
	 * Une subvention attribuée après le dernier exercice au réel n'existait pas à sa clôture : ni dans un exercice au
	 * réel revenu après le micro-BA, ni à une date qu'aucun exercice ne couvre encore. La fiche sans date reste comptée.
	 */
	public function testGrantAfterExcluded(): void {

		$eFinancialYearLast = $this->createFinancialYear(2900, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(2901, \financialYear\FinancialYear::MICRO_BA);
		$eFinancialYearReal = $this->createFinancialYear(2902, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

		$eAssetLast = $this->createGrant('2900-12-31');
		$this->createGrant('2902-03-01');
		$this->createGrant('2905-03-01');
		$eAssetUndated = $this->createGrant(NULL);

		$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast);

		$this->assertEquals([$eAssetUndated['id'], $eAssetLast['id']], array_column($grantsLeft['grants'], 'asset'), 'ni la subvention du réel revenu, ni celle d\'une date sans exercice');
		$this->assertEquals(20000, $grantsLeft['amount'], 'la fiche du dernier jour et la fiche sans date');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro, $eFinancialYearReal);

	}

	/**
	 * La cession du bien financé rapporte d'un coup ce qui restait de la subvention (CGI, art. 42 septies) : sortie dans
	 * le dernier exercice au réel, elle ne laisse rien à réintégrer. Sortie sous le micro-BA, elle ne compte pas, la
	 * subvention restait entière à la clôture. Une fiche au 138 affectée à un bien se compte comme une autre, une fiche
	 * ENDED dont la reprise est incomplète aussi : seul ce qui a été repris compte, pas l'état de la fiche.
	 */
	public function testDisposalAndStatus(): void {

		$eFinancialYearBefore = $this->createFinancialYear(3000, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearLast = $this->createFinancialYear(3001, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(3002, \financialYear\FinancialYear::MICRO_BA);

		$eAssetGrantSoldLast = $this->createGrant('3000-03-01');
		$eAssetGrantSoldMicro = $this->createGrant('3000-04-01', '13800000');
		$eAssetGrantEnded = $this->createGrant('3000-05-01', status: \asset\Asset::ENDED);

		$eAssetSoldLast = $this->createGrant('3000-03-01', '21540000', isGrant: FALSE);
		$eAssetSoldMicro = $this->createGrant('3000-04-01', '21540000', isGrant: FALSE);

		$this->recover($eAssetGrantSoldLast, $eFinancialYearBefore, 2000.0);
		$this->recover($eAssetGrantEnded, $eFinancialYearBefore, 6000.0);

		foreach([[$eAssetGrantSoldLast, $eAssetSoldLast], [$eAssetGrantSoldMicro, $eAssetSoldMicro]] as [$eAssetGrant, $eAsset]) {

			$fw = new \FailWatch();

			$eAllocation = new \asset\Allocation(['createdBy' => $this->eUser]);
			$eAllocation->build(\asset\AllocationLib::getPropertiesCreate(), [
				'grant' => $eAssetGrant['id'],
				'asset' => $eAsset['id'],
				'amount' => '10000',
			]);

			$this->assertFalse($fw->ko(), 'l\'affectation passe la saisie');

			\asset\AllocationLib::create($eAllocation);

		}

		\asset\AllocationLib::writeRecoveryOnDisposal(\asset\AssetLib::getById($eAssetSoldLast['id']), $eFinancialYearLast, $eFinancialYearLast['endDate'], 1.0, simulate: FALSE);
		\asset\AllocationLib::writeRecoveryOnDisposal(\asset\AssetLib::getById($eAssetSoldMicro['id']), $eFinancialYearMicro, $eFinancialYearMicro['endDate'], 1.0, simulate: FALSE);

		$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast);

		$this->assertEquals(
			[[$eAssetGrantSoldLast['id'], 10000.0, 0.0], [$eAssetGrantSoldMicro['id'], 0.0, 10000.0], [$eAssetGrantEnded['id'], 6000.0, 4000.0]],
			array_map(fn($grant) => [$grant['asset'], $grant['reported'], $grant['left']], $grantsLeft['grants']),
			'cédé au dernier réel, cédé sous le micro-BA, fiche ENDED reprise en partie'
		);

		$this->clean($eFinancialYearBefore, $eFinancialYearLast, $eFinancialYearMicro);

	}

	/**
	 * Des fiches qui ne laissent pas ce que portent les comptes 13 : la ligne suit les fiches, l'écart le dit.
	 */
	public function testAccountsDifferFromGrants(): void {

		$this->setHasVat(FALSE);

		$eFinancialYearLast = $this->createFinancialYear(3100, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(3101, \financialYear\FinancialYear::MICRO_BA);

		$eAssetGrant = $this->createGrant('3100-03-01');
		$this->recover($eAssetGrant, $eFinancialYearLast, 3000.0);

		$this->writeGrantBalance($eFinancialYearLast, 8000.0);

		[$data] = $this->getData($eFinancialYearLast, FALSE);

		$this->assertEquals(7000, $data['result']['cases']['FP']['value'], 'FP suit les fiches');
		$this->assertEquals(['grants' => 7000.0, 'accounts' => 8000.0, 'difference' => 1000.0, 'isEmpty' => FALSE, 'date' => '3100-12-31'], $data['gaps']['grantsAccounts'], 'l\'écart des fiches et des comptes 13');
		$this->assertEquals(['hasDetail' => TRUE, 'isUnknown' => FALSE, 'isEmpty' => FALSE, 'hasGap' => TRUE], $data['result']['grantsLeft'], 'l\'origine de la ligne');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro);

	}

	/**
	 * La carte d'une liasse déposée nomme le passage au micro-BA quand la ligne est apparue depuis le dépôt, et
	 * seulement alors.
	 */
	public function testLastRealChange(): void {

		$photo = fn(bool $hasDetail) => ['result' => ['grantsLeft' => ['hasDetail' => $hasDetail]]];

		$this->assertEquals(
			[TRUE, FALSE, FALSE, FALSE],
			[
				TaxReturnLib::isLastRealChange($photo(FALSE), $photo(TRUE)),
				TaxReturnLib::isLastRealChange($photo(TRUE), $photo(TRUE)),
				TaxReturnLib::isLastRealChange($photo(FALSE), $photo(FALSE)),
				TaxReturnLib::isLastRealChange($photo(TRUE), $photo(FALSE)),
			],
			'apparue, déjà là, jamais là, disparue'
		);

	}

	/**
	 * Des comptes 13 sans aucune fiche : la ligne reste à 0, comme les fiches, et l'écart avec les comptes le dit. Le
	 * contrôle porte sur FP à la 2139 et sur WO à la 2143.
	 */
	public function testAccountsWithoutGrant(): void {

		$this->setHasVat(FALSE);

		$eFinancialYearLast = $this->createFinancialYear(2700, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearMicro = $this->createFinancialYear(2701, \financialYear\FinancialYear::MICRO_BA);

		$this->writeGrantBalance($eFinancialYearLast, 5000.0);

		[$data, $data2143] = $this->getData($eFinancialYearLast, FALSE);

		$line = array_values(array_filter($data['result']['lines'][ResultLib::REINTEGRATIONS], fn($line) => $line['key'] === ResultLib::GRANTS_LEFT));

		$this->assertEquals([0], array_column($line, 'value'), 'la ligne reste, à 0');
		$this->assertEquals(['grants' => 0.0, 'accounts' => 5000.0, 'difference' => 5000.0, 'isEmpty' => TRUE, 'date' => '2700-12-31'], $data['gaps']['grantsAccounts'], 'l\'écart nomme des comptes sans fiche');
		$this->assertEquals(['hasDetail' => TRUE, 'isUnknown' => FALSE, 'isEmpty' => TRUE, 'hasGap' => TRUE], $data['result']['grantsLeft'], 'l\'origine de la ligne');

		$controls = array_column(array_filter(ControlLib::get($eFinancialYearLast, $data), fn($control) => in_array($control['code'], ['grantsAccounts', 'depLeft'], TRUE)), 'case', 'code');
		$this->assertEquals(['grantsAccounts' => 'FP', 'depLeft' => 'FP'], $controls, 'les contrôles de la 2139 sur FP');

		$controls2143 = array_column(array_filter(ControlLib::getForm2143($eFinancialYearLast, $data2143), fn($control) => in_array($control['code'], ['grantsAccounts', 'depLeft'], TRUE)), 'case', 'code');
		$this->assertEquals(['grantsAccounts' => '2143-WO', 'depLeft' => '2143-WO'], $controls2143, 'les contrôles de la 2143 sur WO');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro);

	}

	/**
	 * Hors du dernier exercice au réel d'un entrepreneur individuel, d'un GAEC ou d'une EARL à l'impôt sur le revenu,
	 * clos au 31 décembre et suivi du micro-BA, aucune ligne.
	 */
	public function testOutOfScope(): void {

		$year = 2800;

		$scenarios = [
			'un GAEC' => [\structure\StructureSetting::CATEGORIE_GAEC, TRUE],
			'une EARL' => [\structure\StructureSetting::CATEGORIE_EARL, TRUE],
			'une SCEA' => [6597, FALSE],
		];

		foreach($scenarios as $label => [$legalCategory, $expected]) {

			$eFinancialYearLast = $this->createFinancialYear($year, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: $legalCategory);
			$eFinancialYearMicro = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::MICRO_BA, legalCategory: $legalCategory);

			$this->assertEquals($expected, TaxSystemChangeLib::isLastReal($eFinancialYearLast), $label);

			$this->clean($eFinancialYearLast, $eFinancialYearMicro);
			$year += 4;

		}

		// Une EARL qui a opté pour l'impôt sur les sociétés
		$eFinancialYearLast = $this->createFinancialYear($year, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: \structure\StructureSetting::CATEGORIE_EARL);
		$eFinancialYearMicro = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::MICRO_BA, legalCategory: \structure\StructureSetting::CATEGORIE_EARL);
		$fw = new \FailWatch();
		$eFinancialYearLast->build(['incomeTax'], ['incomeTax' => \financialYear\FinancialYear::IS]);
		$this->assertFalse($fw->ko(), 'l\'impôt sur les sociétés passe la saisie');
		\financialYear\FinancialYear::model()->select(['incomeTax'])->update($eFinancialYearLast);

		$this->assertEquals(NULL, TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast), 'l\'impôt sur les sociétés');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro);
		$year += 4;

		$eFinancialYearLast = $this->createFinancialYear($year, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$eFinancialYearNext = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

		$this->assertEquals([NULL, NULL], [TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast), TaxSystemChangeLib::getGrantsLeft($eFinancialYearNext)], 'un réel suivi du réel, un réel sans exercice suivant');

		$this->clean($eFinancialYearLast, $eFinancialYearNext);
		$year += 4;

		// L'exercice décalé n'est pas couvert (décidé le 2026-11-13)
		$eFinancialYearLast = $this->createFinancialYear($year, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, start: '07-01', end: '06-30');
		$eFinancialYearMicro = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::MICRO_BA, start: '07-01', end: '06-30');

		$this->assertEquals(NULL, TaxSystemChangeLib::getGrantsLeft($eFinancialYearLast), 'un exercice décalé');

		$this->clean($eFinancialYearLast, $eFinancialYearMicro);

	}

}
?>
