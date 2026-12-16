<?php
namespace thirdParty;

/**
 * Import des tiers au format CSV (chantier import-tiers, 22/10/2026).
 *
 * Le fichier est posé dans redis tel que l'envoi le range, sans passer par `$_FILES` : ce qui s'éprouve
 * ici est l'aperçu que l'écran montre et ce que l'import écrit. La clé redis est hors de la transaction
 * du test, elle est donc vidée à la fin de chacun.
 *
 * Tenue : le décor F1 tient ses exercices ouverts à l'engagement ; le test des numéros de compte hors
 * engagement les bascule en trésorerie dans sa transaction.
 *
 * Lancement : dev/test package=thirdParty file=Csv
 */
class CsvTest extends \account\AccountingTest {

	const HEAD = ['name', 'legal_name', 'siret', 'siren', 'country', 'customer_account', 'supplier_account'];

	public function tearDown(): void {

		CsvLib::resetThirdParties($this->eStructure);

		parent::tearDown();

	}

	public function testTheFileIsReadLikeTheOtherImports(): void {

		$import = CsvLib::convertThirdParties([
			['name', 'telephone', 'siret'],
			['  TEST import court  '],
			['', '', ''],
			['TEST import long', '0400', '0', 'en trop'],
		]);

		$this->assertEquals(2, count($import['rows']), 'la ligne vide est écartée');
		$this->assertEquals('TEST import court', $import['rows'][0]['name'], 'une valeur perd les espaces qui l\'entourent');
		$this->assertEquals(NULL, $import['rows'][0]['siret'], 'une ligne courte est complétée par des vides');
		$this->assertEquals('0', $import['rows'][1]['siret'], 'un zéro reste une valeur, et une ligne longue est tronquée à l\'en-tête');
		$this->assertEquals(['telephone'], $import['columnsIgnored'], 'la colonne inconnue est nommée');

	}

	public function testEachLineGetsItsStatus(): void {

		$this->createThirdParty('TEST import existant par SIRET', '44455566600019');
		$this->createThirdParty('TEST Import Épicerie', NULL);

		$data = $this->preview([
			['TEST import neuf', 'SARL Neuve', '000 000 042 00010', '', 'france', '00031', '40100032'],
			['TEST import renommé', '', '44455566600019', '', '', '', ''],
			['test import epicerie', '', '', '', '', '', ''],
			['TEST import SIRET court', '', '1234567890123', '', 'Angleterre', '', ''],
			['TEST import SIREN faux', '', '52098765400013', '999999999', '', '', ''],
			['TEST import mauvais préfixe', '', '', '', '', '40100045', ''],
			['', '', '', '', 'France', '', ''],
		]);

		$rows = $data['import'];

		$this->assertEquals('create', $rows[0]['status'], 'une ligne juste est à créer');
		$this->assertEquals('00000004200010', $rows[0]['eThirdParty']['siret'], 'le SIRET perd ses espaces');
		$this->assertEquals('000000042', $rows[0]['eThirdParty']['siren'], 'le SIREN se déduit du SIRET');
		$this->assertEquals('41100031', $rows[0]['eThirdParty']['customerAccountNumber'], 'une fin de numéro prend son préfixe');
		$this->assertEquals('40100032', $rows[0]['eThirdParty']['supplierAccountNumber'], 'un numéro complet reste tel quel');
		$this->assertEquals(TRUE, $rows[0]['eThirdParty']['country']->notEmpty(), 'le pays est reconnu sans tenir compte de la casse');

		$this->assertEquals(['present', 'siret'], [$rows[1]['status'], $rows[1]['present']], 'le SIRET reconnaît un tiers sous un autre nom');
		$this->assertEquals(['present', 'name'], [$rows[2]['status'], $rows[2]['present']], 'le nom reconnaît un tiers sans casse ni accents');

		$this->assertEquals(['siretFormat', 'countryUnknown'], $rows[3]['errors'], 'un SIRET de 13 chiffres et un pays inconnu sont en erreur');
		$this->assertEquals(['sirenSiret'], $rows[4]['errors'], 'un SIREN qui ne commence pas le SIRET est en erreur');
		$this->assertEquals(['customer_accountPrefix'], $rows[5]['errors'], 'un numéro client préfixé 401 est en erreur');
		$this->assertEquals(TRUE, in_array('nameMissing', $rows[6]['errors'], TRUE), 'une ligne sans nom est en erreur');

		$this->assertEquals(['create' => 1, 'present' => 2, 'error' => 4], $data['counts'], 'les trois comptes de l\'aperçu');

	}

