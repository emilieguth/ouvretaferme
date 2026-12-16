<?php
namespace financialYear;

/**
 * Ce que le FEC porte et que l'import ne garde pas, compté dans le résultat de l'import (ImportLib::LEFT_OUT,
 * `rules['ecarts']`, sommé par ImportLib::getLastDone()) et relevé par la section « Colonnes du FEC absentes en
 * base » du contrôle de reprise (FecVerifyLib::verify()).
 *
 * Seul le type de tenue de l'exercice change ces comptes : la lettre et le compte de tiers ne se reprennent qu'à
 * l'engagement. L'assujettissement et le livre des recettes n'y entrent pas, d'où deux scénarios et non quatre.
 *
 * Le fichier est traité pour de bon dans l'exercice 2026 de la structure de référence, dans la transaction du
 * test. Ses libellés portent le préfixe `zzLeftAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportLeftOut
 */
class ImportLeftOutTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise|DateRglt|ModeRglt|NatOp";

	/**
	 * Traite un FEC fait des lignes données et rend l'import relu. Chaque ligne se donne par ses colonnes, de
	 * JournalCode à ModeRglt, et se complète à vide jusqu'aux 21 colonnes de l'en-tête.
	 *
	 * @param list<list<string>> $lines
	 */
	private function import(array $lines): Import {

		$content = [self::HEADER];

		foreach($lines as $columns) {
			$content[] = implode('|', array_pad($columns, 21, ''));
		}

		$eImport = new Import([
			'financialYear' => $this->financialYearByYear('2026'),
			'filename' => 'zzLeftAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => implode("\n", $content),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit');

		return ImportLib::getById($eImport['id']);

	}

	/**
	 * Les comptes d'un import, dans l'ordre de ImportLib::LEFT_OUT : le json de `rules` ne garde pas l'ordre des clés.
	 */
	private function getLeftOut(array $leftOut): array {
		return array_merge(array_fill_keys(ImportLib::LEFT_OUT, NULL), $leftOut);
	}

	/**
	 * À l'engagement, la lettre et le compte de tiers d'un collectif sont gardés. Restent le compte auxiliaire
	 * posé sur un compte qui n'est pas un collectif de tiers, le montant dans une devise nommée autre que l'euro, et
	 * le mode de règlement, qu'aucune écriture ne garde.
	 */
	public function testAccrualCountsWhatIsNotKept(): void {

		$eImport = $this->import([
			['ACH', 'Achats', '1', '20260310', '6010000', 'Achats', '', '', 'F1', '20260310', 'zzLeftAi achat charge sans code de devise', '100,00', '0,00', '', '', '', '100,00', ''],
			['ACH', 'Achats', '1', '20260310', '4010000', 'Fournisseurs', 'FZZA', 'Fournisseur A', 'F1', '20260310', 'zzLeftAi achat tiers', '0,00', '100,00', 'AAB'],
			['OD', 'OD', '2', '20260402', '4010000', 'Fournisseurs', 'FZZA', 'Fournisseur A', 'R1', '20260402', 'zzLeftAi règlement tiers', '100,00', '0,00', 'AAB', '', '', '', '', '20260402', 'VIR'],
			['OD', 'OD', '2', '20260402', '5120000', 'Banque', '', '', 'R1', '20260402', 'zzLeftAi règlement banque', '0,00', '100,00', '', '', '', '', '', '20260402', 'VIR'],
			['OD', 'OD', '3', '20260405', '4670000', 'Autres comptes', 'AUX1', 'Associé', 'V1', '20260405', 'zzLeftAi auxiliaire hors collectif', '50,00', '0,00'],
			['OD', 'OD', '3', '20260405', '5120000', 'Banque', '', '', 'V1', '20260405', 'zzLeftAi auxiliaire banque', '0,00', '50,00'],
			['ACH', 'Achats', '4', '20260410', '6010000', 'Achats', '', '', 'F2', '20260410', 'zzLeftAi achat en dollars', '90,00', '0,00', '', '', '', '100,00', 'USD'],
			['ACH', 'Achats', '4', '20260410', '5120000', 'Banque', '', '', 'F2', '20260410', 'zzLeftAi achat en dollars banque', '0,00', '90,00', '', '', '', '90,00', 'EUR'],
		]);

		$this->assertEquals(['lettres' => 0, 'auxiliaires' => 1, 'devises' => 1, 'reglements' => 2], $this->getLeftOut($eImport['rules']['ecarts']), 'un compte par colonne laissée de côté');

		$this->assertEquals(2, \journal\Operation::model()
			->whereFinancialYear($eImport['financialYear'])
			->whereDescription('LIKE', 'zzLeftAi%')
			->whereLettering('!=', NULL)
			->count(), 'les deux lignes lettrées gardent leur lettre');

		$this->assertEquals(2, \journal\Operation::model()
			->whereFinancialYear($eImport['financialYear'])
			->whereDescription('LIKE', 'zzLeftAi%')
			->whereThirdParty('!=', NULL)
			->count(), 'les deux lignes du collectif ont leur tiers');

	}

	/**
	 * En trésorerie, ni la lettre ni le compte auxiliaire ne sont gardés : chaque ligne qui les porte compte, la
	 * carte de l'import les somme, et le contrôle de reprise relève les lettres au fichier sans lettre en base.
	 */
	public function testCashCountsLettersAndAuxiliaries(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eFinancialYear = $this->financialYearByYear('2026');

		// Le décor ferme l'engagement sur l'exercice : aucun formulaire ne change ce type sur un exercice qui
		// porte des écritures, build() le refuserait, et c'est la porte que le test éprouve
		FinancialYear::model()->update($eFinancialYear, ['accountingType' => FinancialYear::CASH]);
		FinancialYearLib::deleteCache($eStructure);

		$before = $this->getColumnChecks($eStructure);

		$eImport = $this->import([
			['ACH', 'Achats', '1', '20260310', '6010000', 'Achats', '', '', 'F1', '20260310', 'zzLeftAi achat charge', '100,00', '0,00'],
			['ACH', 'Achats', '1', '20260310', '4010000', 'Fournisseurs', 'FZZA', 'Fournisseur A', 'F1', '20260310', 'zzLeftAi achat tiers', '0,00', '100,00', 'AAB'],
			['OD', 'OD', '2', '20260402', '4010000', 'Fournisseurs', 'FZZA', 'Fournisseur A', 'R1', '20260402', 'zzLeftAi règlement tiers', '100,00', '0,00', 'AAB'],
			['OD', 'OD', '2', '20260402', '5120000', 'Banque', '', '', 'R1', '20260402', 'zzLeftAi règlement banque', '0,00', '100,00'],
		]);

		$this->assertEquals(['lettres' => 2, 'auxiliaires' => 2, 'devises' => 0, 'reglements' => 0], $this->getLeftOut($eImport['rules']['ecarts']));

		$cFinancialYearDone = ImportLib::getLastDone();

		$this->assertTrue($cFinancialYearDone->offsetExists($eFinancialYear['id']), 'l\'exercice est dans le résultat de l\'import');
		$this->assertEquals(['lettres' => 2, 'auxiliaires' => 2, 'devises' => 0, 'reglements' => 0], $cFinancialYearDone[$eFinancialYear['id']]['leftOut'], 'la carte de l\'import reprend les comptes');

		$after = $this->getColumnChecks($eStructure);

		$this->assertEquals($before['columnsLettering']['file'] + 2, $after['columnsLettering']['file'], 'deux lignes lettrées de plus au fichier');
		$this->assertEquals($before['columnsLettering']['base'], $after['columnsLettering']['base'], 'aucune de plus en base');
		$this->assertFalse($after['columnsLettering']['ok'], 'le contrôle relève les lettres absentes');
		$this->assertEquals($before['columnsThirdParty']['file'] + 2, $after['columnsThirdParty']['file']);
		$this->assertFalse($after['columnsThirdParty']['ok'], 'le contrôle relève les comptes auxiliaires absents');

		$this->assertFalse(array_key_exists('columns', FecVerifyLib::verifyFinancialYear($eStructure, $eFinancialYear)), 'la page « Finir la reprise » ne montre pas la section');

	}

	/**
	 * Une pièce du FEC rattachée à une opération bancaire prend un hash à la lettre du rattachement, puis à celle d'une
	 * saisie si on la dissocie, et garde sa lettre de lettrage : le contrôle la compte encore en base, par la lettre du
	 * rattachement sur un import qui ne posait pas la colonne import, et par cette colonne après une dissociation.
	 */
	public function testAttachedEntryKeepsItsLetterInControl(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eFinancialYear = $this->financialYearByYear('2026');

		$before = $this->getColumnChecks($eStructure);

		$this->import([
			['ACH', 'Achats', '1', '20260310', '6010000', 'Achats', '', '', 'F1', '20260310', 'zzLeftAi achat charge', '100,00', '0,00'],
			['ACH', 'Achats', '1', '20260310', '4010000', 'Fournisseurs', '', '', 'F1', '20260310', 'zzLeftAi achat tiers', '0,00', '100,00', 'AAB'],
			['OD', 'OD', '2', '20260402', '4010000', 'Fournisseurs', '', '', 'R1', '20260402', 'zzLeftAi règlement rattaché', '100,00', '0,00', 'AAB'],
			['OD', 'OD', '2', '20260402', '5120000', 'Banque', '', '', 'R1', '20260402', 'zzLeftAi règlement rattaché banque', '0,00', '100,00'],
			['ACH', 'Achats', '3', '20260311', '6010000', 'Achats', '', '', 'F2', '20260311', 'zzLeftAi second achat charge', '40,00', '0,00'],
			['ACH', 'Achats', '3', '20260311', '4010000', 'Fournisseurs', '', '', 'F2', '20260311', 'zzLeftAi second achat tiers', '0,00', '40,00', 'AAC'],
			['OD', 'OD', '4', '20260403', '4010000', 'Fournisseurs', '', '', 'R2', '20260403', 'zzLeftAi règlement dissocié', '40,00', '0,00', 'AAC'],
			['OD', 'OD', '4', '20260403', '5120000', 'Banque', '', '', 'R2', '20260403', 'zzLeftAi règlement dissocié banque', '0,00', '40,00'],
		]);

		$hash = fn(string $description) => \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereDescription($description)
			->getValue('hash');

		// Le décor pose les hash que OperationLib::replaceHash() écrit au rattachement d'une pièce à une opération
		// bancaire (lettre a), puis à sa dissociation (lettre w) : ces gestes exigent une opération bancaire, que ce
		// contrôle ne regarde pas. La pièce rattachée perd aussi sa colonne import, comme les imports qui ne la posaient pas.
		\journal\Operation::model()
			->whereHash($hash('zzLeftAi règlement rattaché'))
			->update([
				'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ATTACH),
				'import' => NULL,
			]);

		\journal\Operation::model()
			->whereHash($hash('zzLeftAi règlement dissocié'))
			->update(['hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE)]);

		// Chaque ligne ne passe le filtre que par une de ses deux branches : la lettre a sans import, l'import sous la lettre w
		$eOperationAttached = \journal\Operation::model()->select(['hash', 'import'])->whereFinancialYear($eFinancialYear)->whereDescription('zzLeftAi règlement rattaché')->get();
		$eOperationDetached = \journal\Operation::model()->select(['hash', 'import'])->whereFinancialYear($eFinancialYear)->whereDescription('zzLeftAi règlement dissocié')->get();

		$this->assertTrue(str_ends_with($eOperationAttached['hash'], \journal\JournalSetting::HASH_LETTER_ATTACH) and $eOperationAttached['import']->empty(), 'la ligne rattachée ne passe que par sa lettre');
		$this->assertTrue(str_ends_with($eOperationDetached['hash'], \journal\JournalSetting::HASH_LETTER_WRITE) and $eOperationDetached['import']->notEmpty(), 'la ligne dissociée ne passe que par son import');

		$after = $this->getColumnChecks($eStructure);

		$this->assertEquals($before['columnsLettering']['file'] + 4, $after['columnsLettering']['file'], 'quatre lignes lettrées de plus au fichier');
		$this->assertEquals($before['columnsLettering']['base'] + 4, $after['columnsLettering']['base'], 'la ligne rattachée et la ligne dissociée comptent en base avec leur lettre');
		$this->assertTrue($after['columnsLettering']['ok'], 'aucun écart sur les lettres');

	}

	/**
	 * Les contrôles de la section « Colonnes du FEC absentes en base » sur l'exercice 2026, par code. Un exercice sans
	 * import terminé n'a pas de contrôle : rien au fichier, et en base ce que les écritures d'import portent déjà.
	 *
	 * @return array<string, array{file: int, base: int, ok: bool}>
	 */
	private function getColumnChecks(\structure\Structure $eStructure): array {

		$eFinancialYear = $this->financialYearByYear('2026');
		$count = fn(string $property) => \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('(import IS NOT NULL OR SUBSTRING(hash, LENGTH(hash), 1) IN ("'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT.'", "'.\journal\JournalSetting::HASH_LETTER_ATTACH.'"))'))
			->where($property, '!=', NULL)
			->count();

		$checks = [
			'columnsLettering' => ['file' => 0, 'base' => $count('lettering'), 'ok' => TRUE],
			'columnsThirdParty' => ['file' => 0, 'base' => $count('thirdParty'), 'ok' => TRUE],
		];

		foreach(FecVerifyLib::verify($eStructure, '2026')['columns']['checks'] as $check) {
			$checks[$check['code']] = ['file' => $check['values']['file'], 'base' => $check['values']['base'], 'ok' => $check['ok']];
		}

		return $checks;

	}

}
?>
