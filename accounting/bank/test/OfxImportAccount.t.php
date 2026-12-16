<?php
namespace bank;

/**
 * Un fichier OFX et le compte où il s'importe.
 *
 * Les jours qu'une synchronisation Enable Banking a déjà couverts sont sautés, pour ne pas importer
 * deux fois le même mouvement sous deux identifiants : ce sont les jours synchronisés du compte
 * importé, et d'aucun autre, le premier compris. La boucle comparait un jour à la date et l'heure du
 * début de la synchronisation (`'2026-03-01' < '2026-03-01 00:00:00'` en chaînes), et lisait les
 * synchronisations de tous les comptes de la structure.
 *
 * Un fichier qui ne dit pas de quel compte il vient ne se perd pas : il s'importe dans le compte choisi
 * quand celui-ci ne porte pas d'identifiants OFX, et attend le choix du compte sinon.
 *
 * Lancement : dev/test package=bank file=OfxImportAccount
 */
class OfxImportAccountTest extends BankFixtureTest {

	public function testSynchronizedDaysOfTheAccountAreSkipped(): void {

		$this->cover($this->getBankAccount(), $this->getDay(-10), $this->getDay(-9));

		[$fw, $eImport] = $this->import($this->getOfx([
			$this->getDay(-10) => 'premier jour synchronisé',
			$this->getDay(-9) => 'dernier jour synchronisé',
			$this->getDay(-8) => 'jour libre',
		]), $this->getBankAccount());

		$this->assertTrue($fw->ok(), 'l\'import passe, lu : '.json_encode($fw->get()));
		$this->assertEquals(['jour libre'], $this->getNames($eImport), 'seul le jour que la synchronisation ne couvre pas entre, premier jour compris');

	}

	public function testSynchronizedDaysOfAnotherAccountAreImported(): void {

		$this->cover(self::createBankAccount(), $this->getDay(-10), $this->getDay(-9));

		[$fw, $eImport] = $this->import($this->getOfx([
			$this->getDay(-9) => 'jour synchronisé ailleurs',
		]), $this->getBankAccount());

		$this->assertTrue($fw->ok(), 'l\'import passe, lu : '.json_encode($fw->get()));
		$this->assertEquals(['jour synchronisé ailleurs'], $this->getNames($eImport), 'la synchronisation d\'un autre compte ne retire rien');

	}

	/**
	 * Le relevé de la carte à débit différé, que porte le même fichier que celui du compte, entre pendant
	 * une période synchronisée : la synchronisation ne rapporte du compte que le prélèvement groupé des
	 * dépenses de la carte, jamais leur détail. Le même fichier déposé une seconde fois ne le verse pas
	 * deux fois.
	 */
	public function testCardDetailEntersDuringSynchronization(): void {

		$this->cover($this->getBankAccount(), $this->getDay(-10), $this->getDay(-5));

		$ofx = $this->getOfx([
			$this->getDay(-8) => 'prélèvement groupé de la carte',
		], card: [
			$this->getDay(-9) => 'dépense carte synchronisée',
			$this->getDay(-7) => 'autre dépense carte synchronisée',
		]);

		[$fw, $eImport] = $this->import($ofx, $this->getBankAccount());

		$this->assertTrue($fw->ok(), 'l\'import passe, lu : '.json_encode($fw->get()));
		$this->assertEquals(['dépense carte synchronisée', 'autre dépense carte synchronisée'], $this->getNames($eImport), 'les dépenses de la carte entrent, la ligne du compte reste écartée');

		[, $eImportAgain] = $this->import($ofx, $this->getBankAccount());

		$this->assertEquals([], $this->getNames($eImportAgain), 'le même fichier ne verse pas une seconde fois les dépenses de la carte');
		$this->assertEquals(2, count($eImportAgain['result']['alreadyImported']), 'elles sont comptées comme déjà importées');

	}