	/** Décidé le 2026-11-07 : une valeur qui commence par son préfixe est un numéro complet ; le 2026-11-08 : une qui commence par celui de l'autre colonne, ou dont la fin n'a pas 5 à 7 caractères, est une erreur. */
	public function testANumberIsCompleteWhenItStartsWithItsPrefix(): void {

		$rows = $this->preview([
			['TEST import numéro long', '', '', '', '', '411VALERIE', 'vale0'],
			['TEST import numéro long autre préfixe', '', '', '', '', '401VALERIE', ''],
			['TEST import numéro court complet', '', '', '', '', '411VAL', ''],
			['TEST import numéro court autre préfixe', '', '', '', '', '401VAL', '411VAL'],
			['TEST import préfixe seul', '', '', '', '', '411', '401'],
			['TEST import fin trop courte', '', '', '', '', 'VALE', ''],
			['TEST import numéro trop long', '', '', '', '', '411MARTINEZ', 'MARTINEZ'],
		])['import'];

		$this->assertEquals('create', $rows[0]['status'], 'un numéro de 10 et une fin de 5 caractères passent');
		$this->assertEquals('411VALERIE', $rows[0]['eThirdParty']['customerAccountNumber'], 'le numéro complet de 10 reste tel quel');
		$this->assertEquals('401VALE0', $rows[0]['eThirdParty']['supplierAccountNumber'], 'la fin de numéro prend son préfixe, sans rien de plus');
		$this->assertEquals(['customer_accountPrefix'], $rows[1]['errors'], 'un numéro client de 10 préfixé 401 est en erreur');
		$this->assertEquals(['customer_accountPrefix'], $rows[2]['errors'], 'un numéro complet dont la fin a 3 caractères est en erreur, il n\'est plus complété');
		$this->assertEquals(['customer_accountPrefix', 'supplier_accountPrefix'], $rows[3]['errors'], 'un numéro court qui porte le préfixe de l\'autre colonne est en erreur, dans les deux colonnes');
		$this->assertEquals(['customer_accountPrefix', 'supplier_accountPrefix'], $rows[4]['errors'], 'le préfixe seul est en erreur, comme celui de l\'autre colonne');
		$this->assertEquals(['customer_accountPrefix'], $rows[5]['errors'], 'une fin de 4 caractères est en erreur');
		$this->assertEquals(['customer_accountPrefix', 'supplier_accountPrefix'], $rows[6]['errors'], 'une fin de 8 caractères est en erreur, préfixée ou non');

	}

	public function testTwoLinesOfTheFileCollide(): void {

		$data = $this->preview([
			['TEST import doublon', '', '00000004200010', '', '', '', ''],
			['test import doublon', '', '', '', '', '', ''],
			['TEST import autre', '', '00000004200010', '', '', '00012', ''],
			['TEST import compte', '', '', '', '', '41100012', ''],
		]);

		$rows = $data['import'];

		$this->assertEquals(['nameDuplicate', 'siretDuplicate'], $rows[0]['errors'], 'le nom et le SIRET sont en double');
		$this->assertEquals(['nameDuplicate'], $rows[1]['errors'], 'le nom en double, sans casse');
		$this->assertEquals(['siretDuplicate', 'customerAccountNumberDuplicate'], $rows[2]['errors'], 'la fin de numéro et le numéro complet se heurtent');
		$this->assertEquals(['customerAccountNumberDuplicate'], $rows[3]['errors'], 'des deux côtés');

	}

