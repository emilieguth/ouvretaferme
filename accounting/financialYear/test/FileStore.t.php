<?php
namespace financialYear;

/**
 * Le dépôt et le remplacement d'une pièce jointe à l'exercice.
 *
 * Remplacer un fichier déjà déposé échouait : store() passait à update() un tableau de VALEURS là
 * où le CRUD attend des NOMS de propriétés, et select() prenait le nom du fichier pour une colonne
 * — « Property '501660_Plaquette BA_Client_202512.pdf' must not be null ». Les trois types de
 * pièces étaient touchés, la feuille de comptage et le procès-verbal comme le dossier comptable.
 *
 * Lancement : dev/test package=financialYear file=FileStore
 */
class FileStoreTest extends \account\AccountingTest {

	private function eFinancialYear(): FinancialYear {

		return FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/** Dépose un fichier comme le ferait un envoi HTTP. */
	private function store(string $name, string $content): void {

		// save() et non store() : celui-ci exige is_uploaded_file(), qui ne peut être vrai hors
		// d'un envoi HTTP. save() porte toute la logique d'enregistrement, store() n'y ajoute que
		// la validation du fichier reçu.
		FileLib::save($this->eFinancialYear(), FileLib::TYPE_ACCOUNTING, $name, $content);

	}

	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline(\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get());

	}

	/** Le premier dépôt crée la pièce. */
	public function testFirstStoreCreates(): void {

		$this->store('dossier-2025.pdf', 'contenu initial');

		$eFile = FileLib::getByType($this->eFinancialYear(), FileLib::TYPE_ACCOUNTING);

		$this->assertEquals('dossier-2025.pdf', $eFile['name'], 'la pièce est déposée');
		$this->assertEquals('contenu initial', FileLib::getContent($eFile), 'avec son contenu');

	}

	/** Le second dépôt remplace le premier, nom et contenu compris. */
	public function testSecondStoreReplaces(): void {

		$this->store('dossier-2025.pdf', 'contenu initial');
		$this->store('501660_Plaquette BA_Client_202512.pdf', 'contenu remplacé');

		$eFile = FileLib::getByType($this->eFinancialYear(), FileLib::TYPE_ACCOUNTING);

		$this->assertEquals('501660_Plaquette BA_Client_202512.pdf', $eFile['name'], 'le nom est remplacé');
		$this->assertEquals('contenu remplacé', FileLib::getContent($eFile), 'et le contenu aussi');

	}

	/** Une pièce par exercice et par type : le remplacement n'en crée pas une seconde. */
	public function testReplaceDoesNotDuplicate(): void {

		$this->store('un.pdf', 'a');
		$this->store('deux.pdf', 'b');

		$n = File::model()
			->whereFinancialYear($this->eFinancialYear())
			->whereType(FileLib::TYPE_ACCOUNTING)
			->count();

		$this->assertEquals(1, $n, 'une seule pièce en base');

	}

}
?>