	/**
	 * Le RIB du fichier, banque, guichet et compte, donne son IBAN au compte qui n'en a pas : la clé RIB du décor
	 * vaut 15, l'IBAN se calcule dessus. Un compte qui a le sien le garde, un fichier qui attend son compte ne
	 * donne rien.
	 */
	public function testFileGivesItsIbanToTheAccount(): void {

		$getIban = fn(BankAccount $eBankAccount) => BankAccount::model()->whereId($eBankAccount)->getValue('iban');

		$eBankAccount = self::createBankAccount();

		$this->import($this->getOfx([$this->getDay(-10) => 'iban du fichier']), $eBankAccount);

		$this->assertEquals('FR7699999000010000000000115', $getIban($eBankAccount), 'le RIB du fichier donne son IBAN au compte');

		$eBankAccountKept = self::createBankAccount();
		$eBankAccountKept['iban'] = 'FR7630004000031234567890143';
		// Sans build() : l'IBAN du décor est valide, et la fiche qui le saisit n'est pas ce que le test éprouve
		BankAccountLib::update($eBankAccountKept, ['iban']);

		$this->import($this->getOfx([$this->getDay(-10) => 'iban gardé']), $eBankAccountKept);

		$this->assertEquals('FR7630004000031234567890143', $getIban($eBankAccountKept), 'un IBAN déjà posé ne se remplace pas');

		$eBankAccountOther = new BankAccount([
			'description' => 'Compte identifié du décor '.uniqid(),
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'bankId' => '11111',
			'accountId' => '22222',
		]);

		BankAccountLib::create($eBankAccountOther);

		[, $eImport] = $this->import($this->getOfx([$this->getDay(-10) => 'iban d\'un autre compte']), $eBankAccountOther);

		$this->assertEquals(Import::FULL, ImportLib::getById($eImport['id'])['status'], 'le fichier d\'un autre compte s\'importe sans compte');
		$this->assertEquals(NULL, $getIban($eBankAccountOther), 'et ne donne pas son IBAN');

	}

	/** L'IBAN que porte un fichier : écrit tel quel dans ACCTID, ou calculé sur le RIB, que ACCTKEY confirme. */
	public function testIbanOfTheFile(): void {

		$getIban = function(array $tags): ?string {

			$account = '';

			foreach($tags as $tag => $value) {
				$account .= '<'.$tag.'>'.$value.'</'.$tag.'>';
			}

			$ofx = new \DOMDocument();
			$ofx->loadHTML('<main><bankacctfrom>'.$account.'</bankacctfrom></main>', LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR);

			return OfxParserLib::extractIban($ofx);

		};

		$this->assertEquals('FR7630006000011234567890189', $getIban(['bankid' => '30006', 'branchid' => '00001', 'acctid' => '12345678901']), 'le RIB donne l\'IBAN, clé RIB 89');
		$this->assertEquals('FR7630006000011234567890189', $getIban(['bankid' => '30006', 'branchid' => '00001', 'acctid' => '12345678901', 'acctkey' => '89']), 'la clé du fichier le confirme');
		$this->assertEquals(NULL, $getIban(['bankid' => '30006', 'branchid' => '00001', 'acctid' => '12345678901', 'acctkey' => '88']), 'une clé qui ne tombe pas juste ne donne rien');
		$this->assertEquals('FR9630004008230001234567A40', $getIban(['bankid' => '30004', 'branchid' => '00823', 'acctid' => '0001234567A']), 'une lettre du compte vaut un chiffre dans la clé RIB, A comme J');
		$this->assertEquals('FR7630006000011234567890189', $getIban(['acctid' => '30006 00001 12345678901 89']), 'le RIB entier dans ACCTID donne l\'IBAN');
		$this->assertEquals(NULL, $getIban(['acctid' => '30006 00001 12345678901 88']), 'sa clé doit tomber juste');
		$this->assertEquals('FR7630006000011234567890189', $getIban(['acctid' => 'FR76 3000 6000 0112 3456 7890 189']), 'un IBAN écrit dans ACCTID se lit tel quel');
		$this->assertEquals(NULL, $getIban(['bankid' => '30006', 'acctid' => '12345678901']), 'sans guichet, pas de RIB');
		$this->assertEquals(NULL, $getIban(['bankid' => 'CMCIFR2A', 'acctid' => '12345']), 'un fichier d\'une autre forme ne donne rien');

	}

	public function testFileWithoutAccountIsImported(): void {

		[$fw, $eImport] = $this->import($this->getOfx([
			$this->getDay(-10) => 'sans compte',
		], withAccount: FALSE), $this->getBankAccount());

		$this->assertTrue($fw->ok(), 'aucun refus, lu : '.json_encode($fw->get()));
		$this->assertTrue($eImport->notEmpty(), 'l\'import existe');
		$this->assertEquals(['sans compte'], $this->getNames($eImport), 'et porte son mouvement');

	}