	/** Un numéro qui commence celui d'une autre ligne se confondrait avec lui dans la balance, comme face à la base. */
	public function testTwoNumbersOfTheFileThatOverlapAreRefused(): void {

		$data = $this->preview([
			['TEST import chevauche court', '', '', '', '', '411DUPON', ''],
			['TEST import chevauche long', '', '', '', '', 'DUPONT', ''],
			['TEST import voisin', '', '', '', '', '411DUPOX', 'DUPON'],
		]);

		$rows = $data['import'];

		$this->assertEquals(['customerAccountNumberExtends'], $rows[0]['errors'], '411DUPON commence 411DUPONT');
		$this->assertEquals(['customerAccountNumberExtends'], $rows[1]['errors'], 'et 411DUPONT le prolonge');
		$this->assertEquals('create', $rows[2]['status'], '411DUPOX ne commence ni ne prolonge rien, et 401DUPON n\'est pas de la même colonne');

		$this->assertEquals(1, CsvLib::importThirdParties($this->eStructure, $rows), 'seule la ligne voisine est créée');
		$this->assertEquals(TRUE, ThirdPartyLib::getByName('TEST import chevauche court')->empty(), 'aucune des deux lignes qui se chevauchent');

	}

	public function testTheAccountNumbersAreKeptOutsideAccrual(): void {

		$data = $this->preview([
			['TEST import à l\'engagement', '', '', '', '', '00031', ''],
		]);

		$this->assertEquals(FALSE, $data['accountsOutsideAccrual'], 'à l\'engagement, aucune information');

		$this->openCash();

		$data = $this->preview([
			['TEST import sans engagement', '', '', '', '', '00031', ''],
			['TEST import mauvais préfixe', '', '', '', '', '40100045', ''],
		]);

		$this->assertEquals(TRUE, $data['accountsOutsideAccrual'], 'hors engagement, l\'écran prévient');
		$this->assertEquals('41100031', $data['import'][0]['eThirdParty']['customerAccountNumber'], 'le numéro est gardé');
		$this->assertEquals(['customer_accountPrefix'], $data['import'][1]['errors'], 'avec les mêmes contrôles');

	}

	public function testTheImportCreatesOnceAndSkipsWhatAppearedMeanwhile(): void {

		$lines = [
			['TEST import créé', 'SAS Créée', '00000004200010', '', '', '00031', ''],
			['TEST import arrivé entre-temps', '', '', '', '', '', ''],
			['TEST import SIRET court', '', '1234567890123', '', '', '', ''],
		];

		$data = $this->preview($lines);

		$this->createThirdParty('TEST import arrivé entre-temps', NULL);

		$created = CsvLib::importThirdParties($this->eStructure, $data['import']);

		$this->assertEquals(1, $created, 'seul le tiers resté inconnu est créé');
		$this->assertEquals(FALSE, \Cache::redis()->get(CsvLib::getKey($this->eStructure)), 'l\'aperçu est vidé');

		$eThirdParty = ThirdPartyLib::getByName('TEST import créé');
		$this->assertEquals(['SAS Créée', '41100031'], [$eThirdParty['legalName'], $eThirdParty['customerAccountNumber']], 'le tiers porte ce que l\'aperçu montrait');

		$data = $this->preview($lines);

		$this->assertEquals(['create' => 0, 'present' => 2, 'error' => 1], $data['counts'], 'le même fichier ne crée plus rien');

	}

	private function preview(array $lines): array {

		\Cache::redis()->set(CsvLib::getKey($this->eStructure), CsvLib::convertThirdParties([self::HEAD, ...$lines]));

		return CsvLib::getThirdParties($this->eStructure);

	}

	private function createThirdParty(string $name, ?string $siret): ThirdParty {

		$eThirdParty = new ThirdParty();
		$eThirdParty->build(['name', 'siret'], ['name' => $name, 'siret' => $siret]);

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function openCash(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		foreach(\financialYear\FinancialYearLib::getOpenFinancialYears() as $eFinancialYear) {

			if($eFinancialYear['accountingType'] === \financialYear\FinancialYear::ACCRUAL) {
				\financialYear\AccountingTypeLib::requalify($eFinancialYear, \financialYear\FinancialYear::CASH);
			}

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
