<?php
namespace financialYear;

/**
 * L'écriture des réponses de l'étape Tiers (ImportLib::writeImport(), attachLabelThirdParties()) : le
 * tiers posé sur les lignes 401 et 411 de chaque libellé, ses rôles, et le tiers d'un à-nouveau, qui
 * est celui de son libellé quelle que soit la ligne qu'il reporte, pour que le bilan solde le compte.
 *
 * Le fichier est traité dans l'exercice 2026 de la structure de référence, dans la transaction du test,
 * sous chacun des quatre régimes. Chaque régime numérote ses écritures et nomme ses tiers à part, pour
 * ne pas lire ceux du tour précédent. Libellés d'écriture préfixés `zzWriteAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportThirdPartyWrite
 */
class ImportThirdPartyWriteTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/** Le tour de eachRegime(), qui décale les numéros d'écriture et nomme les tiers. */
	private int $round = 0;

	/** Les lignes 401 et 411 reçoivent le tiers de leur libellé, les autres aucun ; les rôles suivent. */
	public function testAnswersAreWritten(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->setRegime($accountingMode, $hasVat);
			$name = $this->name('Agribio');

			$eThirdPartyExisting = $this->createThirdParty($this->name('Existant'));

			$cOperation = $this->import([
				'ACH|Achats|{1}|20260310|60100000|Achats|||F1|20260310|zzWriteAi charge {r}|30,00|0,00',
				'ACH|Achats|{1}|20260310|401AGRI|'.$name.'|||F1|20260310|zzWriteAi fournisseur {r}|0,00|30,00',
				'VEN|Ventes|{2}|20260311|411AGRI|'.$name.'|||V1|20260311|zzWriteAi client {r}|50,00|0,00',
				'VEN|Ventes|{2}|20260311|70100000|Ventes|||V1|20260311|zzWriteAi produit {r}|0,00|50,00',
				'VEN|Ventes|{3}|20260312|411EXI|'.$this->name('Existant client').'|||V2|20260312|zzWriteAi rattaché {r}|20,00|0,00',
				'VEN|Ventes|{3}|20260312|70100000|Ventes|||V2|20260312|zzWriteAi produit 2 {r}|0,00|20,00',
				'VEN|Ventes|{4}|20260313|411DIV|Clients divers|||V3|20260313|zzWriteAi écarté {r}|10,00|0,00',
				'VEN|Ventes|{4}|20260313|70100000|Ventes|||V3|20260313|zzWriteAi produit 3 {r}|0,00|10,00',
			], [
				$name => ['nom' => $name, 'id' => NULL],
				$this->name('Existant client') => ['nom' => $eThirdPartyExisting['name'], 'id' => $eThirdPartyExisting['id']],
				'Clients divers' => NULL,
			]);

			$eThirdParty = $cOperation['zzWriteAi fournisseur '.$this->round]['thirdParty'];

			$this->assertEquals($name, $eThirdParty['name'], $label.' : le tiers créé sous le nom choisi');
			$this->assertTrue($eThirdParty->is($cOperation['zzWriteAi client '.$this->round]['thirdParty']), $label.' : le même libellé des deux côtés donne un seul tiers');
			$this->assertEquals(['customer' => 1, 'supplier' => 1], $this->getRoles($eThirdParty), $label.' : un rôle de chaque côté');
			$this->assertTrue($cOperation['zzWriteAi charge '.$this->round]['thirdParty']->empty(), $label.' : une charge reste sans tiers');
			$this->assertTrue($cOperation['zzWriteAi produit '.$this->round]['thirdParty']->empty(), $label.' : un produit reste sans tiers');
			$this->assertTrue($eThirdPartyExisting->is($cOperation['zzWriteAi rattaché '.$this->round]['thirdParty']), $label.' : le tiers rattaché');
			$this->assertEquals(['customer' => 1], $this->getRoles($eThirdPartyExisting), $label.' : le tiers rattaché prend le rôle client');
			$this->assertTrue($cOperation['zzWriteAi écarté '.$this->round]['thirdParty']->empty(), $label.' : « Ne pas créer de tiers »');

			$this->assertEquals(1, \thirdParty\ThirdParty::model()->whereName($name)->count(), $label.' : un seul tiers à ce nom');

		});

	}

	/**
	 * À l'engagement, une ligne qui porte un CompAuxNum garde le tiers que le compte auxiliaire lui a
	 * donné ; en trésorerie, elle reçoit celui de la réponse.
	 */
	public function testAuxiliaryLines(): void {

		foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {

			$label = $this->setRegime(FinancialYear::ACCOUNTING, TRUE, $accountingType);
			$name = $this->name('Auxiliaire');

			$cOperation = $this->import([
				'ACH|Achats|{1}|20260310|60100000|Achats|||F1|20260310|zzWriteAi charge {r}|30,00|0,00',
				'ACH|Achats|{1}|20260310|40100000|Fournisseurs|AUX'.$this->round.'|'.$name.'|F1|20260310|zzWriteAi auxiliaire {r}|0,00|30,00',
			], [
				$name => ['nom' => $name.' choisi', 'id' => NULL],
			]);

			$eThirdParty = $cOperation['zzWriteAi auxiliaire '.$this->round]['thirdParty'];

			$expected = match($accountingType) {
				FinancialYear::ACCRUAL => $name,
				FinancialYear::CASH => $name.' choisi',
			};

			$this->assertEquals($expected, $eThirdParty['name'], $label);

		}

	}

	/** Le même libellé dans deux fichiers donne un tiers ; le rejeu d'une réponse ne le recrée pas. */
	public function testSameLabelTwoFiles(): void {

		$label = $this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);
		$name = $this->name('Deux fichiers');
		$answers = [$name => ['nom' => $name, 'id' => NULL]];

		$cOperation1 = $this->import([
			'ACH|Achats|{1}|20260310|60100000|Achats|||F1|20260310|zzWriteAi charge {r}|30,00|0,00',
			'ACH|Achats|{1}|20260310|401DEUX|'.$name.'|||F1|20260310|zzWriteAi premier {r}|0,00|30,00',
		], $answers, 'zzWriteAi-1.txt');

		$cOperation2 = $this->import([
			'ACH|Achats|{2}|20260410|60100000|Achats|||F2|20260410|zzWriteAi charge 2 {r}|30,00|0,00',
			'ACH|Achats|{2}|20260410|401DEUX|'.$name.'|||F2|20260410|zzWriteAi second {r}|0,00|30,00',
		], $answers, 'zzWriteAi-2.txt');

		$eThirdParty = $cOperation1['zzWriteAi premier '.$this->round]['thirdParty'];

		$this->assertTrue($eThirdParty->notEmpty(), $label);
		$this->assertTrue($eThirdParty->is($cOperation2['zzWriteAi second '.$this->round]['thirdParty']), 'le second fichier trouve le tiers par son nom');
		$this->assertEquals(1, \thirdParty\ThirdParty::model()->whereName($name)->count());
		$this->assertEquals(['supplier' => 2], $this->getRoles($eThirdParty), 'les rôles s\'additionnent');

	}

	/** Un tiers rattaché, supprimé depuis le lancement, se cherche par son nom, puis se crée. */
	public function testVanishedThirdParty(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);
		$name = $this->name('Disparu');

		$cOperation = $this->import([
			'ACH|Achats|{1}|20260310|60100000|Achats|||F1|20260310|zzWriteAi charge {r}|30,00|0,00',
			'ACH|Achats|{1}|20260310|401DISP|'.$name.'|||F1|20260310|zzWriteAi disparu {r}|0,00|30,00',
		], [
			$name => ['nom' => $name, 'id' => 999999999],
		]);

		$eThirdParty = $cOperation['zzWriteAi disparu '.$this->round]['thirdParty'];

		$this->assertEquals($name, $eThirdParty['name']);
		$this->assertTrue($eThirdParty['id'] !== 999999999);

		$eTask = \queue\Task::model()
			->select(['payload'])
			->whereReference(self::STRUCTURE)
			->whereAction(\proof\MatchLib::THIRD_PARTIES)
			->whereElement($eThirdParty['id'])
			->get();

		$this->assertEquals([$eThirdParty['id']], $eTask['payload']['thirdParties'] ?? NULL, 'le tiers créé part au rapprochement des justificatifs');

	}

	/** Un fichier sans réponse de l'étape (reprise en ligne de commande, import d'avant l'étape) ne pose aucun tiers. */
	public function testNoAnswer(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);
		$name = $this->name('Sans réponse');

		$cOperation = $this->import([
			'ACH|Achats|{1}|20260310|60100000|Achats|||F1|20260310|zzWriteAi charge {r}|30,00|0,00',
			'ACH|Achats|{1}|20260310|401SANS|'.$name.'|||F1|20260310|zzWriteAi sans {r}|0,00|30,00',
		], NULL);

		$this->assertTrue($cOperation['zzWriteAi sans '.$this->round]['thirdParty']->empty());
		$this->assertEquals(0, \thirdParty\ThirdParty::model()->whereName($name)->count());

	}

	/**
	 * Un nom que le schéma refuse dans la file laisse son groupe sans tiers, sans arrêter l'import : les
	 * autres groupes du fichier reçoivent le leur. La réponse est posée à la main, le lancement ne
	 * laissant passer aucun nom refusé.
	 */
	public function testRefusedName(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);
		$refused = $this->name('Refusé');
		$name = $this->name('Accepté');

		$cThirdPartyBefore = \thirdParty\ThirdParty::model()->select('id')->getCollection();

		$cOperation = $this->import([
			'ACH|Achats|{1}|20260310|60100000|Achats|||F1|20260310|zzWriteAi charge {r}|30,00|0,00',
			'ACH|Achats|{1}|20260310|401REF|'.$refused.'|||F1|20260310|zzWriteAi refusé {r}|0,00|30,00',
			'ACH|Achats|{2}|20260311|60100000|Achats|||F2|20260311|zzWriteAi charge 2 {r}|20,00|0,00',
			'ACH|Achats|{2}|20260311|401ACC|'.$name.'|||F2|20260311|zzWriteAi accepté {r}|0,00|20,00',
		], [
			$refused => ['nom' => '', 'id' => NULL],
			$name => ['nom' => $name, 'id' => NULL],
		]);

		$this->assertTrue($cOperation['zzWriteAi refusé '.$this->round]['thirdParty']->empty(), 'la ligne du nom refusé reste sans tiers');
		$this->assertEquals($name, $cOperation['zzWriteAi accepté '.$this->round]['thirdParty']['name'], 'l\'autre groupe reçoit son tiers');
		$this->assertEquals(1, \thirdParty\ThirdParty::model()->select('id')->getCollection()->count() - $cThirdPartyBefore->count(), 'seul le tiers accepté est créé');

	}

	/**
	 * Un à-nouveau prend le tiers de son libellé, quelle que soit la ligne qu'il reporte : du même tiers,
	 * d'un autre, sans tiers, en double ou absente, et sans pièce. Un à-nouveau sur le compte collectif,
	 * sans libellé de tiers, n'en reçoit aucun. Joué sous les quatre régimes, et en comptabilité tenue en
	 * trésorerie.
	 */
	public function testOpeningRule(): void {

		$this->eachRegime(fn(string $accountingMode, bool $hasVat) => $this->checkOpeningRule($this->setRegime($accountingMode, $hasVat)));

		$this->checkOpeningRule($this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH));

	}

	private function checkOpeningRule(string $label): void {

		$name = $this->name('Report');
		$r = $this->round;

		$eThirdPartyLabel = $this->createThirdParty($name);
		$eThirdPartyOther = $this->createThirdParty($this->name('Autre'));

		$this->createOrigin('401REP', 'P'.$r.'A', $eThirdPartyLabel);
		$this->createOrigin('401REP', 'P'.$r.'B', $eThirdPartyOther);
		$this->createOrigin('401REP', 'P'.$r.'C', new \thirdParty\ThirdParty());
		$this->createOrigin('401REP', 'P'.$r.'D', $eThirdPartyLabel);
		$this->createOrigin('401REP', 'P'.$r.'D', $eThirdPartyOther);
		$this->createOrigin('40100000', 'P'.$r.'F', $eThirdPartyLabel);

		// ODB, journal d'à-nouveaux que la structure de référence porte déjà : un journal inconnu poserait sa question
		$cOperation = $this->import([
			'ODB|OD Bilan|{1}|20260101|401REP|'.$name.'|||P'.$r.'A|20251110|zzWriteAi même tiers {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|401REP|'.$name.'|||P'.$r.'B|20251110|zzWriteAi autre tiers {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|401REP|'.$name.'|||P'.$r.'C|20251110|zzWriteAi sans tiers {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|401REP|'.$name.'|||P'.$r.'D|20251110|zzWriteAi en double {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|401REP|'.$name.'|||P'.$r.'E|20251110|zzWriteAi absente {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|401REP|'.$name.'||||20251110|zzWriteAi sans pièce {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|40100000|Fournisseurs|||P'.$r.'F|20251110|zzWriteAi collectif {r}|0,00|10,00',
			'ODB|OD Bilan|{1}|20260101|51200000|Banque||||20251110|zzWriteAi banque {r}|70,00|0,00',
		], [
			$name => ['nom' => $name, 'id' => $eThirdPartyLabel['id']],
		]);

		foreach(['même tiers', 'autre tiers', 'sans tiers', 'en double', 'absente', 'sans pièce'] as $case) {
			$this->assertTrue($eThirdPartyLabel->is($cOperation['zzWriteAi '.$case.' '.$r]['thirdParty']), $label.' : ligne reportée '.$case.', le tiers du libellé');
		}

		$this->assertTrue($cOperation['zzWriteAi collectif '.$r]['thirdParty']->empty(), $label.' : sans libellé sur le collectif, aucun tiers');
		$this->assertEquals(['supplier' => 6], $this->getRoles($eThirdPartyLabel), $label.' : un rôle par ligne du libellé');
		$this->assertEquals([], $this->getRoles($eThirdPartyOther), $label.' : la ligne reportée ne donne pas de rôle');

	}

	/**
	 * Une facture de l'exercice précédent sans tiers, son à-nouveau, puis son règlement avec le tiers du
	 * libellé : la dette est éteinte (PCG art. 1214-40), et le bilan, qui solde le compte par tiers, n'en
	 * lit aucun solde. Un à-nouveau sans tiers face au règlement nommé y laisserait une dette au passif et
	 * un fournisseur débiteur à l'actif.
	 *
	 * Joué en comptabilité complète avec TVA, tenue à l'engagement puis en trésorerie : le bilan ne lit pas
	 * la TVA, la tenue est donc la seule variante qui compte ici.
	 */
	public function testOpeningSettledInBalanceSheet(): void {

		foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {

			$label = $this->setRegime(FinancialYear::ACCOUNTING, TRUE, $accountingType);
			$name = $this->name('Réglé');
			$r = $this->round;

			$this->createOrigin('401CAP'.$r, 'C'.$r, new \thirdParty\ThirdParty());

			$cOperation = $this->import([
				'ODB|OD Bilan|{1}|20260101|401CAP'.$r.'|'.$name.'|||C'.$r.'|20251110|zzWriteAi à-nouveau {r}|0,00|10,00',
				'ODB|OD Bilan|{1}|20260101|51200000|Banque||||20251110|zzWriteAi banque {r}|10,00|0,00',
				'ACH|Achats|{2}|20260315|401CAP'.$r.'|'.$name.'|||R'.$r.'|20260315|zzWriteAi règlement {r}|10,00|0,00',
				'ACH|Achats|{2}|20260315|51200000|Banque|||R'.$r.'|20260315|zzWriteAi banque 2 {r}|0,00|10,00',
			], [
				$name => ['nom' => $name, 'id' => NULL],
			]);

			$eThirdParty = $cOperation['zzWriteAi règlement '.$r]['thirdParty'];

			$this->assertTrue($eThirdParty->notEmpty(), $label.' : le règlement reçoit le tiers du libellé');
			$this->assertTrue($eThirdParty->is($cOperation['zzWriteAi à-nouveau '.$r]['thirdParty']), $label.' : l\'à-nouveau porte le même tiers que le règlement');
			$this->assertEquals([], $this->getBalances('401CAP'.$r), $label.' : la facture réglée ne laisse aucun solde au bilan');

		}

	}

	/**
	 * Deux factures de l'exercice précédent du même tiers sur un même sous-compte, et leurs deux
	 * à-nouveaux sous le même libellé : les deux portent le tiers, et le bilan rend un seul solde, celui
	 * du tiers. Un seul à-nouveau sans tiers ferait reporter tout le solde de l'exercice précédent en plus
	 * de l'autre, ce que voit l'assertion du bilan. Les deux sans tiers, le bilan reporterait le solde par
	 * tiers de l'exercice précédent et rendrait le même -15,00 : ce cas est tenu par les deux assertions
	 * qui lisent le tiers de chaque à-nouveau.
	 *
	 * Joué en comptabilité complète avec TVA, tenue à l'engagement puis en trésorerie : le bilan ne lit pas
	 * la TVA, la tenue est donc la seule variante qui compte ici.
	 */
	public function testOpeningsMixedInBalanceSheet(): void {

		foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {

			$label = $this->setRegime(FinancialYear::ACCOUNTING, TRUE, $accountingType);
			$name = $this->name('Mêlé');
			$r = $this->round;

			$eThirdParty = $this->createThirdParty($name);

			$this->createOrigin('401MIX'.$r, 'M'.$r.'A', $eThirdParty, 10.00);
			$this->createOrigin('401MIX'.$r, 'M'.$r.'B', $eThirdParty, 5.00);

			$cOperation = $this->import([
				'ODB|OD Bilan|{1}|20260101|401MIX'.$r.'|'.$name.'|||M'.$r.'A|20251110|zzWriteAi à-nouveau 10 {r}|0,00|10,00',
				'ODB|OD Bilan|{1}|20260101|401MIX'.$r.'|'.$name.'|||M'.$r.'B|20251110|zzWriteAi à-nouveau 5 {r}|0,00|5,00',
				'ODB|OD Bilan|{1}|20260101|51200000|Banque||||20251110|zzWriteAi banque {r}|15,00|0,00',
			], [
				$name => ['nom' => $name, 'id' => $eThirdParty['id']],
			]);

			$this->assertTrue($eThirdParty->is($cOperation['zzWriteAi à-nouveau 10 '.$r]['thirdParty']), $label.' : l\'à-nouveau de 10,00 porte le tiers du libellé');
			$this->assertTrue($eThirdParty->is($cOperation['zzWriteAi à-nouveau 5 '.$r]['thirdParty']), $label.' : l\'à-nouveau de 5,00 porte le tiers du libellé');
			$this->assertEquals([$eThirdParty['id'] => -15.0], $this->getBalances('401MIX'.$r), $label.' : un seul solde, celui du tiers');

		}

	}

	/**
	 * Pose le régime du tour et passe au tour suivant.
	 *
	 * @return string le libellé du tour, pour les messages
	 */
	private function setRegime(string $accountingMode, bool $hasVat, ?string $accountingType = NULL): string {

		$this->round++;

		$accountingType ??= match($accountingMode) {
			FinancialYear::ACCOUNTING => FinancialYear::ACCRUAL,
			FinancialYear::CASH_RECEIPTS => FinancialYear::CASH,
		};

		// Sans build() : l'écran refuse de changer la tenue d'un exercice qui porte des écritures, et la
		// matrice des régimes la change sur l'exercice de la structure de référence
		FinancialYear::model()
			->whereId($this->financialYearByYear('2026')['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType]);

		// Sans ConfigurationLib : la TVA se pose ici pour la matrice des régimes, pas comme un choix de la structure
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		FinancialYearLib::deleteCache($this->eStructure);

		return $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

	}

	private function name(string $name): string {
		return 'zzWriteAi '.$name.' '.$this->round;
	}

	private function getRoles(\thirdParty\ThirdParty $eThirdParty): array {

		$roles = \thirdParty\ThirdParty::model()
			->select(['roles'])
			->whereId($eThirdParty)
			->get()['roles'] ?? [];

		ksort($roles);

		return $roles;

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);
		\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

		return $eThirdParty;

	}

	/**
	 * Les soldes que le bilan de 2026 lit sur un compte, par tiers, '' pour aucun tiers, débit moins crédit.
	 *
	 * @return array<int|string, float>
	 */
	private function getBalances(string $accountLabel): array {

		$balances = [];

		foreach(\overview\BalanceSheetLib::getSupplierCustomerBalances($this->financialYearByYear('2026')) as $eOperation) {
			if($eOperation['accountLabel'] === \account\AccountLabelLib::pad($accountLabel)) {
				$balances[$eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['id']] = round($eOperation['amount'], 2);
			}
		}

		return $balances;

	}

	/** La ligne de l'exercice 2025 qu'un à-nouveau reporte. */
	private function createOrigin(string $accountLabel, string $document, \thirdParty\ThirdParty $eThirdParty, float $amount = 10.00): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->financialYearByYear('2025'),
			'date' => '2025-11-10',
			'accountNumber' => '401',
			'accountLabel' => \account\AccountLabelLib::pad($accountLabel),
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'zzWriteAi ligne reportée',
			'document' => $document,
			'thirdParty' => $eThirdParty,
			'type' => \journal\Operation::CREDIT,
			'amount' => $amount,
		]);

		// Sans build() : il refuse une écriture dans un exercice clos, et c'est l'écriture d'un exercice
		// clos que le décor reproduit, passée avant la clôture
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Traite un FEC fait des lignes données, avec les réponses de l'étape Tiers, et rend ses écritures
	 * indexées par leur libellé. `{r}` prend le numéro du tour, `{n}` un numéro d'écriture propre au tour.
	 *
	 * @param array<string, ?array>|null $answers la réponse par libellé de tiers, NULL pour un fichier sans réponse
	 */
	private function import(array $lines, ?array $answers, string $filename = 'zzWriteAi.txt'): \Collection {

		$eFinancialYear = $this->financialYearByYear('2026');

		$lines = array_map(fn(string $line) => preg_replace_callback('/\{([0-9])\}/', fn($match) => (string)($this->round * 100 + (int)$match[1]), str_replace('{r}', (string)$this->round, $line)), $lines);

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => $filename,
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		// Sans ImportLib::create() : le test pose lui-même les règles que le lancement aurait écrites
		Import::model()->insert($eImport);

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($answers !== NULL) {

			$rules = ImportLib::extractRules($eStructure, $eImport, $eFinancialYear);

			foreach($rules['libellesTiers'] as $label => $rule) {
				$rules['libellesTiers'][$label]['tiers'] = $answers[(string)$label] ?? NULL;
			}

			Import::model()->update($eImport, ['rules' => $rules]);

		}

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit, sans renvoi à l\'utilisateur');

		return \journal\Operation::model()
			->select(['description', 'accountLabel', 'thirdParty' => ['name']])
			->whereFinancialYear($eFinancialYear)
			->whereDescription('LIKE', 'zzWriteAi%')
			->getCollection(index: 'description');

	}

}
?>