	/**
	 * Un fichier d'un autre compte, ou qui ne dit pas le sien face à un compte qui en porte, s'importe sans
	 * compte et mène au choix du compte. Le 02/08/2026, 21 opérations d'une structure sont restées sans compte,
	 * derrière le bandeau « Un import bancaire n'a pas pu être finalisé » : l'import passait « complet »,
	 * rattaché à aucun compte, et l'écran du choix ne s'ouvrait pas à l'import.
	 */
	public function testFileOfAnotherAccountAwaitsItsAccount(): void {

		$eBankAccount = new BankAccount([
			'description' => 'Compte identifié du décor '.uniqid(),
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'bankId' => '11111',
			'accountId' => '22222',
		]);

		BankAccountLib::create($eBankAccount);

		foreach(['un autre compte' => TRUE, 'aucun compte' => FALSE] as $case => $withAccount) {

			[$fw, $eImport] = $this->import($this->getOfx([
				$this->getDay(-10) => $case,
			], withAccount: $withAccount), $eBankAccount);

			$this->assertTrue($fw->ok(), $case.' : aucun refus, lu : '.json_encode($fw->get()));
			$this->assertTrue($eImport['account']->empty(), $case.' : l\'import rendu n\'a pas de compte, la page ouvre le choix');
			$this->assertTrue(ImportLib::getById($eImport['id'])->acceptUpdateAccount(), $case.' : le choix du compte est offert');
			$this->assertEquals([$case], $this->getNames($eImport), $case.' : le mouvement attend avec l\'import');

		}

	}

	/**
	 * Choisir le compte revient à importer dans ce compte : les jours qu'il a synchronisés s'écartent, ceux
	 * d'un relevé s'écartent en se comptant (R-16c), et ce qu'il porte déjà ne s'y verse pas une seconde
	 * fois. Le compte et le FITID étant uniques ensemble, le même fichier déposé deux fois levait au second
	 * choix.
	 */
	public function testAccountChosenAppliesTheImportRules(): void {

		$eBankAccount = new BankAccount([
			'description' => 'Compte identifié du décor '.uniqid(),
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'bankId' => '11111',
			'accountId' => '22222',
		]);

		BankAccountLib::create($eBankAccount);

		$this->cover($eBankAccount, $this->getDay(-10), $this->getDay(-10));
		$this->cover($eBankAccount, $this->getDay(-9), $this->getDay(-9), Import::PDF);

		$ofx = $this->getOfx([
			$this->getDay(-10) => 'jour synchronisé',
			$this->getDay(-9) => 'jour d\'un relevé',
			$this->getDay(-8) => 'jour libre',
		]);

		$eImport = $this->chooseAccount($ofx, $eBankAccount);

		$this->assertEquals(['jour libre'], $this->getNames($eImport), 'seul le jour que le compte ne couvre pas reste');
		$this->assertEquals(1, count($eImport['result']['covered']), 'le jour du relevé est compté');
		$this->assertEquals(1, count($eImport['result']['imported']), 'un seul mouvement importé');
		$this->assertEquals(Import::PARTIAL, $eImport['status'], 'l\'import est partiel');

		try {
			ImportLib::update(new Import(['id' => $eImport['id'], 'account' => $eBankAccount]), ['account']);
			$this->assertTrue(FALSE, 'un second envoi du choix est refusé');
		} catch(\NotExpectedAction) {
			$this->assertTrue(TRUE, 'un second envoi du choix est refusé');
		}

		$eImport = $this->chooseAccount($ofx, $eBankAccount);

		$this->assertEquals([], $this->getNames($eImport), 'le même fichier ne verse rien une seconde fois');
		$this->assertEquals(1, count($eImport['result']['alreadyImported']), 'le mouvement déjà présent est compté');
		$this->assertEquals(Import::NONE, $eImport['status'], 'l\'import n\'a rien importé');
		$this->assertEquals(1, Cashflow::model()->whereAccount($eBankAccount)->whereName('jour libre')->count(), 'le mouvement n\'est qu\'une fois dans le compte');

	}

	/** Un import en erreur ou qui n'a rien importé n'a aucun mouvement à verser : son compte ne se choisit pas. */
	public function testAccountChosenOnlyForImportedMovements(): void {

		foreach([Import::FULL => TRUE, Import::PARTIAL => TRUE, Import::NONE => FALSE, Import::ERROR => FALSE] as $status => $accepted) {
			$this->assertEquals($accepted, new Import(['account' => new BankAccount(), 'status' => $status])->acceptUpdateAccount(), $status);
		}

	}

	/** Le fichier s'importe sans compte, puis le compte se choisit comme dans l'écran du choix. */
	private function chooseAccount(string $ofx, BankAccount $eBankAccount): Import {

		[$fw, $eImport] = $this->import($ofx, $eBankAccount);

		$this->assertTrue($fw->ok() and $eImport['account']->empty(), 'l\'import attend son compte, lu : '.json_encode($fw->get()));

		$eImportChosen = ImportLib::getById($eImport['id']);
		$eImportChosen->build(['account'], ['account' => $eBankAccount['id']]);

		ImportLib::update($eImportChosen, ['account']);

		return ImportLib::getById($eImport['id']);

	}

