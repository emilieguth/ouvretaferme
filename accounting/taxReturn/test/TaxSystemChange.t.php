<?php
namespace taxReturn;

/**
 * Ce que le passage du micro-BA au réel ajoute au résultat fiscal (TaxSystemChangeLib) : les créances du bilan
 * d'ouverture du premier exercice au réel, hors taxes et à 13 % (article 72 E bis du CGI), et les reprises des
 * subventions attribuées sous le micro-BA, qui ne sont pas retenues (BOI-BA-REG-40-10-10 § 460).
 *
 * Chaque cas pose un micro-BA clos en compta complète, puis ouvre le premier exercice au réel par l'ouverture du
 * produit (OpeningLib::open()), avec les corrections du bilan d'entrée quand il en a. Les valeurs attendues se
 * calculent à la main depuis le texte : montant = arrondi à l'euro de 13 % de (créances hors taxes − dépréciations
 * d'ouverture). Une dépréciation est déjà hors taxes (BOI-BIC-PROV-40-20 § 230) et se retranche telle quelle.
 *
 * Décor posé à des années lointaines sur F5, comme EntryBalance : la transaction du harnais est annulée après chaque
 * test, et chaque cas avance de quatre ans.
 *
 * Lancement : dev/test package=taxReturn file=TaxSystemChange
 */
class TaxSystemChangeTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const INDIVIDUAL = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	private \journal\JournalCode $eJournalCode;
	private \user\User $eUser;

	// Les tiers du décor, par leur nom, créés une fois par test
	private array $thirdParties;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

		$fw = new \FailWatch();

		$this->eJournalCode = new \journal\JournalCode();
		$this->eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'CST', 'name' => 'Constatations', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($this->eJournalCode);

		$this->thirdParties = [];

	}

	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	private function createFinancialYear(int $year, string $taxSystem, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, string $legalCategory = self::INDIVIDUAL): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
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

	/**
	 * Un exercice clos, comme le laisse la clôture. Elle passe les refus de `ClosingLib::CLOSE_REFUSALS`, que ce décor
	 * n'a pas à rejouer : seul compte l'état clos.
	 */
	private function close(\financialYear\FinancialYear $eFinancialYear): void {

		$closeDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 month'));

		\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $closeDate]);
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = $closeDate;

	}

	/**
	 * Le tiers du décor qui porte ce nom, créé à sa première citation, et un tiers vide sans nom.
	 */
	private function getThirdParty(?string $name): \thirdParty\ThirdParty {

		if($name === NULL) {
			return new \thirdParty\ThirdParty();
		}

		if(array_key_exists($name, $this->thirdParties) === FALSE) {

			$eThirdParty = new \thirdParty\ThirdParty();

			$fw = new \FailWatch();

			$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Décor 72 E bis '.$name]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$this->thirdParties[$name] = $eThirdParty;

		}

		return $this->thirdParties[$name];

	}

	/**
	 * Le micro-BA clos de l'année, ses écritures, puis le premier réel ouvert avec les corrections demandées.
	 *
	 * @param array $operations Une ligne par écriture : compte, sens, montant, pièce, et le nom de son tiers s'il en a
	 *   un. Une pièce par nom, sous son propre hash : `constatation` au journal extournable, comme la clôture l'écrit,
	 *   `report` en à-nouveau d'un exercice plus ancien, toute autre pièce en saisie à l'OD.
	 * @param array $corrections La valeur retenue de chaque créance corrigée, par sa pièce
	 */
	private function stage(int $year, array $operations, array $corrections = []): array {

		$eFinancialYearPrevious = $this->createFinancialYear($year, \financialYear\FinancialYear::MICRO_BA);
		$eFinancialYearNext = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

		$eJournalCodeOd = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$hashes = [];

		foreach($operations as $operation) {

			[$accountLabel, $type, $amount, $document, $thirdParty] = array_pad($operation, 5, NULL);

			$hashes[$document] ??= \journal\OperationLib::generateHash(match($document) {
				'constatation' => \journal\JournalSetting::HASH_LETTER_ACCRUAL,
				'report' => \journal\JournalSetting::HASH_LETTER_RETAINED,
				default => \journal\JournalSetting::HASH_LETTER_WRITE,
			});

			// Le décor pose les écritures d'un exercice déjà clos, que la saisie refuserait : build() y vérifierait la
			// date dans un exercice ouvert, et refuserait un à-nouveau, que seule l'ouverture écrit.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYearPrevious,
				'journalCode' => ($document === 'constatation') ? $this->eJournalCode : $eJournalCodeOd,
				'accountNumber' => rtrim(substr($accountLabel, 0, 5), '0'),
				'accountLabel' => $accountLabel,
				'thirdParty' => $this->getThirdParty($thirdParty),
				'date' => ($document === 'report') ? $year.'-01-01' : $year.'-12-31',
				'description' => 'Décor '.$document,
				'document' => 'D-'.$document,
				'documentDate' => $year.'-12-31',
				'amount' => $amount,
				'type' => $type,
				'hash' => $hashes[$document],
				'isOpening' => ($document === 'report'),
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		$this->close($eFinancialYearPrevious);

		$amounts = [];

		foreach(\financialYear\EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext) as $eOperation) {
			if(
				$eOperation['entryKey'] !== NULL and
				array_key_exists(substr((string)$eOperation['document'], 2), $corrections)
			) {
				$amounts[$eOperation['entryKey']] = $corrections[substr($eOperation['document'], 2)];
			}
		}

		\financialYear\OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], \financialYear\EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => $amounts]));

		return [$eFinancialYearPrevious, $eFinancialYearNext];

	}

	/**
	 * Le bilan d'entrée qui suit un livre, tel que getBookReceivables() le relit : l'à-nouveau du 411 de chaque pièce, et
	 * la ligne de sa contre-passation au 7x, sous le même hash, avec le même tiers et la même pièce. Le reste de la
	 * contre-passation n'est pas lu.
	 *
	 * @param array $operations Une ligne par écriture : compte, sens, montant, pièce, nom du tiers
	 */
	private function writeBookOpening(\financialYear\FinancialYear $eFinancialYear, array $operations): void {

		$eJournalCodeOd = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$hashes = [];

		foreach($operations as [$accountLabel, $type, $amount, $document, $thirdParty]) {

			$hashes[$document] ??= \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

			// L'ouverture après un livre ne s'écrit que par \financialYear\OpeningLib::open(), sur une proposition tirée des
			// factures dues : build() refuserait l'à-nouveau, et le décor ne pose que les lignes que la lecture relit.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCodeOd,
				'accountNumber' => rtrim(substr($accountLabel, 0, 5), '0'),
				'accountLabel' => $accountLabel,
				'thirdParty' => $this->getThirdParty($thirdParty),
				'date' => $eFinancialYear['startDate'],
				'description' => 'Décor '.$document,
				'document' => 'D-'.$document,
				'documentDate' => $eFinancialYear['startDate'],
				'amount' => $amount,
				'type' => $type,
				'hash' => $hashes[$document],
				'isOpening' => \account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS),
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function clean(\financialYear\FinancialYear ...$financialYears): void {

		\journal\Operation::model()->whereFinancialYear('IN', $financialYears)->delete();
		\asset\Amortization::model()->whereFinancialYear('IN', $financialYears)->delete();
		\financialYear\FinancialYear::model()->whereId('IN', $financialYears)->delete();
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Les cas de l'article 72 E bis, chacun avec ses écritures, ses corrections, la base attendue et le montant.
	 */
	private function getScenarios(bool $hasVat): array {

		$D = \journal\Operation::DEBIT;
		$C = \journal\Operation::CREDIT;

		if($hasVat === FALSE) {

			return [
				'créance de 100, encaissée dans le réel' => [[
					['41100000', $D, 100.0, 'facture'], ['70600000', $C, 100.0, 'facture'],
				], [], 100.0, 13, FALSE],
				'créance de 100 retenue à 60, dépréciée de 40' => [[
					['41100000', $D, 100.0, 'constatation'], ['70600000', $C, 100.0, 'constatation'],
				], ['constatation' => '60'], 60.0, 8, FALSE],
				'créance reportée d\'un exercice plus ancien, comptée TTC sans signal' => [[
					['41100000', $D, 100.0, 'report'], ['10800000', $C, 100.0, 'report'],
				], [], 100.0, 13, FALSE],
				'créance de 100 et règlement non lettré de 40' => [[
					['41100000', $D, 100.0, 'facture'], ['70600000', $C, 100.0, 'facture'],
					['51200000', $D, 40.0, 'banque'], ['41100000', $C, 40.0, 'banque'],
				], [], 60.0, 8, FALSE],
				'créance de 100 sur A, acompte de 40 reçu de B, qui ne la réduit pas' => [[
					['41100000', $D, 100.0, 'facture', 'A'], ['70600000', $C, 100.0, 'facture', 'A'],
					['51200000', $D, 40.0, 'banque'], ['41100000', $C, 40.0, 'banque', 'B'],
				], [], 100.0, 13, FALSE],
				'acompte de 40 reçu de B, seul client' => [[
					['51200000', $D, 40.0, 'banque'], ['41100000', $C, 40.0, 'banque', 'B'],
				], [], 0.0, 0, FALSE],
				'créance de 100 sur A, 411 sans client créditeur de 40' => [[
					['41100000', $D, 100.0, 'facture', 'A'], ['70600000', $C, 100.0, 'facture', 'A'],
					['51200000', $D, 40.0, 'banque'], ['41100000', $C, 40.0, 'banque'],
				], [], 100.0, 13, FALSE],
				'créance de 100 sur A, réglée de 40 par A' => [[
					['41100000', $D, 100.0, 'facture', 'A'], ['70600000', $C, 100.0, 'facture', 'A'],
					['51200000', $D, 40.0, 'banque'], ['41100000', $C, 40.0, 'banque', 'A'],
				], [], 60.0, 8, FALSE],
			];

		}

		return [
			'créance de 110 dont 10 de TVA' => [[
				['41100000', $D, 110.0, 'facture'], ['70600000', $C, 100.0, 'facture'], ['44571000', $C, 10.0, 'facture'],
			], [], 100.0, 13, FALSE],
			'créance de 110 dont 10 de TVA sur les encaissements' => [[
				['41100000', $D, 110.0, 'facture'], ['70600000', $C, 100.0, 'facture'], ['44588000', $C, 10.0, 'facture'],
			], [], 100.0, 13, FALSE],
			'facture à établir de 220 dont 20 au 44587' => [[
				['41810000', $D, 220.0, 'constatation'], ['70600000', $C, 200.0, 'constatation'], ['44587000', $C, 20.0, 'constatation'],
			], [], 200.0, 26, FALSE],
			'4181 saisi hors journal extournable, compté TTC et signalé' => [[
				['41810000', $D, 220.0, 'saisie'], ['70600000', $C, 220.0, 'saisie'],
			], [], 220.0, 29, TRUE],
			'491 de 50 sans tiers reporté du micro, créances de 100 sans TVA et de 110 dont 10' => [[
				['41100000', $D, 100.0, 'sans TVA'], ['70600000', $C, 100.0, 'sans TVA'],
				['41100000', $D, 110.0, 'avec TVA'], ['70600000', $C, 100.0, 'avec TVA'], ['44571000', $C, 10.0, 'avec TVA'],
				['68174000', $D, 50.0, 'dépréciation'], ['49100000', $C, 50.0, 'dépréciation'],
			], [], 150.0, 20, FALSE],
			'créance de 110 dont 10 retenue à 55, 491 de 50 hors taxes' => [[
				['41100000', $D, 110.0, 'constatation'], ['70600000', $C, 100.0, 'constatation'], ['44587000', $C, 10.0, 'constatation'],
			], ['constatation' => '55'], 50.0, 7, FALSE],
			'créance de 110 dont 10 et avoir de 55 dont 5' => [[
				['41100000', $D, 110.0, 'facture'], ['70600000', $C, 100.0, 'facture'], ['44571000', $C, 10.0, 'facture'],
				['41100000', $C, 55.0, 'avoir'], ['70600000', $D, 50.0, 'avoir'], ['44571000', $D, 5.0, 'avoir'],
			], [], 50.0, 7, FALSE],
			'créance de 110 dont 10 et règlement non lettré de 55' => [[
				['41100000', $D, 110.0, 'facture'], ['70600000', $C, 100.0, 'facture'], ['44571000', $C, 10.0, 'facture'],
				['51200000', $D, 55.0, 'banque'], ['41100000', $C, 55.0, 'banque'],
			], [], 50.0, 7, FALSE],
			'créance reportée d\'un exercice plus ancien, comptée TTC et signalée' => [[
				['41100000', $D, 100.0, 'report'], ['10800000', $C, 100.0, 'report'],
			], [], 100.0, 13, TRUE],
			'créance de 110 dont 10 sur A, avoir de 55 dont 5 à B, qui ne la réduit pas' => [[
				['41100000', $D, 110.0, 'facture', 'A'], ['70600000', $C, 100.0, 'facture', 'A'], ['44571000', $C, 10.0, 'facture', 'A'],
				['41100000', $C, 55.0, 'avoir', 'B'], ['70600000', $D, 50.0, 'avoir', 'B'], ['44571000', $D, 5.0, 'avoir', 'B'],
			], [], 100.0, 13, FALSE],
			'créance de 110 dont 10 sur A, crédit de 55 sans pièce de B, écarté sans signal' => [[
				['41100000', $D, 110.0, 'facture', 'A'], ['70600000', $C, 100.0, 'facture', 'A'], ['44571000', $C, 10.0, 'facture', 'A'],
				['41100000', $C, 55.0, 'report', 'B'], ['10800000', $D, 55.0, 'report'],
			], [], 100.0, 13, FALSE],
			'créance de 110 dont 10 sur A, crédit de 55 sans pièce de A, au rapport de A et signalé' => [[
				['41100000', $D, 110.0, 'facture', 'A'], ['70600000', $C, 100.0, 'facture', 'A'], ['44571000', $C, 10.0, 'facture', 'A'],
				['41100000', $C, 55.0, 'report', 'A'], ['10800000', $D, 55.0, 'report'],
			], [], 50.0, 7, TRUE],
		];

	}

	public function testReceivables(): void {

		$year = 1700;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.', hasVat '.(int)$hasVat;

			$this->setHasVat($hasVat);

			// Le livre des recettes vers le réel : la ligne lit le bilan d'entrée écrit à l'ouverture, ici aucun, donc
			// une ligne à zéro. Les créances d'un livre sont éprouvées par financialYear/test/EntryBalanceBook.t.php.
			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$eFinancialYearPrevious = $this->createFinancialYear($year, \financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::CASH_RECEIPTS);
				$eFinancialYearNext = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
				$this->close($eFinancialYearPrevious);

				$receivables = TaxSystemChangeLib::getReceivables($eFinancialYearNext);

				$this->assertEquals(
					['base' => 0.0, 'amount' => 0, 'isUnknown' => FALSE],
					['base' => $receivables['base'], 'amount' => $receivables['amount'], 'isUnknown' => $receivables['isUnknown']],
					$label.' : une ligne à zéro'
				);

				// Une créance sur A et un avoir dû à B au dernier jour du livre : l'avoir ne réduit pas la créance
				$D = \journal\Operation::DEBIT;
				$C = \journal\Operation::CREDIT;

				$this->writeBookOpening($eFinancialYearNext, $hasVat ?
					[['41100000', $D, 110.0, 'facture', 'A'], ['70600000', $D, 100.0, 'facture', 'A'], ['41100000', $C, 55.0, 'avoir', 'B'], ['70600000', $C, 50.0, 'avoir', 'B']] :
					[['41100000', $D, 100.0, 'facture', 'A'], ['70600000', $D, 100.0, 'facture', 'A'], ['41100000', $C, 50.0, 'avoir', 'B'], ['70600000', $C, 50.0, 'avoir', 'B']]
				);

				$receivables = TaxSystemChangeLib::getReceivables($eFinancialYearNext);

				$this->assertEquals(
					['base' => 100.0, 'amount' => 13, 'isUnknown' => FALSE],
					['base' => $receivables['base'], 'amount' => $receivables['amount'], 'isUnknown' => $receivables['isUnknown']],
					$label.' : la créance de A hors taxes, l\'avoir de B écarté'
				);

				$this->clean($eFinancialYearPrevious, $eFinancialYearNext);
				$year += 4;

				return;

			}

			foreach($this->getScenarios($hasVat) as $scenario => [$operations, $corrections, $base, $amount, $isUnknown]) {

				[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage($year, $operations, $corrections);

				$receivables = TaxSystemChangeLib::getReceivables($eFinancialYearNext);

				$this->assertEquals(
					['base' => $base, 'amount' => $amount, 'isUnknown' => $isUnknown],
					['base' => $receivables['base'], 'amount' => $receivables['amount'], 'isUnknown' => $receivables['isUnknown']],
					$label.', '.$scenario
				);

				$this->clean($eFinancialYearPrevious, $eFinancialYearNext);
				$year += 4;

			}

		});

	}

	/**
	 * Les à-nouveaux du 411 rejoués sur l'exercice clos ne valent plus ceux que l'ouverture a écrits : la ligne se
	 * signale, sans changer de montant.
	 */
	public function testReplayGuard(): void {

		$this->setHasVat(TRUE);

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage(1600, [
			['41100000', \journal\Operation::DEBIT, 110.0, 'facture'], ['70600000', \journal\Operation::CREDIT, 100.0, 'facture'], ['44571000', \journal\Operation::CREDIT, 10.0, 'facture'],
		]);

		$this->assertFalse(TaxSystemChangeLib::getReceivables($eFinancialYearNext)['isUnknown'], 'à l\'ouverture, rien à signaler');

		// Un à-nouveau ne se modifie pas dans le produit (Operation::acceptUpdate()) : le décor pose l'écart qu'un
		// délettrage de l'exercice clos ferait apparaître.
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYearNext)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', '411%')
			->update(['amount' => 90.0]);

		$receivables = TaxSystemChangeLib::getReceivables($eFinancialYearNext);

		$this->assertEquals([13, TRUE], [$receivables['amount'], $receivables['isUnknown']], 'l\'écart se signale');

		$this->clean($eFinancialYearPrevious, $eFinancialYearNext);

	}

	/**
	 * Hors du premier exercice au réel après le micro-BA, aucune ligne : l'exercice suivant, une société, l'impôt sur
	 * les sociétés.
	 */
	public function testOutOfScope(): void {

		$this->setHasVat(FALSE);

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage(1500, [
			['41100000', \journal\Operation::DEBIT, 100.0, 'facture'], ['70600000', \journal\Operation::CREDIT, 100.0, 'facture'],
		]);

		$this->close($eFinancialYearNext);
		$eFinancialYearFollowing = $this->createFinancialYear(1502, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

		$this->assertEquals(NULL, TaxSystemChangeLib::getReceivables($eFinancialYearFollowing), 'l\'exercice suivant le premier réel');

		$this->clean($eFinancialYearPrevious, $eFinancialYearNext, $eFinancialYearFollowing);

		$eFinancialYearPrevious = $this->createFinancialYear(1504, \financialYear\FinancialYear::MICRO_BA, legalCategory: \structure\StructureSetting::CATEGORIE_GAEC);
		$eFinancialYearNext = $this->createFinancialYear(1505, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: \structure\StructureSetting::CATEGORIE_GAEC);
		$this->close($eFinancialYearPrevious);

		$this->assertEquals([NULL, NULL], [TaxSystemChangeLib::getReceivables($eFinancialYearNext), TaxSystemChangeLib::getGrants($eFinancialYearNext)], 'une société');

		// Une ligne saisie à la main avant le changement de catégorie reste à la liasse, sans détail où mener
		$this->assertEquals(
			['hasDetail' => FALSE, 'isUnknown' => FALSE],
			TaxSystemChangeLib::getOrigin(TaxSystemChangeLib::getReceivables($eFinancialYearNext)),
			'une société, l\'origine de la ligne'
		);

		$this->clean($eFinancialYearPrevious, $eFinancialYearNext);

	}

	private function createGrant(string $acquisitionDate, bool $isGrant = TRUE): \asset\Asset {

		$accountLabel = $isGrant ? '13100000' : '21540000';

		// Sans build() : il contrôlerait les durées, les modes et le compte, ici fixés à des valeurs valides, et
		// une subvention attribuée sous un exercice clos, que la saisie n'accepte plus.
		$eAsset = new \asset\Asset([
			'accountNumber' => substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'value' => 10000.0,
			'residualValue' => 0.0,
			'description' => 'Décor subvention '.$acquisitionDate,
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => $isGrant,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => $acquisitionDate,
			'startDate' => $isGrant ? NULL : $acquisitionDate,
			'status' => \asset\Asset::ONGOING,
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
	 * Une subvention de 10 000 attribuée sous le micro-BA et reprise de 2 000 par an se déduit chaque année au réel,
	 * pas une subvention attribuée au réel. Une subvention attribuée avant le premier exercice tenu dans
	 * Ouvretaferme l'a été au micro-BA quand ce premier exercice y est. Un bien qui n'est pas une subvention n'entre
	 * pas, et un exercice au micro-BA n'a pas de ligne. Le micro-BA se tient en compta complète ou au livre des
	 * recettes, le réel toujours en compta complète.
	 */
	public function testGrants(): void {

		$year = 1400;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.', hasVat '.(int)$hasVat;

			$this->setHasVat($hasVat);

			$eFinancialYearMicro = $this->createFinancialYear($year, \financialYear\FinancialYear::MICRO_BA, $accountingMode);
			$eFinancialYearFirst = $this->createFinancialYear($year + 1, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
			$eFinancialYearSecond = $this->createFinancialYear($year + 2, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

			$eAssetMicro = $this->createGrant($year.'-06-01');
			$eAssetReal = $this->createGrant(($year + 1).'-03-01');
			$eAssetBefore = $this->createGrant(($year - 10).'-01-01');
			$eAssetGood = $this->createGrant($year.'-06-01', FALSE);

			foreach([$eFinancialYearFirst, $eFinancialYearSecond] as $eFinancialYear) {
				$this->recover($eAssetMicro, $eFinancialYear, 2000.0);
				$this->recover($eAssetReal, $eFinancialYear, 500.0);
				$this->recover($eAssetGood, $eFinancialYear, 700.0);
			}

			$this->recover($eAssetBefore, $eFinancialYearFirst, 300.0);

			$this->assertEquals(NULL, TaxSystemChangeLib::getGrants($eFinancialYearMicro), $label.' : au micro-BA, aucune ligne');

			$first = TaxSystemChangeLib::getGrants($eFinancialYearFirst);
			$this->assertEquals([2300, [$eAssetMicro['id'], $eAssetBefore['id']]], [$first['amount'], array_column($first['grants'], 'asset')], $label.' : premier réel, 2 000 de la subvention du micro et 300 de celle d\'avant');

			$second = TaxSystemChangeLib::getGrants($eFinancialYearSecond);
			$this->assertEquals([2000, [$eAssetMicro['id']]], [$second['amount'], array_column($second['grants'], 'asset')], $label.' : exercice suivant, encore 2 000');

			\asset\Asset::model()->whereId('IN', [$eAssetMicro, $eAssetReal, $eAssetBefore, $eAssetGood])->delete();
			$this->clean($eFinancialYearMicro, $eFinancialYearFirst, $eFinancialYearSecond);
			$year += 4;

		});

	}

}
?>