	/** Une période couverte telle qu'`EnableBankingLib` ou la lecture d'un relevé la posent : du premier jour à 0 h au dernier à 23 h 59. */
	private function cover(BankAccount $eBankAccount, string $from, string $to, string $source = Import::ENABLE_BANKING): void {

		$eImport = new Import([
			'filename' => 'synchronisation-du-decor',
			'account' => $eBankAccount,
			'source' => $source,
			'startDate' => $from.' 00:00:00',
			'endDate' => $to.' 23:59:59',
			'processedAt' => \Clock::datetime(),
			'status' => Import::FULL,
			'result' => [],
		]);

		ImportLib::create($eImport);

	}

	private function import(string $ofx, BankAccount $eBankAccount): array {

		$filepath = tempnam(sys_get_temp_dir(), 'ofx');
		file_put_contents($filepath, $ofx);

		$fw = new \FailWatch();

		$eImport = ImportLib::importFile(\structure\Structure::getConnected(), $eBankAccount, $filepath, 'decor-compte.ofx');

		unlink($filepath);

		return [$fw, $eImport];

	}

	private function getNames(Import $eImport): array {

		return Cashflow::model()
			->select('name')
			->whereImport($eImport)
			->sort('date')
			->getColumn('name');

	}

	private function getDay(int $days): string {

		return date('Y-m-d', strtotime(\Clock::date().' '.$days.' days'));

	}

	/**
	 * @param array<string, string> $movements libellé par jour, sur le relevé du compte
	 * @param array<string, string> $card libellé par jour, sur le relevé d'une carte à débit différé, dont les FITID restent les mêmes d'un appel à l'autre
	 */
	private function getOfx(array $movements, bool $withAccount = TRUE, array $card = []): string {

		$transactions = '';

		foreach($movements as $day => $name) {
			$transactions .= '
				<STMTTRN>
					<TRNTYPE>DEBIT
					<DTPOSTED>'.str_replace('-', '', $day).'
					<TRNAMT>-12.50
					<FITID>decor-compte-'.uniqid().'
					<NAME>'.$name.'
				</STMTTRN>';
		}

		$account = $withAccount ? '
			<BANKACCTFROM>
				<BANKID>99999
				<BRANCHID>00001
				<ACCTID>00000000001
				<ACCTTYPE>CHECKING
			</BANKACCTFROM>' : '';

		return 'OFXHEADER:100
DATA:OFXSGML
VERSION:102
SECURITY:NONE
ENCODING:USASCII
CHARSET:1252
COMPRESSION:NONE
OLDFILEUID:NONE
NEWFILEUID:NONE

<OFX>
<BANKMSGSRSV1>
	<STMTTRNRS>
		<STMTRS>
			<CURDEF>EUR'.$account.'
			<BANKTRANLIST>
				<DTSTART>'.str_replace('-', '', array_key_first($movements)).'000000
				<DTEND>'.str_replace('-', '', array_key_last($movements)).'000000'.$transactions.'
			</BANKTRANLIST>
		</STMTRS>
	</STMTTRNRS>
</BANKMSGSRSV1>'.$this->getCardOfx($card).'
</OFX>';

	}

	private function getCardOfx(array $movements): string {

		if($movements === []) {
			return '';
		}

		$transactions = '';

		foreach($movements as $day => $name) {
			$transactions .= '
				<STMTTRN>
					<TRNTYPE>DEBIT
					<DTPOSTED>'.str_replace('-', '', $day).'
					<TRNAMT>-4.20
					<FITID>decor-carte-'.$day.'
					<NAME>'.$name.'
				</STMTTRN>';
		}

		return '
<CREDITCARDMSGSRSV1>
	<CCSTMTTRNRS>
		<CCSTMTRS>
			<CURDEF>EUR
			<CCACCTFROM>
				<ACCTID>4970000000000001
			</CCACCTFROM>
			<BANKTRANLIST>
				<DTSTART>'.str_replace('-', '', array_key_first($movements)).'000000
				<DTEND>'.str_replace('-', '', array_key_last($movements)).'000000'.$transactions.'
			</BANKTRANLIST>
		</CCSTMTRS>
	</CCSTMTTRNRS>
</CREDITCARDMSGSRSV1>';

	}

}
?>
